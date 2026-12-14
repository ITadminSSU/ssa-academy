import InputError from '@/components/input-error';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SharedData } from '@/types/global';
import { useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useEffect, useState } from 'react';
import LoadingButton from '../loading-button';

const ForgetPassword = () => {
   const { props } = usePage<SharedData>();
   const email = props.auth.user?.email ?? '';
   const { translate } = props;
   const { button, input, auth } = translate;
   const [cooldown, setCooldown] = useState(0);
   const [sent, setSent] = useState(Boolean(props.flash?.success));

   const { data, post, errors, clearErrors, processing } = useForm({
      email: email,
   });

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

      clearErrors();

      post(route('account.forgot-password'), {
         preserveScroll: true,
         onSuccess: () => {
            setSent(true);
            setCooldown(60);
         },
      });
   };

   const inboxPrompt = props.flash?.success || (sent ? auth.password_reset_sent : '');
   const resendLabel = (auth.password_reset_resend_in || 'Resend in :seconds s').replace(':seconds', String(cooldown));

   return (
      <Card className="border-none">
         <div className="border-b-border border-b px-7 pt-7 pb-4">
            <p className="text18 font-bold">{button.forget_password}</p>
            {auth.forgot_description && <p className="text-muted-foreground mt-2 text-sm leading-relaxed">{auth.forgot_description}</p>}
         </div>

         <form onSubmit={submit} className="px-7 py-8">
            {inboxPrompt && (
               <div
                  role="status"
                  aria-live="polite"
                  className="mb-5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm font-medium text-emerald-800 dark:text-emerald-100"
               >
                  {inboxPrompt}
               </div>
            )}

            {auth.forgot_sent_open_email && sent && (
               <p className="text-muted-foreground mb-5 text-sm leading-relaxed">{auth.forgot_sent_open_email}</p>
            )}

            <div>
               <Label>{input.your_email}</Label>

               <Input readOnly required type="email" value={data.email} />

               <InputError message={errors.email} className="mt-2" />
            </div>

            <LoadingButton className="mt-5 h-9" loading={processing} disabled={processing || cooldown > 0}>
               {cooldown > 0 ? resendLabel : button.get_password_reset_link}
            </LoadingButton>
         </form>
      </Card>
   );
};

export default ForgetPassword;
