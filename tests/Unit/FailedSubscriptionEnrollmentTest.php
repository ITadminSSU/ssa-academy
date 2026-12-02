<?php

use App\Enums\EnrollmentAccessStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Course\CourseEnrollment;
use App\Models\Subscription;
use App\Models\Setting;
use App\Services\Course\CompanionCourseEnrollmentService;
use App\Services\Course\CourseEnrollmentService;
use App\Services\SettingsService;
use App\Services\Payment\InstallmentBillingService;
use App\Services\Payment\LaunchOfferEnrollmentService;
use App\Services\Payment\StripeCustomerService;
use App\Services\Payment\StripeWebhookService;
use App\Services\Payment\SubscriptionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Services\PaymentService;

beforeEach(function () {
    Schema::dropIfExists('course_enrollments');
    Schema::dropIfExists('subscriptions');

    Schema::create('subscriptions', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->string('stripe_customer_id');
        $table->string('stripe_subscription_id')->unique();
        $table->string('stripe_price_id');
        $table->string('status');
        $table->unsignedInteger('installment_paid_count')->default(0);
        $table->timestamp('choice_installment_completed_at')->nullable();
        $table->timestamp('access_retained_at')->nullable();
        $table->string('open_invoice_id')->nullable();
        $table->string('open_invoice_url')->nullable();
        $table->timestamp('current_period_start')->nullable();
        $table->timestamp('current_period_end')->nullable();
        $table->boolean('cancel_at_period_end')->default(false);
        $table->timestamp('canceled_at')->nullable();
        $table->timestamp('grace_ends_at')->nullable();
        $table->timestamps();
    });

    Schema::create('course_enrollments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->string('enrollment_type')->nullable();
        $table->string('access_status')->nullable();
        $table->timestamp('entry_date')->nullable();
        $table->timestamp('expiry_date')->nullable();
        $table->timestamp('suspended_at')->nullable();
        $table->unsignedBigInteger('subscription_id')->nullable();
        $table->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('course_enrollments');
    Schema::dropIfExists('subscriptions');
});

it('does not treat a failed first charge as an active subscription', function () {
    $map = new ReflectionMethod(SubscriptionService::class, 'mapStripeStatus');
    $service = app(SubscriptionService::class);

    expect($map->invoke($service, 'incomplete'))->toBe(SubscriptionStatus::INCOMPLETE)
        ->and($map->invoke($service, 'incomplete_expired'))->toBe(SubscriptionStatus::INCOMPLETE_EXPIRED)
        ->and($map->invoke($service, 'active'))->toBe(SubscriptionStatus::ACTIVE)
        ->and($map->invoke($service, 'unknown'))->toBe(SubscriptionStatus::UNPAID)
        ->and(SubscriptionStatus::INCOMPLETE->grantsFullAccess())->toBeFalse()
        ->and(SubscriptionStatus::INCOMPLETE_EXPIRED->grantsFullAccess())->toBeFalse()
        ->and(SubscriptionStatus::UNPAID->grantsFullAccess())->toBeFalse();
});

it('does not open a course when the subscription never collected a payment', function () {
    $subscription = unpaidSubscription(SubscriptionStatus::INCOMPLETE_EXPIRED);

    $synced = (new ReflectionMethod(SubscriptionService::class, 'syncEnrollment'))
        ->invoke(app(SubscriptionService::class), $subscription);

    expect($synced)->toBeNull()
        ->and(CourseEnrollment::query()->count())->toBe(0);
});

it('does not start a grace period when the first subscription charge failed', function () {
    $subscription = unpaidSubscription(SubscriptionStatus::INCOMPLETE);

    app(SubscriptionService::class)->handlePaymentFailed((object) [
        'id' => $subscription->stripe_subscription_id,
        'status' => 'incomplete_expired',
    ]);

    $subscription->refresh();

    expect($subscription->status)->toBe(SubscriptionStatus::INCOMPLETE_EXPIRED)
        ->and($subscription->grace_ends_at)->toBeNull()
        ->and(CourseEnrollment::query()->count())->toBe(0);
});

it('does not record a payment for an unpaid subscription checkout', function () {
    $payment = Mockery::mock(PaymentService::class);
    $payment->shouldNotReceive('recordSubscriptionPayment');

    $webhook = new StripeWebhookService(
        Mockery::mock(StripeCustomerService::class),
        Mockery::mock(SubscriptionService::class),
        Mockery::mock(LaunchOfferEnrollmentService::class),
        $payment,
        Mockery::mock(InstallmentBillingService::class),
    );

    (new ReflectionMethod(StripeWebhookService::class, 'recordInitialSubscriptionPayment'))
        ->invoke($webhook, (object) [
            'payment_status' => 'unpaid',
            'amount_total' => 1500,
            'id' => 'cs_unpaid',
        ], new Subscription);
});

it('removes the free companion course when the paid course is no longer active', function () {
    CourseEnrollment::withoutEvents(function () {
        CourseEnrollment::query()->create([
            'user_id' => 1,
            'course_id' => 9,
            'enrollment_type' => 'paid',
            'access_status' => EnrollmentAccessStatus::SUSPENDED,
            'entry_date' => now(),
        ]);
        CourseEnrollment::query()->create([
            'user_id' => 1,
            'course_id' => 5,
            'enrollment_type' => 'free',
            'access_status' => EnrollmentAccessStatus::ACTIVE,
            'entry_date' => now(),
        ]);
    });

    CourseEnrollment::withoutEvents(function () {
        companionRevokeService()->revokeIfNoActiveSource(1);
    });

    $companion = CourseEnrollment::query()->where('course_id', 5)->first();

    expect($companion->access_status)->toBe(EnrollmentAccessStatus::SUSPENDED)
        ->and($companion->suspended_at)->not->toBeNull();
});

it('keeps the free companion course when another course is still active', function () {
    CourseEnrollment::withoutEvents(function () {
        CourseEnrollment::query()->create([
            'user_id' => 1,
            'course_id' => 9,
            'enrollment_type' => 'paid',
            'access_status' => EnrollmentAccessStatus::ACTIVE,
            'entry_date' => now(),
        ]);
        CourseEnrollment::query()->create([
            'user_id' => 1,
            'course_id' => 5,
            'enrollment_type' => 'free',
            'access_status' => EnrollmentAccessStatus::ACTIVE,
            'entry_date' => now(),
        ]);
    });

    CourseEnrollment::withoutEvents(function () {
        companionRevokeService()->revokeIfNoActiveSource(1);
    });

    expect(CourseEnrollment::query()->where('course_id', 5)->first()->access_status)
        ->toBe(EnrollmentAccessStatus::ACTIVE);
});

function unpaidSubscription(SubscriptionStatus $status): Subscription
{
    return Subscription::query()->create([
        'user_id' => 2172,
        'course_id' => 9,
        'stripe_customer_id' => 'cus_test',
        'stripe_subscription_id' => 'sub_test_'.uniqid(),
        'stripe_price_id' => 'price_test',
        'status' => $status,
    ]);
}

function companionRevokeService(): CompanionCourseEnrollmentService
{
    $settings = Mockery::mock(SettingsService::class);
    $settings->shouldReceive('getSetting')->andReturn(new Setting([
        'fields' => [
            'companion_auto_enroll_enabled' => true,
            'companion_course_id' => 5,
        ],
    ]));

    return new CompanionCourseEnrollmentService(
        Mockery::mock(CourseEnrollmentService::class),
        $settings,
    );
}
