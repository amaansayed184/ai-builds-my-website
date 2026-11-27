import { Head, Link } from '@inertiajs/react';
import { Globe, Plus } from 'lucide-react';
import Heading from '@/components/heading';
import SiteStatusBadge from '@/components/site-status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { dashboard } from '@/routes';
import { create, show } from '@/routes/sites';
import type { Site } from '@/types';

function formatDate(value: string | null): string {
    if (!value) {
        return 'just now';
    }

    return new Date(value).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function SitesIndex({ sites }: { sites: Site[] }) {
    return (
        <>
            <Head title="My sites" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="My sites"
                        description="Tell us about a business and we build its website from facts we can check."
                    />
                    <Button asChild>
                        <Link href={create()}>
                            <Plus className="size-4" />
                            New site
                        </Link>
                    </Button>
                </div>

                {sites.length === 0 ? (
                    <Card className="border-dashed">
                        <CardContent className="flex flex-col items-center gap-4 py-16 text-center">
                            <Globe className="size-10 text-muted-foreground" />
                            <div className="space-y-1">
                                <p className="font-medium">No sites yet</p>
                                <p className="mx-auto max-w-sm text-sm text-muted-foreground">
                                    Start with a business name and city. Files,
                                    links and notes are optional.
                                </p>
                            </div>
                            <Button asChild variant="outline">
                                <Link href={create()}>Add your first site</Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {sites.map((site) => (
                            <Link
                                key={site.id}
                                href={show(site.id)}
                                className="group"
                            >
                                <Card className="h-full transition-colors group-hover:border-neutral-400 dark:group-hover:border-neutral-600">
                                    <CardHeader>
                                        <div className="flex items-start justify-between gap-3">
                                            <CardTitle className="text-base">
                                                {site.name}
                                            </CardTitle>
                                            <SiteStatusBadge
                                                status={site.status}
                                            />
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {site.city}
                                        </p>
                                    </CardHeader>
                                    <CardContent className="text-xs text-muted-foreground">
                                        {site.sources_count}{' '}
                                        {site.sources_count === 1
                                            ? 'source'
                                            : 'sources'}{' '}
                                        · added {formatDate(site.created_at)}
                                    </CardContent>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

SitesIndex.layout = {
    breadcrumbs: [
        {
            title: 'My sites',
            href: dashboard(),
        },
    ],
};
