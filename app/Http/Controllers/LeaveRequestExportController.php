<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartLeaveRequestExportRequest;
use App\Jobs\GenerateLeaveRequestsExportExcel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LeaveRequestExportController extends Controller
{
    /**
     * Start a leave requests export for the current list filters.
     */
    public function start(StartLeaveRequestExportRequest $request): JsonResponse
    {
        $jobId = (string) Str::uuid();
        $userId = $request->user()->id;

        Cache::put(GenerateLeaveRequestsExportExcel::cacheKey($jobId), [
            'percent' => 0,
            'status' => 'Starting export...',
            'finished' => false,
            'downloadUrl' => null,
            'error' => false,
            'userId' => $userId,
        ], 3600);

        $job = new GenerateLeaveRequestsExportExcel($jobId, $userId, $request->validated());

        if (config('queue.default') === 'sync') {
            Bus::dispatchSync($job);
        } else {
            Bus::dispatch($job);
        }

        return response()->json(['jobId' => $jobId]);
    }

    /**
     * Report export progress to the user who started it.
     */
    public function progress(Request $request, string $jobId): JsonResponse
    {
        $progress = $this->ownedProgress($request, $jobId);

        return response()->json([
            'percent' => $progress['percent'],
            'status' => $progress['status'],
            'finished' => $progress['finished'],
            'downloadUrl' => $progress['downloadUrl'],
            'error' => $progress['error'],
        ]);
    }

    /**
     * Download the generated export file.
     */
    public function download(Request $request, string $jobId): BinaryFileResponse
    {
        $this->ownedProgress($request, $jobId);

        $tempDir = storage_path('app/temp');
        $files = glob($tempDir."/leave_requests_export_*_{$jobId}.xlsx") ?: [];

        abort_if(empty($files), 404, 'Export file not found. Please generate a new export.');

        $this->pruneStaleExports($tempDir);

        return response()->download($files[0], basename($files[0]));
    }

    /**
     * Get the cached progress of a job, restricted to the user who started it.
     *
     * @return array{percent: int, status: string, finished: bool, downloadUrl: string|null, error: bool, userId: int}
     */
    protected function ownedProgress(Request $request, string $jobId): array
    {
        $progress = Cache::get(GenerateLeaveRequestsExportExcel::cacheKey($jobId));

        abort_if($progress === null, 404, 'Export not found or expired. Please generate a new export.');
        abort_unless((int) $progress['userId'] === $request->user()->id, 403);

        return $progress;
    }

    protected function pruneStaleExports(string $tempDir): void
    {
        $cutoff = time() - 3600;

        foreach (glob($tempDir.'/leave_requests_export_*.xlsx') ?: [] as $file) {
            if (@filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}
