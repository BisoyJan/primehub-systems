import { LoadingOverlay } from '@/components/LoadingOverlay';
import { PageHeader } from '@/components/PageHeader';
import { useFlashMessage, usePageLoading, usePageMeta } from '@/hooks';
import { usePermission } from '@/hooks/useAuthorization';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { create, index, manage, review } from '@/routes/knowledge-base';
import { index as taxonomy } from '@/routes/knowledge-base/taxonomy';
import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Section = 'browse' | 'bookmarks' | 'manage' | 'review' | 'taxonomy';

function activeSection(url: string): Section | null {
    const [path, query = ''] = url.split('?');
    const segments = path.replace(/^\/knowledge-base\/?/, '').split('/');
    if (path === '/knowledge-base' || path === '/knowledge-base/') {
        return new URLSearchParams(query).get('bookmarks') === '1'
            ? 'bookmarks'
            : 'browse';
    }
    if (['manage', 'create'].includes(segments[0])) {
        return 'manage';
    }
    if (segments[0] === 'review') {
        return 'review';
    }
    if (segments[0] === 'taxonomy') {
        return 'taxonomy';
    }
    if (segments[0] === 'articles') {
        return segments.length > 2 ? 'manage' : 'browse';
    }
    return null;
}

export default function KnowledgeBaseLayout({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: ReactNode;
}) {
    const { breadcrumbs } = usePageMeta({
        title,
        breadcrumbs: [{ title: 'Knowledge Base', href: index().url }],
    });
    const { can } = usePermission();
    const loading = usePageLoading();
    useFlashMessage();
    const current = activeSection(usePage().url);
    const linkProps = (section: Section) => ({
        'aria-current': current === section ? ('page' as const) : undefined,
        className: cn(
            'rounded-sm text-sm underline-offset-8 transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring',
            current === section
                ? 'font-semibold text-foreground underline decoration-2'
                : 'text-muted-foreground hover:underline',
        ),
    });
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <main className="relative min-w-0 space-y-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={description}
                    createLink={
                        can('knowledge_base.create') ? create().url : undefined
                    }
                    createLabel="Write article"
                />
                <nav
                    aria-label="Knowledge Base"
                    className="flex flex-wrap gap-x-6 gap-y-3 border-b pb-4"
                >
                    <Link href={index()} {...linkProps('browse')}>
                        Browse articles
                    </Link>
                    <Link
                        href={index({ query: { bookmarks: 1 } })}
                        {...linkProps('bookmarks')}
                    >
                        My bookmarks
                    </Link>
                    {can('knowledge_base.create') && (
                        <Link href={manage()} {...linkProps('manage')}>
                            Manage articles
                        </Link>
                    )}
                    {can('knowledge_base.approve') && (
                        <Link href={review()} {...linkProps('review')}>
                            Review queue
                        </Link>
                    )}
                    {can('knowledge_base.manage_taxonomy') && (
                        <Link href={taxonomy()} {...linkProps('taxonomy')}>
                            Categories & tags
                        </Link>
                    )}
                </nav>
                <LoadingOverlay isLoading={loading} />
                {children}
            </main>
        </AppLayout>
    );
}
