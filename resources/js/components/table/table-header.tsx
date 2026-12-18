import { TableHeader as DataTableHeader, TableHead, TableRow } from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { Table as ReactTable, flexRender } from '@tanstack/react-table';

const metaString = (meta: unknown, key: 'className' | 'headClassName' | 'cellClassName') => {
   if (!meta || typeof meta !== 'object' || !(key in meta)) {
      return undefined;
   }

   const value = (meta as Record<string, unknown>)[key];

   return typeof value === 'string' ? value : undefined;
};

export const columnClassName = (meta: unknown) => metaString(meta, 'className');

export const columnHeadClassName = (meta: unknown) => cn(columnClassName(meta), metaString(meta, 'headClassName'));

export const columnCellClassName = (meta: unknown) => cn(columnClassName(meta), metaString(meta, 'cellClassName'));

interface Props {
   table: ReactTable<any>;
   className?: string;
   tableHeadClass?: string;
}

const TableHeader = (props: Props) => {
   const { table, className, tableHeadClass } = props;

   return (
      <DataTableHeader className={className}>
         {table.getHeaderGroups().map((headerGroup) => (
            <TableRow key={headerGroup.id}>
               {headerGroup.headers.map((header) => {
                  return (
                     <TableHead key={header.id} className={cn(tableHeadClass, columnHeadClassName(header.column.columnDef.meta))}>
                        {header.isPlaceholder ? null : flexRender(header.column.columnDef.header, header.getContext())}
                     </TableHead>
                  );
               })}
            </TableRow>
         ))}
      </DataTableHeader>
   );
};

export default TableHeader;
