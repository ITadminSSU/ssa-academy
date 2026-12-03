import Combobox from '@/components/combobox';
import InputError from '@/components/input-error';
import LoadingButton from '@/components/loading-button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import DashboardLayout from '@/layouts/dashboard/layout';
import { SharedData } from '@/types/global';
import { Head, useForm } from '@inertiajs/react';
import { ReactNode, useState } from 'react';

interface Props extends SharedData {
   companion: {
      enabled: boolean;
      course_id: string;
      source_course_ids: string[] | null;
   };
   courses: Array<{ id: number; title: string }>;
}

const listedCourseIds = (courses: Props['courses'], companionCourseId: string) =>
   courses.filter((course) => String(course.id) !== companionCourseId).map((course) => String(course.id));

const CompanionCourse = ({ companion, courses }: Props) => {
   const sourceListWasSaved = companion.source_course_ids !== null;
   const initialCompanionId = companion.course_id || '';
   const [sourceSelectionEdited, setSourceSelectionEdited] = useState(sourceListWasSaved);
   const { data, setData, put, processing, errors } = useForm({
      companion_auto_enroll_enabled: companion.enabled,
      companion_course_id: initialCompanionId,
      companion_source_course_ids: sourceListWasSaved
         ? (companion.source_course_ids ?? []).filter((id) => id !== initialCompanionId)
         : listedCourseIds(courses, initialCompanionId),
   });

   const companionCourseId = data.companion_course_id ? String(data.companion_course_id) : '';
   const sourceCourses = courses.filter((course) => String(course.id) !== companionCourseId);

   const save = (event: React.FormEvent) => {
      event.preventDefault();
      put(route('enrollment-packages.companion.update'), {
         preserveScroll: true,
         transform: (payload) => ({
            ...payload,
            companion_course_id: payload.companion_course_id ? Number(payload.companion_course_id) : null,
            companion_source_course_ids: payload.companion_source_course_ids
               .filter((id) => id !== String(payload.companion_course_id || ''))
               .map((id) => Number(id)),
         }),
      });
   };

   const selectCompanionCourse = (companionId: string) => {
      setData({
         ...data,
         companion_course_id: companionId,
         companion_source_course_ids: sourceSelectionEdited
            ? data.companion_source_course_ids.filter((id) => id !== companionId)
            : listedCourseIds(courses, companionId),
      });
   };

   return (
      <>
         <Head title="Companion course" />
         <Card className="p-4 sm:p-6">
            <form onSubmit={save} className="space-y-6">
               <div>
                  <h1 className="text-2xl font-semibold">Companion course auto-enroll</h1>
                  <p className="text-muted-foreground mt-2 text-sm">
                     Learners who get full access to a checked course are also enrolled in this free course. Deposit-only seats wait until the balance is paid. Until you save a selection, every other course still grants this free course. After you save, only the checked courses do, including when none are checked. A course published later is not included until you check it and save again. Leave this Off until you pick a course.
                  </p>
               </div>

               <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                  <div>
                     <Label>Auto-enroll</Label>
                     <Select
                        value={data.companion_auto_enroll_enabled ? '1' : '0'}
                        onValueChange={(value) => setData('companion_auto_enroll_enabled', value === '1')}
                     >
                        <SelectTrigger>
                           <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                           <SelectItem value="1">On</SelectItem>
                           <SelectItem value="0">Off</SelectItem>
                        </SelectContent>
                     </Select>
                     <InputError message={errors.companion_auto_enroll_enabled} />
                  </div>
                  <div>
                     <Label>Companion course</Label>
                     <Combobox
                        data={courses.map((course) => ({ label: course.title, value: String(course.id) }))}
                        defaultValue={data.companion_course_id || ''}
                        placeholder="Select a free course"
                        onSelect={(selected) => selectCompanionCourse(selected.value)}
                     />
                     {courses.length === 0 ? (
                        <p className="text-muted-foreground mt-2 text-xs">
                           No approved courses yet. Publish the gift course as Approved, then return here to select it.
                        </p>
                     ) : null}
                     <InputError message={errors.companion_course_id} />
                  </div>
               </div>

               <div>
                  <Label>Courses that grant the companion course</Label>
                  {sourceCourses.length === 0 ? (
                     <p className="text-muted-foreground mt-2 text-xs">No other approved courses yet. Publish a course as Approved, then return here to check it.</p>
                  ) : (
                     <div className="mt-3 max-h-64 space-y-2 overflow-y-auto rounded-md border p-3">
                        {sourceCourses.map((course) => {
                           const courseId = String(course.id);
                           const checked = data.companion_source_course_ids.includes(courseId);

                           return (
                              <label key={course.id} className="flex items-center gap-2 text-sm">
                                 <Checkbox
                                    checked={checked}
                                    onCheckedChange={(value) => {
                                       setSourceSelectionEdited(true);
                                       setData(
                                          'companion_source_course_ids',
                                          value === true
                                             ? [...data.companion_source_course_ids, courseId]
                                             : data.companion_source_course_ids.filter((id) => id !== courseId),
                                       );
                                    }}
                                 />
                                 <span>{course.title}</span>
                              </label>
                           );
                        })}
                     </div>
                  )}
                  <InputError message={errors.companion_source_course_ids} />
               </div>

               <LoadingButton loading={processing}>Save changes</LoadingButton>
            </form>
         </Card>
      </>
   );
};

CompanionCourse.layout = (page: ReactNode) => <DashboardLayout children={page} />;

export default CompanionCourse;
