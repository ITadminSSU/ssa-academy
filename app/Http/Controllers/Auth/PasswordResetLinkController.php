<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Models\User;
use App\Services\AccountMailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    private const SESSION_REQUESTED_AT = 'password_reset_requested_at';

    private const SESSION_SENT = 'password_reset_link_sent';

    public function __construct(private AccountMailService $accountMail) {}

    /**
     * Show the password reset link request page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
            'resetLinkSent' => (bool) $request->session()->get(self::SESSION_SENT, false),
            'resendAvailableIn' => $this->resendAvailableIn($request),
        ]);
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        if ($this->resendAvailableIn($request) === 0) {
            config(['app.frontend_url' => config('app.url')]);

            $user = User::where('email', $request->email)->first();

            if ($user) {
                try {
                    $token = Password::createToken($user);
                    $this->accountMail->sendPasswordResetLink($user, $token);
                } catch (\Throwable $exception) {
                    Log::error('Account password reset email failed', [
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'error' => $exception->getMessage(),
                    ]);

                    return back()->with(
                        'error',
                        'We could not send the password reset email. Please verify mail settings (Resend API recommended) or try again later.'
                    );
                }
            }

            $request->session()->put(self::SESSION_REQUESTED_AT, now()->getTimestamp());
            $request->session()->put(self::SESSION_SENT, true);
        }

        return back()->with('success', __('auth.password_reset_sent'));
    }

    /**
     * Handle an incoming change password request.
     */
    public function update(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->password = Hash::make($request->password);
        $user->save();

        return back()->with('success', 'Password successfully changed.');
    }

    private function resendAvailableIn(Request $request): int
    {
        $requestedAt = (int) $request->session()->get(self::SESSION_REQUESTED_AT, 0);

        if ($requestedAt === 0) {
            return 0;
        }

        $elapsed = now()->getTimestamp() - $requestedAt;

        return max(0, $this->throttleSeconds() - $elapsed);
    }

    private function throttleSeconds(): int
    {
        $broker = (string) config('auth.defaults.passwords', 'users');

        return (int) config("auth.passwords.{$broker}.throttle", 60);
    }
}
