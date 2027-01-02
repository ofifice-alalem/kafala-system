<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\BusinessTimezone;
use ArPHP\I18N\Arabic;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ReportExportService
{
    private const MAX_XLSX_ROWS = 5000;

    private const MAX_PDF_ROWS = 500;

    /**
     * @var array<string, array{title: string, id_column: string, headers: array<int, string>}>
     */
    private const REPORT_META = [
        'orphans' => [
            'title' => 'تقرير الأيتام',
            'id_column' => 'orphans.id',
            'headers' => ['الرمز', 'اسم اليتيم', 'الأسرة', 'حالة الكفالة', 'المخصّص', 'المصروف', 'الرصيد المقيّد'],
        ],
        'sponsors' => [
            'title' => 'تقرير الكفلاء',
            'id_column' => 'sponsors.id',
            'headers' => ['الرمز', 'اسم الكافل', 'الهاتف', 'الكفالات النشطة', 'الحالة'],
        ],
        'sponsor-accounts' => [
            'title' => 'تقرير حسابات الكفلاء',
            'id_column' => 'sponsors.id',
            'headers' => ['الرمز', 'اسم الكافل', 'الرصيد الدفتري', 'المحجوز المعلّق', 'المتاح للتخصيص'],
        ],
        'allocations' => [
            'title' => 'تقرير التخصيصات',
            'id_column' => 'sponsorship_allocations.id',
            'headers' => ['رقم التخصيص', 'الكافل', 'التاريخ', 'الإجمالي', 'حصة الأيتام', 'حصة الجمعية', 'الحالة'],
        ],
        'deposits' => [
            'title' => 'تقرير الإيداعات',
            'id_column' => 'receipts.id',
            'headers' => ['رقم الإيصال', 'الكافل', 'تاريخ الإيداع', 'طريقة الدفع', 'المبلغ', 'الحالة'],
        ],
        'uncovered-months' => [
            'title' => 'تقرير الأشهر غير المغطاة',
            'id_column' => 'sponsorships.id',
            'headers' => ['اليتيم', 'الكافل', 'هاتف الكافل', 'الشهر', 'المدفوع', 'التسعيرة السارية'],
        ],
        'expenses' => [
            'title' => 'تقرير مصروفات الجمعية',
            'id_column' => 'association_expenses.id',
            'headers' => ['رقم السند', 'البند', 'الفترة المالية', 'تاريخ الدفع', 'طريقة الدفع', 'المبلغ', 'ملاحظات'],
        ],
        'in-kind' => [
            'title' => 'تقرير المساعدات العينية',
            'id_column' => 'in_kind_aid_disbursements.id',
            'headers' => ['تاريخ التسليم', 'الأسرة', 'اليتيم', 'الصنف', 'الكمية', 'ملاحظات'],
        ],
    ];

    public function __construct(
        private readonly ReportQueryService $reportQueryService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportXlsx(string $reportKey, array $filters, User $actor, ?string $ipAddress = null): BinaryFileResponse
    {
        $meta = self::REPORT_META[$reportKey] ?? abort(404);
        $dateSuffix = BusinessTimezone::now()->format('Y-m-d');
        $downloadName = "report-{$reportKey}-{$dateSuffix}.xlsx";

        $tmpDir = storage_path('app/private/exports');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }

        $tmpPath = $tmpDir.'/'.uniqid("exp_{$reportKey}_", true).'.xlsx';
        $rowCount = 0;

        try {
            $writer = new Writer;
            $writer->openToFile($tmpPath);
            $writer->getCurrentSheet()->setSheetView(new SheetView(rightToLeft: true));

            $writer->addRow(Row::fromValues($meta['headers']));

            $query = $this->reportQueryService->queryForExport($reportKey, $filters)->reorder();

            $query->chunkById(500, function ($chunk) use ($writer, $reportKey, &$rowCount): bool {
                foreach ($chunk as $record) {
                    if ($rowCount >= self::MAX_XLSX_ROWS) {
                        return false;
                    }
                    $mapped = array_map(
                        fn ($cell) => $this->sanitizeSpreadsheetCell($cell),
                        $this->mapRow($reportKey, $record),
                    );
                    $writer->addRow(Row::fromValues($mapped));
                    $rowCount++;
                }

                return $rowCount < self::MAX_XLSX_ROWS;
            }, $meta['id_column'], 'id');

            $writer->close();
        } catch (Throwable $e) {
            @unlink($tmpPath);

            throw $e;
        }

        AuditLogger::log(
            action: 'report.exported',
            entityType: 'report',
            entityId: null,
            oldValues: null,
            newValues: [
                'report_key' => $reportKey,
                'format' => 'xlsx',
                'filters' => $filters,
                'row_count' => $rowCount,
            ],
            userId: $actor->id,
            ipAddress: $ipAddress,
        );

        return response()
            ->download($tmpPath, $downloadName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportPdf(string $reportKey, array $filters, User $actor, ?string $ipAddress = null): Response
    {
        $meta = self::REPORT_META[$reportKey] ?? abort(404);
        $dateSuffix = BusinessTimezone::now()->format('Y-m-d');
        $downloadName = "report-{$reportKey}-{$dateSuffix}.pdf";

        $records = $this->reportQueryService
            ->queryForExport($reportKey, $filters)
            ->limit(self::MAX_PDF_ROWS)
            ->get();

        $arabic = new Arabic;
        $shape = fn (string $text): string => preg_match('/\p{Arabic}/u', $text) === 1
            ? $arabic->utf8Glyphs($text)
            : $text;

        $associationName = SystemSetting::query()->where('key', 'association_name')->first()?->value;
        $orgLabel = is_string($associationName) && $associationName !== ''
            ? $associationName
            : 'منظومة كفالة الأيتام';

        $headers = array_map($shape, $meta['headers']);
        $rows = [];
        foreach ($records as $record) {
            $rows[] = array_map(fn ($cell) => $shape((string) $cell), $this->mapRow($reportKey, $record));
        }

        AuditLogger::log(
            action: 'report.exported',
            entityType: 'report',
            entityId: null,
            oldValues: null,
            newValues: [
                'report_key' => $reportKey,
                'format' => 'pdf',
                'filters' => $filters,
                'row_count' => count($rows),
            ],
            userId: $actor->id,
            ipAddress: $ipAddress,
        );

        $pdf = Pdf::loadView('reports.pdf', [
            'orgName' => $shape($orgLabel),
            'title' => $shape($meta['title']),
            'generatedAt' => BusinessTimezone::now()->format('Y-m-d H:i'),
            'headers' => $headers,
            'rows' => $rows,
            'rowCount' => count($rows),
        ])->setPaper('a4', 'landscape');

        return $pdf->stream($downloadName);
    }

    /**
     * @return array<int, string>
     */
    private function mapRow(string $reportKey, object $r): array
    {
        return match ($reportKey) {
            'orphans' => [
                (string) $r->orphan_code,
                (string) $r->full_name,
                (string) $r->family_name,
                $this->translateSponsorshipStatus((string) $r->sponsorship_status),
                $this->formatDecimal($r->allocated_total),
                $this->formatDecimal($r->disbursed_total),
                $this->formatDecimal($r->restricted_balance),
            ],
            'sponsors' => [
                (string) $r->sponsor_code,
                (string) $r->full_name,
                (string) ($r->phone ?: '-'),
                (string) $r->active_sponsorships_count,
                $r->status === 'active' ? 'نشط' : 'غير نشط',
            ],
            'sponsor-accounts' => [
                (string) $r->sponsor_code,
                (string) $r->full_name,
                $this->formatDecimal($r->ledger_balance),
                $this->formatDecimal($r->pending_reserved),
                $this->formatDecimal($r->available_to_spend),
            ],
            'allocations' => [
                (string) $r->allocation_number,
                (string) $r->sponsor_name,
                substr((string) ($r->posted_at ?? ''), 0, 10),
                $this->formatDecimal($r->total_amount),
                $this->formatDecimal($r->orphan_share_total),
                $this->formatDecimal($r->association_share_total),
                $r->status === 'posted' ? 'مرحّل' : 'معكوس',
            ],
            'deposits' => [
                (string) $r->receipt_number,
                (string) $r->sponsor_name,
                substr((string) ($r->payment_date ?? ''), 0, 10),
                (string) $r->payment_method_name,
                $this->formatDecimal($r->total_amount),
                $r->status === 'posted' ? 'مرحّل' : 'معكوس',
            ],
            'uncovered-months' => [
                "{$r->orphan_name} ({$r->orphan_code})",
                "{$r->sponsor_name} ({$r->sponsor_code})",
                (string) ($r->sponsor_phone ?: '-'),
                sprintf('%04d-%02d', (int) $r->target_year, (int) $r->target_month),
                $this->formatDecimal($r->paid_amount),
                $this->formatDecimal($r->required_amount),
            ],
            'expenses' => [
                (string) $r->voucher_number,
                (string) $r->category_name,
                sprintf('%04d-%02d', (int) $r->billing_year, (int) $r->billing_month),
                substr((string) ($r->payment_date ?? ''), 0, 10),
                (string) $r->payment_method_name,
                $this->formatDecimal($r->amount),
                (string) ($r->notes ?: '-'),
            ],
            'in-kind' => [
                substr((string) ($r->disbursement_date ?? ''), 0, 10),
                (string) $r->family_name,
                (string) ($r->orphan_name ?: 'للأسرة كاملة'),
                (string) $r->aid_type_name,
                $this->formatDecimal($r->quantity).' '.(string) $r->aid_type_unit,
                (string) ($r->notes ?: '-'),
            ],
            default => [],
        };
    }

    private function translateSponsorshipStatus(string $status): string
    {
        return match ($status) {
            'sponsored' => 'مكفول',
            'unsponsored' => 'غير مكفول',
            'ended' => 'منتهية',
            default => $status,
        };
    }

    private function formatDecimal(mixed $value): string
    {
        $raw = trim((string) ($value ?? '0'));
        if ($raw === '') {
            return '0';
        }

        if (str_contains($raw, 'E') || str_contains($raw, 'e')) {
            $raw = number_format((float) $raw, 2, '.', '');
        }

        if (str_contains($raw, '.')) {
            $raw = preg_replace('/(\.\d*?[1-9])0+$/', '$1', $raw) ?? $raw;
            $raw = preg_replace('/\.0+$/', '', $raw) ?? $raw;
        }

        return ($raw === '' || $raw === '-0') ? '0' : $raw;
    }

    private function sanitizeSpreadsheetCell(string $value): string
    {
        if ($value === '' || is_numeric($value)) {
            return $value;
        }

        if (in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}
