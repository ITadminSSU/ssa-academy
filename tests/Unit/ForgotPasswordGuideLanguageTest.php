<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Language\Models\Language;
use Modules\Language\Models\LanguageProperty;

beforeEach(function () {
    if (! Schema::hasTable('languages')) {
        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('flag')->nullable();
            $table->string('nativeName')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('language_properties')) {
        Schema::create('language_properties', function (Blueprint $table) {
            $table->id();
            $table->string('group');
            $table->string('name');
            $table->string('slug');
            $table->json('properties');
            $table->foreignId('language_id')->constrained('languages')->cascadeOnDelete();
            $table->timestamps();
        });
    }
});

it('adds forgot password guide copy to languages saved before those keys existed', function () {
    $english = Language::query()->create([
        'name' => 'English',
        'code' => 'en',
        'is_active' => true,
        'is_default' => true,
    ]);

    LanguageProperty::query()->create([
        'language_id' => $english->id,
        'group' => 'auth',
        'name' => 'Forgot Password',
        'slug' => 'forgot_password',
        'properties' => [
            'forgot_description' => 'Enter your email to receive a password reset link',
            'return_to_login' => 'Or, return to',
        ],
    ]);

    LanguageProperty::query()->create([
        'language_id' => $english->id,
        'group' => 'auth',
        'name' => 'Reset Password',
        'slug' => 'reset_password',
        'properties' => [
            'reset_title' => 'Reset password',
            'reset_description' => 'Please enter your new password below',
        ],
    ]);

    LanguageProperty::query()->create([
        'language_id' => $english->id,
        'group' => 'button',
        'name' => 'Authentication Buttons',
        'slug' => 'authentication_buttons',
        'properties' => [
            'email_password_reset_link' => 'Email password reset link',
        ],
    ]);

    $migration = require base_path('database/migrations/2026_12_13_000002_add_forgot_password_guide_language.php');
    $migration->up();

    $forgot = LanguageProperty::query()
        ->where('language_id', $english->id)
        ->where('slug', 'forgot_password')
        ->first()
        ->properties;

    $reset = LanguageProperty::query()
        ->where('language_id', $english->id)
        ->where('slug', 'reset_password')
        ->first()
        ->properties;

    $buttons = LanguageProperty::query()
        ->where('language_id', $english->id)
        ->where('slug', 'authentication_buttons')
        ->first()
        ->properties;

    expect($forgot['forgot_steps_heading'])->toBe('How to reset your password')
        ->and($forgot['forgot_step_1'])->toBe('Enter the email you use to log in, then click Send reset link.')
        ->and($forgot['forgot_step_4'])->toBe('Type a new password twice, then log in with it.')
        ->and($forgot['forgot_description'])->toBe('No problem. Follow the steps below and we will email you a link to choose a new password.')
        ->and($reset['reset_title'])->toBe('Choose a new password')
        ->and($reset['reset_password_hint'])->toBe('Use at least 8 characters. Both boxes must match.')
        ->and($buttons['send_reset_link'])->toBe('Send reset link');
});

it('ships the same forgot password guide labels in the language catalogs', function () {
    $english = include base_path('lang/en/auth.php');
    $default = include base_path('storage/app/lang/default/auth.php');
    $groups = include base_path('storage/app/lang/groups/auth.php');
    $flat = [];

    foreach ($groups as $block) {
        foreach ($block['properties'] as $key => $value) {
            $flat[$key] = $value;
        }
    }

    $labels = [
        'forgot_steps_heading' => 'How to reset your password',
        'forgot_step_1' => 'Enter the email you use to log in, then click Send reset link.',
        'forgot_step_2' => 'Open the email we send. If you do not see it, check Spam, Junk, or Promotions.',
        'forgot_step_3' => 'Click Reset Password in that email. The link works for 60 minutes and can be used once.',
        'forgot_step_4' => 'Type a new password twice, then log in with it.',
        'forgot_sent_next' => 'What to do next',
        'reset_title' => 'Choose a new password',
        'reset_password_hint' => 'Use at least 8 characters. Both boxes must match.',
    ];

    foreach ($labels as $key => $value) {
        expect($english[$key])->toBe($value)
            ->and($default[$key])->toBe($value)
            ->and($flat[$key])->toBe($value);
    }

    $buttons = include base_path('lang/en/button.php');
    $buttonDefault = include base_path('storage/app/lang/default/button.php');
    $buttonGroups = include base_path('storage/app/lang/groups/button.php');
    $buttonFlat = [];

    foreach ($buttonGroups as $block) {
        foreach ($block['properties'] as $key => $value) {
            $buttonFlat[$key] = $value;
        }
    }

    expect($buttons['send_reset_link'])->toBe('Send reset link')
        ->and($buttonDefault['send_reset_link'])->toBe('Send reset link')
        ->and($buttonFlat['send_reset_link'])->toBe('Send reset link');
});
