import { stickyDataRowClass, stickyTableClass } from '@/components/table/sticky-name-column';
import TableFilter from '@/components/table/table-filter';
import TableFooter from '@/components/table/table-footer';
import TableHeader, { columnCellClassName } from '@/components/table/table-header';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableRow } from '@/components/ui/table';
import DashboardLayout from '@/layouts/dashboard/layout';
import { getQueryParams } from '@/lib/route';
import { cn } from '@/lib/utils';
import { SharedData } from '@/types/global';
import { Head, usePage } from '@inertiajs/react';
import { SortingState, flexRender, getCoreRowModel, getFilteredRowModel, getSortedRowModel, useReactTable } from '@tanstack/react-table';
import * as React from 'react';
import { ReactNode } from 'react';
import CreateForm from './Partials/create-form';
import RegistrationDateFilter from './Partials/registration-date-filter';
import RoleStats from './Partials/role-stats';
import TableColumn from './Partials/table-columns';

interface RoleFilterOption {
   value: string;
   label: string;
}

interface RoleCounts {
   all: number;
   admin: number;
   internal_employee: number;
   external: number;
   trainer: number;
   social_media?: number;
}

interface Props extends SharedData {
   users: Pagination<User>;
   roleFilters: RoleFilterOption[];
   roleCounts: RoleCounts;
   filters: {
      role_filter?: string;
      search?: string;
      registered_from?: string;
      registered_to?: string;
   };
   protectedUserId?: number | null;
}

const Index = (props: Props) => {
   const [sorting, setSorting] = React.useState<SortingState>([]);
   const { translate } = props;
   const { dashboard } = translate;
   const page = usePage<SharedData>();
   const urlParams = getQueryParams(page.url);
   const activeRoleFilter = (urlParams['role_filter'] as string) ?? props.filters.role_filter ?? 'all';
   const canExport = activeRoleFilter === 'external' || activeRoleFilter === 'internal_employee';

   const text = (value: string | undefined, fallback: string) => value?.trim() || fallback;

   const table = useReactTable({
      data: props.users.data,
      columns: TableColumn(translate, props.protectedUserId),
      onSortingChange: setSorting,
      getCoreRowModel: getCoreRowModel(),
      getSortedRowModel: getSortedRowModel(),
      getFilteredRowModel: getFilteredRowModel(),
      state: { sorting },
   });

   return (
      <>
         <Head title={text(dashboard.user_management, 'User Management')} />

         <div className="space-y-6">
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
               <div>
                  <h1 className="text-xl font-semibold">{text(dashboard.user_management, 'User Management')}</h1>
                  <p className="text-muted-foreground mt-1 max-w-3xl text-sm">
                     {text(
                        dashboard.all_users_description,
                        'Manage admins, internal employees, external learners, and trainers. The primary admin account is protected from deletion.',
                     )}
                  </p>
               </div>

               <CreateForm />
            </div>

            <RoleStats roleCounts={props.roleCounts} roleFilters={props.roleFilters} routeName="users.index" />

            <Card>
               <RegistrationDateFilter
                  routeName="users.index"
                  labels={{
                     registeredFrom: text(dashboard.registered_from, 'Registered from'),
                     registeredTo: text(dashboard.registered_to, 'Registered to'),
                     today: text(dashboard.date_preset_today, 'Today'),
                     last7Days: text(dashboard.date_preset_last_7_days, 'Last 7 days'),
                     thisMonth: text(dashboard.date_preset_this_month, 'This month'),
                     clearDates: text(dashboard.clear_date_filter, 'Clear dates'),
                  }}
               />

               <TableFilter
                  data={props.users}
                  title={text(dashboard.all_users, 'All Users')}
                  globalSearch={true}
                  tablePageSizes={[10, 15, 20, 25]}
                  routeName="users.index"
                  exportPath={canExport ? 'users.export' : undefined}
               />

               <Table className={cn('border-border border-y', stickyTableClass)}>
                  <TableHeader table={table} tableHeadClass="px-6" />

                  <TableBody>
                     {table.getRowModel().rows.map((row) => (
                        <TableRow key={row.id} className={stickyDataRowClass} data-state={row.getIsSelected() && 'selected'}>
                           {row.getVisibleCells().map((cell) => (
                              <TableCell key={cell.id} className={cn('px-6', columnCellClassName(cell.column.columnDef.meta))}>
                                 {flexRender(cell.column.columnDef.cell, cell.getContext())}
                              </TableCell>
                           ))}
                        </TableRow>
                     ))}
                  </TableBody>
               </Table>

               {table.getRowModel().rows.length <= 0 && (
                  <p className="border-border w-full border-b px-6 py-10 text-center">{dashboard.no_results_found}</p>
               )}

               <TableFooter className="p-5 sm:p-7" routeName="users.index" paginationInfo={props.users} />
            </Card>
         </div>
      </>
   );
};

Index.layout = (page: ReactNode) => <DashboardLayout children={page} />;

export default Index;
