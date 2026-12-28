<?php

namespace App\Imports;

use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskRoutine;
use App\Models\HelperJobdeskRoutineGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;

class DailyJobdeskRoutineImport implements Import, SkipsEmptyRows, ToCollection, WithCustomCsvSettings
{
    public int $importedGroupsCount = 0;

    public int $importedItemsCount = 0;

    public function __construct(
        public EmployeeWhitelist $whitelist,
        public string $day,
        public string $mode = 'replace',
    ) {}

    /**
     * Prevent PhpSpreadsheet from auto-detecting spaces or colons as CSV delimiters.
     *
     * @return array<string, mixed>
     */
    public function getCsvSettings(): array
    {
        return [
            'delimiter' => ',',
            'enclosure' => '"',
        ];
    }

    /**
     * Parse raw column-A lines using the "Group: " header rule.
     *
     * - Lines starting with "Group:" (case-insensitive) start a new group container (not a checkable item).
     * - Blank lines and literal "Kosong" lines (case-insensitive) are skipped.
     * - "Istirahat" and all other non-empty lines remain regular checkable items under the preceding group.
     * - No fallback "Umum" group is created; leading lines before any "Group:" header are only accepted
     *   when $hasExistingGroup is true (append mode with an existing trailing group).
     *
     * @param  iterable<int, mixed>  $rawLines
     * @return array{leading_items: array<int, string>, groups: array<int, array{name: string, items: array<int, string>}>}
     *
     * @throws ValidationException
     */
    public static function parseLines(iterable $rawLines, bool $hasExistingGroup = false): array
    {
        /** @var array<int, string> $leadingItems */
        $leadingItems = [];
        /** @var array<int, array{name: string, items: array<int, string>}> $groups */
        $groups = [];
        $currentGroupName = null;
        /** @var array<int, string> $currentGroupItems */
        $currentGroupItems = [];

        foreach ($rawLines as $rawLine) {
            if (! is_scalar($rawLine) && ! $rawLine instanceof \Stringable) {
                continue;
            }

            $text = preg_replace('/\s+/', ' ', trim((string) $rawLine)) ?? '';

            if ($text === '' || strtolower($text) === 'kosong') {
                continue;
            }

            if (preg_match('/^group\s*:\s*(.+)$/i', $text, $matches) === 1) {
                $groupName = trim($matches[1]);
                if ($groupName === '') {
                    continue;
                }

                if ($currentGroupName !== null) {
                    $groups[] = [
                        'name' => $currentGroupName,
                        'items' => $currentGroupItems,
                    ];
                }

                $currentGroupName = $groupName;
                $currentGroupItems = [];

                continue;
            }

            if ($currentGroupName !== null) {
                $currentGroupItems[] = $text;
            } elseif ($hasExistingGroup) {
                $leadingItems[] = $text;
            } else {
                throw ValidationException::withMessages([
                    'importFile' => 'Baris pertama yang berisi data harus diawali dengan "Group: Nama Grup".',
                ]);
            }
        }

        if ($currentGroupName !== null) {
            $groups[] = [
                'name' => $currentGroupName,
                'items' => $currentGroupItems,
            ];
        }

        return [
            'leading_items' => $leadingItems,
            'groups' => $groups,
        ];
    }

    /**
     * Process the imported worksheet collection.
     *
     * @param  Collection<int, Collection<int|string, mixed>>  $rows
     *
     * @throws ValidationException
     */
    public function collection(Collection $rows): void
    {
        $day = strtolower($this->day);
        $rawLines = $rows->map(fn (Collection $row): mixed => $row->get(0))->all();

        $lastExistingGroup = $this->mode === 'append'
            ? HelperJobdeskRoutineGroup::forOwner($this->whitelist->id)
                ->forDay($day)
                ->orderByDesc('sort_order')
                ->first()
            : null;

        $parsed = self::parseLines($rawLines, $lastExistingGroup !== null);

        if (empty($parsed['groups']) && empty($parsed['leading_items'])) {
            throw ValidationException::withMessages([
                'importFile' => 'File Excel tidak memiliki data grup atau aktivitas yang valid.',
            ]);
        }

        DB::transaction(function () use ($parsed, $day, $lastExistingGroup): void {
            if ($this->mode === 'replace') {
                HelperJobdeskRoutine::where('employee_whitelists_id', $this->whitelist->id)
                    ->where('day', $day)
                    ->delete();

                HelperJobdeskRoutineGroup::forOwner($this->whitelist->id)
                    ->forDay($day)
                    ->delete();

                $nextGroupOrder = 1;
            } else {
                if (! empty($parsed['leading_items']) && $lastExistingGroup !== null) {
                    $itemOrder = (int) (HelperJobdeskRoutine::where('helper_jobdesk_routine_group_id', $lastExistingGroup->id)
                        ->max('sort_order') ?? 0);

                    foreach ($parsed['leading_items'] as $activityName) {
                        $itemOrder++;
                        HelperJobdeskRoutine::create([
                            'helper_jobdesk_routine_group_id' => $lastExistingGroup->id,
                            'employee_whitelists_id' => $this->whitelist->id,
                            'day' => $day,
                            'activity_name' => $activityName,
                            'note' => null,
                            'sort_order' => $itemOrder,
                        ]);
                        $this->importedItemsCount++;
                    }
                }

                $nextGroupOrder = (int) (HelperJobdeskRoutineGroup::forOwner($this->whitelist->id)
                    ->forDay($day)
                    ->max('sort_order') ?? 0) + 1;
            }

            foreach ($parsed['groups'] as $groupData) {
                $group = HelperJobdeskRoutineGroup::create([
                    'employee_whitelists_id' => $this->whitelist->id,
                    'employee_whitelists_name' => $this->whitelist->name,
                    'day' => $day,
                    'name' => $groupData['name'],
                    'note' => null,
                    'sort_order' => $nextGroupOrder++,
                ]);
                $this->importedGroupsCount++;

                $itemOrder = 1;
                foreach ($groupData['items'] as $activityName) {
                    HelperJobdeskRoutine::create([
                        'helper_jobdesk_routine_group_id' => $group->id,
                        'employee_whitelists_id' => $this->whitelist->id,
                        'day' => $day,
                        'activity_name' => $activityName,
                        'note' => null,
                        'sort_order' => $itemOrder++,
                    ]);
                    $this->importedItemsCount++;
                }
            }
        });
    }
}
