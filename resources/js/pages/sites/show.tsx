import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    FileText,
    Link2,
    type LucideIcon,
    Search,
    StickyNote,
} from 'lucide-react';
import SiteStatusBadge from '@/components/site-status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import type { SiteDetail, SiteSource, SiteSourceType } from '@/types';

const sourceIcons: Record<SiteSourceType, LucideIcon> = {
    file: FileText,
    link: Link2,
    search: Search,
    user: StickyNote,
};

function formatSize(bytes: number | null): string {
    if (!bytes) {
        return 'unknown size';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function sourceTitle(source: SiteSource): string {
    return (
        source.label ?? source.original_name ?? source.url ?? 'Untitled source'
    );
}

function sourceDetails(source: SiteSource): string {
    switch (source.type) {
        case 'file':
            return `${source.mime_type ?? 'file'} · ${formatSize(source.size)}`;
        case 'link':
            return source.url ?? 'No URL';
        case 'user':
            return 'Typed by you';
        case 'search':
            return 'Web search result';
    }
}

export default function ShowSite({
    site,
    sources,
}: {
    site: SiteDetail;
    sources: SiteSource[];
}) {
    return (
        <>
            <Head title={site.name} />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="space-y-3">
                    <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className="-ml-2 text-muted-foreground"
                    >
                        <Link href={dashboard()}>
                            <ArrowLeft className="size-4" />
                            My sites
                        </Link>
                    </Button>

                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {site.name}
                        </h1>
                        <SiteStatusBadge status={site.status} />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {site.city}
                        {site.created_at
                            ? ` · added ${new Date(site.created_at).toLocaleDateString()}`
                            : ''}
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>What we have so far</CardTitle>
                        <CardDescription>
                            Every fact we keep is tied to one of these sources.
                            Nothing is shown on your site until it is confirmed.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {sources.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                                No sources yet. You can add files, links and
                                notes when you create a site.
                            </p>
                        ) : (
                            <ul className="space-y-2">
                                {sources.map((source) => {
                                    const Icon = sourceIcons[source.type];
                                    const title = sourceTitle(source);
                                    const href = source.file_url ?? source.url;

                                    return (
                                        <li
                                            key={source.id}
                                            className="flex items-start gap-3 rounded-lg border p-3"
                                        >
                                            <Icon className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                            <div className="min-w-0 flex-1 space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    {href ? (
                                                        <a
                                                            href={href}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="truncate text-sm font-medium hover:underline"
                                                        >
                                                            {title}
                                                        </a>
                                                    ) : (
                                                        <span className="truncate text-sm font-medium">
                                                            {title}
                                                        </span>
                                                    )}
                                                    {source.fetch_status ===
                                                        'blocked' && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-transparent bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-300"
                                                        >
                                                            Blocked
                                                        </Badge>
                                                    )}
                                                    {source.fetch_status ===
                                                        'failed' && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-transparent bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-300"
                                                        >
                                                            Could not read
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {sourceDetails(source)}
                                                </p>
                                                {source.fail_reason && (
                                                    <p className="text-xs text-amber-700 dark:text-amber-400">
                                                        {source.fail_reason}
                                                    </p>
                                                )}
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Next step</CardTitle>
                        <CardDescription>
                            Reading these sources and searching the web for this
                            business happens on the queue, so this page does not
                            have to wait.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-center gap-3">
                        <Button disabled>Read my sources</Button>
                        <p className="text-xs text-muted-foreground">
                            Coming in the next step of the build.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
