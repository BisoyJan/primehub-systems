import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { Revision } from '@/types/knowledge-base';

const statuses: Record<
    Revision['status'],
    { label: string; className: string }
> = {
    draft: {
        label: 'Draft',
        className:
            'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200',
    },
    pending: {
        label: 'Pending review',
        className:
            'border-amber-300 bg-amber-100 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-300',
    },
    approved: {
        label: 'Approved',
        className:
            'border-emerald-300 bg-emerald-100 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    },
    rejected: {
        label: 'Rejected',
        className:
            'border-red-300 bg-red-100 text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-300',
    },
    withdrawn: {
        label: 'Withdrawn',
        className:
            'border-zinc-300 bg-zinc-100 text-zinc-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400',
    },
};

export default function StatusBadge({
    status,
    className,
}: {
    status: Revision['status'];
    className?: string;
}) {
    const { label, className: colors } = statuses[status];

    return (
        <Badge
            variant="outline"
            className={cn('gap-1.5 rounded-full px-2.5', colors, className)}
        >
            <span
                aria-hidden="true"
                className="size-1.5 rounded-full bg-current"
            />
            {label}
        </Badge>
    );
}
