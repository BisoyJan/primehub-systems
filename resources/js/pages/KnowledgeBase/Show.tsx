import ArticleContent from '@/components/knowledge-base/ArticleContent';
import AttachmentList from '@/components/knowledge-base/AttachmentList';
import KnowledgeBaseLayout from '@/components/knowledge-base/Layout';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    approve,
    archive,
    edit,
    history,
    publish,
    reject,
    show,
    submit,
    unarchive,
    withdraw,
} from '@/routes/knowledge-base';
import {
    store as addBookmark,
    destroy as removeBookmark,
} from '@/routes/knowledge-base/bookmarks';
import { restore } from '@/routes/knowledge-base/revisions';
import { articleTypes, type Revision } from '@/types/knowledge-base';
import { Link, useForm, usePage } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Bookmark,
    BookmarkX,
    CircleCheck,
    CircleX,
    History,
    Lock,
    type LucideIcon,
    Pencil,
    RotateCcw,
    Send,
    Undo2,
    Upload,
} from 'lucide-react';

interface Props {
    article: {
        id: number;
        archived: boolean;
        published_revision_id: number | null;
        base_revision_id: number;
        bookmarked: boolean;
        restricted: boolean;
    };
    audience: { roles: string[]; users: string[] } | null;
    revision: Revision;
    html: string;
    abilities: {
        edit: boolean;
        history: boolean;
        submit: boolean;
        publish: boolean;
        review: boolean;
        withdraw: boolean;
        restore: boolean;
        archive: boolean;
        bookmark: boolean;
    };
}
export default function Show(props: Props) {
    return (
        <ArticleView
            key={`${props.revision.id}-${props.article.base_revision_id}`}
            {...props}
        />
    );
}

function ArticleView({ article, audience, revision, html, abilities }: Props) {
    const form = useForm({
        base_revision_id: article.base_revision_id,
        reason: '',
    });
    // Read from the page, not the form: a stale action reloads this view with
    // a new key, and form errors do not survive that remount.
    const errors = Object.values(usePage().props.errors);
    const currentPublished =
        article.published_revision_id === revision.id && !article.archived;
    const linkClass =
        'inline-flex items-center rounded-md border px-3 py-2 text-sm hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring';
    return (
        <KnowledgeBaseLayout title={revision.title}>
            <div className="flex flex-wrap items-center gap-3">
                <Badge variant="secondary">{articleTypes[revision.type]}</Badge>
                {revision.category_name && (
                    <span className="text-sm text-muted-foreground">
                        {revision.category_name}
                    </span>
                )}
                {revision.tags.map((tag) => (
                    <Badge key={tag.id} variant="outline">
                        {tag.name}
                    </Badge>
                ))}
                {article.restricted && (
                    <Badge variant="outline" className="gap-1">
                        <Lock className="size-3" aria-hidden="true" />
                        Selected readers only
                    </Badge>
                )}
            </div>
            {audience && (
                <details className="max-w-4xl rounded-md border p-4 text-sm">
                    <summary className="cursor-pointer font-medium">
                        Readable by {audience.roles.length}{' '}
                        {audience.roles.length === 1 ? 'role' : 'roles'} and{' '}
                        {audience.users.length}{' '}
                        {audience.users.length === 1 ? 'user' : 'users'}
                    </summary>
                    <div className="mt-3 space-y-2 text-muted-foreground">
                        {audience.roles.length > 0 && (
                            <p>Roles: {audience.roles.join(', ')}</p>
                        )}
                        {audience.users.length > 0 && (
                            <p>Users: {audience.users.join(', ')}</p>
                        )}
                        {audience.roles.length + audience.users.length ===
                            0 && <p>No selected reader is left.</p>}
                        <p>
                            The author, Super Admin, Admin, and IT can always
                            read it. Change the readers from Edit working draft.
                        </p>
                    </div>
                </details>
            )}
            {!currentPublished && (
                <p role="status" className="rounded-md border p-4 text-sm">
                    {article.archived
                        ? 'Archived article. Readers cannot access this content.'
                        : `Revision ${revision.number} (${revision.status}). This is not the current published article.`}
                    {!article.archived && article.published_revision_id && (
                        <Link
                            className="ml-2 underline underline-offset-4"
                            href={show(article.id)}
                        >
                            View published version
                        </Link>
                    )}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                {abilities.bookmark && (
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={() =>
                            article.bookmarked
                                ? form.delete(removeBookmark(article.id).url, {
                                      preserveScroll: true,
                                  })
                                : form.put(addBookmark(article.id).url, {
                                      preserveScroll: true,
                                  })
                        }
                    >
                        {article.bookmarked ? (
                            <BookmarkX className="mr-2 size-4" />
                        ) : (
                            <Bookmark className="mr-2 size-4" />
                        )}
                        {article.bookmarked ? 'Remove bookmark' : 'Bookmark'}
                    </Button>
                )}
                {abilities.edit && (
                    <Link className={linkClass} href={edit(article.id)}>
                        <Pencil className="mr-2 size-4" />
                        Edit working draft
                    </Link>
                )}
                {abilities.history && (
                    <Link className={linkClass} href={history(article.id)}>
                        <History className="mr-2 size-4" />
                        Revision history
                    </Link>
                )}
                {abilities.submit && (
                    <Button
                        disabled={form.processing}
                        onClick={() => form.post(submit(article.id).url)}
                    >
                        <Send className="mr-2 size-4" />
                        Submit for review
                    </Button>
                )}
                {abilities.publish && (
                    <Button
                        disabled={form.processing}
                        onClick={() => form.post(publish(article.id).url)}
                    >
                        <Upload className="mr-2 size-4" />
                        Publish own revision
                    </Button>
                )}
                {abilities.withdraw && (
                    <Confirm
                        label="Withdraw submission"
                        icon={Undo2}
                        description="Keep the submitted snapshot and create a new editable draft. The published article will not change."
                        disabled={form.processing}
                        onConfirm={() => form.post(withdraw(article.id).url)}
                    />
                )}
                {abilities.restore && (
                    <Confirm
                        label="Restore as draft"
                        icon={RotateCcw}
                        description="Copy this revision into a new draft. Publication still requires approval."
                        disabled={form.processing}
                        onConfirm={() =>
                            form.post(restore([article.id, revision.id]).url)
                        }
                    />
                )}
                {abilities.archive && (
                    <Confirm
                        label={
                            article.archived
                                ? 'Unarchive article'
                                : 'Archive article'
                        }
                        icon={article.archived ? ArchiveRestore : Archive}
                        description={
                            article.archived
                                ? 'Restore the previous publication and draft state.'
                                : 'Hide the article from readers and bookmarks. All revisions and files will be retained.'
                        }
                        disabled={form.processing}
                        onConfirm={() =>
                            form.post(
                                article.archived
                                    ? unarchive(article.id).url
                                    : archive(article.id).url,
                            )
                        }
                    />
                )}
            </div>
            {errors.length > 0 && (
                <div role="alert" className="text-sm text-destructive">
                    {errors.map((error) => (
                        <p key={error}>{error}</p>
                    ))}
                </div>
            )}
            <div className="max-w-4xl space-y-6">
                <p className="text-sm text-muted-foreground">
                    {revision.author} - Revision {revision.number} -{' '}
                    {new Date(
                        revision.reviewed_at ?? revision.created_at,
                    ).toLocaleDateString()}
                </p>
                {revision.summary && (
                    <p className="max-w-[72ch] text-base leading-7 text-muted-foreground">
                        {revision.summary}
                    </p>
                )}
                {revision.review_reason && (
                    <p className="rounded-md border p-4 text-sm">
                        Reviewer feedback: {revision.review_reason}
                    </p>
                )}
                <ArticleContent html={html} />
                {revision.attachments.length > 0 && (
                    <section className="space-y-3 border-t pt-6">
                        <h2 className="font-semibold">Attachments</h2>
                        <AttachmentList attachments={revision.attachments} />
                    </section>
                )}
                {abilities.review && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-semibold">
                            Review this submission
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Approval makes this exact revision visible to{' '}
                            {article.restricted
                                ? 'its selected readers'
                                : 'all readers'}
                            .
                        </p>
                        <div className="space-y-2">
                            <Label htmlFor="kb-reason">
                                Reason for rejection
                            </Label>
                            <Textarea
                                id="kb-reason"
                                maxLength={2000}
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                                placeholder="Explain what needs to change."
                            />
                        </div>
                        <div className="flex flex-wrap gap-3">
                            <Button
                                disabled={form.processing}
                                onClick={() =>
                                    form.post(approve(article.id).url)
                                }
                            >
                                <CircleCheck className="mr-2 size-4" />
                                Approve and publish
                            </Button>
                            <Button
                                variant="outline"
                                disabled={
                                    form.processing || !form.data.reason.trim()
                                }
                                onClick={() =>
                                    form.post(reject(article.id).url)
                                }
                            >
                                <CircleX className="mr-2 size-4" />
                                Reject with feedback
                            </Button>
                        </div>
                    </section>
                )}
            </div>
        </KnowledgeBaseLayout>
    );
}

function Confirm({
    label,
    icon: Icon,
    description,
    disabled,
    onConfirm,
}: {
    label: string;
    icon: LucideIcon;
    description: string;
    disabled: boolean;
    onConfirm: () => void;
}) {
    return (
        <AlertDialog>
            <AlertDialogTrigger asChild>
                <Button variant="outline" disabled={disabled}>
                    <Icon className="mr-2 size-4" />
                    {label}
                </Button>
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{label}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        {description}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction disabled={disabled} onClick={onConfirm}>
                        {label}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
