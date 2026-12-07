import KnowledgeBaseLayout from '@/components/knowledge-base/Layout';
import StatusBadge from '@/components/knowledge-base/StatusBadge';
import PaginationNav from '@/components/pagination-nav';
import { show } from '@/routes/knowledge-base/revisions';
import type { Paginated, Revision } from '@/types/knowledge-base';
import { Link } from '@inertiajs/react';

export default function History({
    articleId,
    revisions,
}: {
    articleId: number;
    revisions: Paginated<Revision>;
}) {
    return (
        <KnowledgeBaseLayout
            title="Revision history"
            description="Saved snapshots are preserved. Restore a snapshot to create a new draft."
        >
            <ol className="max-w-4xl divide-y border-y">
                {revisions.data.map((revision) => (
                    <li key={revision.id} className="space-y-2 py-4">
                        <div className="flex flex-wrap items-center gap-3">
                            <Link
                                href={show([articleId, revision.id])}
                                className="font-medium underline-offset-4 hover:underline"
                            >
                                Revision {revision.number}: {revision.title}
                            </Link>
                            <StatusBadge status={revision.status} />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {revision.author} -{' '}
                            {new Date(revision.created_at).toLocaleString()}
                        </p>
                        {revision.review_reason && (
                            <p className="text-sm">
                                Review: {revision.review_reason}
                            </p>
                        )}
                    </li>
                ))}
            </ol>
            <PaginationNav links={revisions.links} />
        </KnowledgeBaseLayout>
    );
}
