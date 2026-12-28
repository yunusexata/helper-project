<?php

namespace App\Livewire\HelperJobdesk\History;

use App\Models\HelperJobdeskDailyHistoryAttachment;
use App\Services\HelperJobdesk\DailyJobdeskQueryService;
use App\Traits\Livewire\WithDatatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use stdClass;

class Datatable extends Component
{
    use WithDatatable {
        datatableSort as traitDatatableSort;
    }

    /**
     * Selected Helper user ID.
     */
    public ?int $petugasId = null;

    /**
     * Selected date filter (YYYY-MM-DD).
     */
    public ?string $tanggal = null;

    /**
     * Selected status filter for the datatable only ('', 'completed', 'in_progress', 'pending').
     */
    public string $statusFilter = '';

    /**
     * Mounted component hook.
     */
    public function onMount(): void
    {
        $this->keyword_filter = true;
        $this->sortBy = 'group_order';
        $this->sortDirection = 'asc';
        $this->length = 500;
    }

    /**
     * Reset pagination when status filter changes.
     */
    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Broadcast search keyword updates so parent page export uses the applied search filter.
     */
    public function updatedSearch(): void
    {
        $this->dispatch('history-search-updated', search: trim((string) ($this->search ?? '')));
    }

    /**
     * Sort datatable and broadcast active sort config so parent export replicates it.
     */
    public function datatableSort(mixed $field): void
    {
        $this->traitDatatableSort($field);

        $this->dispatch(
            'history-sort-updated',
            sortBy: (string) ($this->sortBy ?: 'group_order'),
            sortDirection: (string) ($this->sortDirection ?: 'asc')
        );
    }

    /**
     * Resolve the row CSS classes based on completion status.
     */
    protected function getRowClass(stdClass $item): string
    {
        if (! empty($item->finish_at)) {
            return 'bg-emerald-50/40 dark:bg-emerald-950/10 border-emerald-100 dark:border-emerald-950/20';
        }

        if (! empty($item->start_at)) {
            return 'bg-blue-50/30 dark:bg-blue-950/10 border-blue-100 dark:border-blue-950/20';
        }

        return 'bg-amber-50/20 dark:bg-amber-950/5 border-amber-100 dark:border-amber-950/10';
    }

    /**
     * Define the datatable columns (1 row per individual item or request).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getColumns(): array
    {
        return [
            [
                'key' => 'task_type',
                'name' => 'Tipe',
                'sortable' => true,
                'searchable' => true,
                'class' => fn($item) => $this->getRowClass($item) . ' w-32 align-top',
                'render' => function ($item) {
                    if ($item->task_type === 'Request') {
                        $html = '';

                        if (! empty($item->request_type)) {
                            $html .= '<div>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-purple-50 text-purple-700 dark:bg-purple-950/30 dark:text-purple-300 border border-purple-200/60">' . e((string) $item->request_type) . '</span>
                            </div>';
                        }

                        return $html . '</div>';
                    }

                    return '<div class="space-y-1">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300">
                            <span class="material-symbols-outlined text-xs">checklist</span> Rutinitas
                        </span>
                    </div>';
                },
            ],
            [
                'key' => 'activity_name',
                'name' => 'Nama Aktivitas',
                'sortable' => true,
                'searchable' => true,
                'class' => fn($item) => $this->getRowClass($item) . ' font-medium align-top min-w-[240px] whitespace-normal',
                'render' => function ($item) {

                    $html = '<div class="text-sm font-semibold text-slate-800 dark:text-slate-200 leading-snug uppercase">' . $item->activity_name . '</div>';

                    if (! empty($item->routine_note)) {
                        $html .= '<div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">' . e((string) $item->routine_note) . '</div>';
                    }

                    return $html;
                },
            ],
            [
                'name' => 'Status',
                'sortable' => false,
                'class' => fn($item) => $this->getRowClass($item) . ' w-32 text-center align-top',
                'render' => function ($item) {
                    if (! empty($item->finish_at)) {
                        return '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-400">
                            <span class="material-symbols-outlined text-sm">check_circle</span> Selesai
                        </span>';
                    }

                    if (! empty($item->start_at)) {
                        return '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800 dark:bg-blue-950/30 dark:text-blue-400">
                            <span class="material-symbols-outlined text-sm animate-spin">sync</span> Berjalan
                        </span>';
                    }

                    return '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 dark:bg-amber-950/30 dark:text-amber-500">
                        <span class="material-symbols-outlined text-sm">hourglass_empty</span> Belum Selesai
                    </span>';
                },
            ],
            [
                'key' => 'start_at',
                'name' => 'Jam Mulai',
                'sortable' => true,
                'searchable' => false,
                'class' => fn($item) => $this->getRowClass($item) . ' text-center w-24 align-top text-xs font-semibold',
                'render' => function ($item) {
                    $formatted = DailyJobdeskQueryService::formatTimeWib($item->start_at ?? null);

                    return $formatted !== '-'
                        ? $formatted
                        : '<span class="text-slate-400">-</span>';
                },
            ],
            [
                'key' => 'finish_at',
                'name' => 'Jam Selesai',
                'sortable' => true,
                'searchable' => false,
                'class' => fn($item) => $this->getRowClass($item) . ' text-center w-24 align-top text-xs font-semibold',
                'render' => function ($item) {
                    if (! empty($item->finish_at)) {
                        return DailyJobdeskQueryService::formatTimeWib($item->finish_at);
                    }

                    if (! empty($item->start_at)) {
                        return '<span class="text-blue-600 font-bold text-[11px] flex items-center justify-center gap-1"><span class="material-symbols-outlined text-xs animate-spin">sync</span> Berjalan</span>';
                    }

                    return '<span class="text-slate-400">-</span>';
                },
            ],
            [
                'name' => 'Durasi',
                'sortable' => false,
                'class' => fn($item) => $this->getRowClass($item) . ' text-center w-24 align-top text-xs font-semibold',
                'render' => function ($item) {
                    $duration = DailyJobdeskQueryService::formatDuration($item->start_at ?? null, $item->finish_at ?? null);

                    return $duration !== '-'
                        ? '<span class="text-slate-700 dark:text-slate-200 font-bold">' . $duration . '</span>'
                        : '<span class="text-slate-400">-</span>';
                },
            ],
            [
                'key' => 'logged_note',
                'name' => 'Catatan Laporan',
                'sortable' => false,
                'searchable' => true,
                'class' => fn($item) => $this->getRowClass($item) . ' text-xs align-top max-w-[200px] whitespace-normal',
                'render' => function ($item) {
                    if (! empty($item->logged_note)) {
                        return '<span class="italic text-slate-600 dark:text-slate-300">"' . e((string) $item->logged_note) . '"</span>';
                    }

                    return '<span class="text-slate-400">-</span>';
                },
            ],
            [
                'name' => 'Bukti Foto',
                'sortable' => false,
                'class' => fn($item) => $this->getRowClass($item) . ' align-top w-32',
                'render' => function ($item) {
                    if (! empty($item->attachments) && $item->attachments->isNotEmpty()) {
                        $html = '<div class="flex gap-1.5 overflow-x-auto max-w-[140px]">';
                        foreach ($item->attachments as $att) {
                            $url = asset('storage/' . $att->path);
                            $html .= '<a href="' . $url . '" target="_blank" class="size-8 rounded-lg border border-slate-200 overflow-hidden shrink-0 bg-slate-100 hover:opacity-80 transition">';
                            $html .= '<img src="' . $url . '" class="object-cover w-full h-full" alt="Bukti">';
                            $html .= '</a>';
                        }
                        $html .= '</div>';

                        return $html;
                    }

                    return '<span class="text-xs text-slate-400">-</span>';
                },
            ],
        ];
    }

    /**
     * Get the unified per-item query from DailyJobdeskQueryService.
     */
    public function getQuery(): Builder
    {
        if (! $this->petugasId || ! $this->tanggal) {
            return DB::table('helper_jobdesk_routines')->whereRaw('1 = 0');
        }

        $whitelistId = DailyJobdeskQueryService::resolveWhitelistId($this->petugasId) ?? 0;

        return DailyJobdeskQueryService::buildDailyRowsQuery($whitelistId, $this->tanggal);
    }

    /**
     * Process query with search and safe allow-listed sorting.
     */
    public function datatableGetProcessedQuery(): Builder
    {
        $query = $this->getQuery();

        DailyJobdeskQueryService::applyStatusFilter($query, $this->statusFilter);
        DailyJobdeskQueryService::applySearchFilter($query, is_string($this->search) ? $this->search : null);
        DailyJobdeskQueryService::applySort(
            $query,
            is_string($this->sortBy) ? $this->sortBy : 'group_order',
            is_string($this->sortDirection) ? $this->sortDirection : 'asc'
        );

        return $query;
    }

    /**
     * Fetch paginated data and attach photo attachments in one batch query.
     *
     * @return LengthAwarePaginator<int, stdClass>
     */
    public function datatableGetData(): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, stdClass> $paginated */
        $paginated = $this->datatablePaginate($this->datatableGetProcessedQuery());
        $historyIds = collect($paginated->items())->pluck('history_id')->filter()->unique()->values()->all();

        $attachments = ! empty($historyIds)
            ? HelperJobdeskDailyHistoryAttachment::whereIn('helper_jobdesk_daily_histories', $historyIds)
            ->get()
            ->groupBy('helper_jobdesk_daily_histories')
            : collect();

        foreach ($paginated->items() as $item) {
            $item->attachments = $item->history_id && isset($attachments[$item->history_id])
                ? $attachments[$item->history_id]
                : collect();
        }

        return $paginated;
    }

    /**
     * Get the template view file.
     */
    public function getView(): string
    {
        return 'livewire.helper-jobdesk.history.datatable';
    }
}
