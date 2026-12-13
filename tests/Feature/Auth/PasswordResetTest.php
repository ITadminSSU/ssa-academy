<?php

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('auth/forgot-password')
        ->where('resetLinkSent', false)
        ->where('resendAvailableIn', 0)
    );
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $response = $this->from(route('password.request'))
        ->post('/forgot-password', ['email' => $user->email]);

    $response->assertRedirect(route('password.request', absolute: false));
    $response->assertSessionHas('success', __('auth.password_reset_sent'));
    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('forgot password shows an inbox prompt and cooldown after submit', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->from(route('password.request'))
        ->post('/forgot-password', ['email' => $user->email])
        ->assertRedirect(route('password.request', absolute: false));

    $this->get('/forgot-password')->assertInertia(fn ($page) => $page
        ->component('auth/forgot-password')
        ->where('resetLinkSent', true)
        ->where('resendAvailableIn', fn ($seconds) => is_int($seconds) && $seconds > 0 && $seconds <= 60)
    );
});

test('unknown emails still show success without sending mail', function () {
    Notification::fake();

    $this->from(route('password.request'))
        ->post('/forgot-password', ['email' => 'missing@example.com'])
        ->assertRedirect(route('password.request', absolute: false))
        ->assertSessionHas('success', __('auth.password_reset_sent'));

    Notification::assertNothingSent();
});

test('password reset link is not resent during the cooldown', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->from(route('password.request'))
        ->post('/forgot-password', ['email' => $user->email]);

    $this->from(route('password.request'))
        ->post('/forgot-password', ['email' => $user->email])
        ->assertRedirect(route('password.request', absolute: false))
        ->assertSessionHas('success', __('auth.password_reset_sent'));

    Notification::assertSentTimes(ResetPasswordNotification::class, 1);
});

test('password reset link can be requested again after the cooldown', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->from(route('password.request'))
        ->post('/forgot-password', ['email' => $user->email]);

    $this->travel(61)->seconds();

    $this->from(route('password.request'))
        ->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTimes(ResetPasswordNotification::class, 2);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
        $response = $this->get('/password-reset/'.$notification->token.'?email='.rawurlencode($user->email));

        $response->assertOk();

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
        $response = $this->post('/password-reset', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});
