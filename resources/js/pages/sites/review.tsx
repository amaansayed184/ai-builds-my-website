import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, CircleAlert, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import type {
    FactFieldGroup,
    FactStatus,
    ReviewSummary,
    SiteDetail,
    SiteFact,
} from '@/types';

const statusStyles: Record<FactStatus, { label: string; className: string }> = {
    confirmed: {
        label: 'Confirmed by you',
        className:
            'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-300',
    },
    unverified: {
        label: 'Found, not checked',
        className:
            'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-300',
    },
    conflict: {
        label: 'Sources disagree',
        className:
            'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-300',
    },
    rejected: {
        label: 'Not used',
        className:
            'bg-neutral-100 text-neutral-700 dark:bg-neutral-800 dark:text-neutral-200',
    },
};

function FactStatusBadge({ status }: { status: FactStatus }) {
    const style = statusStyles[status];

    return (
        <Badge
            variant="outline"
            className={`border-transparent ${style.className}`}
        >
            {style.label}
        </Badge>
    );
}

function FactSources({ fact }: { fact: SiteFact }) {
    if (fact.sources.length === 0) {
        return <span>Typed by you</span>;
    }

    return (
        <>
            {fact.sources.map((source, index) => {
                const href = source.file_url ?? source.url;

                return (
                    <span key={source.id}>
                        {index > 0 && ' · '}
                        {href ? (
                            <a
                                href={href}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="underline underline-offset-2 hover:text-foreground"
                            >
                                {source.label}
                            </a>
                        ) : (
                            source.label
                        )}
                    </span>
                );
            })}
        </>
    );
}

function FactRow({ siteId, fact }: { siteId: number; fact: SiteFact }) {
    function decide(status: 'confirmed' | 'rejected') {
        router.patch(
            `/sites/${siteId}/facts/${fact.id}`,
            { status },
            { preserveScroll: true },
        );
    }

    return (
        <div className="flex flex-col gap-2 rounded-lg border p-3 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    <p className="text-sm font-medium break-words">
                        {fact.value}
                    </p>
                    <FactStatusBadge status={fact.status} />
                </div>
                <p className="text-xs text-muted-foreground">
                    From: <FactSources fact={fact} />
                </p>
                {fact.note && fact.note !== 'Typed by you' && (
                    <p className="text-xs text-muted-foreground italic">
                        “{fact.note}”
                    </p>
                )}
            </div>
            <div className="flex shrink-0 gap-2">
                {fact.status !== 'confirmed' && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => decide('confirmed')}
                    >
                        <Check className="size-4" />
                        Confirm
                    </Button>
                )}
                {fact.status !== 'rejected' && (
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        className="text-muted-foreground"
                        onClick={() => decide('rejected')}
                    >
                        <X className="size-4" />
                        Not this
                    </Button>
                )}
            </div>
        </div>
    );
}

function AddValueForm({
    siteId,
    group,
}: {
    siteId: number;
    group: FactFieldGroup;
}) {
    const [value, setValue] = useState('');

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (value.trim() === '') {
            return;
        }

        router.post(
            `/sites/${siteId}/facts`,
            { field: group.field, value: value.trim() },
            {
                preserveScroll: true,
                onSuccess: () => setValue(''),
            },
        );
    }

    return (
        <form
            onSubmit={submit}
            className="flex flex-col gap-2 sm:flex-row sm:items-end"
        >
            <div className="grid flex-1 gap-1">
                <Label htmlFor={`add-${group.field}`} className="text-xs">
                    {group.facts.length > 0
                        ? 'Something different? Type it yourself'
                        : `Add your ${group.label.toLowerCase()}`}
                </Label>
                <Input
                    id={`add-${group.field}`}
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                    placeholder={
                        group.single ? 'One value' : 'One item per entry'
                    }
                    maxLength={500}
                />
            </div>
            <Button type="submit" size="sm" variant="secondary">
                Add as confirmed
            </Button>
        </form>
    );
}

export default function ReviewFacts({
    site,
    fields,
    rejected,
    summary,
    gate,
}: {
    site: SiteDetail;
    fields: FactFieldGroup[];
    rejected: SiteFact[];
    summary: ReviewSummary;
    gate: { ready: boolean; blockers: string[] };
}) {
    return (
        <>
            <Head title={`Review · ${site.name}`} />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="space-y-3">
                    <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className="-ml-2 text-muted-foreground"
                    >
                        <Link href={`/sites/${site.id}`}>
                            <ArrowLeft className="size-4" />
                            {site.name}
                        </Link>
                    </Button>

                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Check what we found
                        </h1>
                        <SiteStatusBadge status={site.status} />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Every value below came from something you gave us or
                        from the web. Only what you confirm will appear on your
                        site. Nothing here is guessed.
                    </p>
                </div>

                <div className="flex flex-wrap gap-2 text-xs">
                    <Badge variant="outline">
                        {summary.confirmed} confirmed
                    </Badge>
                    <Badge variant="outline">
                        {summary.unverified} waiting for you
                    </Badge>
                    <Badge variant="outline">
                        {summary.conflict} in conflict
                    </Badge>
                </div>

                {!gate.ready && (
                    <Card className="border-amber-300 bg-amber-50 dark:border-amber-500/40 dark:bg-amber-500/10">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <CircleAlert className="size-4" />
                                Before we write your site
                            </CardTitle>
                            <CardDescription>
                                {gate.blockers.join(' ')}
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

                {fields.map((group) => (
                    <Card
                        key={group.field}
                        className={
                            group.has_conflict
                                ? 'border-red-300 dark:border-red-500/40'
                                : undefined
                        }
                    >
                        <CardHeader>
                            <CardTitle className="flex flex-wrap items-center gap-2 text-base">
                                {group.label}
                                {group.has_conflict && (
                                    <Badge
                                        variant="outline"
                                        className="border-transparent bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-300"
                                    >
                                        Pick one
                                    </Badge>
                                )}
                            </CardTitle>
                            {group.question && (
                                <CardDescription className="text-amber-700 dark:text-amber-400">
                                    {group.question}
                                </CardDescription>
                            )}
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {group.facts.length === 0 ? (
                                <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                                    We could not find this. Add it if you want
                                    it on your site.
                                </p>
                            ) : (
                                <div className="space-y-2">
                                    {group.facts.map((fact) => (
                                        <FactRow
                                            key={fact.id}
                                            siteId={site.id}
                                            fact={fact}
                                        />
                                    ))}
                                </div>
                            )}

                            {group.facts.length > 0 && !group.single && (
                                <p className="text-xs text-muted-foreground">
                                    Several values are fine for this field.
                                </p>
                            )}

                            <AddValueForm siteId={site.id} group={group} />
                        </CardContent>
                    </Card>
                ))}

                {rejected.length > 0 && (
                    <details className="rounded-lg border p-4">
                        <summary className="cursor-pointer text-sm font-medium">
                            Not used ({rejected.length})
                        </summary>
                        <div className="mt-3 space-y-2">
                            {rejected.map((fact) => (
                                <div
                                    key={fact.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted/40 p-2"
                                >
                                    <div className="text-xs text-muted-foreground">
                                        <span className="text-foreground">
                                            {fact.value}
                                        </span>
                                        {' · '}
                                        {fact.field.replaceAll('_', ' ')}
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            router.patch(
                                                `/sites/${site.id}/facts/${fact.id}`,
                                                { status: 'confirmed' },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Use this instead
                                    </Button>
                                </div>
                            ))}
                        </div>
                    </details>
                )}

                <Card>
                    <CardContent className="flex flex-col gap-3 pt-6">
                        <div className="flex flex-wrap gap-2">
                            {summary.unverified > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            `/sites/${site.id}/facts/confirm-all`,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Confirm everything not checked
                                </Button>
                            )}
                            <Button
                                type="button"
                                disabled={!gate.ready}
                                onClick={() =>
                                    router.post(
                                        `/sites/${site.id}/review/complete`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Looks right — build my site
                            </Button>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {gate.ready
                                ? 'Everything important is confirmed. The next step writes your pages from these facts only.'
                                : 'Conflicts and unchecked facts have to be settled first.'}
                        </p>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ReviewFacts.layout = {
    breadcrumbs: [
        {
            title: 'My sites',
            href: dashboard(),
        },
        {
            title: 'Review',
            href: '#',
        },
    ],
};
