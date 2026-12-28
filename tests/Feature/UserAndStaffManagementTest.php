<?php

use App\Helpers\MenuHelper;
use App\Livewire\Account\Role\Detail as RoleDetail;
use App\Livewire\Account\User\Datatable as UserDatatable;
use App\Livewire\Account\User\Detail as UserDetail;
use App\Livewire\Account\User\Filter as UserFilter;
use App\Livewire\HelperJobdesk\History\Index as HistoryIndex;
use App\Livewire\HelperJobdesk\Routine\Index as RoutineIndex;
use App\Models\EmployeeWhitelist;
use App\Models\User;
use App\Services\HelperJobdesk\DailyJobdeskQueryService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('database seeder creates roles, admin, staff, and linked helper employee whitelist without upod_type', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Schema::hasColumn('users', 'upod_type'))->toBeFalse();
    expect(Schema::hasColumn('employee_whitelists', 'user_id'))->toBeTrue();
    expect(Schema::hasColumn('_history_employee_whitelists', 'user_id'))->toBeTrue();

    $admin = User::where('email', 'admin@gmail.com')->first();
    expect($admin)->not->toBeNull();
    expect($admin->hasRole('Super Admin'))->toBeTrue();

    $staff = User::where('email', 'staff@exata-indonesia.id')->first();
    expect($staff)->not->toBeNull();
    expect($staff->hasRole('Staff'))->toBeTrue();
    expect($staff->email_verified_at)->not->toBeNull();

    $musa = User::where('email', 'musa@exata-indonesia.id')->first();
    expect($musa)->not->toBeNull();
    expect($musa->hasRole('Helper'))->toBeTrue();

    $whitelist = $musa->employeeWhitelist;
    expect($whitelist)->not->toBeNull();
    expect($whitelist->user_id)->toBe($musa->id);
    expect($whitelist->employee_id)->toBe('EMP-001');
    expect(DailyJobdeskQueryService::resolveWhitelistId($musa->id))->toBe($whitelist->id);
});

test('admin can manage users, filter by role, and keep helper employee whitelist synced on create and update', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $admin = User::factory()->create(['name' => 'Super Admin Test', 'email' => 'superadmin-test@example.com']);
    $admin->assignRole('Super Admin');
    $this->actingAs($admin);

    // User management index & create pages render cleanly without upod_type errors
    $this->get(route('user.index'))->assertOk();
    $this->get(route('user.create'))->assertOk();

    // Create a new Helper user -> automatically verified & synced to employee_whitelists (+ history)
    Livewire::test(UserDetail::class)
        ->set('name', 'Pak Joko')
        ->set('email', 'joko@exata-indonesia.id')
        ->set('role', 'Helper')
        ->set('password', 'secret123')
        ->call('store')
        ->assertHasNoErrors();

    $joko = User::where('email', 'joko@exata-indonesia.id')->firstOrFail();
    expect($joko->hasRole('Helper'))->toBeTrue();
    expect($joko->email_verified_at)->not->toBeNull();

    $jokoWhitelist = EmployeeWhitelist::where('user_id', $joko->id)->first();
    expect($jokoWhitelist)->not->toBeNull();
    expect($jokoWhitelist->email)->toBe('joko@exata-indonesia.id');
    expect($jokoWhitelist->name)->toBe('Pak Joko');
    expect(DB::table('_history_employee_whitelists')->where('obj_id', $jokoWhitelist->id)->exists())->toBeTrue();

    // Create a new Staff user -> no employee whitelist required
    Livewire::test(UserDetail::class)
        ->set('name', 'Staff Operasional')
        ->set('email', 'staff-ops@exata-indonesia.id')
        ->set('role', 'Staff')
        ->set('password', 'secret123')
        ->call('store')
        ->assertHasNoErrors();

    $staffOps = User::where('email', 'staff-ops@exata-indonesia.id')->firstOrFail();
    expect($staffOps->hasRole('Staff'))->toBeTrue();
    expect(EmployeeWhitelist::where('user_id', $staffOps->id)->exists())->toBeFalse();

    // Edit Helper user name & email -> EmployeeWhitelist stays synced by user_id
    $this->get(route('user.edit', $joko->id))->assertOk();

    Livewire::test(UserDetail::class, ['objId' => $joko->id])
        ->assertSet('name', 'Pak Joko')
        ->assertSet('email', 'joko@exata-indonesia.id')
        ->assertSet('role', 'Helper')
        ->set('name', 'Pak Joko Updated')
        ->set('email', 'joko.baru@exata-indonesia.id')
        ->call('store')
        ->assertHasNoErrors();

    $joko->refresh();
    $jokoWhitelist->refresh();
    expect($joko->email)->toBe('joko.baru@exata-indonesia.id');
    expect($jokoWhitelist->name)->toBe('Pak Joko Updated');
    expect($jokoWhitelist->email)->toBe('joko.baru@exata-indonesia.id');
    expect(DailyJobdeskQueryService::resolveWhitelistId($joko->id))->toBe($jokoWhitelist->id);

    // Edit a user who currently has no role assigned -> mounts safely without crashing
    $rolelessUser = User::factory()->create(['name' => 'No Role User', 'email' => 'norole@example.com']);
    Livewire::test(UserDetail::class, ['objId' => $rolelessUser->id])
        ->assertSet('name', 'No Role User')
        ->assertHasNoErrors();

    // Role filter dispatches role name cleanly and datatable filters without throwing RoleDoesNotExist
    Livewire::test(UserFilter::class)
        ->assertSeeHtml('value=""')
        ->set('role', 'Helper')
        ->assertDispatched('datatable-add-filter', ['role' => 'Helper'])
        ->set('role', '')
        ->assertDispatched('datatable-add-filter', ['role' => '']);

    Livewire::test(UserDatatable::class)
        ->call('datatableAddFilter', ['role' => ''])
        ->assertSee('Pak Joko Updated')
        ->assertSee('Staff Operasional')
        ->call('datatableAddFilter', ['role' => 'Helper'])
        ->assertSee('Pak Joko Updated')
        ->assertDontSee('Staff Operasional')
        ->call('datatableAddFilter', ['role' => 'Staff'])
        ->assertSee('Staff Operasional')
        ->assertDontSee('Pak Joko Updated')
        // Self-deletion is prevented
        ->set('targetDeleteId', $admin->id)
        ->call('onDialogDeleteConfirm')
        // Deleting another user succeeds
        ->set('targetDeleteId', $rolelessUser->id)
        ->call('onDialogDeleteConfirm');

    expect(User::find($admin->id))->not->toBeNull();
    expect(User::find($rolelessUser->id))->toBeNull();
});

test('admin can manage roles and permissions', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    $this->actingAs($admin);

    $this->get(route('role.index'))->assertOk();
    $this->get(route('role.create'))->assertOk();
    $this->get(route('permission.index'))->assertOk();
    $this->get(route('permission.create'))->assertOk();

    Livewire::test(RoleDetail::class)
        ->set('name', 'Supervisor')
        ->call('checkAllAccess', 1, 'dashboard')
        ->call('store')
        ->assertHasNoErrors();

    $supervisor = Role::where('name', 'Supervisor')->first();
    expect($supervisor)->not->toBeNull();
    expect($supervisor->hasPermissionTo('dashboard.read'))->toBeTrue();
});

test('staff role can access monitoring, read-only routines, and history while blocked from account management', function () {
    $this->seed(DatabaseSeeder::class);

    $staff = User::where('email', 'staff@exata-indonesia.id')->firstOrFail();
    $this->actingAs($staff);

    // Welcome page hides main content for Staff
    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('<main', false);

    // Monitoring dashboard & history work cleanly
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('helper_jobdesk_daily_history.index'))->assertOk();
    Livewire::test(HistoryIndex::class)
        ->assertSet('canExport', true);

    // Routine page is read-only for Staff (cannot create/update/delete)
    $this->get(route('helper_jobdesk_routine.index'))->assertOk();
    Livewire::test(RoutineIndex::class)
        ->assertSet('canCreate', false)
        ->assertSet('canUpdate', false)
        ->assertSet('canDelete', false)
        ->set('groupName', 'Unauthorized Group')
        ->call('saveGroup')
        ->assertForbidden();

    // Sidebar menu exposes Dashboard, Jobdesk Routine, Riwayat Jobdesk, and hides Admin submenu
    $menuItems = collect(MenuHelper::getMenuGroups()[0]['items'])->pluck('name')->all();
    expect($menuItems)->toBe(['Dashboard', 'Jobdesk Routine', 'Riwayat Jobdesk']);

    // Account management routes are forbidden for Staff
    $this->get(route('user.index'))->assertForbidden();
    $this->get(route('user.create'))->assertForbidden();
    $this->get(route('role.index'))->assertForbidden();
    $this->get(route('role.create'))->assertForbidden();
    $this->get(route('permission.index'))->assertForbidden();
    $this->get(route('permission.create'))->assertForbidden();
});

test('helper role is forbidden from user, role, and permission management', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $helper = User::factory()->create();
    $helper->assignRole('Helper');
    $this->actingAs($helper);

    $this->get(route('user.index'))->assertForbidden();
    $this->get(route('user.create'))->assertForbidden();
    $this->get(route('role.index'))->assertForbidden();
    $this->get(route('permission.index'))->assertForbidden();
});
