import KnowledgeBaseLayout from '@/components/knowledge-base/Layout';
import StatusBadge from '@/components/knowledge-base/StatusBadge';
import PaginationNav from '@/components/pagination-nav';
import { Badge } from '@/components/ui/badge';
import { manage } from '@/routes/knowledge-base';
import { show } from '@/routes/knowledge-base/revisions';
import type { ArticleSummary, Paginated } from '@/types/knowledge-base';
import { Link } from '@inertiajs/react';

export default function Manage({
    articles,
    archived,
    reviewQueue,
}: {
    articles: Paginated<ArticleSummary>;
    archived: boolean;
    reviewQueue: boolean;
}) {
    return (
        <KnowledgeBaseLayout
            title={reviewQueue ? 'Review queue' : 'Manage articles'}
            description={
                reviewQueue
                    ? 'Review the submitted revision before publishing it.'
                    : 'Your drafts, submissions, and published guides.'
            }
        >
            {!reviewQueue && (
                <div className="flex gap-4 text-sm">
                    <Link
                        href={manage()}
                        className={
                            !archived
                                ? 'font-semibold underline underline-offset-4'
                                : 'hover:underline'
                        }
                    >
                        Active
                    </Link>
                    <Link
                        href={manage({ query: { archived: 1 } })}
                        className={
                            archived
                                ? 'font-semibold underline underline-offset-4'
                                : 'hover:underline'
                        }
                    >
                        Archived
                    </Link>
                </div>
            )}
            {articles.data.length === 0 ? (
                <p className="rounded-lg border border-dashed p-8 text-center text-muted-foreground">
                    {reviewQueue
                        ? 'No articles are awaiting review.'
                        : archived
                          ? 'No archived articles.'
                          : 'No articles to manage yet. Start with Write article.'}
                </p>
            ) : (
                <div className="divide-y border-y">
                    {articles.data.map((article) => (
                        <div
                            key={article.id}
                            className="flex flex-col gap-2 py-4 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <Link
                                className="font-medium underline-offset-4 hover:underline"
                                href={show([article.id, article.revision_id])}
                            >
                                {article.title}
                            </Link>
                            <div className="flex shrink-0 gap-2">
                                <StatusBadge status={article.status} />
                                {article.restricted && (
                                    <Badge
                                        variant="outline"
                                        className="rounded-full px-2.5"
                                    >
                                        Selected readers only
                                    </Badge>
                                )}
                                {article.archived && (
                                    <Badge
                                        variant="secondary"
                                        className="rounded-full px-2.5"
                                    >
                                        Archived
                                    </Badge>
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            )}
            <PaginationNav links={articles.links} />
        </KnowledgeBaseLayout>
    );
}
