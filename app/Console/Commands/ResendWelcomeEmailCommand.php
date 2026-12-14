<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ResendWelcomeEmailCommand extends Command
{
    protected $signature = 'ssu:resend-welcome-email
                            {--email= : Student email address}
                            {--course= : Course title (partial match)}
                            {--course-id= : Course ID}
                            {--coupon= : Attach this voucher code to the balance payment before sending}
                            {--force : Send even if welcome_email_sent_at is already set}';

    protected $description = 'The course welcome email is no longer sent';

    public function handle(): int
    {
        $this->warn('The course welcome email is no longer sent. GoHighLevel sends the enrollment message.');

        return self::SUCCESS;
    }
}
