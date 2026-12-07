import { RichTextarea } from '@/components/coaching/RichTextarea';
import InputError from '@/components/input-error';
import AudiencePicker from '@/components/knowledge-base/AudiencePicker';
import KnowledgeBaseLayout from '@/components/knowledge-base/Layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/knowledge-base';
import { show as revisionShow } from '@/routes/knowledge-base/revisions';
import type {
    Audience,
    AudienceRole,
    AudienceUser,
    Revision,
    Taxon,
} from '@/types/knowledge-base';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface Props {
    articleId: number | null;
    revision: Revision | null;
    categories: Taxon[];
    tags: Taxon[];
    types: Record<string, string>;
    audience: Audience;
    audienceRoles: AudienceRole[];
    audienceUsers: AudienceUser[];
}
export default function Editor(props: Props) {
    const revisionKey = props.revision?.id ?? 'new';
    const hasErrors = Object.keys(usePage().props.errors).length > 0;
    const [formKey, setFormKey] = useState(revisionKey);

    // A rejected save can return someone else's newer revision. Remounting
    // then would discard the author's edits and the error explaining why.
    if (!hasErrors && formKey !== revisionKey) {
        setFormKey(revisionKey);
    }

    return <ArticleEditor key={formKey} {...props} />;
}

function ArticleEditor({
    articleId,
    revision,
    categories,
    tags,
    types,
    audience,
    audienceRoles,
    audienceUsers,
}: Props) {
    const form = useForm({
        base_revision_id: revision?.id ?? null,
        title: revision?.title ?? '',
        summary: revision?.summary ?? '',
        body: revision?.body ?? '',
        type: revision?.type ?? 'how_to',
        category_id: revision?.category_id ?? '',
        tag_ids: revision?.tags.map((tag) => tag.id) ?? [],
        retained_attachment_ids:
            revision?.attachments.map((file) => file.id) ?? [],
        attachments: [] as File[],
        is_restricted: audience.restricted,
        audience_roles: audience.roles,
        audience_user_ids: audience.user_ids,
    });
    const conflicted = (revision?.id ?? null) !== form.data.base_revision_id;
    const locked = revision?.status === 'pending' && !conflicted;
    const selectClass =
        'h-10 w-full rounded-md border bg-background px-3 text-sm focus-visible:outline-2 focus-visible:outline-ring';

    useEffect(() => {
        const unload = (event: BeforeUnloadEvent) => {
            if (form.isDirty) event.preventDefault();
        };
        window.addEventListener('beforeunload', unload);
        const remove = router.on('before', (event) => {
            if (
                form.isDirty &&
                !form.processing &&
                !event.detail.visit.prefetch &&
                event.detail.visit.method === 'get' &&
                !window.confirm('Leave without saving your article changes?')
            )
                event.preventDefault();
        });
        return () => {
            window.removeEventListener('beforeunload', unload);
            remove();
        };
    }, [form.isDirty, form.processing]);

    return (
        <KnowledgeBaseLayout
            title={articleId ? 'Edit article' : 'Write an article'}
            description="Save a draft, then submit it for review. Published content stays unchanged until approval."
        >
            {revision && articleId && (
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <span>
                        Revision {revision.number} - {revision.status}
                    </span>
                    <Link
                        href={revisionShow([articleId, revision.id])}
                        className="font-medium underline underline-offset-4"
                    >
                        Review saved draft / publishing actions
                    </Link>
                </div>
            )}
            {locked && (
                <p role="status" className="rounded-md border p-4 text-sm">
                    This revision is submitted and locked. Open publishing
                    actions to withdraw it before editing.
                </p>
            )}
            {revision?.review_reason && (
                <p className="rounded-md border p-4 text-sm">
                    Reviewer feedback: {revision.review_reason}
                </p>
            )}
            {Object.keys(form.errors).length > 0 && (
                <div
                    role="alert"
                    className="rounded-md border border-destructive p-4 text-sm text-destructive"
                >
                    <p className="font-medium">The draft was not saved.</p>
                    <ul className="list-inside list-disc">
                        {Object.entries(form.errors).map(([field, message]) => (
                            <li key={field}>{message}</li>
                        ))}
                    </ul>
                </div>
            )}
            <form
                className="max-w-5xl space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.transform((data) => ({
                        ...data,
                        _method: articleId ? 'put' : 'post',
                    }));
                    form.post(articleId ? update(articleId).url : store().url, {
                        forceFormData: true,
                        preserveScroll: true,
                    });
                }}
            >
                <fieldset
                    disabled={locked || form.processing}
                    className="min-w-0 space-y-6 disabled:opacity-70"
                >
                    <div className="space-y-2">
                        <Label htmlFor="kb-title">Title</Label>
                        <Input
                            id="kb-title"
                            required
                            maxLength={200}
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            aria-invalid={Boolean(form.errors.title)}
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="kb-summary">Short summary</Label>
                        <Textarea
                            id="kb-summary"
                            maxLength={500}
                            rows={2}
                            value={form.data.summary}
                            onChange={(e) =>
                                form.setData('summary', e.target.value)
                            }
                        />
                        <InputError message={form.errors.summary} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="kb-type">Article type</Label>
                            <select
                                id="kb-type"
                                className={selectClass}
                                value={form.data.type}
                                onChange={(e) =>
                                    form.setData('type', e.target.value)
                                }
                            >
                                {Object.entries(types).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="kb-category">Category</Label>
                            <select
                                id="kb-category"
                                className={selectClass}
                                value={form.data.category_id}
                                onChange={(e) =>
                                    form.setData(
                                        'category_id',
                                        e.target.value
                                            ? Number(e.target.value)
                                            : '',
                                    )
                                }
                            >
                                <option value="">Uncategorized</option>
                                {categories.map((category) => (
                                    <option
                                        key={category.id}
                                        value={category.id}
                                    >
                                        {category.name}
                                        {category.is_active === false
                                            ? ' (inactive)'
                                            : ''}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.category_id} />
                        </div>
                    </div>
                    <fieldset className="space-y-2">
                        <legend className="mb-2 text-sm font-medium">
                            Tags (up to 10)
                        </legend>
                        <div className="flex flex-wrap gap-3">
                            {tags.map((tag) => (
                                <label
                                    key={tag.id}
                                    className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        checked={form.data.tag_ids.includes(
                                            tag.id,
                                        )}
                                        onChange={(event) =>
                                            form.setData(
                                                'tag_ids',
                                                event.target.checked
                                                    ? [
                                                          ...form.data.tag_ids,
                                                          tag.id,
                                                      ]
                                                    : form.data.tag_ids.filter(
                                                          (id) => id !== tag.id,
                                                      ),
                                            )
                                        }
                                    />
                                    {tag.name}
                                </label>
                            ))}
                        </div>
                        {tags.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No tags yet. An administrator or IT can add them
                                in Categories & tags.
                            </p>
                        )}
                        <InputError message={form.errors.tag_ids} />
                    </fieldset>
                    <AudiencePicker
                        roles={audienceRoles}
                        users={audienceUsers}
                        restricted={form.data.is_restricted}
                        selectedRoles={form.data.audience_roles}
                        selectedUserIds={form.data.audience_user_ids}
                        onRestrictedChange={(restricted) =>
                            form.setData('is_restricted', restricted)
                        }
                        onRolesChange={(roles) =>
                            form.setData('audience_roles', roles)
                        }
                        onUserIdsChange={(userIds) =>
                            form.setData('audience_user_ids', userIds)
                        }
                        error={
                            form.errors.is_restricted ??
                            form.errors.audience_user_ids
                        }
                    />
                    <div className="space-y-2">
                        <p id="kb-body-label" className="text-sm font-medium">
                            Article content
                        </p>
                        <p
                            id="kb-body-help"
                            className="text-xs leading-5 text-muted-foreground"
                        >
                            Format text with the toolbar below the editor. Paste
                            from Word or Google Docs to keep lists and basic
                            formatting.
                        </p>
                        <div
                            role="group"
                            aria-labelledby="kb-body-label"
                            aria-describedby="kb-body-help"
                            inert={locked || form.processing}
                        >
                            <RichTextarea
                                id="kb-body"
                                value={form.data.body}
                                onChange={(html) => form.setData('body', html)}
                                placeholder="Write the article content..."
                                minHeight="320px"
                            />
                        </div>
                        <InputError message={form.errors.body} />
                    </div>
                    <div className="space-y-3">
                        <Label htmlFor="kb-files">Attachments</Label>
                        <p
                            id="kb-upload-help"
                            className="text-xs leading-5 text-muted-foreground"
                        >
                            Up to 10 files per revision, 10 MB each. JPG, PNG,
                            WebP, PDF, DOCX, XLSX, PPTX, TXT, CSV. Readers can
                            preview images and PDFs on the article page. Files
                            remain private; removed files stay in revision
                            history.
                        </p>
                        {revision?.attachments.map((file) => (
                            <label
                                key={file.id}
                                className="flex min-w-0 items-center gap-2 rounded-md border p-3 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    checked={form.data.retained_attachment_ids.includes(
                                        file.id,
                                    )}
                                    onChange={(e) =>
                                        form.setData(
                                            'retained_attachment_ids',
                                            e.target.checked
                                                ? [
                                                      ...form.data
                                                          .retained_attachment_ids,
                                                      file.id,
                                                  ]
                                                : form.data.retained_attachment_ids.filter(
                                                      (id) => id !== file.id,
                                                  ),
                                        )
                                    }
                                />
                                <span className="break-all">{file.name}</span>
                            </label>
                        ))}
                        <Input
                            id="kb-files"
                            type="file"
                            multiple
                            accept=".jpg,.jpeg,.png,.webp,.pdf,.docx,.xlsx,.pptx,.txt,.csv"
                            aria-describedby="kb-upload-help"
                            onChange={(e) =>
                                form.setData(
                                    'attachments',
                                    Array.from(e.target.files ?? []),
                                )
                            }
                        />
                        <InputError message={form.errors.attachments} />
                        {form.progress && (
                            <progress
                                aria-label="Upload progress"
                                className="w-full"
                                value={form.progress.percentage}
                                max={100}
                            />
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-4">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Saving...' : 'Save draft'}
                        </Button>
                        <span
                            className="text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {form.isDirty
                                ? 'Unsaved changes'
                                : 'No unsaved changes'}
                        </span>
                    </div>
                </fieldset>
            </form>
        </KnowledgeBaseLayout>
    );
}
