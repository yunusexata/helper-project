<?php

namespace App\Livewire\Account\User;

use App\Helpers\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Manajemen Pengguna')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(PermissionHelper::isRoutePermitted('user.index'), 403);
    }

    public function render(): View
    {
        return view('livewire.account.user.index');
    }
}
