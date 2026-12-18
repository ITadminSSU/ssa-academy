import DeleteModal from '@/components/inertia/delete-modal';
import {
   stickyLeadCell,
   stickyLeadHead,
   stickyNameAfterOneCell,
   stickyNameAfterOneHead,
   stickyNameAfterTwoCell,
   stickyNameAfterTwoHead,
   stickySecondLeadCell,
   stickySecondLeadHead,
} from '@/components/table/sticky-name-column';
import { Button } from '@/components/ui/button';
import { router, usePage } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { Trash2 } from 'lucide-react';
import { enrollmentBillingColumns } from './enrollment-billing-columns';
import { EnrollmentListControls, EnrollmentSelectCell, EnrollmentSelectHeader, EnrollmentSortHeader } from './enrollment-list-controls';
import EnrollmentStudentTagEditor from './enrollment-student-tag-editor';
import MoveCourseButton from './move-course-button';
import { referredByColumn } from './referred-by-column';

const AdminTableColumn = (
   enrollmentType: 'course' | 'exam',
   translate: LanguageTranslations,
   deleteRoute: string,
   controls?: EnrollmentListControls,
): ColumnDef<CourseEnrollment | ExamEnrollment>[] => {
   const { table } = translate;
   const freezeStudent = enrollmentType === 'course';
   const hasSelection = Boolean(controls?.selection);

   return [
      ...(controls?.selection
         ? [
              {
                 id: 'select',
                 header: () => <EnrollmentSelectHeader selection={controls.selection!} />,
                 cell: ({ row }) => <EnrollmentSelectCell selection={controls.selection!} id={row.original.id} />,
                 meta: freezeStudent ? { headClassName: stickyLeadHead, cellClassName: stickyLeadCell } : undefined,
              } satisfies ColumnDef<CourseEnrollment | ExamEnrollment>,
           ]
         : []),
      {
         id: 'index',
         header: () => <div className={freezeStudent ? 'text-center' : 'pl-4'}>#</div>,
         cell: ({ row }) => <div className={freezeStudent ? 'text-center font-medium' : 'w-4 pl-4 text-center font-medium'}>{row.index + 1}</div>,
         meta: freezeStudent
            ? {
                 headClassName: hasSelection ? stickySecondLeadHead : stickyLeadHead,
                 cellClassName: hasSelection ? stickySecondLeadCell : stickyLeadCell,
              }
            : undefined,
      },
      {
         id: 'name',
         header: table.name,
         cell: ({ row }) => {
            const user = row.original.user;
            return (
               <div className="flex items-center gap-3">
                  <div
                     className={
                        freezeStudent
                           ? 'bg-muted h-8 w-8 shrink-0 overflow-hidden rounded-full md:h-12 md:w-12'
                           : 'bg-muted h-12 w-12 overflow-hidden rounded-full'
                     }
                  >
                     {user.photo ? (
                        <img src={user.photo} alt={user.name} className="h-full w-full object-cover" />
                     ) : (
                        <div className="bg-muted text-muted-foreground flex h-full w-full items-center justify-center">
                           <span className="text-lg">{table.img_placeholder}</span>
                        </div>
                     )}
                  </div>
                  <div className={freezeStudent ? 'min-w-0' : undefined}>
                     <p className={freezeStudent ? 'font-medium break-words' : 'font-medium'}>{user.name}</p>
                     <p className={freezeStudent ? 'text-muted-foreground text-sm break-all' : 'text-muted-foreground text-sm'}>{user.email}</p>
                  </div>
               </div>
            );
         },
         meta: freezeStudent
            ? {
                 headClassName: hasSelection ? stickyNameAfterTwoHead : stickyNameAfterOneHead,
                 cellClassName: hasSelection ? stickyNameAfterTwoCell : stickyNameAfterOneCell,
              }
            : undefined,
      },
      ...(enrollmentType === 'course' ? [referredByColumn()] : []),
      {
         id: 'enrolled_course',
         header: () =>
            enrollmentType === 'course' ? (
               <EnrollmentSortHeader label={table.enrolled_course} column="course" sort={controls?.sort} onSort={controls?.onSort} />
            ) : (
               'Enrolled Exam'
            ),
         cell: ({ row }) => {
            const exam = row.original as ExamEnrollment;
            const course = row.original as CourseEnrollment;

            return (
               <div className="max-w-md">
                  <p className="line-clamp-1">{enrollmentType === 'course' ? course.course.title : exam.exam.title}</p>
               </div>
            );
         },
      },
      ...enrollmentBillingColumns(enrollmentType, translate, controls),
      ...(enrollmentType === 'course'
         ? [
              {
                 id: 'student_tags',
                 header: () => <EnrollmentSortHeader label="Student Tags" column="tags" sort={controls?.sort} onSort={controls?.onSort} />,
                 cell: ({ row }) => <AdminStudentTags user={(row.original as CourseEnrollment).user} />,
              } satisfies ColumnDef<CourseEnrollment | ExamEnrollment>,
              {
                 id: 'move_course',
                 header: () => <div className="text-center">Move course</div>,
                 meta: { className: 'w-36 whitespace-nowrap px-2 text-center' },
                 cell: ({ row }) => (
                    <div className="flex justify-center">
                       <MoveCourseButton enrollment={row.original as CourseEnrollment} />
                    </div>
                 ),
              } satisfies ColumnDef<CourseEnrollment | ExamEnrollment>,
              {
                 id: 'access',
                 header: () => <div className="text-center">Access</div>,
                 meta: { className: 'w-32 whitespace-nowrap px-2 text-center' },
                 cell: ({ row }) => {
                    const courseEnrollment = row.original as CourseEnrollment;

                    return (
                       <div className="flex justify-center">
                          {courseEnrollment.can_keep_course ? (
                             <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                   if (!window.confirm('Stop Stripe billing for this student and keep their full access to the course?')) {
                                      return;
                                   }

                                   router.post(route('enrollments.keep-course', courseEnrollment.id), {}, { preserveScroll: true });
                                }}
                             >
                                Keep course
                             </Button>
                          ) : courseEnrollment.access_retained ? (
                             <span className="text-muted-foreground text-xs">Access kept</span>
                          ) : null}
                       </div>
                    );
                 },
              } satisfies ColumnDef<CourseEnrollment | ExamEnrollment>,
           ]
         : []),
      {
         id: 'actions',
         header: () => <div className="text-center">{table.action}</div>,
         meta: { className: 'w-20 whitespace-nowrap px-2 text-center' },
         cell: ({ row }) => (
            <div className="flex items-center justify-center">
               <DeleteModal
                  routePath={route(deleteRoute, row.original.id)}
                  actionComponent={
                     <Button size="icon" variant="ghost" className="h-8 w-8 bg-red-50 text-red-500 hover:bg-red-100 hover:text-red-500">
                        <Trash2 className="h-5 w-5" />
                     </Button>
                  }
               />
            </div>
         ),
      },
   ];
};

const AdminStudentTags = ({ user }: { user: CourseEnrollment['user'] }) => {
   const { studentLabels = [] } = usePage<{ studentLabels?: { id: number; name: string; color: string }[] }>().props;

   return <EnrollmentStudentTagEditor userId={user.id} user={user} labels={studentLabels} />;
};

export default AdminTableColumn;
