<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\Language\Models\Language;
use Modules\Language\Models\LanguageProperty;

return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private array $forgotKeys = [
        'forgot_description' => 'No problem. Follow the steps below and we will email you a link to choose a new password.',
        'forgot_steps_heading' => 'How to reset your password',
        'forgot_step_1' => 'Enter the email you use to log in, then click Send reset link.',
        'forgot_step_2' => 'Open the email we send. If you do not see it, check Spam, Junk, or Promotions.',
        'forgot_step_3' => 'Click Reset Password in that email. The link works for 60 minutes and can be used once.',
        'forgot_step_4' => 'Type a new password twice, then log in with it.',
        'forgot_sent_next' => 'What to do next',
        'forgot_sent_open_email' => 'Open the email, then click the Reset Password button.',
        'forgot_sent_missing' => 'No email yet? Check Spam or Junk, wait a minute, and try again when the button is ready.',
        'forgot_need_help' => 'Still stuck? Email training@smartsourcingusa.com and tell us the email on the account.',
        'return_to_login' => 'Remember your password?',
    ];

    /**
     * @var array<string, string>
     */
    private array $resetKeys = [
        'reset_title' => 'Choose a new password',
        'reset_description' => 'You are on the last step. Type a new password twice, then you can log in.',
        'reset_password_hint' => 'Use at least 8 characters. Both boxes must match.',
    ];

    /**
     * @var array<string, string>
     */
    private array $buttonKeys = [
        'send_reset_link' => 'Send reset link',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('language_properties')) {
            return;
        }

        $this->upsertKeys('auth', 'forgot_password', $this->forgotKeys);
        $this->upsertKeys('auth', 'reset_password', $this->resetKeys);
        $this->upsertKeys('button', 'authentication_buttons', $this->buttonKeys);

        Language::query()->pluck('code')->each(function (string $code): void {
            Cache::forget('language_properties:'.$code);
        });

        Cache::forget('language_properties');
    }

    public function down(): void
    {
        // Keep the guide copy on rollback.
    }

    /**
     * @param  array<string, string>  $keys
     */
    private function upsertKeys(string $group, string $slug, array $keys): void
    {
        $languageIds = Language::query()->pluck('id');

        foreach ($languageIds as $languageId) {
            $property = LanguageProperty::query()
                ->where('language_id', $languageId)
                ->where('group', $group)
                ->where('slug', $slug)
                ->first();

            if (! $property) {
                $property = LanguageProperty::query()
                    ->where('language_id', $languageId)
                    ->where('group', $group)
                    ->orderBy('id')
                    ->first();
            }

            if (! $property) {
                continue;
            }

            $properties = is_array($property->properties) ? $property->properties : [];
            $changed = false;

            foreach ($keys as $key => $value) {
                if (! array_key_exists($key, $properties) || $properties[$key] === '' || $properties[$key] === null || $properties[$key] !== $value) {
                    $properties[$key] = $value;
                    $changed = true;
                }
            }

            if ($changed) {
                $property->update(['properties' => $properties]);
            }
        }
    }
};
