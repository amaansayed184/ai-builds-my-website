export type SiteStatus = 'draft' | 'needs_input' | 'ready' | 'published';

export type Site = {
    id: number;
    name: string;
    city: string;
    status: SiteStatus;
    sources_count: number;
    created_at: string | null;
};

export type SiteDetail = Omit<Site, 'sources_count'>;

export type SiteSourceType = 'file' | 'link' | 'search' | 'user';

export type SourceFetchStatus = 'pending' | 'ok' | 'blocked' | 'failed';

export type SiteSource = {
    id: number;
    type: SiteSourceType;
    label: string | null;
    url: string | null;
    original_name: string | null;
    mime_type: string | null;
    size: number | null;
    fetch_status: SourceFetchStatus | null;
    fail_reason: string | null;
    file_url: string | null;
};
