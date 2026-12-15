import {
   AlertDialog,
   AlertDialogAction,
   AlertDialogCancel,
   AlertDialogContent,
   AlertDialogDescription,
   AlertDialogFooter,
   AlertDialogHeader,
   AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type HiringChoice = 'yes' | 'no' | 'unset';

const hiringValue = (value: boolean | null | undefined): HiringChoice => {
   if (value === true) {
      return 'yes';
   }

   if (value === false) {
      return 'no';
   }

   return 'unset';
};

const activityStyles: Record<CourseStudentActivityTag, string> = {
   active: 'bg-emerald-100 text-emerald-800',
   inactive_week: 'bg-amber-100 text-amber-900',
   inactive_two_weeks: 'bg-orange-100 text-orange-900',
   inactive_month: 'bg-red-100 text-red-800',
};

export const ActivityTagBadge = ({ tag, dashboard }: { tag?: CourseStudentActivityTag; dashboard: DashboardLang }) => {
   const resolved = tag ?? 'inactive_month';
   const labels: Record<CourseStudentActivityTag, string> = {
      active: dashboard.activity_active ?? 'Active',
      inactive_week: dashboard.activity_inactive_week ?? 'Inactive (1 Week)',
      inactive_two_weeks: dashboard.activity_inactive_two_weeks ?? 'Inactive (2 Weeks)',
      inactive_month: dashboard.activity_inactive_month ?? 'Inactive (1 Month+)',
   };

   return (
      <span className={cn('inline-flex rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap', activityStyles[resolved])}>
         {labels[resolved]}
      </span>
   );
};

const HiringRecommendation = ({
   studentName,
   value,
   courseId,
   enrollmentId,
   updateRoute,
   dashboard,
   saveLabel,
   cancelLabel,
}: {
   studentName: string;
   value: boolean | null | undefined;
   courseId: number | string;
   enrollmentId: number | string;
   updateRoute: string;
   dashboard: DashboardLang;
   saveLabel: string;
   cancelLabel: string;
}) => {
   const current = hiringValue(value);
   const [pending, setPending] = useState<HiringChoice | null>(null);
   const [saving, setSaving] = useState(false);
   const [error, setError] = useState<string | null>(null);

   const promptFor = (sentence: string) =>
      sentence.includes('this student') ? sentence.replace('this student', studentName) : `${sentence} ${studentName}`;
   const prompt = promptFor(
      pending === 'yes'
         ? (dashboard.save_hiring_yes ?? 'Save this student as recommended for hiring?')
         : pending === 'no'
           ? (dashboard.save_hiring_no ?? 'Save this student as not recommended for hiring?')
           : (dashboard.save_hiring_clear ?? 'Clear the hiring recommendation for this student?'),
   );

   const save = () => {
      if (!pending) {
         return;
      }

      setSaving(true);
      setError(null);
      router.put(
         route(updateRoute, { course: courseId, enrollment: enrollmentId }),
         {
            recommended_for_hiring: pending === 'unset' ? null : pending === 'yes',
         },
         {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setPending(null),
            onError: (errors) => {
               const message = Object.values(errors)[0];
               setError(typeof message === 'string' ? message : 'Could not save the recommendation.');
            },
            onFinish: () => setSaving(false),
         },
      );
   };

   return (
      <>
         <Select
            value={current}
            onValueChange={(next) => {
               if (next !== current) {
                  setError(null);
                  setPending(next as HiringChoice);
               }
            }}
         >
            <SelectTrigger
               className={cn(
                  'h-8 w-[118px]',
                  current === 'yes' && 'border-emerald-300 bg-emerald-50 text-emerald-800',
                  current === 'no' && 'border-red-300 bg-red-50 text-red-800',
               )}
            >
               <SelectValue />
            </SelectTrigger>
            <SelectContent>
               <SelectItem value="unset">{dashboard.recommendation_not_set ?? 'Not set'}</SelectItem>
               <SelectItem value="yes">{dashboard.recommendation_yes ?? 'Yes'}</SelectItem>
               <SelectItem value="no">{dashboard.recommendation_no ?? 'No'}</SelectItem>
            </SelectContent>
         </Select>
         <AlertDialog
            open={pending !== null}
            onOpenChange={(open) => {
               if (!open && !saving) {
                  setPending(null);
                  setError(null);
               }
            }}
         >
            <AlertDialogContent>
               <AlertDialogHeader>
                  <AlertDialogTitle>{dashboard.save_hiring_title ?? 'Save hiring recommendation'}</AlertDialogTitle>
                  <AlertDialogDescription>
                     {prompt} {dashboard.hiring_prompt_help ?? 'This updates the roster only. Enrollment, scores, and certificates stay the same.'}
                  </AlertDialogDescription>
               </AlertDialogHeader>
               {error && <p className="text-sm text-red-600">{error}</p>}
               <AlertDialogFooter>
                  <AlertDialogCancel type="button" disabled={saving} onClick={() => setPending(null)}>
                     {cancelLabel}
                  </AlertDialogCancel>
                  <AlertDialogAction type="button" disabled={saving} onClick={save}>
                     {saveLabel}
                  </AlertDialogAction>
               </AlertDialogFooter>
            </AlertDialogContent>
         </AlertDialog>
      </>
   );
};

const InstructorNotes = ({
   studentName,
   notes,
   courseId,
   enrollmentId,
   updateRoute,
   dashboard,
   saveLabel,
   cancelLabel,
}: {
   studentName: string;
   notes: string | null | undefined;
   courseId: number | string;
   enrollmentId: number | string;
   updateRoute: string;
   dashboard: DashboardLang;
   saveLabel: string;
   cancelLabel: string;
}) => {
   const [open, setOpen] = useState(false);
   const [draft, setDraft] = useState(notes ?? '');
   const [saving, setSaving] = useState(false);
   const [error, setError] = useState<string | null>(null);
   const saved = (notes ?? '').trim();

   const openEditor = () => {
      setDraft(notes ?? '');
      setError(null);
      setOpen(true);
   };

   const save = () => {
      setSaving(true);
      setError(null);
      router.put(
         route(updateRoute, { course: courseId, enrollment: enrollmentId }),
         { instructor_notes: draft },
         {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setOpen(false),
            onError: (errors) => {
               const message = Object.values(errors)[0];
               setError(typeof message === 'string' ? message : 'Could not save the note.');
            },
            onFinish: () => setSaving(false),
         },
      );
   };

   return (
      <div className="max-w-[220px] space-y-1">
         {saved ? <p className="line-clamp-3 text-xs whitespace-normal">{saved}</p> : null}
         <Button type="button" size="sm" variant="outline" className="h-7 px-2" onClick={openEditor}>
            {saved ? (dashboard.edit_instructor_notes ?? 'Edit notes') : (dashboard.add_instructor_note ?? 'Add note')}
         </Button>
         <Dialog open={open} onOpenChange={(next) => !saving && setOpen(next)}>
            <DialogContent>
               <DialogHeader>
                  <DialogTitle>{dashboard.instructor_notes ?? 'Instructor Notes'}</DialogTitle>
               </DialogHeader>
               <p className="text-muted-foreground text-sm">{studentName}</p>
               <Textarea
                  value={draft}
                  maxLength={5000}
                  rows={6}
                  onChange={(event) => setDraft(event.target.value)}
                  placeholder={dashboard.add_instructor_note ?? 'Add note'}
               />
               {error && <p className="text-sm text-red-600">{error}</p>}
               <DialogFooter>
                  <Button type="button" variant="outline" disabled={saving} onClick={() => setOpen(false)}>
                     {cancelLabel}
                  </Button>
                  <Button type="button" disabled={saving} onClick={save}>
                     {saveLabel}
                  </Button>
               </DialogFooter>
            </DialogContent>
         </Dialog>
      </div>
   );
};

export const RosterEditors = {
   HiringRecommendation,
   InstructorNotes,
};
