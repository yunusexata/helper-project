<?php

namespace App\Livewire\HelperJobdesk\Routine;

use App\Helpers\Alert;
use App\Helpers\PermissionHelper;
use App\Imports\DailyJobdeskRoutineImport;
use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskRoutine;
use App\Models\HelperJobdeskRoutineGroup;
use App\Models\User;
use App\Services\HelperJobdesk\DailyJobdeskQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;

#[Title('Daily Jobdesk Management')]
class Index extends Component
{
    use WithFileUploads;

    /**
     * Valid Indonesian weekday options.
     *
     * @var array<string, string>
     */
    public const DAYS = [
        'senin' => 'Senin',
        'selasa' => 'Selasa',
        'rabu' => 'Rabu',
        'kamis' => 'Kamis',
        'jumat' => 'Jumat',
        'sabtu' => 'Sabtu',
        'minggu' => 'Minggu',
    ];

    /**
     * Selected helper owner (User ID with role Helper).
     */
    public ?int $selectedHelperId = null;

    /**
     * Active day filter (senin..minggu).
     */
    public string $day = 'senin';

    /**
     * Permission flags resolved via PermissionHelper.
     */
    public bool $canCreate = false;

    public bool $canUpdate = false;

    public bool $canDelete = false;

    /**
     * Group modal form state.
     */
    public ?int $editingGroupId = null;

    public string $groupName = '';

    public string $groupNote = '';

    public int $groupOrder = 1;

    /**
     * Routine item modal form state.
     */
    public ?int $editingRoutineId = null;

    public ?int $routineGroupId = null;

    public string $activityName = '';

    public string $activityNote = '';

    public int $activityOrder = 1;

    /**
     * Copy schedule modal state.
     */
    public ?int $copyTargetHelperId = null;

    /**
     * @var array<int, string>
     */
    public array $copyTargetDays = [];

    public string $copyMode = 'replace';

    /**
     * Import Excel modal state.
     */
    public ?TemporaryUploadedFile $importFile = null;

    public string $importMode = 'replace';

    /**
     * Mount the component and enforce PermissionHelper access.
     */
    public function mount(): void
    {
        abort_unless(PermissionHelper::isRoutePermitted('helper_jobdesk_routine.index'), 403);

        $this->canCreate = PermissionHelper::isRoutePermitted('helper_jobdesk_routine.create');
        $this->canUpdate = PermissionHelper::isRoutePermitted('helper_jobdesk_routine.edit');
        $this->canDelete = PermissionHelper::isRoutePermitted('helper_jobdesk_routine.destroy');

        $todayDay = DailyJobdeskQueryService::indonesianDayName(now('Asia/Jakarta'));
        $this->day = array_key_exists($todayDay, self::DAYS) ? $todayDay : 'senin';

        $helpers = $this->getHelpersList();
        $this->selectedHelperId = $helpers->first()?->id;
    }

    /**
     * Get all users holding the Helper role.
     *
     * @return Collection<int, User>
     */
    protected function getHelpersList(): Collection
    {
        try {
            return User::role('Helper')->orderBy('name')->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Resolve or auto-create the EmployeeWhitelist for the selected helper owner.
     */
    protected function resolveSelectedWhitelist(): ?EmployeeWhitelist
    {
        if (! $this->selectedHelperId) {
            return null;
        }

        $helper = User::find($this->selectedHelperId);
        if (! $helper) {
            return null;
        }

        return EmployeeWhitelist::resolveOrCreateForUser($helper);
    }

    /**
     * Reset validation when switching helper owner.
     */
    public function updatedSelectedHelperId(): void
    {
        $this->resetErrorBag();
    }

    /**
     * Reset validation when switching day.
     */
    public function updatedDay(): void
    {
        if (! array_key_exists($this->day, self::DAYS)) {
            $this->day = 'senin';
        }

        $this->resetErrorBag();
    }

    /**
     * Open modal to create a new routine group.
     */
    public function openAddGroupModal(): void
    {
        abort_unless($this->canCreate, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            Alert::information($this, 'Silakan pilih petugas (Helper) terlebih dahulu.', 2500, Alert::ICON_WARNING);

            return;
        }

        $this->resetErrorBag();
        $this->editingGroupId = null;
        $this->groupName = '';
        $this->groupNote = '';

        $maxOrder = (int) (HelperJobdeskRoutineGroup::forOwner($whitelist->id)
            ->forDay($this->day)
            ->max('sort_order') ?? 0);
        $this->groupOrder = $maxOrder + 1;

        $this->dispatch('open-group-modal');
    }

    /**
     * Open modal to edit an existing routine group.
     */
    public function openEditGroupModal(int $groupId): void
    {
        abort_unless($this->canUpdate, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            return;
        }

        $group = HelperJobdeskRoutineGroup::forOwner($whitelist->id)
            ->whereKey($groupId)
            ->firstOrFail();

        $this->resetErrorBag();
        $this->editingGroupId = $group->id;
        $this->groupName = $group->name;
        $this->groupNote = $group->note ?? '';
        $this->groupOrder = $group->sort_order;

        $this->dispatch('open-group-modal');
    }

    /**
     * Close the group modal.
     */
    public function closeGroupModal(): void
    {
        $this->dispatch('close-group-modal');
    }

    /**
     * Save (create or update) a routine group and re-sequence orders within (owner, day).
     */
    public function saveGroup(): void
    {
        abort_unless($this->editingGroupId ? $this->canUpdate : $this->canCreate, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            Alert::information($this, 'Silakan pilih petugas (Helper) terlebih dahulu.', 2500, Alert::ICON_WARNING);

            return;
        }

        $this->validate([
            'groupName' => ['required', 'string', 'max:150'],
            'groupNote' => ['nullable', 'string', 'max:1000'],
            'groupOrder' => ['required', 'integer', 'min:1'],
        ], [
            'groupName.required' => 'Nama grup wajib diisi.',
            'groupOrder.required' => 'Urutan grup wajib diisi.',
            'groupOrder.min' => 'Urutan grup minimal 1.',
        ]);

        $cleanName = preg_replace('/^group\s*:\s*/i', '', trim($this->groupName)) ?? trim($this->groupName);
        $cleanName = preg_replace('/\s+/', ' ', trim($cleanName)) ?? trim($cleanName);

        if ($cleanName === '') {
            $this->addError('groupName', 'Nama grup tidak boleh kosong.');

            return;
        }

        DB::transaction(function () use ($whitelist, $cleanName): void {
            $data = [
                'employee_whitelists_id' => $whitelist->id,
                'employee_whitelists_name' => $whitelist->name,
                'day' => $this->day,
                'name' => $cleanName,
                'note' => $this->groupNote !== '' ? trim($this->groupNote) : null,
                'sort_order' => $this->groupOrder,
            ];

            if ($this->editingGroupId) {
                $group = HelperJobdeskRoutineGroup::forOwner($whitelist->id)
                    ->whereKey($this->editingGroupId)
                    ->firstOrFail();
                $group->update($data);
            } else {
                $group = HelperJobdeskRoutineGroup::create($data);
            }

            $this->resequenceGroups($whitelist->id, $this->day, $group, $this->groupOrder);
        });

        $this->closeGroupModal();
        Alert::information($this, 'Grup rutinitas berhasil disimpan.');
    }

    /**
     * Delete a routine group and all of its items, then normalize remaining group orders.
     */
    public function deleteGroup(int $groupId): void
    {
        abort_unless($this->canDelete, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            return;
        }

        $group = HelperJobdeskRoutineGroup::forOwner($whitelist->id)
            ->whereKey($groupId)
            ->firstOrFail();

        $groupName = $group->name;
        $day = $group->day;

        DB::transaction(function () use ($group, $whitelist, $day): void {
            HelperJobdeskRoutine::where('helper_jobdesk_routine_group_id', $group->id)->delete();
            $group->delete();
            $this->resequenceGroups($whitelist->id, $day);
        });

        Alert::information($this, "Grup {$groupName} dan seluruh aktivitasnya berhasil dihapus.");
    }

    /**
     * Open modal to add a new checklist item inside a specific group.
     */
    public function openAddRoutineModal(int $groupId): void
    {
        abort_unless($this->canCreate, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            return;
        }

        $group = HelperJobdeskRoutineGroup::forOwner($whitelist->id)
            ->whereKey($groupId)
            ->firstOrFail();

        $this->resetErrorBag();
        $this->editingRoutineId = null;
        $this->routineGroupId = $group->id;
        $this->activityName = '';
        $this->activityNote = '';

        $maxOrder = (int) (HelperJobdeskRoutine::where('helper_jobdesk_routine_group_id', $group->id)->max('sort_order') ?? 0);
        $this->activityOrder = $maxOrder + 1;

        $this->dispatch('open-routine-modal');
    }

    /**
     * Open modal to edit an existing checklist item.
     */
    public function openEditRoutineModal(int $routineId): void
    {
        abort_unless($this->canUpdate, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            return;
        }

        $routine = HelperJobdeskRoutine::where('employee_whitelists_id', $whitelist->id)
            ->whereKey($routineId)
            ->firstOrFail();

        $this->resetErrorBag();
        $this->editingRoutineId = $routine->id;
        $this->routineGroupId = $routine->helper_jobdesk_routine_group_id;
        $this->activityName = $routine->activity_name;
        $this->activityNote = $routine->note ?? '';
        $this->activityOrder = $routine->sort_order;

        $this->dispatch('open-routine-modal');
    }

    /**
     * Close the routine item modal.
     */
    public function closeRoutineModal(): void
    {
        $this->dispatch('close-routine-modal');
    }

    /**
     * Save (create or update) an individual checklist routine item and normalize orders within its group.
     */
    public function saveRoutine(): void
    {
        abort_unless($this->editingRoutineId ? $this->canUpdate : $this->canCreate, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            return;
        }

        $this->validate([
            'routineGroupId' => ['required', 'integer'],
            'activityName' => ['required', 'string', 'max:255'],
            'activityNote' => ['nullable', 'string', 'max:1000'],
            'activityOrder' => ['required', 'integer', 'min:1'],
        ], [
            'routineGroupId.required' => 'Grup tugas wajib dipilih.',
            'activityName.required' => 'Nama aktivitas wajib diisi.',
            'activityOrder.required' => 'Urutan aktivitas wajib diisi.',
            'activityOrder.min' => 'Urutan aktivitas minimal 1.',
        ]);

        $targetGroup = HelperJobdeskRoutineGroup::forOwner($whitelist->id)
            ->forDay($this->day)
            ->whereKey($this->routineGroupId)
            ->firstOrFail();

        DB::transaction(function () use ($whitelist, $targetGroup): void {
            $previousGroupId = null;

            $data = [
                'helper_jobdesk_routine_group_id' => $targetGroup->id,
                'employee_whitelists_id' => $whitelist->id,
                'day' => $this->day,
                'activity_name' => trim($this->activityName),
                'note' => $this->activityNote !== '' ? trim($this->activityNote) : null,
                'sort_order' => $this->activityOrder,
            ];

            if ($this->editingRoutineId) {
                $routine = HelperJobdeskRoutine::where('employee_whitelists_id', $whitelist->id)
                    ->whereKey($this->editingRoutineId)
                    ->firstOrFail();
                $previousGroupId = $routine->helper_jobdesk_routine_group_id;
                $routine->update($data);
            } else {
                $routine = HelperJobdeskRoutine::create($data);
            }

            $this->resequenceRoutinesInGroup($targetGroup->id, $routine, $this->activityOrder);

            if ($previousGroupId !== null && $previousGroupId !== $targetGroup->id) {
                $this->resequenceRoutinesInGroup($previousGroupId);
            }
        });

        $this->closeRoutineModal();
        Alert::information($this, 'Aktivitas rutinitas berhasil disimpan.');
    }

    /**
     * Delete an individual routine item and normalize orders inside its group.
     */
    public function deleteRoutine(int $routineId): void
    {
        abort_unless($this->canDelete, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            return;
        }

        $routine = HelperJobdeskRoutine::where('employee_whitelists_id', $whitelist->id)
            ->whereKey($routineId)
            ->firstOrFail();

        $groupId = $routine->helper_jobdesk_routine_group_id;

        DB::transaction(function () use ($routine, $groupId): void {
            $routine->delete();
            $this->resequenceRoutinesInGroup($groupId);
        });

        Alert::information($this, 'Aktivitas berhasil dihapus.');
    }

    /**
     * Open the Copy Schedule (Salin Jadwal) modal.
     */
    public function openCopyModal(): void
    {
        abort_unless($this->canCreate, 403);

        if (! $this->selectedHelperId) {
            Alert::information($this, 'Silakan pilih petugas sumber terlebih dahulu.', 2500, Alert::ICON_WARNING);

            return;
        }

        $this->resetErrorBag();
        $this->copyTargetHelperId = $this->selectedHelperId;
        $this->copyTargetDays = [];
        $this->copyMode = 'replace';

        $this->dispatch('open-copy-modal');
    }

    /**
     * Close the Copy Schedule modal.
     */
    public function closeCopyModal(): void
    {
        $this->dispatch('close-copy-modal');
    }

    /**
     * Copy all groups and routine items from current (selectedHelper, day) to target helper and day(s).
     */
    public function copySchedule(): void
    {
        abort_unless($this->canCreate, 403);

        $sourceWhitelist = $this->resolveSelectedWhitelist();
        if (! $sourceWhitelist) {
            return;
        }

        $this->validate([
            'copyTargetHelperId' => ['required', 'integer', 'exists:users,id'],
            'copyTargetDays' => ['required', 'array', 'min:1'],
            'copyTargetDays.*' => ['required', 'string', 'in:'.implode(',', array_keys(self::DAYS))],
            'copyMode' => ['required', 'in:replace,append'],
        ], [
            'copyTargetHelperId.required' => 'Petugas tujuan wajib dipilih.',
            'copyTargetDays.required' => 'Pilih minimal satu hari tujuan.',
            'copyTargetDays.min' => 'Pilih minimal satu hari tujuan.',
        ]);

        $sourceGroups = HelperJobdeskRoutineGroup::forOwner($sourceWhitelist->id)
            ->forDay($this->day)
            ->with('routines')
            ->orderBy('sort_order')
            ->get();

        if ($sourceGroups->isEmpty()) {
            $this->addError('copyTargetDays', 'Jadwal sumber pada hari ini masih kosong.');

            return;
        }

        $targetUser = User::findOrFail((int) $this->copyTargetHelperId);
        $targetWhitelist = EmployeeWhitelist::resolveOrCreateForUser($targetUser);

        $targetDays = array_values(array_unique($this->copyTargetDays));
        $copiedDaysCount = 0;

        DB::transaction(function () use ($sourceWhitelist, $sourceGroups, $targetWhitelist, $targetDays, &$copiedDaysCount): void {
            foreach ($targetDays as $targetDay) {
                // Skip exact self-overwrite to avoid wiping source before reading or duplicating unintentionally
                if ($targetWhitelist->id === $sourceWhitelist->id && $targetDay === $this->day) {
                    continue;
                }

                if ($this->copyMode === 'replace') {
                    HelperJobdeskRoutine::where('employee_whitelists_id', $targetWhitelist->id)
                        ->where('day', $targetDay)
                        ->delete();

                    HelperJobdeskRoutineGroup::forOwner($targetWhitelist->id)
                        ->forDay($targetDay)
                        ->delete();

                    $nextGroupOrder = 1;
                } else {
                    $nextGroupOrder = (int) (HelperJobdeskRoutineGroup::forOwner($targetWhitelist->id)
                        ->forDay($targetDay)
                        ->max('sort_order') ?? 0) + 1;
                }

                foreach ($sourceGroups as $sourceGroup) {
                    $newGroup = HelperJobdeskRoutineGroup::create([
                        'employee_whitelists_id' => $targetWhitelist->id,
                        'employee_whitelists_name' => $targetWhitelist->name,
                        'day' => $targetDay,
                        'name' => $sourceGroup->name,
                        'note' => $sourceGroup->note,
                        'sort_order' => $nextGroupOrder++,
                    ]);

                    $itemOrder = 1;
                    foreach ($sourceGroup->routines as $sourceItem) {
                        HelperJobdeskRoutine::create([
                            'helper_jobdesk_routine_group_id' => $newGroup->id,
                            'employee_whitelists_id' => $targetWhitelist->id,
                            'day' => $targetDay,
                            'activity_name' => $sourceItem->activity_name,
                            'note' => $sourceItem->note,
                            'sort_order' => $itemOrder++,
                        ]);
                    }
                }

                $copiedDaysCount++;
            }
        });

        if ($copiedDaysCount === 0) {
            $this->addError('copyTargetDays', 'Hari dan petugas tujuan sama dengan sumber. Pilih hari atau petugas lain.');

            return;
        }

        $this->closeCopyModal();
        Alert::information($this, "Jadwal berhasil disalin ke {$copiedDaysCount} hari untuk {$targetWhitelist->name}.");
    }

    /**
     * Open the Import Excel modal.
     */
    public function openImportModal(): void
    {
        abort_unless($this->canCreate, 403);

        if (! $this->selectedHelperId) {
            Alert::information($this, 'Silakan pilih petugas (Helper) terlebih dahulu.', 2500, Alert::ICON_WARNING);

            return;
        }

        $this->resetErrorBag();
        $this->importFile = null;
        $this->importMode = 'replace';

        $this->dispatch('open-import-modal');
    }

    /**
     * Close the Import Excel modal.
     */
    public function closeImportModal(): void
    {
        $this->dispatch('close-import-modal');
    }

    /**
     * Import routine groups and items from an uploaded Excel/CSV file for the selected helper and day.
     */
    public function importExcel(): void
    {
        abort_unless($this->canCreate, 403);

        $whitelist = $this->resolveSelectedWhitelist();
        if (! $whitelist) {
            return;
        }

        $this->validate([
            'importFile' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
            'importMode' => ['required', 'in:replace,append'],
        ], [
            'importFile.required' => 'File Excel wajib dipilih.',
            'importFile.mimes' => 'Format file harus .xlsx, .xls, atau .csv.',
            'importFile.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        if (! $this->importFile instanceof TemporaryUploadedFile) {
            return;
        }

        $import = new DailyJobdeskRoutineImport($whitelist, $this->day, $this->importMode);
        Excel::import($import, $this->importFile);

        $this->importFile = null;
        $this->closeImportModal();
        Alert::information($this, "Berhasil mengimpor {$import->importedGroupsCount} grup dan {$import->importedItemsCount} aktivitas.");
    }

    /**
     * Normalize group order consecutively (1..G) within (whitelist, day).
     */
    protected function resequenceGroups(
        int $whitelistId,
        string $day,
        ?HelperJobdeskRoutineGroup $inserted = null,
        ?int $targetOrder = null
    ): void {
        $query = HelperJobdeskRoutineGroup::forOwner($whitelistId)
            ->forDay($day)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($inserted !== null) {
            $query->where('id', '!=', $inserted->id);
        }

        $groups = $query->get()->all();

        if ($inserted !== null && $targetOrder !== null) {
            $targetIndex = max(0, min(count($groups), $targetOrder - 1));
            array_splice($groups, $targetIndex, 0, [$inserted]);
        }

        foreach ($groups as $index => $item) {
            if ($item->sort_order !== $index + 1) {
                $item->update(['sort_order' => $index + 1]);
            }
        }
    }

    /**
     * Normalize routine item order consecutively (1..K) within a specific routine group.
     */
    protected function resequenceRoutinesInGroup(
        int $groupId,
        ?HelperJobdeskRoutine $inserted = null,
        ?int $targetOrder = null
    ): void {
        $query = HelperJobdeskRoutine::where('helper_jobdesk_routine_group_id', $groupId)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($inserted !== null) {
            $query->where('id', '!=', $inserted->id);
        }

        $routines = $query->get()->all();

        if ($inserted !== null && $targetOrder !== null) {
            $targetIndex = max(0, min(count($routines), $targetOrder - 1));
            array_splice($routines, $targetIndex, 0, [$inserted]);
        }

        foreach ($routines as $index => $item) {
            if ($item->sort_order !== $index + 1) {
                $item->update(['sort_order' => $index + 1]);
            }
        }
    }

    /**
     * Render the component view.
     */
    public function render(): View
    {
        $helpersList = $this->getHelpersList();
        $selectedHelper = $helpersList->firstWhere('id', $this->selectedHelperId);
        $whitelist = $selectedHelper ? EmployeeWhitelist::where('email', $selectedHelper->email)->first() : null;

        $routineGroups = $whitelist
            ? HelperJobdeskRoutineGroup::forOwner($whitelist->id)
                ->forDay($this->day)
                ->with('routines')
                ->orderBy('sort_order')
                ->get()
            : collect();

        $totalGroups = $routineGroups->count();
        $totalActivities = $routineGroups->sum(fn (HelperJobdeskRoutineGroup $group): int => $group->routines->count());

        return view('livewire.helper-jobdesk.routine.index', [
            'helpersList' => $helpersList,
            'selectedHelper' => $selectedHelper,
            'routineGroups' => $routineGroups,
            'totalGroups' => $totalGroups,
            'totalActivities' => $totalActivities,
            'days' => self::DAYS,
        ]);
    }
}
