import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
import { Spinner } from '@/components/ui/spinner';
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

const textareaClass =
    'min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50';

export default function CreateSite() {
    const { data, setData, post, processing, errors } = useForm<IntakeForm>({
        name: '',
        city: '',
        website: '',
        links: '',
        notes: '',
        files: [],
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(store.url(), { forceFormData: true });
    }

    const fileError =
        errors.files ??
        Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1];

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
                    <Heading
                        title="New site"
                        description="We only write what you tell us or what we can check. Anything missing becomes a question for you."
                    />
                </div>

                <form onSubmit={submit} className="flex flex-col gap-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>The business</CardTitle>
                            <CardDescription>
                                The name and city let us tell this business
                                apart from others with the same name.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-5">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Business name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    value={data.name}
                                    onChange={(event) =>
                                        setData('name', event.target.value)
                                    }
                                    placeholder="Blue Bottle Coffee"
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="city">City</Label>
                                <Input
                                    id="city"
                                    name="city"
                                    value={data.city}
                                    onChange={(event) =>
                                        setData('city', event.target.value)
                                    }
                                    placeholder="Amman"
                                    required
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
                                    name="website"
                                    type="url"
                                    value={data.website}
                                    onChange={(event) =>
                                        setData('website', event.target.value)
                                    }
                                    placeholder="https://example.com"
                                />
                                <InputError message={errors.website} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>What we can read</CardTitle>
                            <CardDescription>
                                Upload a menu, a PDF, a price list or photos, or
                                paste links. Notes you type here count as
                                confirmed by you.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-5">
                            <div className="grid gap-2">
                                <Label htmlFor="files">
                                    Files{' '}
                                    <span className="text-muted-foreground">
                                        (up to 5, 10 MB each)
                                    </span>
                                </Label>
                                <Input
                                    id="files"
                                    name="files"
                                    type="file"
                                    multiple
                                    accept=".pdf,.txt,.csv,.doc,.docx,.jpg,.jpeg,.png,.webp"
                                    onChange={(event) =>
                                        setData(
                                            'files',
                                            Array.from(
                                                event.target.files ?? [],
                                            ),
                                        )
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    PDF, text, CSV, Word documents and images.
                                    Files stay private; only you can open them.
                                </p>
                                {data.files.length > 0 && (
                                    <ul className="space-y-1 text-xs text-muted-foreground">
                                        {data.files.map((file) => (
                                            <li
                                                key={`${file.name}-${file.size}`}
                                            >
                                                {file.name}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <InputError message={fileError} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="links">
                                    Links{' '}
                                    <span className="text-muted-foreground">
                                        (optional, one per line)
                                    </span>
                                </Label>
                                <textarea
                                    id="links"
                                    name="links"
                                    className={textareaClass}
                                    value={data.links}
                                    onChange={(event) =>
                                        setData('links', event.target.value)
                                    }
                                    placeholder={
                                        'https://instagram.com/yourbusiness\nhttps://yourbusiness.com/about'
                                    }
                                />
                                <InputError message={errors.links} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="notes">
                                    Notes{' '}
                                    <span className="text-muted-foreground">
                                        (optional)
                                    </span>
                                </Label>
                                <textarea
                                    id="notes"
                                    name="notes"
                                    className={textareaClass}
                                    value={data.notes}
                                    onChange={(event) =>
                                        setData('notes', event.target.value)
                                    }
                                    placeholder="Opening hours, phone number, what makes the place special..."
                                />
                                <InputError message={errors.notes} />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button asChild variant="ghost" type="button">
                            <Link href={dashboard()}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Create site
                        </Button>
                    </div>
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
