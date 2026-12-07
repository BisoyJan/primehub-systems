<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseAttachment;
use App\Models\KnowledgeBaseRevision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class KnowledgeBaseAttachmentController extends Controller
{
    private const PREVIEW_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public function show(Request $request, KnowledgeBaseArticle $article, KnowledgeBaseRevision $revision, KnowledgeBaseAttachment $attachment): BinaryFileResponse
    {
        abort_unless($request->user()->can('viewRevision', [$article, $revision])
            && $attachment->article_id === $article->id
            && $revision->attachments()->whereKey($attachment->id)->exists(), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->file_path), 404, 'Attachment not found.');
        $path = $disk->path($attachment->file_path);
        $headers = ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        if ($request->boolean('download') || ! in_array($attachment->mime_type, self::PREVIEW_TYPES, true)) {
            return response()->download($path, $attachment->original_name, $headers)->setPrivate();
        }

        if ($attachment->mime_type === 'application/pdf') {
            $headers['X-Frame-Options'] = 'SAMEORIGIN';
            $headers['Content-Security-Policy'] = "frame-ancestors 'self'";
        }

        $response = response()->file($path, $headers);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $attachment->original_name);

        return $response->setPrivate();
    }
}
