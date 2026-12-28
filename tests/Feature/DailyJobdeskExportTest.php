<?php

use App\Exports\DailyJobdeskExport;
use App\Exports\Sheets\DailyJobdeskPerDateSheet;
use App\Livewire\Dashboard;
use App\Livewire\HelperJobdesk\History\Datatable;
use App\Livewire\HelperJobdesk\History\Index as HistoryIndex;
use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskDailyHistory;
use App\Models\HelperJobdeskDailyHistoryAttachment;
use App\Models\HelperJobdeskRequest;
use App\Models\HelperJobdeskRoutine;
use App\Models\HelperJobdeskRoutineGroup;
use App\Models\User;
use App\Services\HelperJobdesk\DailyJobdeskQueryService;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Role::firstOrCreate(['name' => 'Admin']);
    Role::firstOrCreate(['name' => 'Helper']);
});

test('guests and helpers cannot export excel', function () {
    Livewire::test(Dashboard::class)
        ->call('exportExcel')
        ->assertStatus(403);

    $helper = User::factory()->create();
    $helper->assignRole('Helper');
    $this->actingAs($helper);

    Livewire::test(Dashboard::class)
        ->call('exportExcel')
        ->assertStatus(403);
});

test('admin can open and close export modal with default dates', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin);

    $expectedHelperId = User::role('Helper')->orderBy('name')->first()?->id;

    Livewire::test(Dashboard::class)
        ->call('openExportModal')
        ->assertSet('showExportModal', true)
        ->assertSet('exportPetugasId', $expectedHelperId)
        ->assertSet('exportTanggalAwal', now('Asia/Jakarta')->format('Y-m-d'))
        ->assertSet('exportTanggalAkhir', now('Asia/Jakarta')->format('Y-m-d'))
        ->assertDispatched('open-export-modal')
        ->call('closeExportModal')
        ->assertSet('showExportModal', false)
        ->assertDispatched('close-export-modal');
});

test('export validation requires valid helper and dates', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin);

    Livewire::test(Dashboard::class)
        ->set('exportPetugasId', null)
        ->set('exportTanggalAwal', '')
        ->set('exportTanggalAkhir', '')
        ->call('exportExcel')
        ->assertHasErrors(['exportPetugasId', 'exportTanggalAwal', 'exportTanggalAkhir']);
});

test('export validation fails when tanggal akhir is before tanggal awal', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $helper = User::factory()->create();
    $helper->assignRole('Helper');

    $this->actingAs($admin);

    Livewire::test(Dashboard::class)
        ->set('exportPetugasId', $helper->id)
        ->set('exportTanggalAwal', '2026-09-20')
        ->set('exportTanggalAkhir', '2026-09-10')
        ->call('exportExcel')
        ->assertHasErrors(['exportTanggalAkhir' => 'after_or_equal']);
});

test('admin can successfully export excel with multiple date sheets', function () {
    Excel::fake();

    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $helper = User::factory()->create(['name' => 'Budi Santoso']);
    $helper->assignRole('Helper');

    $this->actingAs($admin);

    Livewire::test(Dashboard::class)
        ->set('exportPetugasId', $helper->id)
        ->set('exportTanggalAwal', '2026-09-01')
        ->set('exportTanggalAkhir', '2026-09-03')
        ->call('exportExcel')
        ->assertHasNoErrors();

    Excel::assertDownloaded('laporan-jobdesk-budi-santoso-2026-09-01-sd-2026-09-03.xlsx', function (DailyJobdeskExport $export) {
        $sheets = $export->sheets();

        return count($sheets) === 3;
    });
});

test('daily jobdesk per date sheet replicates desktop table columns, merged group headers, and clickable bukti foto', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin);

    $helper = User::factory()->create(['email' => 'helper-test@example.com']);
    $helper->assignRole('Helper');

    $otherHelper = User::factory()->create(['email' => 'other-helper@example.com']);
    $otherHelper->assignRole('Helper');

    $whitelist = EmployeeWhitelist::create([
        'employee_id' => 'EMP-TEST-001',
        'name' => 'Helper Test Custom',
        'email' => 'helper-test@example.com',
    ]);
    $otherWhitelist = EmployeeWhitelist::create([
        'employee_id' => 'EMP-TEST-002',
        'name' => 'Other Helper',
        'email' => 'other-helper@example.com',
    ]);

    $today = now('Asia/Jakarta')->format('Y-m-d');
    $todayDayName = strtolower(now('Asia/Jakarta')->locale('id')->dayName);

    $group = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $whitelist->id,
        'employee_whitelists_name' => $whitelist->name,
        'day' => $todayDayName,
        'name' => 'Grup Test Khusus',
        'sort_order' => 1,
    ]);

    $routineDone = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group->id,
        'employee_whitelists_id' => $whitelist->id,
        'day' => $todayDayName,
        'activity_name' => 'Bersihkan Ruang Rapat Khusus',
        'sort_order' => 1,
    ]);

    HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group->id,
        'employee_whitelists_id' => $whitelist->id,
        'day' => $todayDayName,
        'activity_name' => 'Lap Kaca Ruang Rapat',
        'sort_order' => 2,
    ]);

    // Routine owned by another helper — must NOT appear in $helper's export
    $otherGroup = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $otherWhitelist->id,
        'employee_whitelists_name' => $otherWhitelist->name,
        'day' => $todayDayName,
        'name' => 'Grup Milik Helper Lain',
        'sort_order' => 1,
    ]);
    HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $otherGroup->id,
        'employee_whitelists_id' => $otherWhitelist->id,
        'day' => $todayDayName,
        'activity_name' => 'Aktivitas Helper Lain',
        'sort_order' => 1,
    ]);

    $request = HelperJobdeskRequest::create([
        'day' => $todayDayName,
        'work_date' => $today,
        'type' => 'Instruksi Pak Novi',
        'activity_name' => 'Bantu Angkat Meja Khusus',
        'employee_whitelists_id' => $whitelist->id,
        'employee_whitelists_name' => $whitelist->name,
    ]);

    $routineHistory = HelperJobdeskDailyHistory::create([
        'employee_whitelists_id' => $whitelist->id,
        'employee_whitelists_name' => $whitelist->name,
        'work_date' => $today,
        'subject_id' => $routineDone->id,
        'subject_type' => HelperJobdeskRoutine::class,
        'task_group_order' => $group->sort_order,
        'task_group_name' => $group->name,
        'activity_name_snapshot' => $routineDone->activity_name,
        'start_at' => now('Asia/Jakarta')->setTime(8, 0, 0),
        'finish_at' => now('Asia/Jakarta')->setTime(9, 0, 0),
        'note' => 'Ruangan telah bersih',
    ]);

    HelperJobdeskDailyHistoryAttachment::create([
        'helper_jobdesk_daily_histories' => $routineHistory->id,
        'disk' => 'public',
        'path' => 'daily-history-attachments/ruang-rapat.jpg',
    ]);

    HelperJobdeskDailyHistory::create([
        'employee_whitelists_id' => $whitelist->id,
        'employee_whitelists_name' => $whitelist->name,
        'work_date' => $today,
        'subject_id' => $request->id,
        'subject_type' => HelperJobdeskRequest::class,
        'task_group_name' => 'Request',
        'activity_name_snapshot' => $request->activity_name,
        'start_at' => now('Asia/Jakarta')->setTime(9, 15, 0),
        'finish_at' => now('Asia/Jakarta')->setTime(9, 45, 0),
        'note' => 'Meja selesai dipindahkan',
    ]);

    $sheet = new DailyJobdeskPerDateSheet($helper->id, $today);

    $headings = $sheet->headings();
    expect($headings)->toBe([
        'Tipe',
        'Nama Aktivitas',
        'Status',
        'Jam Mulai',
        'Jam Selesai',
        'Durasi',
        'Catatan Laporan',
        'Bukti Foto',
    ]);
    expect($headings)->not->toContain('Grup');

    // Rows include 2 group header rows (REQUEST, GRUP TEST KHUSUS) + 3 item rows = 5 rows total
    $rows = $sheet->array();
    expect($rows)->toHaveCount(5);

    // Row 0 (Excel Row 2): REQUEST group header; Row 1 (Excel Row 3): Request item
    expect($rows[0][0])->toBe('REQUEST');
    expect($rows[1][0])->toBe('Request - Instruksi Pak Novi');
    expect($rows[1][1])->toBe('Bantu Angkat Meja Khusus');
    expect($rows[1][2])->toBe('Selesai');
    expect($rows[1][3])->toBe('09:15');
    expect($rows[1][4])->toBe('09:45');
    expect($rows[1][5])->toBe('30 menit');
    expect($rows[1][6])->toBe('Meja selesai dipindahkan');
    expect($rows[1][7])->toBe('-');

    // Row 2 (Excel Row 4): GRUP TEST KHUSUS group header; Rows 3 & 4 (Excel Rows 5 & 6): 2 routine items
    expect($rows[2][0])->toBe('GRUP TEST KHUSUS');
    expect($rows[3][0])->toBe('Rutinitas');
    expect($rows[3][1])->toBe('Bersihkan Ruang Rapat Khusus');
    expect($rows[3][2])->toBe('Selesai');
    expect($rows[3][3])->toBe('08:00');
    expect($rows[3][4])->toBe('09:00');
    expect($rows[3][5])->toBe('1 jam 0 mnt');
    expect($rows[3][6])->toBe('Ruangan telah bersih');
    expect($rows[3][7])->toContain('storage/daily-history-attachments/ruang-rapat.jpg');

    expect($rows[4][0])->toBe('Rutinitas');
    expect($rows[4][1])->toBe('Lap Kaca Ruang Rapat');
    expect($rows[4][2])->toBe('Belum Selesai');
    expect($rows[4][7])->toBe('-');

    // Other helper's routine must NOT be present
    expect(collect($rows)->first(fn ($r) => $r[1] === 'Aktivitas Helper Lain'))->toBeNull();

    // Verify styles() merges group header rows A2:H2 and A4:H4 and adds clickable hyperlink on H5
    $spreadsheet = new Spreadsheet;
    $worksheet = $spreadsheet->getActiveSheet();
    $worksheet->fromArray(array_merge([$headings], $rows), null, 'A1');
    $sheet->styles($worksheet);

    expect($worksheet->getMergeCells())->toHaveKeys(['A2:H2', 'A4:H4']);
    expect($worksheet->getFreezePane())->toBe('A2');
    expect($worksheet->getCell('H5')->getHyperlink()->getUrl())
        ->toContain('storage/daily-history-attachments/ruang-rapat.jpg');

    // History Datatable displays 1 row per item, removes Nama Grup column, renders desktop & mobile group headers once per group, and isolates helper data
    $datatable = Livewire::test(Datatable::class, [
        'petugasId' => $helper->id,
        'tanggal' => $today,
    ])
        ->assertDontSee('Nama Grup')
        ->assertSee('Grup Test Khusus')
        ->assertSee('Bersihkan Ruang Rapat Khusus')
        ->assertSee('Lap Kaca Ruang Rapat')
        ->assertSee('Bantu Angkat Meja Khusus')
        ->assertSee('Instruksi Pak Novi')
        ->assertDontSee('Aktivitas Helper Lain')
        ->assertSeeHtml('colspan="100"');

    // Desktop & mobile views each render the group header once for Request (first) and once for Grup Test Khusus
    $html = $datatable->html();
    expect(substr_count($html, 'data-desktop-group-header="Grup Test Khusus"'))->toBe(1);
    expect(substr_count($html, 'data-desktop-group-header="Request"'))->toBe(1);
    expect(strpos($html, 'data-desktop-group-header="Request"'))
        ->toBeLessThan(strpos($html, 'data-desktop-group-header="Grup Test Khusus"'));
    expect(substr_count($html, 'data-mobile-group-header="Grup Test Khusus"'))->toBe(1);
    expect(substr_count($html, 'data-mobile-group-header="Request"'))->toBe(1);
    expect(strpos($html, 'data-mobile-group-header="Request"'))
        ->toBeLessThan(strpos($html, 'data-mobile-group-header="Grup Test Khusus"'));

    $datatable->set('search', 'Grup Test Khusus')
        ->assertSee('Bersihkan Ruang Rapat Khusus')
        ->assertDontSee('Bantu Angkat Meja Khusus')
        ->assertDispatched('history-search-updated', search: 'Grup Test Khusus')
        ->call('datatableSort', 'activity_name')
        ->assertDispatched('history-sort-updated', sortBy: 'activity_name', sortDirection: 'asc');

    // Filtered Excel sheet respects the search keyword (1 group header + 2 routine items)
    $filteredSheet = new DailyJobdeskPerDateSheet($helper->id, $today, 'Grup Test Khusus');
    $filteredRows = $filteredSheet->array();
    expect($filteredRows)->toHaveCount(3);
    expect($filteredRows[0][0])->toBe('GRUP TEST KHUSUS');
    expect($filteredRows[1][0])->toBe('Rutinitas');
    expect($filteredRows[2][0])->toBe('Rutinitas');
});

test('admin can directly export excel on daily-jobdesk history page with applied filters', function () {
    Excel::fake();

    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $helper = User::factory()->create(['name' => 'Pak Musa']);
    $helper->assignRole('Helper');

    $this->actingAs($admin);

    Livewire::test(HistoryIndex::class)
        ->set('petugasId', $helper->id)
        ->set('tanggal', '2026-09-15')
        ->call('syncSearch', 'Toilet')
        ->call('syncSort', 'start_at', 'desc')
        ->call('exportExcel')
        ->assertHasNoErrors();

    Excel::assertDownloaded('laporan-jobdesk-pak-musa-2026-09-15.xlsx', function (DailyJobdeskExport $export) use ($helper): bool {
        return $export->petugasId === $helper->id
            && $export->startDate === '2026-09-15'
            && $export->endDate === '2026-09-15'
            && $export->search === 'Toilet'
            && $export->sortBy === 'start_at'
            && $export->sortDirection === 'desc';
    });
});

test('daily-jobdesk history export validates applied filters and blocks helper role', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin);

    Livewire::test(HistoryIndex::class)
        ->set('petugasId', null)
        ->set('tanggal', '')
        ->call('exportExcel')
        ->assertHasErrors(['petugasId', 'tanggal']);

    Permission::firstOrCreate(['name' => 'helper_jobdesk_daily_history.read']);
    $helperRole = Role::firstOrCreate(['name' => 'Helper']);
    $helperRole->givePermissionTo('helper_jobdesk_daily_history.read');

    $helper = User::factory()->create();
    $helper->assignRole('Helper');
    $this->actingAs($helper);

    Livewire::test(HistoryIndex::class)
        ->assertSet('canExport', false)
        ->assertDontSee('Export Excel')
        ->call('exportExcel')
        ->assertForbidden();
});

test('history datatable filters rows by status select without affecting export', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin);

    $helper = User::factory()->create(['email' => 'status-filter-helper@example.com']);
    $helper->assignRole('Helper');

    $whitelist = EmployeeWhitelist::resolveOrCreateForUser($helper);
    $today = now('Asia/Jakarta')->format('Y-m-d');
    $todayDayName = DailyJobdeskQueryService::indonesianDayName($today);

    $group1 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $whitelist->id,
        'employee_whitelists_name' => $whitelist->name,
        'day' => $todayDayName,
        'name' => 'Grup Selesai & Berjalan',
        'sort_order' => 1,
    ]);
    $itemCompleted = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group1->id,
        'employee_whitelists_id' => $whitelist->id,
        'day' => $todayDayName,
        'activity_name' => 'Aktivitas Sudah Selesai',
        'sort_order' => 1,
    ]);
    $itemInProgress = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group1->id,
        'employee_whitelists_id' => $whitelist->id,
        'day' => $todayDayName,
        'activity_name' => 'Aktivitas Sedang Berjalan',
        'sort_order' => 2,
    ]);

    $group2 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $whitelist->id,
        'employee_whitelists_name' => $whitelist->name,
        'day' => $todayDayName,
        'name' => 'Grup Khusus Pending',
        'sort_order' => 2,
    ]);
    HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group2->id,
        'employee_whitelists_id' => $whitelist->id,
        'day' => $todayDayName,
        'activity_name' => 'Aktivitas Belum Dikerjakan',
        'sort_order' => 1,
    ]);

    HelperJobdeskDailyHistory::create([
        'employee_whitelists_id' => $whitelist->id,
        'employee_whitelists_name' => $whitelist->name,
        'work_date' => $today,
        'subject_id' => $itemCompleted->id,
        'subject_type' => HelperJobdeskRoutine::class,
        'task_group_order' => $group1->sort_order,
        'task_group_name' => $group1->name,
        'activity_name_snapshot' => $itemCompleted->activity_name,
        'start_at' => now('Asia/Jakarta')->setTime(8, 0, 0),
        'finish_at' => now('Asia/Jakarta')->setTime(8, 15, 0),
    ]);

    HelperJobdeskDailyHistory::create([
        'employee_whitelists_id' => $whitelist->id,
        'employee_whitelists_name' => $whitelist->name,
        'work_date' => $today,
        'subject_id' => $itemInProgress->id,
        'subject_type' => HelperJobdeskRoutine::class,
        'task_group_order' => $group1->sort_order,
        'task_group_name' => $group1->name,
        'activity_name_snapshot' => $itemInProgress->activity_name,
        'start_at' => now('Asia/Jakarta')->setTime(8, 30, 0),
        'finish_at' => null,
    ]);

    $datatable = Livewire::test(Datatable::class, [
        'petugasId' => $helper->id,
        'tanggal' => $today,
    ])
        ->assertSeeHtml('wire:loading.flex')
        ->assertSee('Semua Status')
        ->assertSee('Aktivitas Sudah Selesai')
        ->assertSee('Aktivitas Sedang Berjalan')
        ->assertSee('Aktivitas Belum Dikerjakan');

    // Filter: Selesai (completed)
    $datatable->set('statusFilter', 'completed')
        ->assertSee('Aktivitas Sudah Selesai')
        ->assertDontSee('Aktivitas Sedang Berjalan')
        ->assertDontSee('Aktivitas Belum Dikerjakan')
        ->assertDontSee('Grup Khusus Pending');

    // Filter: Berjalan (in_progress)
    $datatable->set('statusFilter', 'in_progress')
        ->assertSee('Aktivitas Sedang Berjalan')
        ->assertDontSee('Aktivitas Sudah Selesai')
        ->assertDontSee('Aktivitas Belum Dikerjakan')
        ->assertDontSee('Grup Khusus Pending');

    // Filter: Belum Selesai (pending)
    $datatable->set('statusFilter', 'pending')
        ->assertSee('Aktivitas Belum Dikerjakan')
        ->assertSee('Grup Khusus Pending')
        ->assertDontSee('Aktivitas Sudah Selesai')
        ->assertDontSee('Aktivitas Sedang Berjalan')
        ->assertDontSee('Grup Selesai & Berjalan');

    // Reset back to Semua Status
    $datatable->set('statusFilter', '')
        ->assertSee('Aktivitas Sudah Selesai')
        ->assertSee('Aktivitas Sedang Berjalan')
        ->assertSee('Aktivitas Belum Dikerjakan');
});
