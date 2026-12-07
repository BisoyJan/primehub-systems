import InputError from '@/components/input-error';
import KnowledgeBaseLayout from '@/components/knowledge-base/Layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/knowledge-base/taxonomy';
import type { Taxon } from '@/types/knowledge-base';
import { useForm } from '@inertiajs/react';

export default function Taxonomy({
    categories,
    tags,
}: {
    categories: Taxon[];
    tags: Taxon[];
}) {
    return (
        <KnowledgeBaseLayout
            title="Categories & tags"
            description="Deactivate unused labels instead of deleting history. Renaming a label does not rewrite saved revisions."
        >
            <div className="grid gap-10 xl:grid-cols-2">
                {(
                    [
                        {
                            kind: 'categories',
                            title: 'Categories',
                            items: categories,
                        },
                        { kind: 'tags', title: 'Tags', items: tags },
                    ] as const
                ).map(({ kind, title, items }) => (
                    <section key={kind} className="min-w-0 space-y-4">
                        <h2 className="text-lg font-semibold">{title}</h2>
                        <TaxonomyForm kind={kind} />
                        {items.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No {kind} yet.
                            </p>
                        )}
                        <div className="divide-y border-t">
                            {items.map((item) => (
                                <TaxonomyForm
                                    key={item.id}
                                    kind={kind}
                                    item={item}
                                />
                            ))}
                        </div>
                    </section>
                ))}
            </div>
        </KnowledgeBaseLayout>
    );
}

function TaxonomyForm({
    kind,
    item,
}: {
    kind: 'categories' | 'tags';
    item?: Taxon;
}) {
    const form = useForm({
        name: item?.name ?? '',
        is_active: item?.is_active ?? true,
    });
    return (
        <form
            className="space-y-2 py-3"
            onSubmit={(event) => {
                event.preventDefault();
                if (item)
                    form.put(update([kind, item.id]).url, {
                        preserveScroll: true,
                    });
                else
                    form.post(store(kind).url, {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
            }}
        >
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                <Input
                    required
                    maxLength={100}
                    aria-label={`${item ? 'Rename' : 'New'} ${kind === 'tags' ? 'tag' : 'category'}`}
                    placeholder={kind === 'tags' ? 'Tag name' : 'Category name'}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                {item && (
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_active}
                            onChange={(e) =>
                                form.setData('is_active', e.target.checked)
                            }
                        />
                        Active
                    </label>
                )}
                <Button
                    type="submit"
                    variant={item ? 'outline' : 'default'}
                    disabled={form.processing}
                >
                    {item ? 'Save' : 'Add'}
                </Button>
            </div>
            <InputError message={form.errors.name} />
            <InputError message={form.errors.is_active} />
        </form>
    );
}
