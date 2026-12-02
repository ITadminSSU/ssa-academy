import { ColumnDef } from '@tanstack/react-table';

const ReferredByCell = ({ user }: { user?: { referred_by?: string | null; referrer_is_employee?: boolean | null } }) => {
   const referrer = user?.referred_by?.trim() ?? '';

   if (!referrer) {
      return <span className="text-muted-foreground">—</span>;
   }

   const employeeLabel =
      user?.referrer_is_employee === true
         ? 'Smart Sourcing employee'
         : user?.referrer_is_employee === false
           ? 'Not an employee'
           : null;

   return (
      <div className="max-w-[12rem]">
         <p className="text-sm font-medium">{referrer}</p>
         {employeeLabel ? <p className="text-muted-foreground text-xs">{employeeLabel}</p> : null}
      </div>
   );
};

export const referredByColumn = (): ColumnDef<CourseEnrollment | ExamEnrollment> => ({
   id: 'referred_by',
   header: 'Referred by',
   cell: ({ row }) => <ReferredByCell user={row.original.user} />,
});
