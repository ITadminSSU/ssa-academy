interface AuthLang {
   // Authentication Messages
   failed: string;
   password: string;
   throttle: string;
   password_updated: string;
   verification_link_sent: string;
   password_reset_sent: string;
   google_auth_settings: string;
   google_auth_description: string;

   // Login Page
   login_title: string;
   login_description: string;
   login_audiences_heading: string;
   login_audience_admin: string;
   login_audience_admin_hint: string;
   login_audience_trainer: string;
   login_audience_trainer_hint: string;
   login_audience_internal: string;
   login_audience_internal_hint: string;
   login_audience_external: string;
   login_audience_external_hint: string;
   login_external_register_note: string;
   remember_me: string;
   forgot_password: string;
   continue_with: string;
   no_account: string;
   google_auth: string;

   // Register Page
   register_title: string;
   register_description: string;
   have_account: string;
   register_learner_type_note: string;
   register_required_fields_note: string;

   // Forgot Password
   forgot_description: string;
   forgot_steps_heading: string;
   forgot_step_1: string;
   forgot_step_2: string;
   forgot_step_3: string;
   forgot_step_4: string;
   forgot_sent_next: string;
   forgot_sent_open_email: string;
   forgot_sent_missing: string;
   forgot_need_help: string;
   return_to_login: string;
   password_reset_resend_in?: string;

   // Reset Password
   reset_title: string;
   reset_description: string;
   reset_password_hint: string;

   // Confirm Password
   confirm_title: string;
   confirm_description: string;

   // Verify Email
   verify_title: string;
   verify_description: string;
   verification_sent: string;
   change_email: string;

   // Two-factor authentication
   two_factor_title: string;
   two_factor_description: string;
   two_factor_recovery_hint: string;
   two_factor_settings_description: string;
   two_factor_optional_note: string;
   two_factor_enabled: string;
   two_factor_disabled: string;
   two_factor_scan_title: string;
   two_factor_scan_description: string;
   two_factor_manual_secret: string;
   two_factor_recovery_title: string;
   two_factor_recovery_save: string;
   two_factor_regenerate_description: string;
   two_factor_disable_description: string;
}
