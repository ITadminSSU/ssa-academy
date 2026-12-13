<?php

use App\Models\HelpCenterArticle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('help_center_articles')) {
            return;
        }

        HelpCenterArticle::query()->updateOrCreate(
            ['slug' => 'how-to-reset-a-forgotten-password'],
            [
                'category' => 'account',
                'title' => 'How to reset a forgotten password',
                'body' => implode("\n\n", [
                    'If you cannot log in, you can set a new password in a few minutes. You do not need the old password.',
                    '1. Go to the login page.',
                    '2. Click Forgot Password next to the password box.',
                    '3. Enter the email you use for this account, then click Send reset link.',
                    '4. Open the email from the Academy. If you do not see it, check Spam, Junk, or Promotions.',
                    '5. Click Reset Password in the email. This link works for 60 minutes and can be used once.',
                    '6. Type a new password, type it again to confirm, then click Reset password.',
                    '7. Log in with your email and the new password.',
                    'If you still cannot get in, email training@smartsourcingusa.com and tell us the email on the account.',
                ]),
                'is_published' => true,
                'sort_order' => 10,
            ]
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('help_center_articles')) {
            return;
        }

        HelpCenterArticle::query()->where('slug', 'how-to-reset-a-forgotten-password')->delete();
    }
};
