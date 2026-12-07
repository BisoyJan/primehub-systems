import KnowledgeBaseLayout from '@/components/knowledge-base/Layout';
import PaginationNav from '@/components/pagination-nav';
import { SearchBar } from '@/components/SearchBar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/knowledge-base';
import type { ArticleSummary, Paginated, Taxon } from '@/types/knowledge-base';
import { Link, router } from '@inertiajs/react';
import { Bookmark, BookOpen, Lock } from 'lucide-react';
import { useState } from 'react';

interface Filters {
    search?: string;
    category_id?: number;
    tag_id?: number;
    type?: string;
    bookmarks?: string | number;
}
export default function Index({
    articles,
    filters,
    categories,
    tags,
    types,
}: {
    articles: Paginated<ArticleSummary>;
    filters: Filters;
    categories: Taxon[];
    tags: Taxon[];
    types: Record<string, string>;
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const bookmarked = Boolean(Number(filters.bookmarks));
    const apply = (changes: Record<string, string | number | null>) =>
        router.get(
            index().url,
            { ...filters, ...changes },
            { preserveState: true, preserveScroll: true },
        );
    const selectClass =
        'h-10 min-w-0 rounded-md border bg-background px-3 text-sm focus-visible:outline-2 focus-visible:outline-ring';
    return (
        <KnowledgeBaseLayout
            title={bookmarked ? 'My bookmarks' : 'Knowledge Base'}
            description="Find answers, follow a guide, and get back to work."
        >
            <section aria-label="Find articles" className="max-w-4xl space-y-4">
                <SearchBar
                    value={search}
                    onChange={setSearch}
                    onSubmit={(event) => {
                        event.preventDefault();
                        apply({ search });
                    }}
                    placeholder="Search articles, troubleshooting, and FAQs"
                />
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <select
                        aria-label="Category"
                        className={selectClass}
                        value={filters.category_id ?? ''}
                        onChange={(e) =>
                            apply({ category_id: e.target.value || null })
                        }
                    >
                        <option value="">All categories</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Article type"
                        className={selectClass}
                        value={filters.type ?? ''}
                        onChange={(e) =>
                            apply({ type: e.target.value || null })
                        }
                    >
                        <option value="">All article types</option>
                        {Object.entries(types).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Tag"
                        className={selectClass}
                        value={filters.tag_id ?? ''}
                        onChange={(e) =>
                            apply({ tag_id: e.target.value || null })
                        }
                    >
                        <option value="">All tags</option>
                        {tags.map((tag) => (
                            <option key={tag.id} value={tag.id}>
                                {tag.name}
                            </option>
                        ))}
                    </select>
                    <Button
                        variant="outline"
                        onClick={() => {
                            setSearch('');
                            router.get(
                                index().url,
                                bookmarked ? { bookmarks: 1 } : {},
                            );
                        }}
                    >
                        Clear filters
                    </Button>
                </div>
            </section>
            <section aria-label="Article results" className="max-w-4xl">
                <p
                    className="mb-3 text-sm text-muted-foreground"
                    aria-live="polite"
                >
                    {articles.total}{' '}
                    {articles.total === 1 ? 'article' : 'articles'}
                </p>
                {articles.data.length === 0 ? (
                    <div className="space-y-3 rounded-lg border border-dashed px-6 py-12 text-center">
                        <BookOpen
                            className="mx-auto size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h3 className="font-medium">
                            {filters.search ||
                            filters.category_id ||
                            filters.tag_id ||
                            filters.type
                                ? 'No matching articles'
                                : bookmarked
                                  ? 'No bookmarks yet'
                                  : 'No published articles yet'}
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            {bookmarked
                                ? 'Bookmark published articles to find them here.'
                                : 'Try a different search or check back when a guide has been published.'}
                        </p>
                    </div>
                ) : (
                    <div className="divide-y border-y">
                        {articles.data.map((article) => (
                            <article
                                key={article.id}
                                className="space-y-2 py-5"
                            >
                                <div className="flex items-start justify-between gap-4">
                                    <Link
                                        href={show(article.id)}
                                        className="text-xl font-semibold tracking-tight underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-ring sm:text-2xl"
                                    >
                                        {article.title}
                                    </Link>
                                    {article.bookmarked && (
                                        <Bookmark
                                            className="mt-1.5 size-5 shrink-0"
                                            aria-label="Bookmarked"
                                        />
                                    )}
                                </div>
                                {article.summary && (
                                    <p className="text-base leading-7 text-muted-foreground">
                                        {article.summary}
                                    </p>
                                )}
                                <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                    <span>{types[article.type]}</span>
                                    {article.category_name && (
                                        <span>- {article.category_name}</span>
                                    )}
                                    {article.tags.map((tag) => (
                                        <Badge key={tag.id} variant="secondary">
                                            {tag.name}
                                        </Badge>
                                    ))}
                                    {article.restricted && (
                                        <Badge
                                            variant="outline"
                                            className="gap-1"
                                        >
                                            <Lock
                                                className="size-3"
                                                aria-hidden="true"
                                            />
                                            Selected readers only
                                        </Badge>
                                    )}
                                </div>
                            </article>
                        ))}
                    </div>
                )}
                <PaginationNav links={articles.links} />
            </section>
        </KnowledgeBaseLayout>
    );
}
