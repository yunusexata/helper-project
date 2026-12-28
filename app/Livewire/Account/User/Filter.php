<?php

namespace App\Livewire\Account\User;

use App\Repositories\Account\RoleRepository;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Filter extends Component
{
    /**
     * @var array<int, array<string, mixed>>
     */
    public array $roles = [];

    public string $role = '';

    public function mount(): void
    {
        $this->roles = RoleRepository::getIdAndNames()->toArray();
    }

    public function updatedRole(): void
    {
        $this->dispatch('datatable-add-filter', [
            'role' => $this->role,
        ]);
    }

    public function render(): View
    {
        return view('livewire.account.user.filter');
    }
}
