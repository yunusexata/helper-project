<?php

namespace App\Exports\Sheets;

use App\Models\HelperJobdeskDailyHistoryAttachment;
use App\Services\HelperJobdesk\DailyJobdeskQueryService;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DailyJobdeskPerDateSheet implements Export, FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /**
     * 1-indexed Excel row numbers that contain full-width group headers.
     *
     * @var array<int, int>
     */
    protected array $groupHeaderRows = [];

    /**
     * Status label keyed by 1-indexed Excel row number.
     *
     * @var array<int, string>
     */
    protected array $rowStatuses = [];

    /**
     * Task type ('Request' | 'Rutinitas') keyed by 1-indexed Excel row number.
     *
     * @var array<int, string>
     */
    protected array $rowTypes = [];

    /**
     * Primary clickable photo URL keyed by 1-indexed Excel row number.
     *
     * @var array<int, string>
     */
    protected array $rowPhotoLinks = [];

    /**
     * Create a new sheet instance for a specific date.
     */
    public function __construct(
        public int $petugasId,
        public string $date,
        public ?string $search = null,
        public string $sortBy = 'group_order',
        public string $sortDirection = 'asc',
    ) {}

    /**
     * Get the title for this sheet tab.
     * Excel sheet title maximum length is 31 characters.
     */
    public function title(): string
    {
        $carbon = Carbon::parse($this->date);
        $dayLabel = ucfirst(DailyJobdeskQueryService::indonesianDayName($carbon));
        $formatted = $dayLabel.', '.$carbon->format('d-m-Y');

        return mb_substr($formatted, 0, 31);
    }

    /**
     * Define the 8 column headings replicating the Desktop Table (without separate Nama Grup column).
     *
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'Tipe',
            'Nama Aktivitas',
            'Status',
            'Jam Mulai',
            'Jam Selesai',
            'Durasi',
            'Catatan Laporan',
            'Bukti Foto',
        ];
    }

    /**
     * Fetch and transform rows matching Desktop Table grouping (group header row + item rows).
     *
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        $this->groupHeaderRows = [];
        $this->rowStatuses = [];
        $this->rowTypes = [];
        $this->rowPhotoLinks = [];

        $whitelistId = DailyJobdeskQueryService::resolveWhitelistId($this->petugasId);
        if (! $whitelistId) {
            return [];
        }

        $query = DailyJobdeskQueryService::buildDailyRowsQuery($whitelistId, $this->date);
        DailyJobdeskQueryService::applySearchFilter($query, $this->search);
        DailyJobdeskQueryService::applySort($query, $this->sortBy, $this->sortDirection);

        $records = $query->get();

        $historyIds = $records->pluck('history_id')->filter()->unique()->values()->all();
        $attachmentsByHistoryId = ! empty($historyIds)
            ? HelperJobdeskDailyHistoryAttachment::whereIn('helper_jobdesk_daily_histories', $historyIds)
                ->get()
                ->groupBy('helper_jobdesk_daily_histories')
            : collect();

        $rows = [];
        $previousGroupKey = null;

        foreach ($records as $item) {
            $type = $item->task_type === 'Request' ? 'Request' : 'Rutinitas';
            $category = (string) ($item->category ?? ($type === 'Request' ? 'Request' : '-'));
            $currentGroupKey = $type.'|'.(string) ($item->group_order ?? '').'|'.$category;

            if ($currentGroupKey !== $previousGroupKey) {
                $previousGroupKey = $currentGroupKey;
                $rows[] = [
                    mb_strtoupper($category),
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                ];
                // Row 1 is headings; first data row is Excel row 2
                $this->groupHeaderRows[] = count($rows) + 1;
            }

            $activityText = (string) ($item->activity_name ?? '-');
            if (! empty($item->routine_note)) {
                $activityText .= "\n".(string) $item->routine_note;
            }

            $status = DailyJobdeskQueryService::statusLabel($item->start_at ?? null, $item->finish_at ?? null);
            $jamMulai = DailyJobdeskQueryService::formatTimeWib($item->start_at ?? null);

            if (! empty($item->finish_at)) {
                $jamSelesai = DailyJobdeskQueryService::formatTimeWib($item->finish_at);
            } elseif (! empty($item->start_at)) {
                $jamSelesai = 'Berjalan';
            } else {
                $jamSelesai = '-';
            }

            $durasi = DailyJobdeskQueryService::formatDuration($item->start_at ?? null, $item->finish_at ?? null);
            $catatan = ! empty($item->logged_note) ? (string) $item->logged_note : '-';

            $itemAttachments = $item->history_id && isset($attachmentsByHistoryId[$item->history_id])
                ? $attachmentsByHistoryId[$item->history_id]
                : collect();

            $photoUrls = $itemAttachments
                ->map(fn (HelperJobdeskDailyHistoryAttachment $att): string => asset('storage/'.$att->path))
                ->values()
                ->all();

            $buktiFoto = ! empty($photoUrls) ? implode("\n", $photoUrls) : '-';
            $typeLabel = $type === 'Request' && ! empty($item->request_type)
                ? 'Request - '.(string) $item->request_type
                : $type;

            $rows[] = [
                $typeLabel,
                $activityText,
                $status,
                $jamMulai,
                $jamSelesai,
                $durasi,
                $catatan,
                $buktiFoto,
            ];

            $excelRow = count($rows) + 1;
            $this->rowStatuses[$excelRow] = $status;
            $this->rowTypes[$excelRow] = $type;

            if (! empty($photoUrls)) {
                $this->rowPhotoLinks[$excelRow] = $photoUrls[0];
            }
        }

        return $rows;
    }

    /**
     * Style the spreadsheet sheet to replicate the Desktop Table (merged group rows + status tints + photo links).
     *
     * @return array<int|string, mixed>
     */
    public function styles(Worksheet $sheet): array
    {
        $highestRow = $sheet->getHighestRow();
        $highestColumn = 'H';

        $sheet->freezePane('A2');

        // Header Row Styling (Row 1)
        $sheet->getStyle("A1:{$highestColumn}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['argb' => 'FFFFFFFF'],
                'size' => 11,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF1E40AF'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(28);

        if ($highestRow <= 1) {
            return [];
        }

        // Global table borders & vertical alignment
        $sheet->getStyle("A1:{$highestColumn}{$highestRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FFE2E8F0'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_TOP,
            ],
        ]);

        // Column alignments & wrapping for item rows
        $sheet->getStyle("A2:A{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C2:F{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B2:B{$highestRow}")->getAlignment()->setWrapText(true);
        $sheet->getStyle("G2:H{$highestRow}")->getAlignment()->setWrapText(true);

        // Apply row status tints, type badge colors, and clickable Bukti Foto hyperlinks
        foreach ($this->rowStatuses as $rowNum => $status) {
            if ($status === 'Selesai') {
                $rowFill = 'FFECFDF5';
                $statusColor = 'FF065F46';
            } elseif ($status === 'Berjalan') {
                $rowFill = 'FFEFF6FF';
                $statusColor = 'FF1E40AF';
            } else {
                $rowFill = 'FFFFFBEB';
                $statusColor = 'FF92400E';
            }

            $sheet->getStyle("A{$rowNum}:{$highestColumn}{$rowNum}")->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB($rowFill);

            $sheet->getStyle("C{$rowNum}")->applyFromArray([
                'font' => [
                    'bold' => true,
                    'color' => ['argb' => $statusColor],
                ],
            ]);

            if ($status === 'Berjalan') {
                $sheet->getStyle("E{$rowNum}")->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'color' => ['argb' => 'FF1D4ED8'],
                    ],
                ]);
            }

            $type = $this->rowTypes[$rowNum] ?? 'Rutinitas';
            $sheet->getStyle("A{$rowNum}")->applyFromArray([
                'font' => [
                    'bold' => true,
                    'color' => ['argb' => $type === 'Request' ? 'FF6B21A8' : 'FF1D4ED8'],
                ],
            ]);

            if (isset($this->rowPhotoLinks[$rowNum])) {
                $cell = $sheet->getCell("H{$rowNum}");
                $cell->getHyperlink()->setUrl($this->rowPhotoLinks[$rowNum]);
                $sheet->getStyle("H{$rowNum}")->applyFromArray([
                    'font' => [
                        'color' => ['argb' => 'FF2563EB'],
                        'underline' => Font::UNDERLINE_SINGLE,
                    ],
                ]);
            }
        }

        // Merge & style full-width group header rows (replicates <td colspan="100">)
        foreach ($this->groupHeaderRows as $groupRow) {
            $sheet->mergeCells("A{$groupRow}:{$highestColumn}{$groupRow}");
            $sheet->getRowDimension($groupRow)->setRowHeight(24);
            $sheet->getStyle("A{$groupRow}:{$highestColumn}{$groupRow}")->applyFromArray([
                'font' => [
                    'bold' => true,
                    'color' => ['argb' => 'FF0F172A'],
                    'size' => 10,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFE2E8F0'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);
        }

        return [];
    }
}
