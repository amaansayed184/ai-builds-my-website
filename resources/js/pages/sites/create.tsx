import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    FileText,
    Image as ImageIcon,
    UploadCloud,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { DragEvent, FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { store } from '@/routes/sites';

type IntakeForm = {
    name: string;
    city: string;
    website: string;
    links: string;
    notes: string;
    files: File[];
};

const steps = [
    { title: 'Business', hint: 'Name and city' },
    { title: 'Links', hint: 'Website and socials' },
    { title: 'Files', hint: 'PDFs, menus, photos' },
    { title: 'Notes', hint: 'Anything else' },
] as const;

const MAX_FILES = 5;
const MAX_FILE_BYTES = 10 * 1024 * 1024;
const MAX_TOTAL_BYTES = 40 * 1024 * 1024;

function totalBytes(files: File[]): number {
    return files.reduce((sum, file) => sum + file.size, 0);
}

const textareaClass =
    'min-h-28 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50';

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

type UploadLimits = {
    // Bytes; 0 means the php.ini setting is unlimited.
    file: number;
    request: number;
};

export default function CreateSite({
    uploadLimits,
}: {
    uploadLimits: UploadLimits;
}) {
    const { data, setData, post, processing, errors } = useForm<IntakeForm>({
        name: '',
        city: '',
        website: '',
        links: '',
        notes: '',
        files: [],
    });

    const [step, setStep] = useState(0);
    const [dragging, setDragging] = useState(false);
    const [fileProblem, setFileProblem] = useState<string | null>(null);
    // PHP's own limits can be lower than what we advertise (a stock install
    // allows 2 MB per file and 8 MB per request), and a request over its limit
    // is thrown away before Laravel runs. Use whichever limit is smaller.
    const fileCap =
        uploadLimits.file > 0
            ? Math.min(MAX_FILE_BYTES, uploadLimits.file)
            : MAX_FILE_BYTES;
    const totalCap =
        uploadLimits.request > 0
            ? Math.min(MAX_TOTAL_BYTES, uploadLimits.request)
            : MAX_TOTAL_BYTES;
    const stepTop = useRef<HTMLDivElement>(null);

    // Image previews are object URLs, so they must be released when the list changes.
    const previews = useMemo(() => {
        const map = new Map<File, string>();

        data.files.forEach((file) => {
            if (file.type.startsWith('image/')) {
                map.set(file, URL.createObjectURL(file));
            }
        });

        return map;
    }, [data.files]);

    useEffect(() => {
        return () => {
            previews.forEach((url) => URL.revokeObjectURL(url));
        };
    }, [previews]);

    const businessReady = data.name.trim() !== '' && data.city.trim() !== '';

    function addFiles(incoming: File[]) {
        const next = [...data.files];
        const refused: string[] = [];

        for (const file of incoming) {
            const alreadyAdded = next.some(
                (kept) => kept.name === file.name && kept.size === file.size,
            );

            if (alreadyAdded) {
                continue;
            }

            if (next.length >= MAX_FILES) {
                refused.push(`${file.name} (only ${MAX_FILES} files)`);

                continue;
            }

            if (file.size > fileCap) {
                refused.push(
                    `${file.name} is ${formatSize(file.size)}, the limit is ${formatSize(fileCap)}`,
                );

                continue;
            }

            if (totalBytes(next) + file.size > totalCap) {
                refused.push(
                    `${file.name} would take the upload over ${formatSize(totalCap)} in total`,
                );

                continue;
            }

            next.push(file);
        }

        setData('files', next);
        setFileProblem(
            refused.length > 0 ? `Not added: ${refused.join('; ')}.` : null,
        );
    }

    function onDrop(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();
        setDragging(false);
        addFiles(Array.from(event.dataTransfer.files));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!businessReady) {
            setStep(0);
            stepTop.current?.focus();

            return;
        }

        post(store.url(), { forceFormData: true });
    }

    function goTo(next: number) {
        setStep(next);
        stepTop.current?.focus();
    }

    const fileError =
        errors.files ??
        Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1];

    const lastStep = step === steps.length - 1;

    return (
        <>
            <Head title="New site" />
            <div className="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-6 p-4 md:p-6">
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
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            New site
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            We only write what you tell us or what we can check.
                            Anything missing becomes a question for you.
                        </p>
                    </div>
                </div>

                <ol
                    className="grid grid-cols-4 gap-2"
                    aria-label="Intake steps"
                >
                    {steps.map((item, index) => (
                        <li key={item.title}>
                            <button
                                type="button"
                                onClick={() => goTo(index)}
                                aria-current={
                                    index === step ? 'step' : undefined
                                }
                                className="group w-full text-left focus-visible:outline-none"
                            >
                                <span
                                    className={cn(
                                        'block h-1 rounded-full transition-colors',
                                        index <= step
                                            ? 'bg-foreground'
                                            : 'bg-border',
                                    )}
                                />
                                <span
                                    className={cn(
                                        'mt-2 block text-xs font-medium transition-colors group-focus-visible:ring-2 group-focus-visible:ring-ring',
                                        index === step
                                            ? 'text-foreground'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {index + 1}. {item.title}
                                </span>
                                <span className="hidden text-[11px] text-muted-foreground sm:block">
                                    {item.hint}
                                </span>
                            </button>
                        </li>
                    ))}
                </ol>

                <form onSubmit={submit} className="flex flex-1 flex-col gap-6">
                    <div
                        ref={stepTop}
                        tabIndex={-1}
                        className="rounded-2xl border bg-card p-5 shadow-xs outline-none md:p-6"
                    >
                        {step === 0 && (
                            <div className="grid gap-5">
                                <div>
                                    <h2 className="text-base font-medium">
                                        The business
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        The name and city let us tell this
                                        business apart from others with the same
                                        name.
                                    </p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="name">Business name</Label>
                                    <Input
                                        id="name"
                                        value={data.name}
                                        onChange={(event) =>
                                            setData('name', event.target.value)
                                        }
                                        placeholder="Blue Bottle Coffee"
                                        autoFocus
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="city">City</Label>
                                    <Input
                                        id="city"
                                        value={data.city}
                                        onChange={(event) =>
                                            setData('city', event.target.value)
                                        }
                                        placeholder="Amman"
                                    />
                                    <InputError message={errors.city} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="website">
                                        Website{' '}
                                        <span className="text-muted-foreground">
                                            (optional)
                                        </span>
                                    </Label>
                                    <Input
                                        id="website"
                                        type="url"
                                        value={data.website}
                                        onChange={(event) =>
                                            setData(
                                                'website',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="https://example.com"
                                    />
                                    <InputError message={errors.website} />
                                </div>
                            </div>
                        )}

                        {step === 1 && (
                            <div className="grid gap-5">
                                <div>
                                    <h2 className="text-base font-medium">
                                        Links we can read
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Instagram, a menu page, an about page.
                                        Pages behind a login are reported as
                                        blocked, never guessed.
                                    </p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="links">
                                        Links, one per line
                                    </Label>
                                    <textarea
                                        id="links"
                                        className={textareaClass}
                                        value={data.links}
                                        onChange={(event) =>
                                            setData('links', event.target.value)
                                        }
                                        placeholder={
                                            'https://instagram.com/yourbusiness\nhttps://yourbusiness.com/about'
                                        }
                                        autoFocus
                                    />
                                    <InputError message={errors.links} />
                                </div>
                            </div>
                        )}

                        {step === 2 && (
                            <div className="grid gap-5">
                                <div>
                                    <h2 className="text-base font-medium">
                                        Files
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Up to {MAX_FILES} files,{' '}
                                        {formatSize(fileCap)} each and{' '}
                                        {formatSize(totalCap)} in total: PDF,
                                        text, CSV, Word documents and photos.
                                        They stay private.
                                    </p>
                                </div>

                                <div
                                    onDragOver={(event) => {
                                        event.preventDefault();
                                        setDragging(true);
                                    }}
                                    onDragLeave={() => setDragging(false)}
                                    onDrop={onDrop}
                                    className={cn(
                                        'rounded-xl border border-dashed p-6 text-center transition-colors',
                                        dragging
                                            ? 'border-foreground bg-accent/40'
                                            : 'border-input',
                                    )}
                                >
                                    <UploadCloud className="mx-auto size-6 text-muted-foreground" />
                                    <p className="mt-3 text-sm">
                                        Drop files here, or{' '}
                                        <label
                                            htmlFor="files"
                                            className="cursor-pointer font-medium underline underline-offset-4 focus-within:ring-2 focus-within:ring-ring"
                                        >
                                            choose them
                                        </label>
                                    </p>
                                    <input
                                        id="files"
                                        type="file"
                                        multiple
                                        className="sr-only"
                                        accept=".pdf,.txt,.csv,.doc,.docx,.jpg,.jpeg,.png,.webp"
                                        onChange={(event) =>
                                            addFiles(
                                                Array.from(
                                                    event.target.files ?? [],
                                                ),
                                            )
                                        }
                                    />
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {data.files.length} of {MAX_FILES} added
                                        {data.files.length > 0 &&
                                            ` · ${formatSize(totalBytes(data.files))}`}
                                    </p>
                                </div>

                                {fileProblem && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {fileProblem}
                                    </p>
                                )}

                                {data.files.length > 0 && (
                                    <ul className="grid gap-2">
                                        {data.files.map((file) => (
                                            <li
                                                key={`${file.name}-${file.size}`}
                                                className="flex items-center gap-3 rounded-lg border p-2"
                                            >
                                                {previews.get(file) ? (
                                                    <img
                                                        src={previews.get(file)}
                                                        alt=""
                                                        width={40}
                                                        height={40}
                                                        className="size-10 rounded object-cover"
                                                    />
                                                ) : (
                                                    <span className="flex size-10 items-center justify-center rounded bg-muted">
                                                        {file.type.startsWith(
                                                            'image/',
                                                        ) ? (
                                                            <ImageIcon className="size-4 text-muted-foreground" />
                                                        ) : (
                                                            <FileText className="size-4 text-muted-foreground" />
                                                        )}
                                                    </span>
                                                )}
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm">
                                                        {file.name}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {formatSize(file.size)}
                                                    </span>
                                                </span>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    aria-label={`Remove ${file.name}`}
                                                    onClick={() =>
                                                        setData(
                                                            'files',
                                                            data.files.filter(
                                                                (kept) =>
                                                                    kept !==
                                                                    file,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <X className="size-4" />
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                )}

                                <InputError message={fileError} />
                            </div>
                        )}

                        {step === 3 && (
                            <div className="grid gap-5">
                                <div>
                                    <h2 className="text-base font-medium">
                                        Notes
                                    </h2>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Anything you type here counts as
                                        confirmed by you: hours, phone numbers,
                                        what makes the place special.
                                    </p>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="notes">Your notes</Label>
                                    <textarea
                                        id="notes"
                                        className={textareaClass}
                                        value={data.notes}
                                        onChange={(event) =>
                                            setData('notes', event.target.value)
                                        }
                                        placeholder="Open Saturday to Thursday, 8am to 6pm. Phone 079 123 4567."
                                        autoFocus
                                    />
                                    <InputError message={errors.notes} />
                                </div>

                                <dl className="grid gap-1 rounded-lg bg-muted/50 p-4 text-sm">
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-muted-foreground">
                                            Business
                                        </dt>
                                        <dd className="truncate text-right">
                                            {data.name || '—'}
                                            {data.city ? `, ${data.city}` : ''}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-muted-foreground">
                                            Links
                                        </dt>
                                        <dd>
                                            {data.links.trim() === ''
                                                ? 'none'
                                                : data.links
                                                      .split('\n')
                                                      .filter(Boolean).length}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-muted-foreground">
                                            Files
                                        </dt>
                                        <dd>{data.files.length}</dd>
                                    </div>
                                </dl>
                            </div>
                        )}
                    </div>

                    <div className="flex items-center justify-between gap-3">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => goTo(step - 1)}
                            disabled={step === 0}
                        >
                            Back
                        </Button>

                        <div className="flex items-center gap-3">
                            <Button asChild variant="ghost" type="button">
                                <Link href={dashboard()}>Cancel</Link>
                            </Button>

                            {lastStep ? (
                                <Button
                                    type="submit"
                                    disabled={processing || !businessReady}
                                >
                                    {processing && <Spinner />}
                                    Create site
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    onClick={() => goTo(step + 1)}
                                    disabled={step === 0 && !businessReady}
                                >
                                    Next
                                    <ArrowRight className="size-4" />
                                </Button>
                            )}
                        </div>
                    </div>

                    {lastStep && businessReady && (
                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                            <Check className="size-3.5" />
                            Next we read your sources, then you confirm every
                            fact before anything is written.
                        </p>
                    )}
                </form>
            </div>
        </>
    );
}

CreateSite.layout = {
    breadcrumbs: [
        {
            title: 'My sites',
            href: dashboard(),
        },
        {
            title: 'New site',
            href: '/sites/create',
        },
    ],
};
