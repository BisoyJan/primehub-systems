import type { PaginationLink } from '@/components/pagination-nav';

export interface Taxon {
    id: number;
    name: string;
    is_active?: boolean;
}
export interface Attachment {
    id: number;
    name: string;
    mime_type: string;
    size: number;
    url: string;
    download_url: string;
}
export interface Revision {
    id: number;
    number: number;
    title: string;
    summary: string | null;
    body: string;
    type: string;
    category_id: number | null;
    category_name: string | null;
    tags: Taxon[];
    attachments: Attachment[];
    status: 'draft' | 'pending' | 'approved' | 'rejected' | 'withdrawn';
    review_reason: string | null;
    created_at: string;
    reviewed_at: string | null;
    author: string;
    reviewer: string | null;
}
export interface ArticleSummary {
    id: number;
    revision_id: number;
    title: string;
    summary: string | null;
    type: string;
    category_name: string | null;
    tags: Taxon[];
    status: Revision['status'];
    published_at: string | null;
    archived: boolean;
    bookmarked: boolean;
    restricted: boolean;
}
export interface Audience {
    restricted: boolean;
    roles: string[];
    user_ids: number[];
}
export interface AudienceRole {
    name: string;
    count: number;
}
export interface AudienceUser {
    id: number;
    name: string;
    role: string;
}
export interface Paginated<T> {
    data: T[];
    links: PaginationLink[];
    total: number;
}
export const articleTypes: Record<string, string> = {
    faq: 'FAQ',
    how_to: 'How-to guide',
    troubleshooting: 'Troubleshooting',
    documentation: 'Documentation',
};
