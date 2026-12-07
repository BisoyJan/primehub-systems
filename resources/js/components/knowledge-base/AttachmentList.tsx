import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { Attachment } from '@/types/knowledge-base';
import {
    Download,
    ExternalLink,
    File,
    FileSpreadsheet,
    FileText,
    Loader2,
    Presentation,
} from 'lucide-react';
import { useState } from 'react';

const imageTypes = ['image/jpeg', 'image/png', 'image/webp'];
const spreadsheetTypes = [
    'text/csv',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];

function isImage(file: Attachment) {
    return imageTypes.includes(file.mime_type);
}

function isPdf(file: Attachment) {
    return file.mime_type === 'application/pdf';
}

function isPreviewable(file: Attachment) {
    return isImage(file) || isPdf(file);
}

function formatSize(bytes: number) {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.ceil(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function fileType(file: Attachment) {
    const extension = file.name.split('.').pop();

    return extension && extension !== file.name
        ? extension.toUpperCase()
        : 'File';
}

function FileIcon({ file }: { file: Attachment }) {
    const className = 'size-5 text-muted-foreground';

    if (isPdf(file) || file.mime_type === 'text/plain') {
        return <FileText className={className} aria-hidden="true" />;
    }

    if (spreadsheetTypes.includes(file.mime_type)) {
        return <FileSpreadsheet className={className} aria-hidden="true" />;
    }

    if (file.mime_type.includes('presentationml')) {
        return <Presentation className={className} aria-hidden="true" />;
    }

    return <File className={className} aria-hidden="true" />;
}

function Thumbnail({ file }: { file: Attachment }) {
    return (
        <span className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted">
            {isImage(file) ? (
                <img
                    src={file.url}
                    alt=""
                    loading="lazy"
                    decoding="async"
                    className="size-full object-cover"
                />
            ) : (
                <FileIcon file={file} />
            )}
        </span>
    );
}

function FileActions({
    file,
    className,
}: {
    file: Attachment;
    className?: string;
}) {
    return (
        <div className={className}>
            {isPreviewable(file) && (
                <Button
                    asChild
                    variant="outline"
                    size="sm"
                    className="flex-1 sm:flex-none"
                >
                    <a
                        href={file.url}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <ExternalLink aria-hidden="true" />
                        View
                        <span className="sr-only">
                            {file.name} in a new tab
                        </span>
                    </a>
                </Button>
            )}
            <Button
                asChild
                variant="outline"
                size="sm"
                className="flex-1 sm:flex-none"
            >
                <a href={file.download_url} download={file.name}>
                    <Download aria-hidden="true" />
                    Download
                    <span className="sr-only">{file.name}</span>
                </a>
            </Button>
        </div>
    );
}

function PreviewBody({ file }: { file: Attachment }) {
    const [loaded, setLoaded] = useState(false);
    const [failed, setFailed] = useState(false);
    const pdfViewerUnavailable =
        isPdf(file) &&
        typeof navigator !== 'undefined' &&
        navigator.pdfViewerEnabled === false;

    if (failed || pdfViewerUnavailable) {
        return (
            <div className="flex min-h-64 flex-col items-center justify-center gap-2 bg-muted/50 px-6 py-12 text-center">
                <FileIcon file={file} />
                <p className="font-medium">Preview unavailable</p>
                <p className="max-w-sm text-sm text-muted-foreground">
                    {failed
                        ? 'This file could not be loaded here. Open it in a new tab or download it.'
                        : 'This browser cannot show PDFs inside the page. Open it in a new tab or download it.'}
                </p>
            </div>
        );
    }

    return (
        <div className="relative flex min-h-64 items-center justify-center bg-muted/50">
            {!loaded && (
                <div
                    role="status"
                    className="absolute inset-0 flex items-center justify-center gap-2 text-sm text-muted-foreground"
                >
                    <Loader2
                        className="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    Loading preview...
                </div>
            )}
            {isImage(file) ? (
                <img
                    src={file.url}
                    alt={file.name}
                    decoding="async"
                    onLoad={() => setLoaded(true)}
                    onError={() => setFailed(true)}
                    className={`max-h-[min(72dvh,calc(100dvh-14rem))] w-auto max-w-full object-contain transition-opacity duration-200 ${loaded ? 'opacity-100' : 'opacity-0'}`}
                />
            ) : (
                <iframe
                    src={file.url}
                    title={`${file.name} preview`}
                    onLoad={() => setLoaded(true)}
                    className="relative h-[min(72dvh,calc(100dvh-14rem))] w-full"
                />
            )}
        </div>
    );
}

export default function AttachmentList({
    attachments,
}: {
    attachments: Attachment[];
}) {
    const [preview, setPreview] = useState<Attachment | null>(null);
    const [previewOpen, setPreviewOpen] = useState(false);

    return (
        <>
            <ul className="divide-y rounded-lg border">
                {attachments.map((file) => {
                    const details = (
                        <>
                            <Thumbnail file={file} />
                            <span className="min-w-0 space-y-1">
                                <span className="block text-sm font-medium break-all">
                                    {file.name}
                                </span>
                                <span className="block text-xs text-muted-foreground tabular-nums">
                                    {fileType(file)} · {formatSize(file.size)}
                                </span>
                            </span>
                        </>
                    );

                    return (
                        <li
                            key={file.id}
                            className="flex flex-col gap-3 p-3 sm:flex-row sm:items-center sm:justify-between"
                        >
                            {isPreviewable(file) ? (
                                <button
                                    type="button"
                                    aria-haspopup="dialog"
                                    onClick={() => {
                                        setPreview(file);
                                        setPreviewOpen(true);
                                    }}
                                    className="-m-1 flex min-w-0 flex-1 cursor-zoom-in items-center gap-3 rounded-md p-1 text-left transition-colors outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span className="sr-only">Preview </span>
                                    {details}
                                </button>
                            ) : (
                                <div className="flex min-w-0 flex-1 items-center gap-3">
                                    {details}
                                </div>
                            )}
                            <FileActions
                                file={file}
                                className="flex gap-2 sm:shrink-0"
                            />
                        </li>
                    );
                })}
            </ul>
            <Dialog open={previewOpen} onOpenChange={setPreviewOpen}>
                {preview && (
                    <DialogContent className="max-h-[calc(100dvh-2rem)] gap-0 overflow-hidden p-0 sm:max-w-5xl">
                        <DialogHeader className="border-b p-4 pr-12 text-left">
                            <DialogTitle className="leading-6 break-all">
                                {preview.name}
                            </DialogTitle>
                            <DialogDescription className="tabular-nums">
                                {fileType(preview)} · {formatSize(preview.size)}
                            </DialogDescription>
                        </DialogHeader>
                        <PreviewBody key={preview.id} file={preview} />
                        <DialogFooter className="border-t p-4">
                            <FileActions
                                file={preview}
                                className="flex gap-2"
                            />
                        </DialogFooter>
                    </DialogContent>
                )}
            </Dialog>
        </>
    );
}
