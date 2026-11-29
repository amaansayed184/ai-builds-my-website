import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    FileText,
    Link2,
    type LucideIcon,
    Loader2,
    Search,
    StickyNote,
} from 'lucide-react';
import { useEffect } from 'react';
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
import type {
    GeneratedSection,
    SiteDetail,
    SiteSource,
    SiteSourceType,
} from '@/types';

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

type StepState = 'done' | 'active' | 'waiting';

/** A group of sources counts as finished once none of them is still pending. */
function readState(sources: SiteSource[]): StepState {
    if (sources.length === 0) {
        return 'done';
    }

    return sources.every(
        (source) =>
            source.fetch_status === 'ok' ||
            source.fetch_status === 'blocked' ||
            source.fetch_status === 'failed',
    )
        ? 'done'
        : 'active';
}

/**
 * The reading checklist. Every row is decided by the real status coming back
 * from the server, never by a timer.
 */
function ProcessingSteps({
    steps,
}: {
    steps: { label: string; state: StepState }[];
}) {
    return (
        <ol className="grid gap-2.5 rounded-xl border border-dashed p-4 text-sm">
            {steps.map((step) => (
                <li key={step.label} className="flex items-center gap-3">
                    {step.state === 'done' ? (
                        <Check className="size-4 text-emerald-600 dark:text-emerald-400" />
                    ) : step.state === 'active' ? (
                        <Loader2 className="size-4 animate-spin text-muted-foreground" />
                    ) : (
                        <span className="size-4 rounded-full border border-dashed" />
                    )}
                    <span
                        className={
                            step.state === 'waiting'
                                ? 'text-muted-foreground'
                                : ''
                        }
                    >
                        {step.label}
                    </span>
                </li>
            ))}
        </ol>
    );
}

export default function ShowSite({
    site,
    sources,
    sections,
    reading,
    building,
    generation_error: generationError,
    facts_count: factsCount,
    ai_configured: aiConfigured,
    published_url: publishedUrl,
}: {
    site: SiteDetail;
    sources: SiteSource[];
    sections: GeneratedSection[];
    reading: boolean;
    building: boolean;
    generation_error: string | null;
    facts_count: number;
    ai_configured: boolean;
    published_url: string | null;
}) {
    const busy = reading || building;

    // While the queue works, ask the server for fresh rows.
    useEffect(() => {
        if (!busy) {
            return;
        }

        const interval = setInterval(() => {
            router.reload({
                only: [
                    'site',
                    'sources',
                    'sections',
                    'reading',
                    'building',
                    'generation_error',
                    'facts_count',
                    'published_url',
                ],
            });
        }, 2000);

        return () => clearInterval(interval);
    }, [busy]);

    const readableSources = sources.filter(
        (source) => source.type !== 'search',
    );
    const hasRead = sources.some(
        (source) =>
            source.fetch_status === 'ok' ||
            source.fetch_status === 'blocked' ||
            source.fetch_status === 'failed',
    );

    const readingSteps: { label: string; state: StepState }[] = [
        {
            label: 'Reading files',
            state: readState(
                sources.filter((source) => source.type === 'file'),
            ),
        },
        {
            label: 'Checking links',
            state: readState(
                sources.filter((source) => source.type === 'link'),
            ),
        },
        {
            label: 'Searching the web',
            state: readState(
                sources.filter((source) => source.type === 'search'),
            ),
        },
        {
            label: 'Verifying facts',
            state: factsCount > 0 ? 'done' : reading ? 'active' : 'waiting',
        },
    ];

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

                {(reading || (factsCount > 0 && sections.length === 0)) && (
                    <ProcessingSteps steps={readingSteps} />
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Your site</CardTitle>
                        <CardDescription>
                            The words are written from the facts you confirmed.
                            Contact details are copied from those facts, never
                            written by the AI.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {generationError && (
                            <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                                {generationError}
                            </p>
                        )}

                        {building && (
                            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                <Loader2 className="size-4 animate-spin" />
                                Writing your site…
                            </p>
                        )}

                        {sections.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                No pages yet. Review and confirm your facts,
                                then we write the site.
                            </p>
                        ) : (
                            <ul className="space-y-2">
                                {sections.map((section) => (
                                    <li
                                        key={section.id}
                                        className="rounded-lg border p-3"
                                    >
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-sm font-medium">
                                                {section.title}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className="text-xs"
                                            >
                                                {section.status ===
                                                'needs_attention'
                                                    ? 'Check this text'
                                                    : 'Draft'}
                                            </Badge>
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="ghost"
                                                className="ml-auto"
                                            >
                                                <Link
                                                    href={`/sites/${site.id}/sections/${section.id}`}
                                                >
                                                    Edit
                                                </Link>
                                            </Button>
                                        </div>
                                        {section.preview && (
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {section.preview}
                                            </p>
                                        )}
                                        {section.notes_count > 0 && (
                                            <p className="mt-1 text-xs text-amber-700 dark:text-amber-400">
                                                {section.notes_count}{' '}
                                                {section.notes_count === 1
                                                    ? 'sentence was'
                                                    : 'sentences were'}{' '}
                                                removed because the facts do not
                                                support them.
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}

                        <div className="flex flex-wrap items-center gap-3">
                            {site.status === 'ready' && (
                                <Button
                                    onClick={() =>
                                        router.post(
                                            `/sites/${site.id}/generate`,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                    disabled={building || !aiConfigured}
                                >
                                    {sections.length > 0
                                        ? 'Build again'
                                        : 'Build my site'}
                                </Button>
                            )}
                            {sections.length > 0 && !building && (
                                <Button asChild variant="outline">
                                    <Link href={`/sites/${site.id}/review`}>
                                        Back to the facts
                                    </Link>
                                </Button>
                            )}
                            {!aiConfigured && (
                                <p className="text-xs text-amber-700 dark:text-amber-400">
                                    Writing a site needs a GEMINI_API_KEY in
                                    .env.
                                </p>
                            )}
                        </div>

                        <div className="space-y-3 rounded-lg border border-dashed p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-sm font-medium">
                                    Public page
                                </span>
                                <Badge variant="outline" className="text-xs">
                                    {site.status === 'published'
                                        ? 'Live'
                                        : 'Not published'}
                                </Badge>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {site.status === 'published'
                                    ? 'Anyone with the link can read this page. It shows your sections and your confirmed facts, nothing else.'
                                    : 'Publishing puts these sections on a public link. Contact details are read from your confirmed facts each time the page loads, so nothing unconfirmed is ever shown.'}
                            </p>
                            <div className="flex flex-wrap items-center gap-3">
                                {publishedUrl && (
                                    <Button asChild variant="outline">
                                        <a
                                            href={publishedUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            Open your site
                                        </a>
                                    </Button>
                                )}
                                {site.status === 'published' ? (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            router.post(
                                                `/sites/${site.id}/unpublish`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Unpublish
                                    </Button>
                                ) : (
                                    <Button
                                        onClick={() =>
                                            router.post(
                                                `/sites/${site.id}/publish`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                        disabled={
                                            building || sections.length === 0
                                        }
                                    >
                                        Publish
                                    </Button>
                                )}
                                {sections.length === 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Build the site first.
                                    </p>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>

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
                                                        'pending' && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-transparent bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-300"
                                                        >
                                                            <Loader2 className="size-3 animate-spin" />
                                                            Reading
                                                        </Badge>
                                                    )}
                                                    {source.fetch_status ===
                                                        'ok' && (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-transparent bg-emerald-100 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-300"
                                                        >
                                                            Read
                                                        </Badge>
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
                        <CardTitle>Read my sources</CardTitle>
                        <CardDescription>
                            We read your files and links, search the web for
                            this business, and pull out the facts we find. It
                            runs in the background, so this page does not have
                            to wait.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                onClick={() =>
                                    router.post(
                                        `/sites/${site.id}/read`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                                disabled={
                                    reading || readableSources.length === 0
                                }
                            >
                                {reading
                                    ? 'Reading…'
                                    : hasRead
                                      ? 'Read again'
                                      : 'Read my sources'}
                            </Button>
                            {readableSources.length === 0 && (
                                <p className="text-xs text-muted-foreground">
                                    Add a file, link or note first.
                                </p>
                            )}
                            {!reading && factsCount > 0 && (
                                <Button asChild variant="outline">
                                    <Link href={`/sites/${site.id}/review`}>
                                        Review what we found
                                    </Link>
                                </Button>
                            )}
                            {!reading && factsCount > 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {factsCount}{' '}
                                    {factsCount === 1 ? 'fact' : 'facts'} found
                                    so far. Nothing reaches your site until you
                                    confirm it.
                                </p>
                            )}
                        </div>

                        {!aiConfigured && (
                            <p className="text-xs text-amber-700 dark:text-amber-400">
                                Web search and image reading need a
                                GEMINI_API_KEY in .env. Text files, PDFs, Word
                                documents and links work without it.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
