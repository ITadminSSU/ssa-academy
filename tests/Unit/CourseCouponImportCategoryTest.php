<?php

use App\Models\Course\CourseCoupon;
use App\Models\Course\CourseCouponLabel;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->withoutMiddleware();

    foreach (['course_coupons', 'course_coupon_labels', 'courses', 'users'] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password')->nullable();
        $table->string('role')->nullable();
        $table->string('user_type')->nullable();
        $table->timestamp('email_verified_at')->nullable();
        $table->timestamps();
    });

    Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->timestamps();
    });

    Schema::create('course_coupon_labels', function (Blueprint $table) {
        $table->id();
        $table->string('name', 40);
        $table->string('color', 7);
        $table->timestamps();
    });

    Schema::create('course_coupons', function (Blueprint $table) {
        $table->id();
        $table->string('code')->unique();
        $table->string('discount_type')->default('percentage');
        $table->decimal('discount', 10, 2);
        $table->timestamp('valid_from')->nullable();
        $table->timestamp('valid_to')->nullable();
        $table->string('usage_type')->default('unlimited');
        $table->unsignedInteger('usage_limit')->nullable();
        $table->unsignedInteger('used_count')->default(0);
        $table->boolean('is_active')->default(true);
        $table->unsignedBigInteger('course_id')->nullable();
        $table->unsignedBigInteger('course_coupon_label_id')->nullable();
        $table->unsignedBigInteger('created_by')->nullable();
        $table->timestamps();
    });
});

function categoryImportAdmin(): User
{
    return User::create([
        'name' => 'Admin',
        'email' => 'admin-'.uniqid().'@example.com',
        'password' => 'password',
        'role' => 'admin',
        'user_type' => 'external',
        'email_verified_at' => now(),
    ]);
}

function categoryImportLabel(string $name, string $color): CourseCouponLabel
{
    return CourseCouponLabel::query()->create([
        'name' => $name,
        'color' => $color,
    ]);
}

it('tags a known category, leaves a blank cell uncategorized, and skips an unknown name', function () {
    $admin = categoryImportAdmin();
    $holiday = categoryImportLabel('Holiday Sale', '#e11d48');

    $csv = implode("\n", [
        'code,discount_type,discount,Category',
        'TAGGED,percentage,20, holiday sale ',
        'BLANK,percentage,10,',
        'BLANKSPACE,fixed,8,   ',
        'UNKNOWN,fixed,5,Missing Category',
    ]);

    $this->actingAs($admin)->post(route('course-coupons.import'), [
        'csv_content' => $csv,
        'import_mode' => 'csv',
        'on_duplicate' => 'skip',
    ])->assertRedirect(route('course-coupons.index'))
        ->assertSessionHas('success');

    expect(CourseCoupon::query()->where('code', 'TAGGED')->first()?->course_coupon_label_id)->toBe($holiday->id)
        ->and(CourseCoupon::query()->where('code', 'BLANK')->first()?->course_coupon_label_id)->toBeNull()
        ->and(CourseCoupon::query()->where('code', 'BLANKSPACE')->first()?->course_coupon_label_id)->toBeNull()
        ->and(CourseCoupon::query()->where('code', 'UNKNOWN')->exists())->toBeFalse();

    $this->actingAs($admin)->post(route('course-coupons.import'), [
        'csv_content' => implode("\n", [
            'code,discount_type,discount,category',
            'UNKNOWN,fixed,5,Missing Category',
        ]),
        'import_mode' => 'csv',
        'on_duplicate' => 'skip',
    ])->assertSessionHasErrors([
        'csv_content' => 'No valid coupon codes found. Errors: Row 2: unknown category (Missing Category).',
    ]);
});

it('leaves the category unchanged when the column is absent and updates it when the column is present', function () {
    $admin = categoryImportAdmin();
    $holiday = categoryImportLabel('Holiday Sale', '#e11d48');
    $partner = categoryImportLabel('Partner Promo', '#2563eb');
    $keep = CourseCoupon::query()->create([
        'code' => 'KEEPME',
        'discount_type' => 'percentage',
        'discount' => 5,
        'is_active' => true,
        'course_coupon_label_id' => $holiday->id,
    ]);
    $clear = CourseCoupon::query()->create([
        'code' => 'CLEARME',
        'discount_type' => 'percentage',
        'discount' => 5,
        'is_active' => true,
        'course_coupon_label_id' => $partner->id,
    ]);

    $this->actingAs($admin)->post(route('course-coupons.import'), [
        'csv_content' => implode("\n", [
            'code,discount_type,discount',
            'NEWPLAIN,percentage,20',
            'KEEPME,fixed,15',
        ]),
        'import_mode' => 'csv',
        'on_duplicate' => 'update',
    ])->assertRedirect(route('course-coupons.index'));

    expect(CourseCoupon::query()->where('code', 'NEWPLAIN')->first()?->course_coupon_label_id)->toBeNull()
        ->and($keep->fresh()->course_coupon_label_id)->toBe($holiday->id)
        ->and((float) $keep->fresh()->discount)->toBe(15.0)
        ->and($clear->fresh()->course_coupon_label_id)->toBe($partner->id);

    $this->actingAs($admin)->post(route('course-coupons.import'), [
        'csv_content' => implode("\n", [
            'code,discount_type,discount,category',
            'KEEPME,percentage,30, partner promo ',
            'CLEARME,percentage,12,',
            'ONLYBAD,fixed,5,Missing Category',
        ]),
        'import_mode' => 'csv',
        'on_duplicate' => 'update',
    ])->assertRedirect(route('course-coupons.index'))
        ->assertSessionHas('success');

    expect($keep->fresh()->course_coupon_label_id)->toBe($partner->id)
        ->and((float) $keep->fresh()->discount)->toBe(30.0)
        ->and($clear->fresh()->course_coupon_label_id)->toBeNull()
        ->and((float) $clear->fresh()->discount)->toBe(12.0)
        ->and(CourseCoupon::query()->where('code', 'ONLYBAD')->exists())->toBeFalse();
});
