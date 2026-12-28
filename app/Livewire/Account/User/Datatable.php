<?php

namespace App\Livewire\Account\User;

use App\Helpers\Alert;
use App\Helpers\PermissionHelper;
use App\Models\User;
use App\Repositories\Account\UserRepository;
use App\Traits\Livewire\WithDatatable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Component;

class Datatable extends Component
{
    use WithDatatable;

    public bool $isCanUpdate = false;

    public bool $isCanDelete = false;

    // Filter
    public string $role = '';

    // Delete Dialog
    public ?int $targetDeleteId = null;

    public function onMount(): void
    {
        $authUser = UserRepository::authenticatedUser();
        $this->isCanUpdate = PermissionHelper::isRoutePermitted('user.edit', $authUser);
        $this->isCanDelete = PermissionHelper::isRoutePermitted('user.destroy', $authUser);
    }

    /**
     * Apply incoming filter payload and reset pagination.
     *
     * @param  array<string, mixed>  $filter
     */
    #[On('datatable-add-filter')]
    public function datatableAddFilter($filter): void
    {
        foreach ($filter as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }

        $this->resetPage();
    }

    #[On('on-delete-dialog-confirm')]
    public function onDialogDeleteConfirm(): void
    {
        if (! $this->isCanDelete || $this->targetDeleteId == null) {
            return;
        }

        if ((int) $this->targetDeleteId === (int) auth()->id()) {
            $this->targetDeleteId = null;
            Alert::fail($this, 'Gagal', 'Anda tidak dapat menghapus akun Anda sendiri.');

            return;
        }

        UserRepository::delete($this->targetDeleteId);
        $this->targetDeleteId = null;
        Alert::success($this, 'Berhasil', 'Data berhasil dihapus');
    }

    #[On('on-delete-dialog-cancel')]
    public function onDialogDeleteCancel(): void
    {
        $this->targetDeleteId = null;
    }

    public function showDeleteDialog(int $id): void
    {
        $this->targetDeleteId = $id;

        Alert::confirmation(
            $this,
            Alert::ICON_QUESTION,
            'Hapus Data',
            'Apakah Anda Yakin Ingin Menghapus Data Ini ?',
            'on-delete-dialog-confirm',
            'on-delete-dialog-cancel',
            'Hapus',
            'Batal',
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getColumns(): array
    {
        $columns = [
            [
                'name' => 'Action',
                'sortable' => false,
                'searchable' => false,
                'render' => function ($item) {
                    $editHtml = '';
                    if ($this->isCanUpdate) {

                        $editUrl = route('user.edit', $item->id);
                        $editHtml = "<div class='col-auto'>
                            <a type='button' href='$editUrl' class='inline-flex items-center justify-center font-medium gap-2 rounded-lg transition px-2 py-1 text-sm bg-brand-500 text-white shadow-theme-xs hover:bg-brand-600 disabled:bg-brand-300'>
                                <span class='material-symbols-outlined text-lg' data-icon='edit'>edit</span>
                            </a>
                        </div>";
                    }

                    $destroyHtml = '';
                    $destroyHtml = '';
                    if ($this->isCanDelete) {
                        $destroyHtml = "<div class='col-auto'>
                            <button type='button' class='inline-flex items-center justify-center font-medium gap-2 rounded-lg transition px-2 py-1 text-sm bg-red-500 text-white shadow-theme-xs hover:bg-red-600 disabled:bg-brand-300' wire:click=\"showDeleteDialog($item->id)\">
                                <span class='material-symbols-outlined text-lg' data-icon='delete'>delete</span>
                            </button>
                        </div>";
                    }
                    $html = "<div class='flex flex-nowrap justify-start p-0 m-0 gap-1'>
                        $editHtml $destroyHtml
                    </div>";

                    return $html;
                },
            ],
            [
                'key' => 'name',
                'name' => 'Name',
            ],
            // [
            //     'key' => 'username',
            //     'name' => 'Username',
            // ],
            [
                'key' => 'email',
                'name' => 'Email',
            ],
            [
                'sortable' => false,
                'searchable' => false,
                'name' => 'Role',
                'render' => function ($item) {
                    return count($item->roles) > 0 ? $item->roles[0]->name : '';
                },
            ],
        ];

        if (config('template.email_verification_route')) {
            $columns[] =
                [
                    'sortable' => false,
                    'searchable' => false,
                    'name' => 'Verifikasi Email',
                    'render' => function ($item) {
                        if ($item->email_verified_at) {
                            $verifiedAt = Carbon::parse($item->email_verified_at)->isoFormat('DD MMMM Y, HH:mm');

                            return "<div class='badge badge-success'>$verifiedAt</div>";
                        } else {
                            return "<div class='badge badge-secondary'>Belum Verifikasi</div>";
                        }
                    },
                ];
        }

        return $columns;
    }

    /**
     * @return Builder<User>
     */
    public function getQuery(): Builder
    {
        return UserRepository::datatable($this->role !== '' ? $this->role : null);
    }

    public function getView(): string
    {
        return 'livewire.account.user.datatable';
    }
}
