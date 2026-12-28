<?php

namespace App\Livewire\Account\User;

use App\Helpers\Alert;
use App\Helpers\PermissionHelper;
use App\Models\EmployeeWhitelist;
use App\Models\User;
use App\Repositories\Account\RoleRepository;
use App\Repositories\Account\UserRepository;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

class Detail extends Component
{
    public ?int $objId = null;

    /**
     * @var array<int, string>
     */
    public array $roles = [];

    #[Validate('required', message: 'Nama Harus Diisi', onUpdate: false)]
    public string $name = '';

    #[Validate('required', message: 'Email Harus Diisi', onUpdate: false)]
    #[Validate('email', message: 'Format Email Tidak Sesuai', onUpdate: false)]
    public string $email = '';

    #[Validate('required', message: 'Jabatan Harus Dipilih', onUpdate: false)]
    public string $role = '';

    public string $password = '';

    public function mount(?int $objId = null): void
    {
        if ($objId !== null) {
            $this->objId = $objId;
        }

        abort_unless(
            PermissionHelper::isRoutePermitted($this->objId ? 'user.edit' : 'user.create'),
            403
        );

        /** @var array<int, string> $roleNames */
        $roleNames = RoleRepository::getIdAndNames()->pluck('name')->values()->all();
        $this->roles = $roleNames;
        $this->role = $this->roles[0] ?? '';

        if ($this->objId) {
            /** @var User|null $user */
            $user = UserRepository::find($this->objId);
            abort_if($user === null, 404);

            $this->name = $user->name;
            $this->email = $user->email;
            $firstRole = $user->getRoleNames()->first();
            $this->role = is_string($firstRole) ? $firstRole : ($this->roles[0] ?? '');
        }
    }

    #[On('on-dialog-confirm')]
    public function onDialogConfirm(): void
    {
        if ($this->objId) {
            return;
        }

        $this->name = '';
        $this->email = '';
        $this->role = $this->roles[0] ?? '';
        $this->password = '';
    }

    #[On('on-dialog-cancel')]
    public function onDialogCancel(): void
    {
        $this->redirectRoute('user.index');
    }

    public function store(): void
    {
        abort_unless(
            PermissionHelper::isRoutePermitted($this->objId ? 'user.edit' : 'user.create'),
            403
        );

        $this->validate();

        if (! in_array($this->role, $this->roles, true)) {
            $this->addError('role', 'Jabatan yang dipilih tidak valid.');

            return;
        }

        $normalizedEmail = strtolower(trim($this->email));
        $otherUser = UserRepository::findByEmail($normalizedEmail);
        if (! empty($otherUser) && $otherUser->id != $this->objId) {
            Alert::fail($this, 'Gagal', 'Email telah digunakan pada akun yang lainnya. Silahkan gunakan email lain.');

            return;
        }

        if (empty($this->objId) && trim($this->password) === '') {
            Alert::fail($this, 'Gagal', 'Password Harus Diisi');

            return;
        }

        $validatedData = [
            'name' => trim($this->name),
            'email' => $normalizedEmail,
        ];

        if (empty($this->objId)) {
            $validatedData['email_verified_at'] = now();
        }

        if (trim($this->password) !== '') {
            $validatedData['password'] = Hash::make($this->password);
        }

        try {
            DB::beginTransaction();
            if ($this->objId) {
                /** @var User $existingUser */
                $existingUser = UserRepository::find($this->objId);
                $previousEmail = $existingUser->email;

                UserRepository::update($this->objId, $validatedData);
                /** @var User $user */
                $user = UserRepository::find($this->objId);
                $user->syncRoles($this->role);
                EmployeeWhitelist::syncForUser($user, $previousEmail);
            } else {
                /** @var User $user */
                $user = UserRepository::create($validatedData);
                $user->assignRole($this->role);
                EmployeeWhitelist::syncForUser($user);
            }
            DB::commit();

            Alert::confirmation(
                $this,
                Alert::ICON_SUCCESS,
                'Berhasil',
                'Pengguna Berhasil Diperbarui',
                'on-dialog-confirm',
                'on-dialog-cancel',
                'Oke',
                'Tutup',
            );
        } catch (Exception $e) {
            DB::rollBack();
            Alert::fail($this, 'Gagal', $e->getMessage());
        }
    }

    public function render(): View
    {
        return view('livewire.account.user.detail');
    }
}
