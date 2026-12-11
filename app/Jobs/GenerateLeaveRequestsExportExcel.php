<?php

namespace App\Jobs;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\LeaveCreditService;
use App\Services\LeaveRequestListService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class GenerateLeaveRequestsExportExcel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const HEADERS = [
        'Employee',
        'Campaign/Department',
        'Leave Type',
        'Start Date',
        'End Date',
        'Days Requested',
        'Approved Days',
        'Status',
        'Filed On',
        'Has Absence (30 Days Before Leave)',
        'Absence Date(s)',
    ];

    /**
     * @param  array<string, mixed>  $filters  Leave list filters (see LeaveRequestListService::FILTER_KEYS)
     */
    public function __construct(
        protected string $jobId,
        protected int $userId,
        protected array $filters = [],
    ) {}

    public static function cacheKey(string $jobId): string
    {
        return "leave_requests_export_job:{$jobId}";
    }

    public function handle(LeaveRequestListService $listService, LeaveCreditService $leaveCreditService): void
    {
        try {
            $this->updateProgress(5, 'Fetching leave requests...');

            $query = $listService->filteredQuery(User::findOrFail($this->userId), $this->filters)->with('user');
            $total = (clone $query)->count();

            $this->updateProgress(15, "Processing {$total} records...");

            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Leave Requests');
            $sheet->fromArray(self::HEADERS, null, 'A1');

            $lastColumn = Coordinate::stringFromColumnIndex(count(self::HEADERS));
            $this->styleHeaderRow($sheet, "A1:{$lastColumn}1");

            $row = 2;

            $query->orderBy('start_date')->orderBy('id')->chunk(200, function ($leaveRequests) use ($leaveCreditService, $sheet, $total, &$row) {
                $absenceDates = $leaveCreditService->getAbsenceDatesBeforeLeave($leaveRequests);

                foreach ($leaveRequests as $leaveRequest) {
                    $this->writeRow($sheet, $row, $this->buildRow($leaveRequest, $absenceDates[$leaveRequest->id] ?? []));
                    $row++;
                }

                $percent = 15 + intval((($row - 2) / max($total, 1)) * 65);
                $this->updateProgress($percent, 'Processing record '.($row - 2)."/{$total}...");
            });

            foreach (range('A', $lastColumn) as $column) {
                $sheet->getColumnDimension($column)->setAutoSize(true);
            }

            $this->updateProgress(90, 'Saving Excel file...');

            $tempDir = storage_path('app/temp');
            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0777, true);
            }

            $filename = sprintf('leave_requests_export_%s_%s.xlsx', now()->format('Y-m-d_His'), $this->jobId);
            (new Xlsx($spreadsheet))->save($tempDir.'/'.$filename);

            $this->updateProgress(
                100,
                'Finished',
                true,
                route('leave-requests.export.download', ['jobId' => $this->jobId], false)
            );
        } catch (\Throwable $e) {
            Log::error('GenerateLeaveRequestsExportExcel Error: '.$e->getMessage());

            $this->updateProgress(0, 'Export failed. Please try again.', true, null, true);
        }
    }

    /**
     * @param  list<string>  $absenceDates
     * @return list<string|float>
     */
    protected function buildRow(LeaveRequest $leaveRequest, array $absenceDates): array
    {
        $approvedDays = '';
        if ($leaveRequest->status === 'approved') {
            $approvedDays = (float) ($leaveRequest->has_partial_denial && $leaveRequest->approved_days !== null
                ? $leaveRequest->approved_days
                : $leaveRequest->days_requested);
        }

        $hasAbsence = 'N/A';
        if ($leaveRequest->isAbsenceFlagEligible()) {
            $hasAbsence = empty($absenceDates) ? 'No' : 'Yes';
        }

        return [
            $leaveRequest->user?->name ?? 'N/A',
            (string) $leaveRequest->campaign_department,
            $leaveRequest->leave_type,
            $leaveRequest->start_date->format('Y-m-d'),
            $leaveRequest->end_date->format('Y-m-d'),
            (float) $leaveRequest->days_requested,
            $approvedDays,
            ucfirst($leaveRequest->status),
            $leaveRequest->created_at->format('Y-m-d H:i'),
            $hasAbsence,
            implode(', ', $absenceDates),
        ];
    }

    /**
     * Write text as literal strings so user-supplied values are never evaluated as formulas.
     *
     * @param  list<string|float>  $values
     */
    protected function writeRow(Worksheet $sheet, int $row, array $values): void
    {
        foreach ($values as $index => $value) {
            $cell = Coordinate::stringFromColumnIndex($index + 1).$row;

            if (is_string($value)) {
                $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
            } else {
                $sheet->setCellValue($cell, $value);
            }
        }
    }

    protected function updateProgress(int $percent, string $status, bool $finished = false, ?string $downloadUrl = null, bool $error = false): void
    {
        Cache::put(self::cacheKey($this->jobId), [
            'percent' => $percent,
            'status' => $status,
            'finished' => $finished,
            'downloadUrl' => $downloadUrl,
            'error' => $error,
            'userId' => $this->userId,
        ], 3600);
    }

    protected function styleHeaderRow(Worksheet $sheet, string $range): void
    {
        $headerStyle = $sheet->getStyle($range);
        $headerStyle->getFont()->setBold(true);
        $headerStyle->getFont()->getColor()->setARGB('FFFFFFFF');
        $headerStyle->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FF2196F3');
        $headerStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $headerStyle->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }
}
