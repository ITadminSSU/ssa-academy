import { stickyLeadCell, stickyLeadHead, stickyNameAfterOneCell, stickyNameAfterOneHead } from '@/components/table/sticky-name-column';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { ColumnDef } from '@tanstack/react-table';
import { format, isFuture, isPast, parseISO } from 'date-fns';
import { Copy, Eye, Pencil, Trash2 } from 'lucide-react';
import CouponForm from './coupon-form';
import CouponUsagesModal from './coupon-usages-modal';

const textOn = (hex: string) => {
   const normalized = hex.replace('#', '');
   if (normalized.length !== 6) return '#ffffff';
   const red = Number.parseInt(normalized.slice(0, 2), 16);
   const green = Number.parseInt(normalized.slice(2, 4), 16);
   const blue = Number.parseInt(normalized.slice(4, 6), 16);
   return (red * 299 + green * 587 + blue * 114) / 1000 >= 160 ? '#1e293b' : '#ffffff';
};

interface CouponTableColumnsProps {
   courses: Course[];
   labels: Array<{ id: number; name: string; color: string }>;
   onDelete: (id: number) => void;
}

const CouponTableColumns = ({ courses, labels, onDelete }: CouponTableColumnsProps): ColumnDef<CourseCoupon>[] => {
   const getCouponStatus = (coupon: CourseCoupon) => {
      if (!coupon.is_active) return { label: 'Inactive', variant: 'secondary' as const };
      if (coupon.valid_to && isPast(parseISO(coupon.valid_to))) return { label: 'Expired', variant: 'destructive' as const };
      if (coupon.valid_from && isFuture(parseISO(coupon.valid_from))) return { label: 'Scheduled', variant: 'secondary' as const };
      if (coupon.usage_limit && coupon.used_count >= coupon.usage_limit) return { label: 'Used Up', variant: 'destructive' as const };
      return { label: 'Active', variant: 'default' as const };
   };

   const copyCouponCode = (code: string) => {
      navigator.clipboard.writeText(code);
      alert('Coupon code copied to clipboard!');
   };

   return [
      {
         id: 'select',
         header: ({ table }) => (
            <Checkbox
               checked={table.getIsAllPageRowsSelected() || (table.getIsSomePageRowsSelected() && 'indeterminate')}
               onCheckedChange={(value) => table.toggleAllPageRowsSelected(!!value)}
               aria-label="Select all"
            />
         ),
         cell: ({ row }) => (
            <Checkbox checked={row.getIsSelected()} onCheckedChange={(value) => row.toggleSelected(!!value)} aria-label="Select row" />
         ),
         enableSorting: false,
         meta: { headClassName: stickyLeadHead, cellClassName: stickyLeadCell },
      },
      {
         accessorKey: 'code',
         header: 'Coupon Code',
         cell: ({ row }) => (
            <div className="flex min-w-0 flex-wrap items-center gap-2">
               <code className="bg-muted min-w-0 rounded px-2 py-1 font-bold break-all">{row.original.code}</code>
               <Button variant="ghost" size="icon" className="h-6 w-6" onClick={() => copyCouponCode(row.original.code)}>
                  <Copy className="h-3 w-3" />
               </Button>
            </div>
         ),
         meta: { headClassName: stickyNameAfterOneHead, cellClassName: stickyNameAfterOneCell },
      },
      {
         accessorKey: 'discount',
         header: 'Discount',
         cell: ({ row }) => (
            <Badge variant="outline">
               {row.original.discount_type === 'percentage' ? `${row.original.discount}% OFF` : `$${row.original.discount} OFF`}
            </Badge>
         ),
      },
      {
         accessorKey: 'course',
         header: 'Course',
         cell: ({ row }) =>
            row.original.course ? (
               <div className="flex flex-col gap-1">
                  <span className="font-medium">{row.original.course.title}</span>
                  {row.original.show_on_catalog ? (
                     <Badge variant="secondary" className="w-fit">
                        On catalog card
                     </Badge>
                  ) : null}
               </div>
            ) : (
               <span className="text-primary font-medium">Global Coupon</span>
            ),
      },
      {
         accessorKey: 'assigned_emails',
         header: 'Allowed emails',
         cell: ({ row }) => {
            const seen = new Set<string>();
            const emails = [...(row.original.assigned_emails ?? []), row.original.assigned_email]
               .map((email) => (typeof email === 'string' ? email.trim() : ''))
               .filter((email) => {
                  const key = email.toLowerCase();
                  if (!email || seen.has(key)) {
                     return false;
                  }
                  seen.add(key);
                  return true;
               });

            return emails.length > 0 ? (
               <div className="max-w-56 space-y-0.5 text-xs break-all">{emails.join(', ')}</div>
            ) : (
               <span className="text-muted-foreground">Any student</span>
            );
         },
      },
      {
         accessorKey: 'usage',
         header: 'Usage',
         cell: ({ row }) => {
            const limit = row.original.usage_limit;
            const used = row.original.used_count ?? 0;

            return limit != null && limit > 0 ? (
               <span>
                  {used} / {limit}
               </span>
            ) : (
               <span>{used} used</span>
            );
         },
      },
      {
         accessorKey: 'valid_from',
         header: 'Valid From',
         cell: ({ row }) => (row.original.valid_from ? format(parseISO(row.original.valid_from), 'MMM dd, yyyy HH:mm') : '-'),
      },
      {
         accessorKey: 'valid_to',
         header: 'Valid To',
         cell: ({ row }) => (row.original.valid_to ? format(parseISO(row.original.valid_to), 'MMM dd, yyyy HH:mm') : '-'),
      },
      {
         id: 'category',
         header: 'Category',
         cell: ({ row }) =>
            row.original.label ? (
               <span
                  className="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold"
                  style={{ backgroundColor: row.original.label.color, color: textOn(row.original.label.color) }}
               >
                  {row.original.label.name}
               </span>
            ) : null,
      },
      {
         accessorKey: 'status',
         header: 'Status',
         cell: ({ row }) => {
            const status = getCouponStatus(row.original);
            return <Badge variant={status.variant}>{status.label}</Badge>;
         },
      },
      {
         id: 'actions',
         header: () => <p className="pr-4 text-end">Actions</p>,
         cell: ({ row }) => {
            const coupon = row.original;

            return (
               <div className="flex items-center justify-end gap-1 py-2 pr-4">
                  <CouponUsagesModal
                     coupon={coupon}
                     handler={
                        <Button size="icon" variant="ghost" className="h-8 w-8" title="View usages">
                           <Eye className="h-4 w-4" />
                        </Button>
                     }
                  />
                  <CouponForm
                     title="Edit Coupon"
                     coupon={coupon}
                     courses={courses}
                     labels={labels}
                     handler={
                        <Button size="icon" variant="secondary" className="h-8 w-8" title="Edit">
                           <Pencil className="h-4 w-4" />
                        </Button>
                     }
                  />
                  <Button
                     size="icon"
                     variant="ghost"
                     className="text-destructive hover:text-destructive h-8 w-8"
                     title="Delete"
                     onClick={() => onDelete(coupon.id)}
                  >
                     <Trash2 className="h-4 w-4" />
                  </Button>
               </div>
            );
         },
      },
   ];
};

export default CouponTableColumns;
