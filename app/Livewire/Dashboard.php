<?php

namespace App\Livewire;

use App\Enums\HelperJobdeskRequestType;
use App\Exports\DailyJobdeskExport;
use App\Helpers\Alert;
use App\Helpers\PermissionHelper;
use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskDailyHistory;
use App\Models\HelperJobdeskDailyHistoryAttachment;
use App\Models\HelperJobdeskRequest;
use App\Models\HelperJobdeskRoutine;
use App\Models\HelperJobdeskRoutineGroup;
use App\Models\User;
use App\Services\HelperJobdesk\DailyJobdeskQueryService;
use DateTimeInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Title('Dashboard')]
class Dashboard extends Component
{
    use WithFileUploads;

    /**
     * Helper specific routine UI state.
     */
    public ?int $selectedGroupId = null;

    public ?int $expandedItemId = null;

    public string $note = '';

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $attachments = [];

    public ?EmployeeWhitelist $whitelist = null;

    /**
     * Helper specific ad-hoc request properties.
     */
    public ?string $requestType = null;

    public string $requestActivityName = '';

    public string $requestNote = '';

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $requestAttachments = [];

    public ?HelperJobdeskRequest $activeRequest = null;

    public ?HelperJobdeskDailyHistory $activeRequestHistory = null;

    /**
     * @var Collection<int, HelperJobdeskRequest>
     */
    public Collection $todayRequests;

    /**
     * Admin/Staff monitoring properties.
     */
    public ?int $adminSelectedHelperId = null;

    public string $adminSelectedTanggal = '';

    /**
     * @var Collection<int, User>
     */
    public Collection $helpersList;

    /**
     * Export Excel modal properties.
     */
    public ?int $exportPetugasId = null;

    public string $exportTanggalAwal = '';

    public string $exportTanggalAkhir = '';

    public bool $showExportModal = false;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->helpersList = collect();
        $this->todayRequests = collect();
        $this->adminSelectedTanggal = now('Asia/Jakarta')->format('Y-m-d');

        $user = auth()->user();

        if ($user instanceof User && $this->isHelperUser($user)) {
            $this->whitelist = EmployeeWhitelist::resolveOrCreateForUser($user);
            $this->selectDefaultGroup();
            $this->loadHelperRequests();
        } else {
            try {
                $this->helpersList = User::role('Helper')->orderBy('name')->get();
            } catch (\Throwable) {
                $this->helpersList = collect();
            }
            $this->adminSelectedHelperId = $this->helpersList->first()?->id;
        }
    }

    /**
     * Safely check whether the given user has the Helper role.
     */
    protected function isHelperUser(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole('Helper');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Build today's routine groups and per-item completion statuses for the authenticated Helper.
     *
     * @return Collection<int, stdClass>
     */
    protected function buildHelperRoutineGroups(): Collection
    {
        if (! $this->whitelist) {
            return collect();
        }

        $today = now('Asia/Jakarta');
        $todayDayName = DailyJobdeskQueryService::indonesianDayName($today);
        $todayDate = $today->toDateString();

        $groups = HelperJobdeskRoutineGroup::forOwner($this->whitelist->id)
            ->forDay($todayDayName)
            ->with('routines')
            ->orderBy('sort_order')
            ->get();

        if ($groups->isEmpty()) {
            return collect();
        }

        $historiesByRoutineId = HelperJobdeskDailyHistory::where('employee_whitelists_id', $this->whitelist->id)
            ->where('subject_type', HelperJobdeskRoutine::class)
            ->where(function ($query) use ($todayDate): void {
                $query->whereDate('work_date', $todayDate)
                    ->orWhere(function ($fallback) use ($todayDate): void {
                        $fallback->whereNull('work_date')
                            ->whereDate('created_at', $todayDate);
                    });
            })
            ->with('attachments')
            ->get()
            ->keyBy('subject_id');

        /** @var list<stdClass> $builtGroups */
        $builtGroups = [];

        foreach ($groups as $group) {
            /** @var list<stdClass> $builtItems */
            $builtItems = [];
            $completedItems = 0;
            $inProgressItems = 0;

            foreach ($group->routines as $routine) {
                /** @var HelperJobdeskDailyHistory|null $history */
                $history = $historiesByRoutineId->get($routine->id);
                $isCompleted = $history !== null && $history->finish_at !== null;
                $isInProgress = $history !== null && $history->finish_at === null;

                if ($isCompleted) {
                    $completedItems++;
                } elseif ($isInProgress) {
                    $inProgressItems++;
                }

                $itemObj = new stdClass;
                $itemObj->id = $routine->id;
                $itemObj->order = $routine->sort_order;
                $itemObj->activity_name = $routine->activity_name;
                $itemObj->instruction_note = $routine->note;
                $itemObj->is_completed = $isCompleted;
                $itemObj->is_in_progress = $isInProgress;
                $itemObj->history_id = $history?->id;
                $itemObj->start_at = $history?->start_at;
                $itemObj->finish_at = $history?->finish_at;
                $itemObj->logged_note = $history?->note;
                $itemObj->attachments = $history ? $history->attachments : collect();

                $builtItems[] = $itemObj;
            }

            $totalItems = count($builtItems);

            $groupObj = new stdClass;
            $groupObj->id = $group->id;
            $groupObj->order = $group->sort_order;
            $groupObj->name = $group->name;
            $groupObj->note = $group->note;
            $groupObj->items = collect($builtItems);
            $groupObj->total_items = $totalItems;
            $groupObj->completed_items = $completedItems;
            $groupObj->in_progress_items = $inProgressItems;
            $groupObj->is_completed = $totalItems > 0 && $completedItems === $totalItems;
            $groupObj->is_in_progress = $inProgressItems > 0 || ($completedItems > 0 && $completedItems < $totalItems);

            $builtGroups[] = $groupObj;
        }

        return collect($builtGroups);
    }

    /**
     * Find a routine item that strictly belongs to the current Helper owner and today's schedule.
     */
    protected function findOwnedTodayRoutine(int $routineId): ?HelperJobdeskRoutine
    {
        if (! $this->whitelist) {
            return null;
        }

        $todayDayName = DailyJobdeskQueryService::indonesianDayName(now('Asia/Jakarta'));

        return HelperJobdeskRoutine::with('routineGroup')
            ->whereKey($routineId)
            ->where('employee_whitelists_id', $this->whitelist->id)
            ->where('day', $todayDayName)
            ->whereHas('routineGroup', function ($query): void {
                $query->where('employee_whitelists_id', $this->whitelist->id);
            })
            ->first();
    }

    /**
     * Find today's daily history record for a specific routine item.
     */
    protected function findTodayRoutineHistory(int $routineId): ?HelperJobdeskDailyHistory
    {
        if (! $this->whitelist) {
            return null;
        }

        $todayDate = now('Asia/Jakarta')->toDateString();

        return HelperJobdeskDailyHistory::where('employee_whitelists_id', $this->whitelist->id)
            ->where('subject_id', $routineId)
            ->where('subject_type', HelperJobdeskRoutine::class)
            ->where(function ($query) use ($todayDate): void {
                $query->whereDate('work_date', $todayDate)
                    ->orWhere(function ($fallback) use ($todayDate): void {
                        $fallback->whereNull('work_date')
                            ->whereDate('created_at', $todayDate);
                    });
            })
            ->first();
    }

    /**
     * Select a specific routine group by ID.
     */
    public function selectGroup(int $groupId): void
    {
        $this->selectedGroupId = $groupId;
        $this->expandedItemId = null;
        $this->note = '';
        $this->attachments = [];
        $this->resetErrorBag();
    }

    /**
     * Switch directly to the immediate next routine group in sequence.
     */
    public function selectNextGroup(): void
    {
        $groups = $this->buildHelperRoutineGroups()->values();
        if ($groups->isEmpty()) {
            return;
        }

        $currentIndex = $groups->search(
            fn (stdClass $group): bool => (int) $group->id === $this->selectedGroupId
        );

        if ($currentIndex === false) {
            $this->selectGroup((int) $groups->first()->id);

            return;
        }

        $nextGroup = $groups->get($currentIndex + 1);
        if ($nextGroup !== null) {
            $this->selectGroup((int) $nextGroup->id);
        }
    }

    /**
     * Resolve the default active group ID: the group with the latest completed item today,
     * falling back to an in-progress group or the first group when none are completed yet.
     *
     * @param  Collection<int, stdClass>  $groups
     */
    protected function resolveDefaultGroupId(Collection $groups): ?int
    {
        if ($groups->isEmpty()) {
            return null;
        }

        $latestGroupId = null;
        $latestKey = [-1, -1];

        foreach ($groups as $group) {
            /** @var Collection<int, stdClass> $items */
            $items = $group->items;
            foreach ($items as $item) {
                if (! (bool) $item->is_completed) {
                    continue;
                }

                $finishTimestamp = $item->finish_at instanceof DateTimeInterface
                    ? $item->finish_at->getTimestamp()
                    : 0;
                $historyId = is_int($item->history_id) ? $item->history_id : 0;
                $key = [$finishTimestamp, $historyId];

                if ($key > $latestKey) {
                    $latestKey = $key;
                    $latestGroupId = (int) $group->id;
                }
            }
        }

        if ($latestGroupId !== null) {
            return $latestGroupId;
        }

        $inProgressGroup = $groups->first(fn (stdClass $g): bool => (int) $g->in_progress_items > 0);
        if ($inProgressGroup !== null) {
            return (int) $inProgressGroup->id;
        }

        return (int) $groups->first()->id;
    }

    /**
     * Select the default active group (the group with the latest completed item today).
     */
    public function selectDefaultGroup(): void
    {
        $defaultGroupId = $this->resolveDefaultGroupId($this->buildHelperRoutineGroups());

        if ($defaultGroupId !== null) {
            $this->selectGroup($defaultGroupId);
        } else {
            $this->selectedGroupId = null;
        }
    }

    /**
     * Automatically select the first incomplete routine group.
     */
    public function selectNextIncomplete(): void
    {
        $groups = $this->buildHelperRoutineGroups();
        $firstIncomplete = $groups->first(fn (stdClass $group): bool => ! (bool) $group->is_completed);

        if ($firstIncomplete !== null) {
            $this->selectGroup((int) $firstIncomplete->id);
        } elseif ($groups->isNotEmpty()) {
            $this->selectGroup((int) $groups->first()->id);
        } else {
            $this->selectedGroupId = null;
        }
    }

    /**
     * Expand or collapse the inline Note + Photo panel for a single routine item.
     */
    public function toggleItemDetail(int $routineId): void
    {
        if ($this->expandedItemId === $routineId) {
            $this->expandedItemId = null;
        } else {
            $this->expandedItemId = $routineId;
        }

        $this->note = '';
        $this->attachments = [];
        $this->resetErrorBag();
    }

    /**
     * Remove a single uploaded photo preview for routine items.
     */
    public function removeAttachment(int $index): void
    {
        unset($this->attachments[$index]);
        $this->attachments = array_values($this->attachments);
    }

    /**
     * Remove a single uploaded photo preview for ad-hoc requests.
     */
    public function removeRequestAttachment(int $index): void
    {
        unset($this->requestAttachments[$index]);
        $this->requestAttachments = array_values($this->requestAttachments);
    }

    /**
     * Start an individual routine checklist item (Mulai).
     */
    public function startRoutineItem(int $routineId): void
    {
        if ($this->whitelist === null) {
            abort(403);
        }

        $routine = $this->findOwnedTodayRoutine($routineId);
        if ($routine === null) {
            abort(403, 'Aktivitas rutinitas tidak valid untuk petugas ini.');
        }

        if ($this->findTodayRoutineHistory($routine->id) !== null) {
            return;
        }

        HelperJobdeskDailyHistory::create([
            'employee_whitelists_id' => $this->whitelist->id,
            'employee_whitelists_name' => $this->whitelist->name,
            'work_date' => now('Asia/Jakarta')->toDateString(),
            'subject_id' => $routine->id,
            'subject_type' => HelperJobdeskRoutine::class,
            'task_group_order' => $routine->routineGroup?->sort_order,
            'task_group_name' => $routine->routineGroup?->name,
            'activity_name_snapshot' => $routine->activity_name,
            'start_at' => now(),
            'finish_at' => null,
        ]);

        $this->selectedGroupId = $routine->helper_jobdesk_routine_group_id;
        $this->expandedItemId = $routine->id;
        $this->note = '';
        $this->attachments = [];
        $this->resetErrorBag();

        Alert::information($this, 'Tugas dimulai. Timer sedang berjalan.');
    }

    /**
     * Manually check / complete an individual routine checklist item (with optional note & photos).
     */
    public function completeRoutineItem(int $routineId, bool $withDetails = false): void
    {
        if ($this->whitelist === null) {
            abort(403);
        }

        $routine = $this->findOwnedTodayRoutine($routineId);
        if ($routine === null) {
            abort(403, 'Aktivitas rutinitas tidak valid untuk petugas ini.');
        }

        $existing = $this->findTodayRoutineHistory($routine->id);
        if ($existing !== null && $existing->finish_at !== null) {
            return;
        }

        $shouldUseDetails = $withDetails || $this->expandedItemId === $routine->id;
        $noteToSave = null;
        $filesToSave = [];

        if ($shouldUseDetails) {
            $this->validate([
                'note' => ['nullable', 'string', 'max:1000'],
                'attachments.*' => ['nullable', 'image', 'max:5120'],
            ]);

            $noteToSave = trim($this->note) !== '' ? trim($this->note) : null;
            $filesToSave = $this->attachments;
        }

        if ($existing !== null) {
            $existing->update([
                'finish_at' => now(),
                'note' => $noteToSave,
            ]);
            $history = $existing;
        } else {
            $now = now();
            $history = HelperJobdeskDailyHistory::create([
                'employee_whitelists_id' => $this->whitelist->id,
                'employee_whitelists_name' => $this->whitelist->name,
                'work_date' => now('Asia/Jakarta')->toDateString(),
                'subject_id' => $routine->id,
                'subject_type' => HelperJobdeskRoutine::class,
                'task_group_order' => $routine->routineGroup?->sort_order,
                'task_group_name' => $routine->routineGroup?->name,
                'activity_name_snapshot' => $routine->activity_name,
                'start_at' => $now,
                'finish_at' => $now,
                'note' => $noteToSave,
            ]);
        }

        foreach ($filesToSave as $attachment) {
            $path = $attachment->store('daily-history-attachments', 'public');
            HelperJobdeskDailyHistoryAttachment::create([
                'helper_jobdesk_daily_histories' => $history->id,
                'disk' => 'public',
                'path' => $path,
            ]);
        }

        $this->selectedGroupId = $routine->helper_jobdesk_routine_group_id;
        if ($this->expandedItemId === $routine->id) {
            $this->expandedItemId = null;
        }
        $this->note = '';
        $this->attachments = [];
        $this->resetErrorBag();

        $groups = $this->buildHelperRoutineGroups()->values();
        $currentIndex = $groups->search(
            fn (stdClass $group): bool => (int) $group->id === $routine->helper_jobdesk_routine_group_id
        );

        if (is_int($currentIndex)) {
            $currentGroup = $groups->get($currentIndex);
            $nextGroup = $groups->get($currentIndex + 1);
            /** @var Collection<int, stdClass> $currentItems */
            $currentItems = $currentGroup !== null ? $currentGroup->items : collect();
            $lastItem = $currentItems->last();

            if ($lastItem !== null && (int) $lastItem->id === $routine->id && $nextGroup !== null) {
                $this->selectGroup((int) $nextGroup->id);
                Alert::information($this, "Lanjut ke grup {$nextGroup->name}.");

                return;
            }
        }

        Alert::information($this, 'Aktivitas selesai dicentang.');
    }

    /**
     * Cancel / undo an in-progress or accidentally completed routine item for today.
     */
    public function cancelRoutineItem(int $routineId): void
    {
        if ($this->whitelist === null) {
            abort(403);
        }

        $routine = $this->findOwnedTodayRoutine($routineId);
        if ($routine === null) {
            abort(403, 'Aktivitas rutinitas tidak valid untuk petugas ini.');
        }

        $history = $this->findTodayRoutineHistory($routine->id);
        if ($history !== null) {
            $history->delete();
        }

        if ($this->expandedItemId === $routine->id) {
            $this->expandedItemId = null;
            $this->note = '';
            $this->attachments = [];
            $this->resetErrorBag();
        }

        Alert::information($this, 'Status aktivitas dikembalikan ke belum selesai.');
    }

    /**
     * Load today's requests and any currently in-progress request for the helper.
     */
    public function loadHelperRequests(): void
    {
        if (! $this->whitelist) {
            $this->activeRequest = null;
            $this->activeRequestHistory = null;
            $this->todayRequests = collect();

            return;
        }

        $todayDate = now('Asia/Jakarta')->toDateString();

        $requests = HelperJobdeskRequest::where('employee_whitelists_id', $this->whitelist->id)
            ->where(function ($query) use ($todayDate): void {
                $query->whereDate('work_date', $todayDate)
                    ->orWhere(function ($fallback) use ($todayDate): void {
                        $fallback->whereNull('work_date')
                            ->whereDate('created_at', $todayDate);
                    });
            })
            ->with(['dailyHistories.attachments'])
            ->latest()
            ->get();

        $activeReq = null;
        $activeHist = null;

        foreach ($requests as $req) {
            $inProgressHistory = $req->dailyHistories
                ->whereNull('finish_at')
                ->where('employee_whitelists_id', $this->whitelist->id)
                ->first();

            if ($inProgressHistory && ! $activeReq) {
                $activeReq = $req;
                $activeHist = $inProgressHistory;
            }
        }

        $this->activeRequest = $activeReq;
        $this->activeRequestHistory = $activeHist;
        $this->todayRequests = $requests;
    }

    /**
     * Start a new ad-hoc jobdesk request.
     */
    public function startRequest(): void
    {
        if (! $this->whitelist) {
            return;
        }

        if ($this->activeRequest) {
            Alert::information($this, 'Ada pekerjaan request yang sedang berjalan.', 2500, Alert::ICON_WARNING);

            return;
        }

        $this->requestType = $this->requestType !== null && trim($this->requestType) !== ''
            ? trim($this->requestType)
            : null;

        $this->validate([
            'requestType' => ['required', 'string', Rule::in(HelperJobdeskRequestType::values())],
            'requestActivityName' => ['required', 'string', 'min:3', 'max:1000'],
        ], [
            'requestType.required' => 'Jenis pekerjaan request wajib dipilih.',
            'requestType.in' => 'Jenis pekerjaan request tidak valid.',
            'requestActivityName.required' => 'Nama pekerjaan request wajib diisi.',
            'requestActivityName.min' => 'Nama pekerjaan minimal 3 karakter.',
        ]);

        $today = now('Asia/Jakarta');

        $request = HelperJobdeskRequest::create([
            'day' => DailyJobdeskQueryService::indonesianDayName($today),
            'work_date' => $today->toDateString(),
            'type' => $this->requestType,
            'activity_name' => trim($this->requestActivityName),
            'note' => null,
            'employee_whitelists_id' => $this->whitelist->id,
            'employee_whitelists_name' => $this->whitelist->name,
        ]);

        HelperJobdeskDailyHistory::create([
            'employee_whitelists_id' => $this->whitelist->id,
            'employee_whitelists_name' => $this->whitelist->name,
            'work_date' => $today->toDateString(),
            'subject_id' => $request->id,
            'subject_type' => HelperJobdeskRequest::class,
            'task_group_name' => 'Request',
            'activity_name_snapshot' => $request->activity_name,
            'start_at' => now(),
            'finish_at' => null,
        ]);

        $this->requestType = null;
        $this->requestActivityName = '';
        $this->requestNote = '';
        $this->requestAttachments = [];
        $this->resetErrorBag();

        $this->loadHelperRequests();
        Alert::information($this, 'Pekerjaan request dimulai. Timer sedang berjalan.');
    }

    /**
     * Complete the currently active jobdesk request.
     */
    public function completeRequest(): void
    {
        if (! $this->whitelist || ! $this->activeRequest || ! $this->activeRequestHistory) {
            return;
        }

        $this->validate([
            'requestNote' => ['nullable', 'string', 'max:1000'],
            'requestAttachments.*' => ['nullable', 'image', 'max:5120'],
        ]);

        $this->activeRequestHistory->update([
            'finish_at' => now(),
            'note' => trim($this->requestNote) !== '' ? trim($this->requestNote) : null,
        ]);

        foreach ($this->requestAttachments as $attachment) {
            $path = $attachment->store('daily-history-attachments', 'public');
            HelperJobdeskDailyHistoryAttachment::create([
                'helper_jobdesk_daily_histories' => $this->activeRequestHistory->id,
                'disk' => 'public',
                'path' => $path,
            ]);
        }

        $this->requestNote = '';
        $this->requestAttachments = [];
        $this->resetErrorBag();

        $this->loadHelperRequests();
        Alert::information($this, 'Pekerjaan request berhasil diselesaikan.');
    }

    /**
     * Cancel the currently active jobdesk request.
     */
    public function cancelRequest(): void
    {
        if (! $this->whitelist || ! $this->activeRequest || ! $this->activeRequestHistory) {
            return;
        }

        $this->activeRequestHistory->delete();
        $this->activeRequest->delete();

        $this->requestNote = '';
        $this->requestAttachments = [];
        $this->resetErrorBag();

        $this->loadHelperRequests();
        Alert::information($this, 'Pekerjaan request telah dibatalkan.');
    }

    /**
     * Open the export Excel modal.
     */
    public function openExportModal(): void
    {
        abort_unless(
            auth()->check() && ! $this->isHelperUser(auth()->user()) && PermissionHelper::isRoutePermitted('helper_jobdesk_daily_history.export'),
            403
        );

        $this->resetValidation();
        $this->exportPetugasId = $this->adminSelectedHelperId ?? $this->helpersList->first()?->id;
        $this->exportTanggalAwal = $this->adminSelectedTanggal ?: now('Asia/Jakarta')->format('Y-m-d');
        $this->exportTanggalAkhir = $this->adminSelectedTanggal ?: now('Asia/Jakarta')->format('Y-m-d');
        $this->showExportModal = true;
        $this->dispatch('open-export-modal');
    }

    /**
     * Close the export Excel modal.
     */
    public function closeExportModal(): void
    {
        $this->showExportModal = false;
        $this->resetValidation();
        $this->dispatch('close-export-modal');
    }

    /**
     * Export daily jobdesk report to Excel.
     */
    public function exportExcel(): BinaryFileResponse
    {
        abort_unless(
            auth()->check() && ! $this->isHelperUser(auth()->user()) && PermissionHelper::isRoutePermitted('helper_jobdesk_daily_history.export'),
            403,
            'Anda tidak memiliki izin untuk melakukan export.'
        );

        $this->validate([
            'exportPetugasId' => ['required', 'exists:users,id'],
            'exportTanggalAwal' => ['required', 'date'],
            'exportTanggalAkhir' => ['required', 'date', 'after_or_equal:exportTanggalAwal'],
        ], [
            'exportPetugasId.required' => 'Silakan pilih petugas terlebih dahulu.',
            'exportPetugasId.exists' => 'Petugas yang dipilih tidak valid.',
            'exportTanggalAwal.required' => 'Tanggal awal wajib diisi.',
            'exportTanggalAwal.date' => 'Format tanggal awal tidak valid.',
            'exportTanggalAkhir.required' => 'Tanggal akhir wajib diisi.',
            'exportTanggalAkhir.date' => 'Format tanggal akhir tidak valid.',
            'exportTanggalAkhir.after_or_equal' => 'Tanggal akhir tidak boleh mendahului tanggal awal.',
        ]);

        $petugas = User::findOrFail($this->exportPetugasId);
        $cleanName = Str::slug($petugas->name);
        $fileName = "laporan-jobdesk-{$cleanName}-{$this->exportTanggalAwal}-sd-{$this->exportTanggalAkhir}.xlsx";

        $this->closeExportModal();

        return Excel::download(
            new DailyJobdeskExport((int) $this->exportPetugasId, $this->exportTanggalAwal, $this->exportTanggalAkhir),
            $fileName
        );
    }

    /**
     * Render the dashboard.
     */
    public function render(): View
    {
        if ($this->isHelperUser(auth()->user())) {
            $routineGroups = $this->buildHelperRoutineGroups();

            if ($this->selectedGroupId === null || ! $routineGroups->contains('id', $this->selectedGroupId)) {
                $this->selectedGroupId = $this->resolveDefaultGroupId($routineGroups);
            }

            return view('livewire.helper-dashboard', [
                'routineGroups' => $routineGroups,
            ]);
        }

        return view('livewire.default-dashboard', [
            'canExport' => auth()->check() && PermissionHelper::isRoutePermitted('helper_jobdesk_daily_history.export'),
        ]);
    }
}
