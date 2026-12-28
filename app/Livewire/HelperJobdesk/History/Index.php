<?php

namespace App\Livewire\HelperJobdesk\History;

use App\Exports\DailyJobdeskExport;
use App\Helpers\PermissionHelper;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Title('Riwayat Jobdesk')]
class Index extends Component
{
    /**
     * Selected Helper user ID.
     */
    public ?int $petugasId = null;

    /**
     * Selected date filter (YYYY-MM-DD).
     */
    public ?string $tanggal = null;

    /**
     * Active search keyword synced from the History Datatable.
     */
    public string $search = '';

    /**
     * Active sort column and direction synced from the History Datatable.
     */
    public string $sortBy = 'group_order';

    public string $sortDirection = 'asc';

    /**
     * Whether the authenticated user is permitted to export Excel.
     */
    public bool $canExport = false;

    /**
     * List of all helpers.
     *
     * @var Collection<int, User>
     */
    public Collection $petugasList;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        abort_unless(PermissionHelper::isRoutePermitted('helper_jobdesk_daily_history.index'), 403);

        $user = auth()->user();
        $isHelper = false;
        if ($user instanceof User) {
            try {
                $isHelper = $user->hasRole('Helper');
            } catch (\Throwable) {
                $isHelper = false;
            }
        }

        $this->canExport = $user instanceof User
            && ! $isHelper
            && PermissionHelper::isRoutePermitted('helper_jobdesk_daily_history.export');

        $this->petugasList = User::role('Helper')->orderBy('name')->get();
        $this->petugasId = $this->petugasList->first()?->id;
        $this->tanggal = now('Asia/Jakarta')->format('Y-m-d');
    }

    /**
     * Sync search filter from the embedded History Datatable.
     */
    #[On('history-search-updated')]
    public function syncSearch(string $search): void
    {
        $this->search = trim($search);
    }

    /**
     * Sync sort configuration from the embedded History Datatable.
     */
    #[On('history-sort-updated')]
    public function syncSort(string $sortBy, string $sortDirection): void
    {
        $this->sortBy = $sortBy;
        $this->sortDirection = $sortDirection;
    }

    /**
     * Reset synced search & sort when helper changes (datatable remounts via wire:key).
     */
    public function updatedPetugasId(): void
    {
        $this->search = '';
        $this->sortBy = 'group_order';
        $this->sortDirection = 'asc';
        $this->resetErrorBag();
    }

    /**
     * Reset synced search & sort when date changes (datatable remounts via wire:key).
     */
    public function updatedTanggal(): void
    {
        $this->search = '';
        $this->sortBy = 'group_order';
        $this->sortDirection = 'asc';
        $this->resetErrorBag();
    }

    /**
     * Directly export Excel using the currently applied filters (Petugas, Tanggal, and Search).
     */
    public function exportExcel(): BinaryFileResponse
    {
        abort_unless($this->canExport, 403, 'Anda tidak memiliki izin untuk melakukan export.');

        $this->validate([
            'petugasId' => ['required', 'exists:users,id'],
            'tanggal' => ['required', 'date'],
        ], [
            'petugasId.required' => 'Silakan pilih petugas terlebih dahulu.',
            'petugasId.exists' => 'Petugas yang dipilih tidak valid.',
            'tanggal.required' => 'Tanggal wajib diisi.',
            'tanggal.date' => 'Format tanggal tidak valid.',
        ]);

        $petugas = User::findOrFail((int) $this->petugasId);
        $cleanName = Str::slug($petugas->name);
        $tanggal = (string) $this->tanggal;
        $fileName = "laporan-jobdesk-{$cleanName}-{$tanggal}.xlsx";

        return Excel::download(
            new DailyJobdeskExport(
                (int) $this->petugasId,
                $tanggal,
                $tanggal,
                $this->search !== '' ? $this->search : null,
                $this->sortBy,
                $this->sortDirection
            ),
            $fileName
        );
    }

    /**
     * Render the component view.
     */
    public function render(): View
    {
        return view('livewire.helper-jobdesk.history.index');
    }
}
