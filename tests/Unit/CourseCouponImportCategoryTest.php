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

it('saves one coupon when a csv repeats a code or matches an existing code in different case', function () {
    $admin = categoryImportAdmin();
    CourseCoupon::query()->create([
        'code' => 'maria20',
        'discount_type' => 'percentage',
        'discount' => 5,
        'is_active' => true,
    ]);

    $this->actingAs($admin)->post(route('course-coupons.import'), [
        'csv_content' => implode("\n", [
            'code,discount_type,discount,valid_to',
            'DUP10,Percentage,10,',
            'dup10,fixed,15,',
            'MARIA20,percentage,25,',
            str_repeat('A', 300).',fixed,5,',
            'FAROUT,percentage,10,2099-12-31',
        ]),
        'import_mode' => 'csv',
        'on_duplicate' => 'update',
    ])->assertRedirect(route('course-coupons.index'));

    expect(CourseCoupon::query()->whereRaw('UPPER(code) = ?', ['DUP10'])->count())->toBe(1)
        ->and(CourseCoupon::query()->whereRaw('UPPER(code) = ?', ['MARIA20'])->count())->toBe(1)
        ->and((float) CourseCoupon::query()->whereRaw('UPPER(code) = ?', ['DUP10'])->first()->discount)->toBe(15.0)
        ->and((float) CourseCoupon::query()->whereRaw('UPPER(code) = ?', ['MARIA20'])->first()->discount)->toBe(25.0)
        ->and(CourseCoupon::query()->where('code', 'FAROUT')->exists())->toBeFalse()
        ->and(CourseCoupon::query()->where('code', str_repeat('A', 300))->exists())->toBeFalse();
});

it('reads a csv saved with a byte order mark or old mac line breaks', function () {
    $admin = categoryImportAdmin();

    $this->actingAs($admin)->post(route('course-coupons.import'), [
        'csv_content' => "\xEF\xBB\xBFcode,discount_type,discount\rBOM10,percentage,10\rCR10,fixed,12",
        'import_mode' => 'csv',
        'on_duplicate' => 'skip',
    ])->assertRedirect(route('course-coupons.index'));

    expect(CourseCoupon::query()->where('code', 'BOM10')->exists())->toBeTrue()
        ->and((float) CourseCoupon::query()->where('code', 'CR10')->first()->discount)->toBe(12.0);
});
