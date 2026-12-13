<!DOCTYPE
   html
   PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd"
>
<html xmlns="http://www.w3.org/1999/xhtml">

<head>
   <title>{{ config('app.name') }}</title>
   <meta
      name="viewport"
      content="width=device-width, initial-scale=1.0"
   />
   <meta
      http-equiv="Content-Type"
      content="text/html; charset=UTF-8"
   />
   <meta
      name="color-scheme"
      content="light"
   >
   <meta
      name="supported-color-schemes"
      content="light"
   >
   <style>
      @media only screen and (max-width: 600px) {
         .inner-body {
            width: 100% !important;
         }

         .footer {
            width: 100% !important;
         }
      }

      @media only screen and (max-width: 500px) {
         .button {
            width: 100% !important;
         }
      }
   </style>

   {{ $head ?? '' }}
</head>

<body>
   <div style="margin: 0 0 24px;">
      @include('mail.partials.brand-logo')
   </div>

   <h1 style="font-size: 1.5em; font-weight: 600; margin-bottom: 1em;">
      Hello, {{ $user->name }}!
   </h1>

   <h2 style="font-size: 1.25em; font-weight: 600; margin: 1.5em 0 1em;">
      Reset Password Notification
   </h2>

   <p style="margin-bottom: 1.5em;">
      We received a request to reset the password for your account. Use the button below, then choose a new password.
   </p>

   <ol style="margin: 0 0 1.5em; padding-left: 1.25em;">
      <li style="margin-bottom: 0.5em;">Click Reset Password.</li>
      <li style="margin-bottom: 0.5em;">Type a new password twice.</li>
      <li style="margin-bottom: 0.5em;">Log in with your email and the new password.</li>
   </ol>

   <a
      href="{{ $url }}"
      style="display: inline-block; padding: 0.75em 1.5em; background-color: #0969da; color: #fff; border-radius: 0.5em; text-decoration: none; font-weight: 600; margin-bottom: 1.5em;"
   >
      Reset Password
   </a>

   <p style="margin-bottom: 1em;">
      This password reset link will expire in {{ $count }} minutes and can be used once.
   </p>

   <p style="margin-bottom: 1em;">
      If you did not ask to reset your password, you can ignore this email. Your password will stay the same.
   </p>

   <p style="margin: 2em 0 0;">
      Thanks,<br>
      {{ config('mail.from.name') }}
   </p>
</body>

</html>
