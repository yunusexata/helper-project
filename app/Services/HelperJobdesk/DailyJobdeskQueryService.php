<?php

namespace App\Services\HelperJobdesk;

use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskRequest;
use App\Models\HelperJobdeskRoutine;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DailyJobdeskQueryService
{
    /**
     * Resolve EmployeeWhitelist ID from a Helper User ID.
     */
    public static function resolveWhitelistId(?int $petugasId): ?int
    {
        if (! $petugasId) {
            return null;
        }

        $byUserId = EmployeeWhitelist::where('user_id', $petugasId)->value('id');
        if ($byUserId !== null) {
            return (int) $byUserId;
        }

        $user = User::find($petugasId);
        if (! $user) {
            return null;
        }

        $byEmail = EmployeeWhitelist::where('email', $user->email)->value('id');

        return $byEmail !== null ? (int) $byEmail : null;
    }

    /**
     * Map any date to its lowercase Indonesian weekday name (senin..minggu).
     */
    public static function indonesianDayName(\DateTimeInterface|string $date): string
    {
        $days = [
            1 => 'senin',
            2 => 'selasa',
            3 => 'rabu',
            4 => 'kamis',
            5 => 'jumat',
            6 => 'sabtu',
            7 => 'minggu',
        ];

        $dayOfWeek = Carbon::parse($date)->dayOfWeekIso;

        return $days[$dayOfWeek] ?? 'senin';
    }

    /**
     * Build the unified per-item query combining helper-owned routines (1 row per item),
     * historical soft-deleted routine completions, and ad-hoc requests for a specific date.
     */
    public static function buildDailyRowsQuery(int $whitelistId, string $date): Builder
    {
        $dayName = self::indonesianDayName($date);

        // 1. Active routine items owned by this helper for the day of week (1 row per item)
        $routinesQuery = DB::table('helper_jobdesk_routines as r')
            ->join('helper_jobdesk_routine_groups as g', function ($join): void {
                $join->on('g.id', '=', 'r.helper_jobdesk_routine_group_id')
                    ->whereNull('g.deleted_at');
            })
            ->leftJoin('helper_jobdesk_daily_histories as h', function ($join) use ($whitelistId, $date): void {
                $join->on('h.subject_id', '=', 'r.id')
                    ->where('h.subject_type', '=', HelperJobdeskRoutine::class)
                    ->where('h.employee_whitelists_id', '=', $whitelistId)
                    ->whereNull('h.deleted_at')
                    ->where(function ($dateQuery) use ($date): void {
                        $dateQuery->whereDate('h.work_date', '=', $date)
                            ->orWhere(function ($fallback) use ($date): void {
                                $fallback->whereNull('h.work_date')
                                    ->whereDate('h.created_at', '=', $date);
                            });
                    });
            })
            ->where('r.employee_whitelists_id', '=', $whitelistId)
            ->where('r.day', '=', $dayName)
            ->whereNull('r.deleted_at')
            ->select([
                DB::raw("'Rutinitas' as task_type"),
                DB::raw('CAST(NULL AS VARCHAR) as request_type'),
                'g.sort_order as group_order',
                'r.sort_order as item_order',
                'g.name as category',
                'r.activity_name as activity_name',
                'r.note as routine_note',
                'h.id as history_id',
                'h.start_at as start_at',
                'h.finish_at as finish_at',
                'h.note as logged_note',
            ]);

        // 2. Historical routine logs for that date whose routine template/group was later soft-deleted
        $archivedRoutinesQuery = DB::table('helper_jobdesk_daily_histories as h')
            ->where('h.employee_whitelists_id', '=', $whitelistId)
            ->where('h.subject_type', '=', HelperJobdeskRoutine::class)
            ->whereNull('h.deleted_at')
            ->where(function ($dateQuery) use ($date): void {
                $dateQuery->whereDate('h.work_date', '=', $date)
                    ->orWhere(function ($fallback) use ($date): void {
                        $fallback->whereNull('h.work_date')
                            ->whereDate('h.created_at', '=', $date);
                    });
            })
            ->whereNotExists(function ($subQuery) use ($whitelistId, $dayName): void {
                $subQuery->select(DB::raw(1))
                    ->from('helper_jobdesk_routines as r2')
                    ->join('helper_jobdesk_routine_groups as g2', function ($join): void {
                        $join->on('g2.id', '=', 'r2.helper_jobdesk_routine_group_id')
                            ->whereNull('g2.deleted_at');
                    })
                    ->whereColumn('r2.id', 'h.subject_id')
                    ->where('r2.employee_whitelists_id', '=', $whitelistId)
                    ->where('r2.day', '=', $dayName)
                    ->whereNull('r2.deleted_at');
            })
            ->select([
                DB::raw("'Rutinitas' as task_type"),
                DB::raw('CAST(NULL AS VARCHAR) as request_type'),
                DB::raw('COALESCE(h.task_group_order, 9998) as group_order'),
                DB::raw('0 as item_order'),
                DB::raw("COALESCE(h.task_group_name, 'Rutinitas') as category"),
                DB::raw("COALESCE(h.activity_name_snapshot, 'Aktivitas Terhapus') as activity_name"),
                DB::raw('CAST(NULL AS TEXT) as routine_note'),
                'h.id as history_id',
                'h.start_at as start_at',
                'h.finish_at as finish_at',
                'h.note as logged_note',
            ]);

        // 3. Ad-hoc requests logged for this helper on this date
        $requestsQuery = DB::table('helper_jobdesk_requests as req')
            ->leftJoin('helper_jobdesk_daily_histories as h', function ($join) use ($whitelistId): void {
                $join->on('h.subject_id', '=', 'req.id')
                    ->where('h.subject_type', '=', HelperJobdeskRequest::class)
                    ->where('h.employee_whitelists_id', '=', $whitelistId)
                    ->whereNull('h.deleted_at');
            })
            ->where('req.employee_whitelists_id', '=', $whitelistId)
            ->whereNull('req.deleted_at')
            ->where(function ($dateQuery) use ($date): void {
                $dateQuery->whereDate('req.work_date', '=', $date)
                    ->orWhere(function ($fallback) use ($date): void {
                        $fallback->whereNull('req.work_date')
                            ->whereDate('req.created_at', '=', $date);
                    });
            })
            ->select([
                DB::raw("'Request' as task_type"),
                'req.type as request_type',
                DB::raw('0 as group_order'),
                DB::raw('0 as item_order'),
                DB::raw("'Request' as category"),
                'req.activity_name as activity_name',
                'req.note as routine_note',
                'h.id as history_id',
                'h.start_at as start_at',
                'h.finish_at as finish_at',
                'h.note as logged_note',
            ]);

        $unionQuery = $routinesQuery
            ->unionAll($archivedRoutinesQuery)
            ->unionAll($requestsQuery);

        return DB::query()->fromSub($unionQuery, 'combined_jobdesks');
    }

    /**
     * Apply case-insensitive keyword search across task type, group name, activity name, and report note.
     */
    public static function applySearchFilter(Builder $query, ?string $search): Builder
    {
        $keyword = trim((string) ($search ?? ''));
        if ($keyword === '') {
            return $query;
        }

        $driver = DB::connection()->getDriverName();
        $likeOperator = $driver === 'pgsql' ? 'ILIKE' : 'LIKE';

        return $query->where(function (Builder $subQuery) use ($keyword, $likeOperator): void {
            $subQuery->orWhere('task_type', $likeOperator, "%{$keyword}%")
                ->orWhere('request_type', $likeOperator, "%{$keyword}%")
                ->orWhere('category', $likeOperator, "%{$keyword}%")
                ->orWhere('activity_name', $likeOperator, "%{$keyword}%")
                ->orWhere('logged_note', $likeOperator, "%{$keyword}%");
        });
    }

    /**
     * Filter rows by derived completion status ('completed', 'in_progress', 'pending').
     */
    public static function applyStatusFilter(Builder $query, ?string $status): Builder
    {
        return match (trim((string) ($status ?? ''))) {
            'completed' => $query->whereNotNull('finish_at'),
            'in_progress' => $query->whereNotNull('start_at')->whereNull('finish_at'),
            'pending' => $query->whereNull('start_at')->whereNull('finish_at'),
            default => $query,
        };
    }

    /**
     * Apply allow-listed sorting shared between History Datatable and Excel Export.
     */
    public static function applySort(Builder $query, ?string $sortBy = 'group_order', ?string $sortDirection = 'asc'): Builder
    {
        $column = $sortBy ?: 'group_order';
        $direction = strtolower((string) $sortDirection) === 'desc' ? 'desc' : 'asc';

        $allowedSortColumns = ['group_order', 'task_type', 'category', 'activity_name', 'start_at', 'finish_at'];
        if (! in_array($column, $allowedSortColumns, true)) {
            $column = 'group_order';
        }

        if ($column === 'group_order') {
            $query->orderBy('group_order', $direction)
                ->orderBy('item_order', 'asc')
                ->orderByRaw('CASE WHEN start_at IS NULL THEN 1 ELSE 0 END, start_at ASC');
        } elseif ($column === 'start_at') {
            $query->orderByRaw("CASE WHEN start_at IS NULL THEN 1 ELSE 0 END, start_at {$direction}, group_order ASC, item_order ASC");
        } else {
            $query->orderBy($column, $direction)
                ->orderBy('group_order', 'asc')
                ->orderBy('item_order', 'asc');
        }

        return $query;
    }

    /**
     * Format a timestamp in WIB (Asia/Jakarta) as HH:mm, or '-' when empty.
     */
    public static function formatTimeWib(mixed $timestamp): string
    {
        if (! is_string($timestamp) && ! $timestamp instanceof \DateTimeInterface) {
            return '-';
        }

        if ($timestamp === '') {
            return '-';
        }

        return Carbon::parse($timestamp)->setTimezone('Asia/Jakarta')->format('H:i');
    }

    /**
     * Format elapsed duration consistently across desktop, mobile, and Excel export.
     */
    public static function formatDuration(mixed $startAt, mixed $finishAt): string
    {
        if ((! is_string($startAt) && ! $startAt instanceof \DateTimeInterface)
            || (! is_string($finishAt) && ! $finishAt instanceof \DateTimeInterface)
            || $startAt === ''
            || $finishAt === ''
        ) {
            return '-';
        }

        $start = Carbon::parse($startAt)->setTimezone('Asia/Jakarta');
        $finish = Carbon::parse($finishAt)->setTimezone('Asia/Jakarta');

        $diffInSeconds = max(0, (int) $start->diffInSeconds($finish));
        $hours = intdiv($diffInSeconds, 3600);
        $minutes = intdiv($diffInSeconds % 3600, 60);

        if ($hours > 0) {
            return "{$hours} jam {$minutes} mnt";
        }

        if ($minutes > 0) {
            return "{$minutes} menit";
        }

        $seconds = $diffInSeconds % 60;

        return "{$seconds} dtk";
    }

    /**
     * Derive human-readable status label.
     */
    public static function statusLabel(mixed $startAt, mixed $finishAt): string
    {
        if (! empty($finishAt)) {
            return 'Selesai';
        }

        if (! empty($startAt)) {
            return 'Berjalan';
        }

        return 'Belum Selesai';
    }
}
