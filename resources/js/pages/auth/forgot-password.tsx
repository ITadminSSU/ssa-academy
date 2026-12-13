// Components
import { Head, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { SharedData } from '@/types/global';

export default function ForgotPassword({
   status,
   resetLinkSent = false,
   resendAvailableIn = 0,
}: {
   status?: string;
   resetLinkSent?: boolean;
   resendAvailableIn?: number;
}) {
   const { props } = usePage<SharedData>();
   const { auth, input, button } = props.translate;
   const [cooldown, setCooldown] = useState(Math.max(0, resendAvailableIn));
   const { data, setData, post, processing, errors } = useForm<Required<{ email: string }>>({
      email: '',
   });

   useEffect(() => {
      setCooldown(Math.max(0, resendAvailableIn));
   }, [resendAvailableIn]);

   useEffect(() => {
      if (cooldown <= 0) {
         return;
      }

      const timer = window.setInterval(() => {
         setCooldown((seconds) => Math.max(0, seconds - 1));
      }, 1000);

      return () => window.clearInterval(timer);
   }, [cooldown]);

   const submit: FormEventHandler = (e) => {
      e.preventDefault();

      if (processing || cooldown > 0) {
         return;
      }

      post(route('password.email'), {
         preserveScroll: true,
      });
   };

   const inboxPrompt =
      (typeof props.flash?.success === 'string' && props.flash.success) ||
      (typeof status === 'string' && status) ||
      (resetLinkSent ? auth.password_reset_sent : '');
   const resendLabel = (auth.password_reset_resend_in || 'Resend in :seconds s').replace(':seconds', String(cooldown));
   const isDisabled = processing || cooldown > 0;

   return (
      <AuthLayout title={auth.forgot_password} description={auth.forgot_description}>
         <Head title={auth.forgot_password} />

         {props.flash?.error && (
            <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-800 dark:text-red-100">{props.flash.error}</div>
         )}

         {inboxPrompt && (
            <div
               role="status"
               aria-live="polite"
               className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-center text-sm font-medium text-emerald-800 dark:text-emerald-100"
            >
               {inboxPrompt}
            </div>
         )}

         <div className="space-y-6">
            <form onSubmit={submit}>
               <div className="grid gap-2">
                  <Label htmlFor="email">{input.email}</Label>
                  <Input
                     id="email"
                     type="email"
                     name="email"
                     autoComplete="off"
                     value={data.email}
                     autoFocus
                     onChange={(e) => setData('email', e.target.value)}
                     placeholder={input.email_placeholder}
                  />

                  <InputError message={errors.email} />
               </div>

               <div className="my-6 flex items-center justify-start">
                  <Button type="submit" className="w-full" disabled={isDisabled}>
                     {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                     {cooldown > 0 ? resendLabel : button.submit}
                  </Button>
               </div>
            </form>

            <div className="text-muted-foreground space-x-1 text-center text-sm">
               <span>{auth.return_to_login}</span>
               <TextLink href={route('login')}>{button.login}</TextLink>
            </div>
         </div>
      </AuthLayout>
   );
}
