<?php

namespace App\Livewire\Account\Role;

use App\Helpers\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Manajemen Jabatan')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(PermissionHelper::isRoutePermitted('role.index'), 403);
    }

    public function render(): View
    {
        return view('livewire.account.role.index');
    }
}
