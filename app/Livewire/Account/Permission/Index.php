<?php

namespace App\Livewire\Account\Permission;

use App\Helpers\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Manajemen Hak Akses')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(PermissionHelper::isRoutePermitted('permission.index'), 403);
    }

    public function render(): View
    {
        return view('livewire.account.permission.index');
    }
}
