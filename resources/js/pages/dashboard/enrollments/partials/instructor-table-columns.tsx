import StudentTagPills from '@/components/student-tag-pills';
import { ColumnDef } from '@tanstack/react-table';
import { enrollmentBillingColumns } from './enrollment-billing-columns';
import { referredByColumn } from './referred-by-column';
import { EnrollmentListControls, EnrollmentSelectCell, EnrollmentSelectHeader, EnrollmentSortHeader } from './enrollment-list-controls';

const InstructorTableColumn = (
   enrollmentType: 'course' | 'exam',
   translate: LanguageTranslations,
   controls?: EnrollmentListControls,
): ColumnDef<CourseEnrollment | ExamEnrollment>[] => {
   const { table } = translate;

   return [
      ...(controls?.selection
         ? [
              {
                 id: 'select',
                 header: () => <EnrollmentSelectHeader selection={controls.selection!} />,
                 cell: ({ row }) => <EnrollmentSelectCell selection={controls.selection!} id={row.original.id} />,
              } satisfies ColumnDef<CourseEnrollment | ExamEnrollment>,
           ]
         : []),
      {
         id: 'index',
         header: () => <div className="pl-4">#</div>,
         cell: ({ row }) => <div className="w-4 pl-4 text-center font-medium">{row.index + 1}</div>,
      },
      {
         id: 'name',
         header: table.name,
         cell: ({ row }) => {
            const user = row.original.user;
            return (
               <div className="flex items-center gap-3">
                  <div className="bg-muted h-12 w-12 overflow-hidden rounded-full">
                     {user.photo ? (
                        <img src={user.photo} alt={user.name} className="h-full w-full object-cover" />
                     ) : (
                        <div className="bg-muted text-muted-foreground flex h-full w-full items-center justify-center">
                           <span className="text-lg">{table.img_placeholder}</span>
                        </div>
                     )}
                  </div>
                  <div>
                     <p className="font-medium">{user.name}</p>
                     <p className="text-muted-foreground text-sm">{user.email}</p>
                  </div>
               </div>
            );
         },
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
                 cell: ({ row }) => <StudentTagPills user={(row.original as CourseEnrollment).user} />,
              } satisfies ColumnDef<CourseEnrollment | ExamEnrollment>,
           ]
         : []),
   ];
};

export default InstructorTableColumn;
