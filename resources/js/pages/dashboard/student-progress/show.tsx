import DynamicCertificate from '@/components/dynamic-certificate';
import StudentTagPills from '@/components/student-tag-pills';
import TableFilter from '@/components/table/table-filter';
import TableFooter from '@/components/table/table-footer';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
   DropdownMenu,
   DropdownMenuContent,
   DropdownMenuItem,
   DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Progress } from '@/components/ui/progress';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import DashboardLayout from '@/layouts/dashboard/layout';
import { getQueryParams } from '@/lib/route';
import { SharedData } from '@/types/global';
import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, Download } from 'lucide-react';
import { ReactNode, useState } from 'react';
import { ActivityTagBadge, RosterEditors } from './partials/roster-editors';

interface Props extends SharedData {
   course: Course;
   students: CourseStudentProgressRow[];
   enrollments: Pagination<CourseEnrollment>;
   summary: {
      total_enrollments: number;
      quiz_count: number;
      assignment_count: number;
      recommended_count?: number;
   };
   sort_by: StudentProgressSortBy;
   filters: CourseStudentRosterFilters;
   student_labels: Array<{ id: number; name: string; color: string }>;
   certificate_template?: CertificateTemplate | null;
   certificate_instructor_name?: string | null;
}

const ROSTER_COLUMN_COUNT = 11;

const stickyStudentHead =
   'sticky left-0 z-20 min-w-[240px] border-r border-border bg-[color-mix(in_srgb,var(--muted)_30%,var(--card))] shadow-[4px_0_8px_-6px_rgba(22,33,49,0.45)]';

const stickyStudentCell =
   'sticky left-0 z-10 min-w-[240px] border-r border-border bg-card shadow-[4px_0_8px_-6px_rgba(22,33,49,0.45)] group-hover:bg-[color-mix(in_srgb,var(--primary)_5%,var(--card))]';

type CertificateView = { kind: 'course' } | { kind: 'level'; groupName: string };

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

const formatWhen = (value?: string | null, withTime = false) => {
   if (!value) {
      return null;
   }

   const date = new Date(value);

   if (Number.isNaN(date.getTime())) {
      return null;
   }

   return withTime ? date.toLocaleString() : date.toLocaleDateString();
};

const CoursePositionSummary = ({ position, dashboard }: { position?: CourseStudentPosition; dashboard: DashboardLang }) => {
   if (!position || position.status === 'not_started') {
      return <p className="text-muted-foreground text-xs whitespace-normal">{dashboard.not_started ?? 'Not started'}</p>;
   }

   return (
      <div className="text-muted-foreground space-y-0.5 text-xs whitespace-normal">
         {position.status === 'finished' && <p className="text-foreground font-medium">Finished</p>}
         <p>
            <span>{dashboard.most_progress ?? 'Most progress'}: </span>
            {position.last_finished ? positionItemLabel(position.last_finished) : (dashboard.nothing_finished_yet ?? 'Nothing finished yet')}
         </p>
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

const UsExperienceStatusBadge = ({ status, translate }: { status: CourseStudentUsExperienceProgress['status']; translate: LanguageTranslations }) => {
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
   updateRoute,
   expanded,
   onToggle,
}: {
   row: CourseStudentProgressRow;
   courseId: number | string;
   courseTitle: string;
   trainingHours?: string | null;
   instructorName?: string | null;
   certificateTemplate?: CertificateTemplate | null;
   translate: LanguageTranslations;
   updateRoute: string;
   expanded: boolean;
   onToggle: () => void;
}) => {
   const { dashboard, button } = translate;
   const user = row.enrollment.user;
   const passedQuizzes = row.quizzes.filter((q) => q.is_passed).length;
   const usExperience = row.us_experience ?? [];
   const usExperienceLevels = groupUsExperiencePlans(usExperience);
   const levelCertificates = row.us_experience_certificates ?? [];
   const [viewing, setViewing] = useState<CertificateView | null>(null);
   const viewingLevel = viewing?.kind === 'level' ? levelCertificates.find((certificate) => certificate.group_name === viewing.groupName) : null;
   const enrolledOn = formatWhen(row.enrollment.entry_date);
   const lastActive = formatWhen(row.position?.last_active_at, true);
   const experience = row.us_experience_progress;
   const hasStudentTag = Boolean(user.pef_tagged) || (user.student_labels?.length ?? 0) > 0;

   return (
      <>
         <TableRow className="group border-b-0">
            <TableCell className={stickyStudentCell}>
               <div className="flex items-center gap-3">
                  <div className="bg-muted flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full">
                     {user.photo ? (
                        <img src={user.photo} alt={user.name} className="h-full w-full object-cover" />
                     ) : (
                        <span className="text-sm font-medium">{user.name.charAt(0)}</span>
                     )}
                  </div>
                  <div className="min-w-[10rem]">
                     <p className="font-medium">{user.name}</p>
                     <p className="text-muted-foreground text-xs">{user.email}</p>
                  </div>
               </div>
            </TableCell>
            <TableCell>{hasStudentTag ? <StudentTagPills user={user} /> : <span className="text-muted-foreground text-sm">—</span>}</TableCell>
            <TableCell className="text-sm whitespace-nowrap">{enrolledOn ?? '—'}</TableCell>
            <TableCell className="min-w-[220px]">
               <div className="space-y-1">
                  <div className="flex items-center justify-between text-sm">
                     <span>{row.completion.completion}%</span>
                     <span className="text-muted-foreground text-xs">
                        {row.completion.completed_items}/{row.completion.total_items}
                     </span>
                  </div>
                  <Progress value={row.completion.completion} className="h-2" />
                  <CoursePositionSummary position={row.position} dashboard={dashboard} />
               </div>
            </TableCell>
            <TableCell>
               <span className="text-sm whitespace-nowrap">
                  {passedQuizzes}/{row.quizzes.length} {dashboard.passed_label ?? 'passed'}
               </span>
            </TableCell>
            <TableCell className="min-w-[140px]">
               <span className={`text-sm ${experience && experience.sort_index >= 0 ? 'font-medium' : 'text-muted-foreground'}`}>
                  {experience?.label ?? dashboard.not_applicable ?? 'N/A'}
               </span>
            </TableCell>
            <TableCell>
               <ActivityTagBadge tag={row.activity_tag} dashboard={dashboard} />
            </TableCell>
            <TableCell className="text-sm whitespace-nowrap">{lastActive ?? '—'}</TableCell>
            <TableCell>
               <RosterEditors.HiringRecommendation
                  studentName={user.name}
                  value={row.roster?.recommended_for_hiring}
                  courseId={courseId}
                  enrollmentId={row.enrollment.id}
                  updateRoute={updateRoute}
                  dashboard={dashboard}
                  saveLabel={button.save}
                  cancelLabel={button.cancel}
               />
            </TableCell>
            <TableCell>
               <RosterEditors.InstructorNotes
                  studentName={user.name}
                  notes={row.roster?.instructor_notes}
                  courseId={courseId}
                  enrollmentId={row.enrollment.id}
                  updateRoute={updateRoute}
                  dashboard={dashboard}
                  saveLabel={button.save}
                  cancelLabel={button.cancel}
               />
            </TableCell>
            <TableCell className="text-end">
               <Button size="sm" variant="ghost" onClick={onToggle}>
                  {dashboard.details ?? 'Details'}
                  <ChevronDown className={`ml-1 h-4 w-4 transition-transform ${expanded ? 'rotate-180' : ''}`} />
               </Button>
            </TableCell>
         </TableRow>
         {expanded && (
            <TableRow className="bg-muted/30 hover:bg-muted/30 border-b-0">
               <TableCell colSpan={ROSTER_COLUMN_COUNT} className="p-4">
                  <div className="mb-4 flex flex-wrap items-center gap-2">
                     <p className="text-sm font-semibold">{dashboard.certificate ?? 'Certificate'}</p>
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
                           <DialogTitle>{viewing?.kind === 'level' ? `${viewing.groupName} certificate` : 'Course certificate'}</DialogTitle>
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
                  <CoursePositionOutline position={row.position} />
                  <div className="grid gap-4 md:grid-cols-3">
                     {row.assignments.length > 0 && (
                        <div>
                           <p className="mb-2 text-sm font-semibold">{dashboard.assignments}</p>
                           <ul className="space-y-2">
                              {row.assignments.map((assignment) => (
                                 <li key={assignment.assignment_id} className="bg-background rounded-md border p-2 text-sm">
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
                                 <li key={quiz.quiz_id} className="bg-background rounded-md border p-2 text-sm">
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
                                 <li key={exam.exam_id} className="bg-background rounded-md border p-2 text-sm">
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
                           <p className="text-muted-foreground text-sm">
                              {dashboard.no_standalone_exams ?? 'No standalone exam attempts for this instructor.'}
                           </p>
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
                                          <Button size="sm" variant="outline" onClick={() => setViewing({ kind: 'level', groupName: level.name })}>
                                             View {level.name}
                                          </Button>
                                       )}
                                    </div>
                                    <ul className="grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                                       {level.plans.map((plan) => (
                                          <li key={plan.plan_id} className="bg-background rounded-md border p-2 text-sm">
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
   filters,
   student_labels,
   certificate_template = null,
   certificate_instructor_name = null,
   translate,
}: Props) => {
   const { dashboard, button } = translate;
   const [expandedId, setExpandedId] = useState<number | string | null>(null);
   const page = usePage<SharedData>();
   const { auth } = page.props;
   const isAdmin = auth.user?.role === 'admin';
   const progressIndexRoute = isAdmin ? 'admin.student-progress.index' : 'student-progress.index';
   const progressShowRoute = isAdmin ? 'admin.student-progress.show' : 'student-progress.show';
   const progressExportRoute = isAdmin ? 'admin.student-progress.export' : 'student-progress.export';
   const updateRoute = isAdmin ? 'admin.student-progress.roster.update' : 'student-progress.roster.update';
   const urlParams = getQueryParams(page.url);
   const rosterSort = sort_by === 'name' || sort_by === 'us_experience' ? sort_by : 'completion';

   const exportRoster = (format: 'csv' | 'xlsx') => {
      const params: Record<string, string> = { ...urlParams };
      delete params.page;
      delete params.per_page;
      params.format = format;
      window.location.href = route(progressExportRoute, { course: course.id, ...params });
   };

   const visitRoster = (changes: Record<string, string | undefined>) => {
      const params: Record<string, string> = { ...urlParams };

      Object.entries(changes).forEach(([key, value]) => {
         if (!value || value === 'all') {
            delete params[key];
         } else {
            params[key] = value;
         }
      });

      delete params.page;

      router.get(route(progressShowRoute, { course: course.id }), params, {
         preserveState: true,
         preserveScroll: true,
      });
   };

   return (
      <div className="min-w-0 max-w-full space-y-6">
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
                  {dashboard.progress_roster_description ??
                     'Course roster with enrollment date, course progress, quizzes, activity, and hiring notes.'}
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
                  <CardTitle className="text-sm font-medium">{dashboard.recommended_for_hiring_count ?? 'Recommended for Hiring'}</CardTitle>
               </CardHeader>
               <CardContent className="text-2xl font-bold">{summary.recommended_count ?? 0}</CardContent>
            </Card>
            <Card>
               <CardHeader className="pb-2">
                  <CardTitle className="text-sm font-medium">{dashboard.quizzes}</CardTitle>
               </CardHeader>
               <CardContent className="text-2xl font-bold">{summary.quiz_count}</CardContent>
            </Card>
         </div>

         <Card className="min-w-0 max-w-full overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-4 border-b p-5 sm:p-7">
               <div className="flex flex-wrap items-center gap-2">
                  <TableFilter
                     data={enrollments}
                     title={dashboard.enrollment_list ?? 'Enrollment List'}
                     globalSearch={true}
                     tablePageSizes={[10, 15, 20, 25]}
                     routeName={progressShowRoute}
                     routeParams={{ course: course.id }}
                     className="border-0 p-0"
                  />
                  <DropdownMenu>
                     <DropdownMenuTrigger asChild>
                        <Button type="button" variant="outline" size="sm">
                           <Download className="h-4 w-4" />
                           Export
                        </Button>
                     </DropdownMenuTrigger>
                     <DropdownMenuContent align="start">
                        <DropdownMenuItem onClick={() => exportRoster('csv')}>CSV</DropdownMenuItem>
                        <DropdownMenuItem onClick={() => exportRoster('xlsx')}>Excel</DropdownMenuItem>
                     </DropdownMenuContent>
                  </DropdownMenu>
               </div>

               <div className="flex w-full min-w-0 flex-wrap items-center gap-2">
                  <Select value={filters.student_label || 'all'} onValueChange={(value) => visitRoster({ student_label: value })}>
                     <SelectTrigger className="w-[180px]">
                        <SelectValue placeholder={dashboard.filter_student_tag ?? 'Student tag'} />
                     </SelectTrigger>
                     <SelectContent>
                        <SelectItem value="all">{dashboard.all_student_tags ?? 'All student tags'}</SelectItem>
                        <SelectItem value="none">{dashboard.no_student_tag ?? 'No student tag'}</SelectItem>
                        {student_labels.map((label) => (
                           <SelectItem key={label.id} value={String(label.id)}>
                              {label.name}
                           </SelectItem>
                        ))}
                     </SelectContent>
                  </Select>
                  <Select value={filters.activity_tag || 'all'} onValueChange={(value) => visitRoster({ activity_tag: value })}>
                     <SelectTrigger className="w-[190px]">
                        <SelectValue placeholder={dashboard.filter_activity_tag ?? 'Activity tag'} />
                     </SelectTrigger>
                     <SelectContent>
                        <SelectItem value="all">{dashboard.all_activity_tags ?? 'All activity'}</SelectItem>
                        <SelectItem value="active">{dashboard.activity_active ?? 'Active'}</SelectItem>
                        <SelectItem value="inactive_week">{dashboard.activity_inactive_week ?? 'Inactive (1 Week)'}</SelectItem>
                        <SelectItem value="inactive_two_weeks">{dashboard.activity_inactive_two_weeks ?? 'Inactive (2 Weeks)'}</SelectItem>
                        <SelectItem value="inactive_month">{dashboard.activity_inactive_month ?? 'Inactive (1 Month+)'}</SelectItem>
                     </SelectContent>
                  </Select>
                  <Select value={filters.recommended || 'all'} onValueChange={(value) => visitRoster({ recommended: value })}>
                     <SelectTrigger className="w-[210px]">
                        <SelectValue placeholder={dashboard.filter_recommended ?? 'Recommended for hiring'} />
                     </SelectTrigger>
                     <SelectContent>
                        <SelectItem value="all">{dashboard.all_recommendations ?? 'All recommendations'}</SelectItem>
                        <SelectItem value="yes">{dashboard.recommendation_yes ?? 'Yes'}</SelectItem>
                        <SelectItem value="no">{dashboard.recommendation_no ?? 'No'}</SelectItem>
                        <SelectItem value="unset">{dashboard.recommendation_not_set ?? 'Not set'}</SelectItem>
                     </SelectContent>
                  </Select>
                  <span className="text-muted-foreground text-sm">{dashboard.sort_students_by ?? 'Sort by'}</span>
                  <Select value={rosterSort} onValueChange={(value) => visitRoster({ sort_by: value })}>
                     <SelectTrigger className="w-[280px]">
                        <SelectValue />
                     </SelectTrigger>
                     <SelectContent>
                        <SelectItem value="name">{dashboard.sort_by_name ?? 'Student name (A–Z)'}</SelectItem>
                        <SelectItem value="completion">{dashboard.sort_by_course_progress ?? 'Course progress (highest first)'}</SelectItem>
                        <SelectItem value="us_experience">
                           {dashboard.sort_by_us_experience ?? 'Build Your US Experience (furthest first)'}
                        </SelectItem>
                     </SelectContent>
                  </Select>
               </div>
            </div>

            <div className="overflow-x-auto">
            <Table className="[&_td]:border-border [&_th]:border-border min-w-[1280px] border-separate border-spacing-0 [&_td]:border-b [&_th]:border-b">
               <TableHeader>
                  <TableRow className="border-b-0">
                     <TableHead className={stickyStudentHead}>{dashboard.student}</TableHead>
                     <TableHead>{dashboard.student_tag ?? 'Student Tag'}</TableHead>
                     <TableHead>{dashboard.date_of_enrollment ?? 'Date of Enrollment'}</TableHead>
                     <TableHead>{dashboard.course_progress ?? 'Course Progress'}</TableHead>
                     <TableHead>{dashboard.quizzes}</TableHead>
                     <TableHead className="whitespace-normal">{dashboard.us_experience_progress ?? 'Build Your US Experience Progress'}</TableHead>
                     <TableHead>{dashboard.activity_tag ?? 'Activity Tag'}</TableHead>
                     <TableHead>{dashboard.last_active ?? 'Last Active'}</TableHead>
                     <TableHead className="whitespace-normal">{dashboard.recommended_for_hiring ?? 'Recommended for Hiring'}</TableHead>
                     <TableHead>{dashboard.instructor_notes ?? 'Instructor Notes'}</TableHead>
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
                           updateRoute={updateRoute}
                           expanded={expandedId === row.enrollment.id}
                           onToggle={() => setExpandedId((current) => (current === row.enrollment.id ? null : row.enrollment.id))}
                        />
                     ))
                  ) : (
                     <TableRow className="border-b-0">
                        <TableCell colSpan={ROSTER_COLUMN_COUNT} className="h-24 text-center">
                           {dashboard.no_results}
                        </TableCell>
                     </TableRow>
                  )}
               </TableBody>
            </Table>
            </div>

            <TableFooter className="p-5 sm:p-7" routeName={progressShowRoute} routeParams={{ course: course.id }} paginationInfo={enrollments} />
         </Card>
      </div>
   );
};

Show.layout = (page: ReactNode) => <DashboardLayout children={page} />;

export default Show;
