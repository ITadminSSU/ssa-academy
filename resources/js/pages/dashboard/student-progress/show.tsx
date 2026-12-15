import DynamicCertificate from '@/components/dynamic-certificate';
import TableFilter from '@/components/table/table-filter';
import TableFooter from '@/components/table/table-footer';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Progress } from '@/components/ui/progress';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import DashboardLayout from '@/layouts/dashboard/layout';
import { SharedData } from '@/types/global';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { getQueryParams } from '@/lib/route';
import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronLeft } from 'lucide-react';
import { ReactNode, useState } from 'react';

interface Props extends SharedData {
   course: Course;
   students: CourseStudentProgressRow[];
   enrollments: Pagination<CourseEnrollment>;
   summary: {
      total_enrollments: number;
      quiz_count: number;
      assignment_count: number;
   };
   sort_by: StudentProgressSortBy;
   certificate_template?: CertificateTemplate | null;
   certificate_instructor_name?: string | null;
}

type CertificateView =
   | { kind: 'course' }
   | { kind: 'level'; groupName: string };

const groupUsExperiencePlans = (plans: CourseStudentUsExperienceProgress[]) => {
   const levels: { name: string; plans: CourseStudentUsExperienceProgress[] }[] = [];

   plans.forEach((plan) => {
      const name = plan.group_name?.trim() || '';
      const existing = levels.find((level) => level.name === name);

      if (existing) {
         existing.plans.push(plan);
         return;
      }

      levels.push({ name, plans: [plan] });
   });

   return levels;
};

const formatPercent = (value: number | null | undefined, fallback: string) => {
   if (value === null || value === undefined) {
      return fallback;
   }

   return `${value}%`;
};

const formatVideoPercent = (value: number) => {
   const rounded = Math.round(value * 10) / 10;

   return Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(1);
};

const positionItemLabel = (item: { section_title?: string | null; item_title: string }) =>
   item.section_title ? `${item.section_title} · ${item.item_title}` : item.item_title;

const CoursePositionSummary = ({ position }: { position?: CourseStudentPosition }) => {
   if (!position) {
      return null;
   }

   if (position.status === 'not_started') {
      return <p className="text-muted-foreground text-xs whitespace-normal">Not started</p>;
   }

   const lastActive = position.last_active_at ? new Date(position.last_active_at) : null;
   const lastActiveLabel = lastActive && !Number.isNaN(lastActive.getTime()) ? lastActive.toLocaleString() : null;

   return (
      <div className="text-muted-foreground space-y-0.5 text-xs whitespace-normal">
         {position.status === 'finished' && <p className="text-foreground font-medium">Finished</p>}
         {position.now_on && (
            <p>
               <span>Now on: </span>
               {position.now_on.unavailable ? (
                  'Current item unavailable'
               ) : (
                  <>
                     {positionItemLabel(position.now_on)}
                     {position.now_on.video_percent !== null && <> · watching, {formatVideoPercent(position.now_on.video_percent)}%</>}
                  </>
               )}
            </p>
         )}
         <p>
            <span>Last finished: </span>
            {position.last_finished ? positionItemLabel(position.last_finished) : 'Nothing finished yet'}
         </p>
         {lastActiveLabel && <p>Last active {lastActiveLabel}</p>}
      </div>
   );
};

const outlineStatusLabel = (item: CourseStudentPositionItem) => {
   if (item.status === 'watching' && item.video_percent !== null) {
      return `Watching, ${formatVideoPercent(item.video_percent)}%`;
   }

   if (item.status === 'watching') {
      return 'Watching';
   }

   if (item.status === 'finished') {
      return 'Finished';
   }

   return 'Not started';
};

const CoursePositionOutline = ({ position }: { position?: CourseStudentPosition }) => {
   if (!position) {
      return null;
   }

   return (
      <div className="mb-4">
         <p className="mb-2 text-sm font-semibold">Course position</p>
         {position.outline.length === 0 ? (
            <p className="text-muted-foreground text-sm">Not started</p>
         ) : (
            <div className="space-y-3">
               {position.outline.map((section) => (
                  <div key={section.section_id}>
                     <p className="text-sm font-medium">{section.section_title}</p>
                     <ul className="mt-1 space-y-1">
                        {section.items.map((item) => (
                           <li
                              key={`${item.type}-${item.id}`}
                              className={`flex items-start justify-between gap-3 rounded-md px-2 py-1 text-sm ${
                                 item.current ? 'bg-background border-primary border-l-2' : ''
                              }`}
                           >
                              <span className="min-w-0 break-words">{item.title}</span>
                              <span className="text-muted-foreground shrink-0 text-xs">{outlineStatusLabel(item)}</span>
                           </li>
                        ))}
                     </ul>
                  </div>
               ))}
            </div>
         )}
      </div>
   );
};

const StatusBadge = ({ passed, label }: { passed: boolean | null | undefined; label?: string }) => {
   if (passed === null || passed === undefined) {
      return <Badge variant="secondary">{label ?? '—'}</Badge>;
   }

   return <Badge variant={passed ? 'default' : 'destructive'}>{passed ? 'Passed' : 'Failed'}</Badge>;
};

const UsExperienceStatusBadge = ({
   status,
   translate,
}: {
   status: CourseStudentUsExperienceProgress['status'];
   translate: LanguageTranslations;
}) => {
   if (status === 'passed') {
      return <Badge>{translate.dashboard.passed_label ?? 'passed'}</Badge>;
   }

   if (status === 'failed') {
      return <Badge variant="destructive">Failed</Badge>;
   }

   if (status === 'ongoing') {
      return <Badge variant="secondary">{translate.dashboard.in_progress ?? 'In Progress'}</Badge>;
   }

   return <Badge variant="outline">Not started</Badge>;
};

const AssignmentStatusBadge = ({ status }: { status: string }) => {
   const variants: Record<string, 'default' | 'secondary' | 'destructive' | 'outline'> = {
      graded: 'default',
      pending: 'secondary',
      late: 'destructive',
      resubmitted: 'outline',
      not_submitted: 'destructive',
   };

   const labels: Record<string, string> = {
      graded: 'Graded',
      pending: 'Pending',
      late: 'Late',
      resubmitted: 'Resubmitted',
      not_submitted: 'Not submitted',
   };

   return <Badge variant={variants[status] ?? 'secondary'}>{labels[status] ?? status}</Badge>;
};

const StudentRow = ({
   row,
   courseId,
   courseTitle,
   trainingHours,
   instructorName,
   certificateTemplate,
   translate,
   expanded,
   onToggle,
}: {
   row: CourseStudentProgressRow;
   courseId: number;
   courseTitle: string;
   trainingHours?: string | null;
   instructorName?: string | null;
   certificateTemplate?: CertificateTemplate | null;
   translate: LanguageTranslations;
   expanded: boolean;
   onToggle: () => void;
}) => {
   const { dashboard, button } = translate;
   const user = row.enrollment.user;
   const passedQuizzes = row.quizzes.filter((q) => q.is_passed).length;
   const submittedAssignments = row.assignments.filter((a) => a.submitted).length;
   const usExperience = row.us_experience ?? [];
   const usExperienceLevels = groupUsExperiencePlans(usExperience);
   const levelCertificates = row.us_experience_certificates ?? [];
   const [viewing, setViewing] = useState<CertificateView | null>(null);
   const viewingLevel = viewing?.kind === 'level'
      ? levelCertificates.find((certificate) => certificate.group_name === viewing.groupName)
      : null;

   return (
      <>
         <TableRow>
            <TableCell>
               <div className="flex items-center gap-3">
                  <div className="bg-muted flex h-10 w-10 items-center justify-center overflow-hidden rounded-full">
                     {user.photo ? (
                        <img src={user.photo} alt={user.name} className="h-full w-full object-cover" />
                     ) : (
                        <span className="text-sm font-medium">{user.name.charAt(0)}</span>
                     )}
                  </div>
                  <div>
                     <p className="font-medium">{user.name}</p>
                     <p className="text-muted-foreground text-xs">{user.email}</p>
                  </div>
               </div>
            </TableCell>
            <TableCell>
               <span className="text-sm font-medium">
                  {formatPercent(row.overall_score_percent, dashboard.no_score_yet ?? 'No scores yet')}
               </span>
            </TableCell>
            <TableCell>
               <span className="text-sm">{formatPercent(row.best_quiz_percent, dashboard.no_score_yet ?? 'No scores yet')}</span>
            </TableCell>
            <TableCell>
               <div className="space-y-1">
                  <div className="flex items-center justify-between text-sm">
                     <span>{row.completion.completion}%</span>
                     <span className="text-muted-foreground text-xs">
                        {row.completion.completed_items}/{row.completion.total_items}
                     </span>
                  </div>
                  <Progress value={row.completion.completion} className="h-2" />
                  <CoursePositionSummary position={row.position} />
               </div>
            </TableCell>
            <TableCell>
               <span className="text-sm">
                  {submittedAssignments}/{row.assignments.length} {dashboard.submitted ?? 'submitted'}
               </span>
            </TableCell>
            <TableCell>
               <span className="text-sm">
                  {passedQuizzes}/{row.quizzes.length} {dashboard.passed_label ?? 'passed'}
               </span>
            </TableCell>
            <TableCell>
               {row.exams.length > 0 ? (
                  <span className="text-sm">
                     {row.exams.filter((e) => e.is_passed).length}/{row.exams.length} {dashboard.passed_label ?? 'passed'}
                  </span>
               ) : (
                  <span className="text-muted-foreground text-sm">—</span>
               )}
            </TableCell>
            <TableCell>
               <div className="flex flex-col items-start gap-2">
                  <Badge variant={row.course_gates.certificate_unlocked ? 'default' : 'secondary'}>
                     {row.course_gates.certificate_unlocked ? (dashboard.certificate_ready ?? 'Ready') : (dashboard.in_progress ?? 'In Progress')}
                  </Badge>
                  {row.course_certificate && (
                     <Button size="sm" variant="outline" onClick={() => setViewing({ kind: 'course' })}>
                        View
                     </Button>
                  )}
               </div>
               <Dialog open={viewing !== null} onOpenChange={(open) => !open && setViewing(null)}>
                  <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-4xl">
                     <DialogHeader>
                        <DialogTitle>
                           {viewing?.kind === 'level' ? `${viewing.groupName} certificate` : 'Course certificate'}
                        </DialogTitle>
                     </DialogHeader>
                     {viewing?.kind === 'course' && row.course_certificate && certificateTemplate && (
                        <DynamicCertificate
                           template={certificateTemplate}
                           courseName={courseTitle}
                           studentName={user.name}
                           completionDate={row.course_certificate.issued_at || ''}
                           verificationReference={row.course_certificate.verification_reference}
                           certificateId={row.course_certificate.certificate_id}
                           trainingHours={trainingHours}
                           instructorName={instructorName}
                        />
                     )}
                     {viewing?.kind === 'course' && row.course_certificate && !certificateTemplate && (
                        <p className="text-muted-foreground text-sm">The instructor hasn&apos;t set up certificates for this course yet.</p>
                     )}
                     {viewing?.kind === 'level' && viewingLevel && (
                        <DynamicCertificate
                           courseName={courseTitle}
                           experienceLevel={viewingLevel.group_name}
                           studentName={user.name}
                           completionDate={viewingLevel.issued_at || ''}
                           verificationReference={viewingLevel.verification_reference}
                           certificateId={viewingLevel.certificate_id}
                           instructorName={instructorName}
                        />
                     )}
                  </DialogContent>
               </Dialog>
            </TableCell>
            <TableCell className="text-end">
               <Button size="sm" variant="ghost" onClick={onToggle}>
                  {dashboard.details ?? 'Details'}
                  <ChevronDown className={`ml-1 h-4 w-4 transition-transform ${expanded ? 'rotate-180' : ''}`} />
               </Button>
            </TableCell>
         </TableRow>
         {expanded && (
            <TableRow className="bg-muted/30 hover:bg-muted/30">
               <TableCell colSpan={9} className="p-4">
                  <CoursePositionOutline position={row.position} />
                  <div className="grid gap-4 md:grid-cols-3">
                     {row.assignments.length > 0 && (
                        <div>
                           <p className="mb-2 text-sm font-semibold">{dashboard.assignments}</p>
                           <ul className="space-y-2">
                              {row.assignments.map((assignment) => (
                                 <li key={assignment.assignment_id} className="rounded-md border bg-background p-2 text-sm">
                                    <p className="font-medium">{assignment.title}</p>
                                    <div className="mt-1 flex flex-wrap items-center gap-2">
                                       <AssignmentStatusBadge status={assignment.status} />
                                       {assignment.marks_obtained !== null && (
                                          <span>
                                             {assignment.marks_obtained}/{assignment.total_mark}
                                          </span>
                                       )}
                                       <StatusBadge passed={assignment.is_passed} />
                                    </div>
                                 </li>
                              ))}
                           </ul>
                        </div>
                     )}

                     {row.quizzes.length > 0 && (
                        <div>
                           <p className="mb-2 text-sm font-semibold">{dashboard.quizzes}</p>
                           <ul className="space-y-2">
                              {row.quizzes.map((quiz) => (
                                 <li key={quiz.quiz_id} className="rounded-md border bg-background p-2 text-sm">
                                    <p className="font-medium">{quiz.title}</p>
                                    <div className="mt-1 flex flex-wrap items-center gap-2">
                                       {quiz.attempted ? (
                                          <>
                                             <span>
                                                {quiz.score}/{quiz.total_mark}
                                             </span>
                                             <StatusBadge passed={quiz.is_passed} />
                                             <span className="text-muted-foreground text-xs">
                                                {quiz.attempts} {dashboard.attempts ?? 'Attempts'}
                                             </span>
                                          </>
                                       ) : (
                                          <Badge variant="destructive">Not attempted</Badge>
                                       )}
                                    </div>
                                 </li>
                              ))}
                           </ul>
                        </div>
                     )}

                     <div>
                        <p className="mb-2 text-sm font-semibold">{dashboard.standalone_exams ?? 'Standalone Exams'}</p>
                        {row.exams.length > 0 ? (
                           <ul className="space-y-2">
                              {row.exams.map((exam) => (
                                 <li key={exam.exam_id} className="rounded-md border bg-background p-2 text-sm">
                                    <p className="font-medium">{exam.title}</p>
                                    <div className="mt-1 flex flex-wrap items-center gap-2">
                                       <span>
                                          {exam.score}/{exam.total_marks}
                                       </span>
                                       <StatusBadge passed={exam.is_passed} />
                                    </div>
                                 </li>
                              ))}
                           </ul>
                        ) : (
                           <p className="text-muted-foreground text-sm">{dashboard.no_standalone_exams ?? 'No standalone exam attempts for this instructor.'}</p>
                        )}
                     </div>
                  </div>

                  {usExperience.length > 0 && (
                     <div className="mt-4">
                        <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                           <p className="text-sm font-semibold">{button.build_your_us_experience ?? 'Build Your US Experience'}</p>
                           <Button asChild size="sm" variant="outline">
                              <Link
                                 href={route('courses.us-experience.attempts.course', {
                                    course: courseId,
                                    search: user.email,
                                 })}
                              >
                                 View all attempts
                              </Link>
                           </Button>
                        </div>
                        <div className="space-y-4">
                           {usExperienceLevels.map((level) => {
                              const levelCertificate = levelCertificates.find((certificate) => certificate.group_name === level.name);

                              return (
                                 <div key={level.name || 'level'}>
                                    <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                       <p className="text-sm font-medium">{level.name || 'Level'}</p>
                                       {levelCertificate && (
                                          <Button
                                             size="sm"
                                             variant="outline"
                                             onClick={() => setViewing({ kind: 'level', groupName: level.name })}
                                          >
                                             View {level.name}
                                          </Button>
                                       )}
                                    </div>
                                    <ul className="grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                                       {level.plans.map((plan) => (
                                          <li key={plan.plan_id} className="rounded-md border bg-background p-2 text-sm">
                                             <p className="font-medium">{plan.title}</p>
                                             <div className="mt-1 flex flex-wrap items-center gap-2">
                                                <UsExperienceStatusBadge status={plan.status} translate={translate} />
                                                {plan.best_percent !== null && (
                                                   <span>{formatPercent(plan.best_percent, dashboard.no_score_yet)}</span>
                                                )}
                                                <span className="text-muted-foreground text-xs">
                                                   {plan.attempts_used}/{plan.max_attempts} {dashboard.attempts ?? 'Attempts'}
                                                </span>
                                             </div>
                                             <div className="mt-2">
                                                <Button asChild size="sm" variant="ghost" className="h-auto px-0">
                                                   <Link
                                                      href={route('courses.us-experience.attempts.index', {
                                                         course: courseId,
                                                         plan: plan.plan_id,
                                                         search: user.email,
                                                      })}
                                                   >
                                                      View attempts
                                                   </Link>
                                                </Button>
                                             </div>
                                          </li>
                                       ))}
                                    </ul>
                                 </div>
                              );
                           })}
                        </div>
                     </div>
                  )}
               </TableCell>
            </TableRow>
         )}
      </>
   );
};

const Show = ({
   course,
   students,
   enrollments,
   summary,
   sort_by,
   certificate_template = null,
   certificate_instructor_name = null,
   translate,
}: Props) => {
   const { dashboard, button } = translate;
   const [expandedId, setExpandedId] = useState<number | null>(null);
   const page = usePage<SharedData>();
   const { auth } = page.props;
   const isAdmin = auth.user.role === 'admin';
   const progressIndexRoute = isAdmin ? 'admin.student-progress.index' : 'student-progress.index';
   const progressShowRoute = isAdmin ? 'admin.student-progress.show' : 'student-progress.show';
   const urlParams = getQueryParams(page.url);

   const handleSortChange = (value: StudentProgressSortBy) => {
      router.get(
         route(progressShowRoute, { course: course.id, ...urlParams, sort_by: value }),
         {},
         { preserveState: true, preserveScroll: true },
      );
   };

   return (
      <div className="space-y-6">
         <div className="flex flex-wrap items-start justify-between gap-4">
            <div>
               <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                  <Link href={route(progressIndexRoute)}>
                     <ChevronLeft className="mr-1 h-4 w-4" />
                     {button.back}
                  </Link>
               </Button>
               <h1 className="text-2xl font-bold">{course.title}</h1>
               <p className="text-muted-foreground">
                  {dashboard.grading_roster_description ??
                     dashboard.student_progress_course_description ??
                     'Course-wide grading roster sorted by overall performance score (highest first).'}
               </p>
            </div>
         </div>

         <div className="grid gap-4 sm:grid-cols-3">
            <Card>
               <CardHeader className="pb-2">
                  <CardTitle className="text-sm font-medium">{dashboard.enrolled_students || 'Enrolled Students'}</CardTitle>
               </CardHeader>
               <CardContent className="text-2xl font-bold">{summary.total_enrollments}</CardContent>
            </Card>
            <Card>
               <CardHeader className="pb-2">
                  <CardTitle className="text-sm font-medium">{dashboard.assignments}</CardTitle>
               </CardHeader>
               <CardContent className="text-2xl font-bold">{summary.assignment_count}</CardContent>
            </Card>
            <Card>
               <CardHeader className="pb-2">
                  <CardTitle className="text-sm font-medium">{dashboard.quizzes}</CardTitle>
               </CardHeader>
               <CardContent className="text-2xl font-bold">{summary.quiz_count}</CardContent>
            </Card>
         </div>

         <Card>
            <div className="flex flex-wrap items-center justify-between gap-4 border-b p-5 sm:p-7">
               <TableFilter
                  data={enrollments}
                  title={dashboard.enrollment_list ?? 'Enrollment List'}
                  globalSearch={true}
                  tablePageSizes={[10, 15, 20, 25]}
                  routeName={progressShowRoute}
                  routeParams={{ course: course.id }}
                  className="border-0 p-0"
               />

               <div className="flex items-center gap-2">
                  <span className="text-muted-foreground text-sm">{dashboard.sort_students_by ?? 'Sort by'}</span>
                  <Select value={sort_by} onValueChange={handleSortChange}>
                     <SelectTrigger className="w-[240px]">
                        <SelectValue />
                     </SelectTrigger>
                     <SelectContent>
                        <SelectItem value="name">{dashboard.sort_by_name ?? 'Student name (A–Z)'}</SelectItem>
                        <SelectItem value="overall_score">{dashboard.sort_by_overall_score ?? 'Course score (highest first)'}</SelectItem>
                        <SelectItem value="best_quiz">{dashboard.sort_by_best_quiz ?? 'Best quiz score (highest first)'}</SelectItem>
                        <SelectItem value="completion">{dashboard.sort_by_completion ?? 'Completion (highest first)'}</SelectItem>
                     </SelectContent>
                  </Select>
               </div>
            </div>

            <Table>
               <TableHeader>
                  <TableRow>
                     <TableHead>{dashboard.student}</TableHead>
                     <TableHead>{dashboard.course_score ?? 'Course Score'}</TableHead>
                     <TableHead>{dashboard.best_quiz_score ?? 'Best Quiz'}</TableHead>
                     <TableHead>{dashboard.completion ?? 'Completion'}</TableHead>
                     <TableHead>{dashboard.assignments}</TableHead>
                     <TableHead>{dashboard.quizzes}</TableHead>
                     <TableHead>{dashboard.standalone_exams ?? 'Standalone Exams'}</TableHead>
                     <TableHead>{dashboard.certificate ?? 'Certificate'}</TableHead>
                     <TableHead className="text-end">{dashboard.details ?? 'Details'}</TableHead>
                  </TableRow>
               </TableHeader>
               <TableBody>
                  {students.length > 0 ? (
                     students.map((row) => (
                        <StudentRow
                           key={row.enrollment.id}
                           row={row}
                           courseId={course.id}
                           courseTitle={course.title}
                           trainingHours={course.training_hours}
                           instructorName={certificate_instructor_name}
                           certificateTemplate={certificate_template}
                           translate={translate}
                           expanded={expandedId === row.enrollment.id}
                           onToggle={() => setExpandedId((current) => (current === row.enrollment.id ? null : row.enrollment.id))}
                        />
                     ))
                  ) : (
                     <TableRow>
                        <TableCell colSpan={9} className="h-24 text-center">
                           {dashboard.no_results}
                        </TableCell>
                     </TableRow>
                  )}
               </TableBody>
            </Table>

            <TableFooter
               className="p-5 sm:p-7"
               routeName={progressShowRoute}
               routeParams={{ course: course.id }}
               paginationInfo={enrollments}
            />
         </Card>
      </div>
   );
};

Show.layout = (page: ReactNode) => <DashboardLayout children={page} />;

export default Show;
