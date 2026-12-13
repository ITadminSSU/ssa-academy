<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user.
    |
    */

    // Authentication Messages
    [
        'name' => 'Authentication Messages',
        'slug' => 'authentication_messages',
        'properties' => [
            'failed' => 'These credentials do not match our records.',
            'password' => 'The provided password is incorrect.',
            'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
            'password_updated' => 'Your password has been updated.',
            'verification_link_sent' => 'A fresh verification code has been sent to your email address.',
            'password_reset_sent' => 'Check your inbox for the password reset link. If you do not see it, look in spam, junk, or promotions.',
            'google_auth_settings' => 'Google Auth Settings',
            'google_auth_description' => 'Google Auth Description',
        ]
    ],

    // Login Page
    [
        'name' => 'Login Page',
        'slug' => 'login_page',
        'properties' => [
            'login_title' => 'Log in to your account',
            'login_description' => 'Enter your email and password below. One portal for administrators, trainers, internal employees, and external learners.',
            'login_audiences_heading' => 'Who signs in here',
            'login_audience_admin' => 'Administrators',
            'login_audience_admin_hint' => 'Manage courses, users, approvals, and platform settings',
            'login_audience_trainer' => 'Trainers',
            'login_audience_trainer_hint' => 'Create courses, review progress, and manage enrollments',
            'login_audience_internal' => 'Internal employees',
            'login_audience_internal_hint' => 'Access assigned training paths inside your organization',
            'login_audience_external' => 'External learners',
            'login_audience_external_hint' => 'Purchase and complete public courses and certifications',
            'login_external_register_note' => "Don't have an account?",
            'remember_me' => 'Remember me',
            'forgot_password' => 'Forgot Password',
            'continue_with' => 'Or continue with',
            'no_account' => "Don't have an account?",
            'google_auth' => 'Google Auth',
        ]
    ],

    // Register Page
    [
        'name' => 'Register Page',
        'slug' => 'register_page',
        'properties' => [
            'register_title' => 'Create an account',
            'register_description' => 'External learners can register here. After you create an account, we email a 6-digit code — enter it on the next screen, then you land on your dashboard.',
            'have_account' => 'Already have an account?',
        ]
    ],

    // Forgot Password
    [
        'name' => 'Forgot Password',
        'slug' => 'forgot_password',
        'properties' => [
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
            'password_reset_resend_in' => 'Resend in :seconds s',
        ]
    ],

    // Reset Password
    [
        'name' => 'Reset Password',
        'slug' => 'reset_password',
        'properties' => [
            'reset_title' => 'Choose a new password',
            'reset_description' => 'You are on the last step. Type a new password twice, then you can log in.',
            'reset_password_hint' => 'Use at least 8 characters. Both boxes must match.',
        ]
    ],

    // Confirm Password
    [
        'name' => 'Confirm Password',
        'slug' => 'confirm_password',
        'properties' => [
            'confirm_title' => 'Confirm your password',
            'confirm_description' => 'This is a secure area of the application. Please confirm your password before continuing.',
        ]
    ],

    // Verify Email
    [
        'name' => 'Verify Email',
        'slug' => 'verify_email',
        'properties' => [
            'change_email' => 'Change Email',
            'verify_title' => 'Verify your email',
            'verify_description' => 'Enter the 6-digit code we emailed you. After it is accepted, you land on your dashboard.',
            'verification_sent' => 'A new verification code has been sent. Check your inbox and spam folder — the code is valid for 15 minutes.',
        ]
    ],
];
