<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\Language\Models\Language;
use Modules\Language\Models\LanguageProperty;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('language_properties')) {
            return;
        }

        $this->overwriteKeys('auth', [
            'password_reset_sent' => 'Check your inbox for the password reset link. If you do not see it, look in spam, junk, or promotions.',
        ]);

        $this->mergeKeys('auth', 'forgot_password', [
            'password_reset_resend_in' => 'Resend in :seconds s',
        ]);

        Language::query()->pluck('code')->each(function (string $code): void {
            Cache::forget('language_properties:'.$code);
        });

        Cache::forget('language_properties');
    }

    public function down(): void
    {
        // Keep the inbox copy on rollback.
    }

    /**
     * @param  array<string, string>  $keys
     */
    private function overwriteKeys(string $group, array $keys): void
    {
        $properties = LanguageProperty::query()
            ->where('group', $group)
            ->get();

        foreach ($properties as $property) {
            $merged = $property->properties;

            if (! is_array($merged)) {
                continue;
            }

            $changed = false;

            foreach ($keys as $key => $value) {
                if (array_key_exists($key, $merged) && $merged[$key] !== $value) {
                    $merged[$key] = $value;
                    $changed = true;
                }
            }

            if ($changed) {
                $property->update(['properties' => $merged]);
            }
        }
    }

    /**
     * @param  array<string, string>  $keys
     */
    private function mergeKeys(string $group, string $slug, array $keys): void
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
                if (! array_key_exists($key, $properties) || $properties[$key] === '' || $properties[$key] === null) {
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
