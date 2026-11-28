export type SiteStatus =
    | 'draft'
    | 'needs_input'
    | 'ready'
    | 'generating'
    | 'generated'
    | 'published';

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

export type FactStatus = 'confirmed' | 'unverified' | 'conflict' | 'rejected';

export type FactSourceRef = {
    id: number;
    label: string;
    type: SiteSourceType;
    url: string | null;
    file_url: string | null;
};

export type SiteFact = {
    id: number;
    field: string;
    value: string;
    status: FactStatus;
    note: string | null;
    sources: FactSourceRef[];
};

export type FactFieldGroup = {
    field: string;
    label: string;
    single: boolean;
    has_conflict: boolean;
    question: string | null;
    facts: SiteFact[];
};

export type ReviewSummary = {
    confirmed: number;
    unverified: number;
    conflict: number;
    rejected: number;
};

export type SectionStatus = 'draft' | 'needs_attention';

export type GeneratedSection = {
    id: number;
    key: string;
    title: string;
    status: SectionStatus;
    notes_count: number;
    preview: string;
};

export type SectionDetail = {
    id: number;
    key: string;
    title: string;
    status: SectionStatus;
    version: number;
};

export type SectionField = {
    path: string;
    label: string;
    value: string;
    multiline: boolean;
    max: number;
    required: boolean;
};

export type SectionGuardNote = {
    field: string;
    text: string;
    reason: string;
};
