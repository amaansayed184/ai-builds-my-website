import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { SiteStatus } from '@/types';

const styles: Record<SiteStatus, { label: string; className: string }> = {
    draft: {
        label: 'Draft',
        className:
            'bg-neutral-100 text-neutral-700 dark:bg-neutral-800 dark:text-neutral-200',
    },
    needs_input: {
        label: 'Needs your input',
        className:
            'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-300',
    },
    ready: {
        label: 'Ready to build',
        className:
            'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-300',
    },
    generating: {
        label: 'Writing your site',
        className:
            'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-300',
    },
    generated: {
        label: 'Built',
        className:
            'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-300',
    },
    published: {
        label: 'Published',
        className:
            'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-300',
    },
};

export default function SiteStatusBadge({
    status,
    className,
}: {
    status: SiteStatus;
    className?: string;
}) {
    const style = styles[status];

    return (
        <Badge
            variant="outline"
            className={cn('border-transparent', style.className, className)}
        >
            {style.label}
        </Badge>
    );
}
