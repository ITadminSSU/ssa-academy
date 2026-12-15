import { Separator } from '@/components/ui/separator';
import { CourseDetailsProps } from '@/pages/courses/show';
import { SharedData } from '@/types/global';
import { usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';

const UsExperience = () => {
   const { course, translate, usExperiencePreview = [], canViewUsExperiencePlans = false } =
      usePage<CourseDetailsProps & SharedData>().props;
   const { button } = translate;
   const isSubscriptionCourse = ['subscription', 'upfront_subscription', 'pre_register_subscription'].includes(
      String(course.billing_model ?? ''),
   );
   const accessMessage = isSubscriptionCourse
      ? 'Subscribe to this course to access Build Your US Experience.'
      : 'Enroll in this course to access Build Your US Experience.';

   return (
      <>
         <h6 className="mb-4 text-xl font-semibold">{button.build_your_us_experience ?? 'Build Your US Experience'}</h6>
         <Separator className="my-6" />

         {canViewUsExperiencePlans ? (
            <>
               <p className="text-muted-foreground mb-6 text-sm">
                  Practice takeoff plans included with a monthly subscription. Enrolled students download drawings and fill the Excel
                  BOQ. Up to 3 plans in each level stay open, and passing one opens the next plan in that level.
               </p>
               {usExperiencePreview.length > 0 ? (
                  <div className="space-y-6">
                     {usExperiencePreview.map((group) => (
                        <div key={group.group_name}>
                           <p className="font-medium">{group.group_name}</p>
                           {group.group_description && <p className="text-muted-foreground mt-1 text-sm">{group.group_description}</p>}
                           <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">
                              {group.plans.map((plan, planIndex) => (
                                 <li key={`${plan.title}-${planIndex}`}>{plan.title}</li>
                              ))}
                           </ul>
                        </div>
                     ))}
                     <p className="text-sm font-medium">Included with monthly subscription</p>
                  </div>
               ) : (
                  <p className="text-muted-foreground text-sm">Included with monthly subscription.</p>
               )}
            </>
         ) : (
            <div className="text-muted-foreground flex items-start gap-3 text-sm">
               <Lock className="mt-0.5 h-4 w-4 shrink-0" />
               <div className="space-y-2">
                  <p className="text-foreground font-medium">{accessMessage}</p>
                  <p>
                     Practice takeoff plans are included with enrollment. After you subscribe, you can download drawings and fill the
                     Excel BOQ. Up to 3 plans in each level stay open, and passing one opens the next plan in that level.
                  </p>
               </div>
            </div>
         )}
      </>
   );
};

export default UsExperience;
