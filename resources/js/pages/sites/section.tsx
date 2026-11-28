import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CircleAlert, Loader2 } from 'lucide-react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import SiteStatusBadge from '@/components/site-status-badge';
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
    SectionDetail,
    SectionField,
    SectionGuardNote,
    SiteDetail,
} from '@/types';

const textareaClass =
    'min-h-28 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50';

const detailLabels: Record<string, string> = {
    business_name: 'Business name',
    phone: 'Phone',
    email: 'Email',
    address: 'Address',
    city: 'City',
    hours: 'Opening hours',
    social: 'Social pages',
};

function detailValue(value: unknown): string | null {
    if (typeof value === 'string') {
        return value.trim() === '' ? null : value;
    }

    if (Array.isArray(value)) {
        const parts = value.filter(
            (item): item is string => typeof item === 'string',
        );

        return parts.length > 0 ? parts.join(', ') : null;
    }

    return null;
}

export default function EditSection({
    site,
    section,
    fields,
    notes,
    details,
    building,
    ai_configured: aiConfigured,
    facts_ready: factsReady,
}: {
    site: SiteDetail;
    section: SectionDetail;
    fields: SectionField[];
    notes: SectionGuardNote[];
    details: Record<string, unknown>;
    building: boolean;
    ai_configured: boolean;
    facts_ready: boolean;
}) {
    const { data, setData, patch, processing, errors } = useForm<{
        fields: Record<string, string>;
    }>({
        fields: Object.fromEntries(
            fields.map((field) => [field.path, field.value]),
        ),
    });

    // A finished rewrite sends new fields; keep the form in step with them.
    useEffect(() => {
        setData(
            'fields',
            Object.fromEntries(
                fields.map((field) => [field.path, field.value]),
            ),
        );
    }, [fields, setData]);

    useEffect(() => {
        if (!building) {
            return;
        }

        const interval = setInterval(() => {
            router.reload({
                only: ['section', 'fields', 'notes', 'building', 'details'],
            });
        }, 2000);

        return () => clearInterval(interval);
    }, [building]);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        patch(`/sites/${site.id}/sections/${section.id}`, {
            preserveScroll: true,
        });
    }

    const fieldErrors = errors as Record<string, string | undefined>;
    const detailRows = Object.entries(details)
        .map(([key, value]) => ({
            key,
            label: detailLabels[key] ?? key,
            value: detailValue(value),
        }))
        .filter(
            (row): row is { key: string; label: string; value: string } =>
                row.value !== null,
        );

    return (
        <>
            <Head title={`Edit ${section.title} · ${site.name}`} />
            <div className="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-6 p-4 md:p-6">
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
                            {section.title}
                        </h1>
                        <SiteStatusBadge status={site.status} />
                        <span className="text-xs text-muted-foreground">
                            Version {section.version}
                        </span>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Edit the words yourself, or ask for a fresh version of
                        just this section. Your own edits are kept as a new
                        version every time.
                    </p>
                </div>

                <form onSubmit={submit} className="flex flex-col gap-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                The text
                            </CardTitle>
                            <CardDescription>
                                Each save adds a version, so earlier wording is
                                never lost.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            {fields.map((field) => (
                                <div key={field.path} className="grid gap-2">
                                    <Label htmlFor={field.path}>
                                        {field.label}
                                    </Label>
                                    {field.multiline ? (
                                        <textarea
                                            id={field.path}
                                            className={textareaClass}
                                            maxLength={field.max}
                                            value={
                                                data.fields[field.path] ?? ''
                                            }
                                            onChange={(event) =>
                                                setData('fields', {
                                                    ...data.fields,
                                                    [field.path]:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    ) : (
                                        <Input
                                            id={field.path}
                                            maxLength={field.max}
                                            value={
                                                data.fields[field.path] ?? ''
                                            }
                                            onChange={(event) =>
                                                setData('fields', {
                                                    ...data.fields,
                                                    [field.path]:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    )}
                                    <InputError
                                        message={
                                            fieldErrors[`fields.${field.path}`]
                                        }
                                    />
                                </div>
                            ))}

                            <div className="flex justify-end">
                                <Button type="submit" disabled={processing}>
                                    Save this section
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </form>

                {notes.length > 0 && (
                    <Card className="border-amber-300 dark:border-amber-500/40">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <CircleAlert className="size-4" />
                                What we removed
                            </CardTitle>
                            <CardDescription>
                                The latest AI text had sentences the confirmed
                                facts do not support.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            {notes.map((note, index) => (
                                <p
                                    key={`${note.field}-${index}`}
                                    className="text-muted-foreground"
                                >
                                    “{note.text}” — {note.reason}.
                                </p>
                            ))}
                        </CardContent>
                    </Card>
                )}

                {detailRows.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Contact details
                            </CardTitle>
                            <CardDescription>
                                Copied from the facts you confirmed, so they
                                cannot drift from your page.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            {detailRows.map((row) => (
                                <p key={row.key}>
                                    <span className="text-muted-foreground">
                                        {row.label}:{' '}
                                    </span>
                                    {row.value}
                                </p>
                            ))}
                            <Button asChild variant="link" className="px-0">
                                <Link href={`/sites/${site.id}/review`}>
                                    Change these in the facts
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Rewrite just this section
                        </CardTitle>
                        <CardDescription>
                            The AI writes a fresh version from your confirmed
                            facts. The fact guard checks it, and every other
                            section stays exactly as it is.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={building || !aiConfigured || !factsReady}
                            onClick={() =>
                                router.post(
                                    `/sites/${site.id}/sections/${section.id}/regenerate`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {building && (
                                <Loader2 className="size-4 animate-spin" />
                            )}
                            {building ? 'Rewriting…' : 'Write a new version'}
                        </Button>
                        {!aiConfigured && (
                            <p className="text-xs text-amber-700 dark:text-amber-400">
                                Rewriting needs a GEMINI_API_KEY in .env.
                            </p>
                        )}
                        {aiConfigured && !factsReady && (
                            <p className="text-xs text-amber-700 dark:text-amber-400">
                                Settle the facts that are still in conflict or
                                unconfirmed first.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

EditSection.layout = {
    breadcrumbs: [
        {
            title: 'My sites',
            href: dashboard(),
        },
        {
            title: 'Edit section',
            href: '#',
        },
    ],
};
