<?php

use App\Imports\DailyJobdeskRoutineImport;
use App\Livewire\HelperJobdesk\Routine\Index as RoutineIndex;
use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskRoutine;
use App\Models\HelperJobdeskRoutineGroup;
use App\Models\User;
use Database\Seeders\HelperJobdeskHistorySeeder;
use Database\Seeders\HelperJobdeskRoutineSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Role::firstOrCreate(['name' => 'Super Admin']);
    Role::firstOrCreate(['name' => 'Admin']);
    Role::firstOrCreate(['name' => 'Helper']);
});

test('helper role is forbidden from accessing daily jobdesk management', function () {
    $helper = User::factory()->create();
    $helper->assignRole('Helper');

    $this->actingAs($helper)
        ->get(route('helper_jobdesk_routine.index'))
        ->assertForbidden();
});

test('admin can manage helper-owned routine groups and per-group routine items independently', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    $helperA = User::factory()->create(['name' => 'Helper A', 'email' => 'helper-a@example.com']);
    $helperA->assignRole('Helper');
    $helperB = User::factory()->create(['name' => 'Helper B', 'email' => 'helper-b@example.com']);
    $helperB->assignRole('Helper');

    $this->actingAs($admin);

    // Create two groups with the same name on the same day for Helper A (repeated group names allowed)
    Livewire::test(RoutineIndex::class)
        ->set('selectedHelperId', $helperA->id)
        ->set('day', 'senin')
        ->call('openAddGroupModal')
        ->set('groupName', 'Group: Bersihin Toilet lt 1')
        ->set('groupNote', 'Sesi pagi')
        ->set('groupOrder', 1)
        ->call('saveGroup')
        ->assertHasNoErrors()
        ->call('openAddGroupModal')
        ->set('groupName', 'Bersihin Toilet lt 1')
        ->set('groupNote', 'Sesi siang')
        ->set('groupOrder', 2)
        ->call('saveGroup')
        ->assertHasNoErrors();

    $wlA = EmployeeWhitelist::where('email', $helperA->email)->firstOrFail();
    $wlB = EmployeeWhitelist::resolveOrCreateForUser($helperB);

    $groupsA = HelperJobdeskRoutineGroup::forOwner($wlA->id)->forDay('senin')->orderBy('sort_order')->get();
    expect($groupsA)->toHaveCount(2);
    expect($groupsA[0]->name)->toBe('Bersihin Toilet lt 1');
    expect($groupsA[0]->sort_order)->toBe(1);
    expect($groupsA[1]->name)->toBe('Bersihin Toilet lt 1');
    expect($groupsA[1]->sort_order)->toBe(2);

    // Helper B has zero groups (isolated by owner)
    expect(HelperJobdeskRoutineGroup::forOwner($wlB->id)->forDay('senin')->count())->toBe(0);

    // Add items inside Group 1 and verify item order is scoped to that group
    Livewire::test(RoutineIndex::class)
        ->set('selectedHelperId', $helperA->id)
        ->set('day', 'senin')
        ->call('openAddRoutineModal', $groupsA[0]->id)
        ->set('activityName', 'bersihin urinion')
        ->set('activityOrder', 1)
        ->call('saveRoutine')
        ->assertHasNoErrors()
        ->call('openAddRoutineModal', $groupsA[0]->id)
        ->set('activityName', 'bersihin closet')
        ->set('activityOrder', 2)
        ->call('saveRoutine')
        ->assertHasNoErrors()
        ->call('openAddRoutineModal', $groupsA[1]->id)
        ->set('activityName', 'isi sabun')
        ->call('saveRoutine')
        ->assertHasNoErrors();

    expect($groupsA[0]->routines()->pluck('sort_order')->all())->toBe([1, 2]);
    expect($groupsA[1]->routines()->pluck('sort_order')->all())->toBe([1]);

    // Default HasTrackHistory natively records audit rows in PostgreSQL without custom quoting
    expect(DB::table('_history_helper_jobdesk_routine_groups')->where('obj_id', $groupsA[0]->id)->exists())->toBeTrue();
    expect(DB::table('_history_helper_jobdesk_routines')->where('helper_jobdesk_routine_group_id', $groupsA[0]->id)->count())->toBeGreaterThanOrEqual(2);
});

test('admin can copy schedule across days and to another helper', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    $helperA = User::factory()->create(['name' => 'Helper A', 'email' => 'copy-a@example.com']);
    $helperA->assignRole('Helper');
    $helperB = User::factory()->create(['name' => 'Helper B', 'email' => 'copy-b@example.com']);
    $helperB->assignRole('Helper');

    $wlA = EmployeeWhitelist::resolveOrCreateForUser($helperA);
    $group = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wlA->id,
        'employee_whitelists_name' => $wlA->name,
        'day' => 'senin',
        'name' => 'Pagi Buka Kantor',
        'sort_order' => 1,
    ]);
    HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group->id,
        'employee_whitelists_id' => $wlA->id,
        'day' => 'senin',
        'activity_name' => 'Buka gembok & pintu Ruko Exata',
        'sort_order' => 1,
    ]);

    $this->actingAs($admin);

    Livewire::test(RoutineIndex::class)
        ->set('selectedHelperId', $helperA->id)
        ->set('day', 'senin')
        ->call('openCopyModal')
        ->set('copyTargetHelperId', $helperB->id)
        ->set('copyTargetDays', ['senin', 'selasa'])
        ->set('copyMode', 'replace')
        ->call('copySchedule')
        ->assertHasNoErrors();

    $wlB = EmployeeWhitelist::where('email', $helperB->email)->firstOrFail();

    expect(HelperJobdeskRoutineGroup::forOwner($wlB->id)->forDay('senin')->count())->toBe(1);
    expect(HelperJobdeskRoutineGroup::forOwner($wlB->id)->forDay('selasa')->count())->toBe(1);
    expect(HelperJobdeskRoutine::where('employee_whitelists_id', $wlB->id)->where('day', 'selasa')->first()?->activity_name)
        ->toBe('Buka gembok & pintu Ruko Exata');
});

test('excel parser strips Group prefix, supports repeated group names, removes Kosong, keeps Istirahat, and rejects missing leading group', function () {
    $parsed = DailyJobdeskRoutineImport::parseLines([
        'Group: Pagi Buka Kantor',
        'Buka gembok & pintu Ruko Exata',
        '  ',
        'Group: Bersihin Toilet lt 1',
        'bersihin urinion',
        'Kosong',
        'Istirahat',
        'Group: Bersihin Toilet lt 1',
        'isi sabun',
    ]);

    expect($parsed['groups'])->toHaveCount(3);
    expect($parsed['groups'][0]['name'])->toBe('Pagi Buka Kantor');
    expect($parsed['groups'][0]['items'])->toBe(['Buka gembok & pintu Ruko Exata']);
    expect($parsed['groups'][1]['name'])->toBe('Bersihin Toilet lt 1');
    expect($parsed['groups'][1]['items'])->toBe(['bersihin urinion', 'Istirahat']);
    expect($parsed['groups'][2]['name'])->toBe('Bersihin Toilet lt 1');
    expect($parsed['groups'][2]['items'])->toBe(['isi sabun']);

    expect(fn () => DailyJobdeskRoutineImport::parseLines(['Item without preceding group'], false))
        ->toThrow(ValidationException::class);
});

test('admin can import csv routine file into selected helper and day', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    $helper = User::factory()->create(['name' => 'Helper Import', 'email' => 'import@example.com']);
    $helper->assignRole('Helper');

    $csvContent = implode("\n", [
        'Group: Pagi Buka Kantor',
        'Buka gembok & pintu Ruko Exata',
        'Kosong',
        'Istirahat',
        'Group: Sore Tutup Kantor',
        'kunci pintu Ruko Exata',
    ]);

    $file = UploadedFile::fake()->createWithContent('routines.csv', $csvContent);

    $this->actingAs($admin);

    Livewire::test(RoutineIndex::class)
        ->set('selectedHelperId', $helper->id)
        ->set('day', 'rabu')
        ->set('importMode', 'replace')
        ->set('importFile', $file)
        ->call('importExcel')
        ->assertHasNoErrors();

    $wl = EmployeeWhitelist::where('email', $helper->email)->firstOrFail();
    $groups = HelperJobdeskRoutineGroup::forOwner($wl->id)->forDay('rabu')->with('routines')->orderBy('sort_order')->get();

    expect($groups)->toHaveCount(2);
    expect($groups[0]->name)->toBe('Pagi Buka Kantor');
    expect($groups[0]->routines->pluck('activity_name')->all())->toBe([
        'Buka gembok & pintu Ruko Exata',
        'Istirahat',
    ]);
    expect($groups[1]->name)->toBe('Sore Tutup Kantor');
    expect($groups[1]->routines->pluck('activity_name')->all())->toBe([
        'kunci pintu Ruko Exata',
    ]);
});

test('admin can import xlsx routine file with repeated same-day group names', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    $helper = User::factory()->create(['name' => 'Helper Xlsx', 'email' => 'xlsx@example.com']);
    $helper->assignRole('Helper');

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $rows = [
        ['Group: Pagi Buka Kantor'],
        ['Buka gembok & pintu Ruko Exata'],
        ['Group: Bersihin Toilet lt 1'],
        ['bersihin urinion'],
        ['Kosong'],
        ['Group: Bersihin Toilet lt 1'],
        ['isi sabun'],
        ['Istirahat'],
    ];
    $sheet->fromArray($rows, null, 'A1');

    $tempPath = tempnam(sys_get_temp_dir(), 'routine_').'.xlsx';
    (new Xlsx($spreadsheet))->save($tempPath);
    $xlsxBytes = (string) file_get_contents($tempPath);
    @unlink($tempPath);

    $file = UploadedFile::fake()->createWithContent('routines.xlsx', $xlsxBytes);

    $this->actingAs($admin);

    Livewire::test(RoutineIndex::class)
        ->set('selectedHelperId', $helper->id)
        ->set('day', 'kamis')
        ->set('importMode', 'replace')
        ->set('importFile', $file)
        ->call('importExcel')
        ->assertHasNoErrors();

    $wl = EmployeeWhitelist::where('email', $helper->email)->firstOrFail();
    $groups = HelperJobdeskRoutineGroup::forOwner($wl->id)->forDay('kamis')->with('routines')->orderBy('sort_order')->get();

    expect($groups)->toHaveCount(3);
    expect($groups[0]->name)->toBe('Pagi Buka Kantor');
    expect($groups[1]->name)->toBe('Bersihin Toilet lt 1');
    expect($groups[1]->routines->pluck('activity_name')->all())->toBe(['bersihin urinion']);
    expect($groups[2]->name)->toBe('Bersihin Toilet lt 1');
    expect($groups[2]->routines->pluck('activity_name')->all())->toBe(['isi sabun', 'Istirahat']);
});

test('routine seeder populates finalized 12-group 128-item schedule across monday to saturday for Pak Musa', function () {
    $this->seed(HelperJobdeskHistorySeeder::class);
    $this->seed(HelperJobdeskRoutineSeeder::class);

    $musa = EmployeeWhitelist::where('email', 'musa@exata-indonesia.id')->firstOrFail();

    foreach (['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu'] as $day) {
        $groups = HelperJobdeskRoutineGroup::forOwner($musa->id)
            ->forDay($day)
            ->with(['routines' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        expect($groups)->toHaveCount(12);
        expect($groups->sum(fn ($g) => $g->routines->count()))->toBe(128);

        // Group #5: Yanoshi
        expect($groups[4]->name)->toBe('Yanoshi');
        expect($groups[4]->routines->pluck('activity_name')->all())->toContain('lap Meja & kursi Lantai 2');

        // Group #8: Siapin Catering Exata (Istirahat removed)
        expect($groups[7]->name)->toBe('Siapin Catering Exata');
        $cateringItems = $groups[7]->routines->pluck('activity_name')->all();
        expect($cateringItems)->toHaveCount(12);
        expect($cateringItems)->not->toContain('Istirahat');

        // Group #11: Sapu, Lap & Pel Exata
        expect($groups[10]->name)->toBe('Sapu, Lap & Pel Exata');
        $soreItems = $groups[10]->routines->pluck('activity_name')->all();
        expect($soreItems)->toHaveCount(20);
        expect($soreItems[0])->toBe('Cuci Gelas & Piring');
        expect($soreItems[19])->toBe('Kunci Ruangan Pak Novi');

        // Group #12: Sore Tutup Kantor
        expect($groups[11]->name)->toBe('Sore Tutup Kantor');
        expect($groups[11]->routines->pluck('activity_name')->all())->toBe([
            'Masukkan motor',
            'Masukkan Rak Sepatu',
            'Matikan Lampu Dan Ac Lantai 1 Exata',
            'Hidupkan Lampu Teras',
            'kunci pintu Ruko Exata',
        ]);
    }
});
