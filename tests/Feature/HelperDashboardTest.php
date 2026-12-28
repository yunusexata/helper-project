<?php

use App\Enums\HelperJobdeskRequestType;
use App\Livewire\Dashboard;
use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskDailyHistory;
use App\Models\HelperJobdeskDailyHistoryAttachment;
use App\Models\HelperJobdeskRequest;
use App\Models\HelperJobdeskRoutine;
use App\Models\HelperJobdeskRoutineGroup;
use App\Models\User;
use App\Services\HelperJobdesk\DailyJobdeskQueryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Role::firstOrCreate(['name' => 'Helper']);
    Role::firstOrCreate(['name' => 'Admin']);
});

test('helper only sees their own routine groups and checks off items individually', function () {
    $todayDay = strtolower(now('Asia/Jakarta')->locale('id')->dayName);
    $todayDate = now('Asia/Jakarta')->toDateString();

    $helperA = User::factory()->create(['name' => 'Helper A', 'email' => 'dash-a@example.com']);
    $helperA->assignRole('Helper');
    $helperB = User::factory()->create(['name' => 'Helper B', 'email' => 'dash-b@example.com']);
    $helperB->assignRole('Helper');

    $wlA = EmployeeWhitelist::resolveOrCreateForUser($helperA);
    $wlB = EmployeeWhitelist::resolveOrCreateForUser($helperB);

    $groupA = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wlA->id,
        'employee_whitelists_name' => $wlA->name,
        'day' => $todayDay,
        'name' => 'Pagi Buka Kantor',
        'sort_order' => 1,
    ]);
    $itemA1 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $groupA->id,
        'employee_whitelists_id' => $wlA->id,
        'day' => $todayDay,
        'activity_name' => 'Buka gembok & pintu Ruko Exata',
        'sort_order' => 1,
    ]);
    $itemA2 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $groupA->id,
        'employee_whitelists_id' => $wlA->id,
        'day' => $todayDay,
        'activity_name' => 'Keluarkan Rak Sepatu',
        'sort_order' => 2,
    ]);

    $groupB = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wlB->id,
        'employee_whitelists_name' => $wlB->name,
        'day' => $todayDay,
        'name' => 'Grup Rahasia Helper B',
        'sort_order' => 1,
    ]);
    $itemB1 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $groupB->id,
        'employee_whitelists_id' => $wlB->id,
        'day' => $todayDay,
        'activity_name' => 'Tugas Khusus Helper B',
        'sort_order' => 1,
    ]);

    $this->actingAs($helperA);

    // Helper A sees only Helper A's group and items, NOT Helper B's; with 0 completed, focus starts on first item
    $component = Livewire::test(Dashboard::class)
        ->assertSee('Pagi Buka Kantor')
        ->assertSee('Buka gembok & pintu Ruko Exata')
        ->assertSee('Keluarkan Rak Sepatu')
        ->assertDontSee('Grup Rahasia Helper B')
        ->assertDontSee('Tugas Khusus Helper B')
        ->assertSeeHtml('max-h-[320px]')
        ->assertSeeHtml('data-focus-item-id="'.$itemA1->id.'"')
        ->assertSeeHtml('data-item-id="'.$itemA1->id.'"');

    // Manual 1-tap checklist marks ONLY itemA1 done; latest completed item (itemA1) stays as the top scroll anchor
    $component->call('completeRoutineItem', $itemA1->id, false)
        ->assertHasNoErrors()
        ->assertSeeHtml('data-focus-item-id="'.$itemA1->id.'"');

    // Expanding itemA2 shifts focus to the expanded item drawer
    $component->call('toggleItemDetail', $itemA2->id)
        ->assertSeeHtml('data-focus-item-id="'.$itemA2->id.'"');

    // Collapsing detail returns focus to latest completed item (itemA1)
    $component->call('toggleItemDetail', $itemA2->id)
        ->assertSeeHtml('data-focus-item-id="'.$itemA1->id.'"');

    expect(HelperJobdeskDailyHistory::where('subject_id', $itemA1->id)
        ->where('subject_type', HelperJobdeskRoutine::class)
        ->whereDate('work_date', $todayDate)
        ->whereNotNull('finish_at')
        ->exists())->toBeTrue();

    expect(HelperJobdeskDailyHistory::where('subject_id', $itemA2->id)
        ->where('subject_type', HelperJobdeskRoutine::class)
        ->exists())->toBeFalse();

    // Completing itemA2 advances the top scroll anchor to the new latest completed item (itemA2)
    $component->call('completeRoutineItem', $itemA2->id, false)
        ->assertHasNoErrors()
        ->assertSeeHtml('data-focus-item-id="'.$itemA2->id.'"');

    // Cross-helper isolation: Helper A cannot check off Helper B's item
    $component->call('completeRoutineItem', $itemB1->id, false)
        ->assertForbidden();
});

test('helper can start, complete with note and photo, and undo an individual routine item', function () {
    Storage::fake('public');

    $todayDay = strtolower(now('Asia/Jakarta')->locale('id')->dayName);

    $helper = User::factory()->create(['name' => 'Helper Flow', 'email' => 'flow@example.com']);
    $helper->assignRole('Helper');
    $wl = EmployeeWhitelist::resolveOrCreateForUser($helper);

    $group = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Bersihin Toilet lt 1',
        'sort_order' => 1,
    ]);
    $item = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'bersihin wastafel',
        'sort_order' => 1,
    ]);

    $this->actingAs($helper);

    $photo = UploadedFile::fake()->image('bukti.jpg', 300, 300);

    Livewire::test(Dashboard::class)
        ->call('startRoutineItem', $item->id)
        ->assertSet('expandedItemId', $item->id)
        ->set('note', 'Wastafel sudah bersih mengkilap')
        ->set('attachments', [$photo])
        ->call('completeRoutineItem', $item->id, true)
        ->assertHasNoErrors()
        ->assertSet('note', '')
        ->assertSet('attachments', []);

    $history = HelperJobdeskDailyHistory::where('subject_id', $item->id)
        ->where('subject_type', HelperJobdeskRoutine::class)
        ->first();

    expect($history)->not->toBeNull();
    expect($history->finish_at)->not->toBeNull();
    expect($history->note)->toBe('Wastafel sudah bersih mengkilap');
    expect($history->task_group_name)->toBe('Bersihin Toilet lt 1');
    expect($history->activity_name_snapshot)->toBe('bersihin wastafel');

    $attachment = HelperJobdeskDailyHistoryAttachment::where('helper_jobdesk_daily_histories', $history->id)->first();
    expect($attachment)->not->toBeNull();
    Storage::disk('public')->assertExists($attachment->path);

    // Undo / cancel completed item
    Livewire::test(Dashboard::class)
        ->call('cancelRoutineItem', $item->id)
        ->assertHasNoErrors();

    expect(HelperJobdeskDailyHistory::where('subject_id', $item->id)->exists())->toBeFalse();
});

test('helper can start, complete, and cancel ad-hoc requests with required request type and work_date', function () {
    $helper = User::factory()->create(['name' => 'Helper Req', 'email' => 'req@example.com']);
    $helper->assignRole('Helper');
    $wl = EmployeeWhitelist::resolveOrCreateForUser($helper);

    $this->actingAs($helper);

    // Default requestType is null ("Pilih") and must fail required validation
    Livewire::test(Dashboard::class)
        ->assertSet('requestType', null)
        ->assertSee('Pilih')
        ->assertSee('Urusan Kantor')
        ->assertSee('Instruksi Pak Novi')
        ->set('requestActivityName', 'Angkat galon ke lantai 3')
        ->call('startRequest')
        ->assertHasErrors(['requestType' => 'required'])
        ->set('requestType', '')
        ->call('startRequest')
        ->assertHasErrors(['requestType' => 'required'])
        ->set('requestType', 'Invalid Option')
        ->call('startRequest')
        ->assertHasErrors(['requestType' => 'in']);

    // Selecting a valid option ("Urusan Kantor") succeeds, stores type, resets to null, and completes cleanly
    Livewire::test(Dashboard::class)
        ->set('requestType', HelperJobdeskRequestType::UrusanKantor->value)
        ->set('requestActivityName', 'Angkat galon ke lantai 3')
        ->call('startRequest')
        ->assertHasNoErrors()
        ->assertSet('requestType', null)
        ->assertSee('Urusan Kantor')
        ->set('requestNote', 'Galon sudah terpasang')
        ->call('completeRequest')
        ->assertHasNoErrors();

    $req = HelperJobdeskRequest::where('employee_whitelists_id', $wl->id)->first();
    expect($req)->not->toBeNull();
    expect($req->type)->toBe('Urusan Kantor');
    expect($req->work_date?->toDateString())->toBe(now('Asia/Jakarta')->toDateString());

    $hist = $req->dailyHistories()->first();
    expect($hist)->not->toBeNull();
    expect($hist->finish_at)->not->toBeNull();
    expect($hist->note)->toBe('Galon sudah terpasang');

    // Also verify "Instruksi Pak Novi" option persists cleanly
    Livewire::test(Dashboard::class)
        ->set('requestType', HelperJobdeskRequestType::InstruksiPakNovi->value)
        ->set('requestActivityName', 'Antar dokumen ke klien')
        ->call('startRequest')
        ->assertHasNoErrors()
        ->assertSet('requestType', null)
        ->call('cancelRequest')
        ->assertHasNoErrors();

    $cancelledReq = HelperJobdeskRequest::withTrashed()
        ->where('employee_whitelists_id', $wl->id)
        ->where('activity_name', 'Antar dokumen ke klien')
        ->first();
    expect($cancelledReq)->not->toBeNull();
    expect($cancelledReq->type)->toBe('Instruksi Pak Novi');
});

test('next group button is always shown on bottom and advances directly to the immediate next group in sequence', function () {
    $todayDay = DailyJobdeskQueryService::indonesianDayName(now('Asia/Jakarta'));
    $todayDate = now('Asia/Jakarta')->toDateString();

    $helper = User::factory()->create(['name' => 'Helper Next', 'email' => 'next-group@example.com']);
    $helper->assignRole('Helper');
    $wl = EmployeeWhitelist::resolveOrCreateForUser($helper);

    $group1 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Pertama',
        'sort_order' => 1,
    ]);
    HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group1->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Item 1',
        'sort_order' => 1,
    ]);

    $group2 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Kedua Sudah Selesai',
        'sort_order' => 2,
    ]);
    $item2 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group2->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Item 2',
        'sort_order' => 1,
    ]);

    // Mark group 2 already completed to verify selectNextGroup still goes directly to group 2 (not skipping to group 3)
    HelperJobdeskDailyHistory::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'work_date' => $todayDate,
        'subject_id' => $item2->id,
        'subject_type' => HelperJobdeskRoutine::class,
        'task_group_order' => $group2->sort_order,
        'task_group_name' => $group2->name,
        'activity_name_snapshot' => $item2->activity_name,
        'start_at' => now(),
        'finish_at' => now(),
    ]);

    $group3 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Ketiga',
        'sort_order' => 3,
    ]);
    HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group3->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Item 3',
        'sort_order' => 1,
    ]);

    $this->actingAs($helper);

    // On initial load, default active group is Group 2 because it contains the latest completed item
    Livewire::test(Dashboard::class)
        ->assertSet('selectedGroupId', $group2->id)
        ->assertSeeHtml('max-h-[170px]')
        ->assertSeeHtml('data-group-id="'.$group1->id.'"')
        ->call('selectGroup', $group1->id)
        ->assertSet('selectedGroupId', $group1->id)
        ->assertSee('Lanjut ke Job Berikutnya')
        ->call('selectNextGroup')
        ->assertSet('selectedGroupId', $group2->id)
        ->assertSee('Lanjut ke Job Berikutnya')
        ->call('selectNextGroup')
        ->assertSet('selectedGroupId', $group3->id)
        ->assertDontSee('Lanjut ke Job Berikutnya');
});

test('default active group follows whichever group holds the most recently completed item', function () {
    $todayDay = DailyJobdeskQueryService::indonesianDayName(now('Asia/Jakarta'));
    $todayDate = now('Asia/Jakarta')->toDateString();

    $helper = User::factory()->create(['name' => 'Helper Latest Group', 'email' => 'latest-group@example.com']);
    $helper->assignRole('Helper');
    $wl = EmployeeWhitelist::resolveOrCreateForUser($helper);

    $group1 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Pagi',
        'sort_order' => 1,
    ]);
    $item1 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group1->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Item Pagi',
        'sort_order' => 1,
    ]);

    $group2 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Siang',
        'sort_order' => 2,
    ]);
    $item2 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group2->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Item Siang',
        'sort_order' => 1,
    ]);

    $group3 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Sore',
        'sort_order' => 3,
    ]);
    $item3 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group3->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Item Sore',
        'sort_order' => 1,
    ]);

    $this->actingAs($helper);

    // 0 completed -> defaults to Group 1
    Livewire::test(Dashboard::class)
        ->assertSet('selectedGroupId', $group1->id);

    // Complete item1 at 08:00 and item3 at 09:30 -> defaults to Group 3
    HelperJobdeskDailyHistory::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'work_date' => $todayDate,
        'subject_id' => $item1->id,
        'subject_type' => HelperJobdeskRoutine::class,
        'task_group_order' => $group1->sort_order,
        'task_group_name' => $group1->name,
        'activity_name_snapshot' => $item1->activity_name,
        'start_at' => now('Asia/Jakarta')->setTime(8, 0, 0),
        'finish_at' => now('Asia/Jakarta')->setTime(8, 5, 0),
    ]);
    HelperJobdeskDailyHistory::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'work_date' => $todayDate,
        'subject_id' => $item3->id,
        'subject_type' => HelperJobdeskRoutine::class,
        'task_group_order' => $group3->sort_order,
        'task_group_name' => $group3->name,
        'activity_name_snapshot' => $item3->activity_name,
        'start_at' => now('Asia/Jakarta')->setTime(9, 25, 0),
        'finish_at' => now('Asia/Jakarta')->setTime(9, 30, 0),
    ]);

    Livewire::test(Dashboard::class)
        ->assertSet('selectedGroupId', $group3->id);

    // Complete item2 later at 10:00 -> defaults to Group 2
    HelperJobdeskDailyHistory::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'work_date' => $todayDate,
        'subject_id' => $item2->id,
        'subject_type' => HelperJobdeskRoutine::class,
        'task_group_order' => $group2->sort_order,
        'task_group_name' => $group2->name,
        'activity_name_snapshot' => $item2->activity_name,
        'start_at' => now('Asia/Jakarta')->setTime(9, 55, 0),
        'finish_at' => now('Asia/Jakarta')->setTime(10, 0, 0),
    ]);

    Livewire::test(Dashboard::class)
        ->assertSet('selectedGroupId', $group2->id);
});

test('completing the last item in a group immediately advances to the next group even if earlier items were skipped', function () {
    $todayDay = DailyJobdeskQueryService::indonesianDayName(now('Asia/Jakarta'));

    $helper = User::factory()->create(['name' => 'Helper Auto Advance', 'email' => 'auto-advance@example.com']);
    $helper->assignRole('Helper');
    $wl = EmployeeWhitelist::resolveOrCreateForUser($helper);

    $group1 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Pagi',
        'sort_order' => 1,
    ]);
    $g1Item1 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group1->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Buka Pintu',
        'sort_order' => 1,
    ]);
    $g1Item2 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group1->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Sapu Teras',
        'sort_order' => 2,
    ]);

    $group2 = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Siang',
        'sort_order' => 2,
    ]);
    $g2Item1 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group2->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Lap Meja',
        'sort_order' => 1,
    ]);
    $g2Item2 = HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group2->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Pel Lantai',
        'sort_order' => 2,
    ]);

    $this->actingAs($helper);

    $component = Livewire::test(Dashboard::class)
        ->assertSet('selectedGroupId', $group1->id);

    // Completing a non-last item keeps selection on Group 1
    $component->call('completeRoutineItem', $g1Item1->id, false)
        ->assertHasNoErrors()
        ->assertSet('selectedGroupId', $group1->id);

    // Undo Item 1 so it is skipped, then complete the last item (Item 2) of Group 1 -> directly switches to Group 2
    $component->call('cancelRoutineItem', $g1Item1->id)
        ->assertHasNoErrors()
        ->call('completeRoutineItem', $g1Item2->id, false)
        ->assertHasNoErrors()
        ->assertSet('selectedGroupId', $group2->id);

    // Completing the last item on the final group (Group 2) stays cleanly on Group 2
    $component->call('completeRoutineItem', $g2Item2->id, false)
        ->assertHasNoErrors()
        ->assertSet('selectedGroupId', $group2->id);

    expect(HelperJobdeskDailyHistory::where('subject_id', $g1Item1->id)->exists())->toBeFalse();
    expect(HelperJobdeskDailyHistory::where('subject_id', $g1Item2->id)->whereNotNull('finish_at')->exists())->toBeTrue();
    expect(HelperJobdeskDailyHistory::where('subject_id', $g2Item1->id)->exists())->toBeFalse();
    expect(HelperJobdeskDailyHistory::where('subject_id', $g2Item2->id)->whereNotNull('finish_at')->exists())->toBeTrue();
});

test('segmented navigation tabs default to request when helper has no routines today and routine when routines exist', function () {
    $todayDay = DailyJobdeskQueryService::indonesianDayName(now('Asia/Jakarta'));

    $helper = User::factory()->create(['name' => 'Helper Default Tab', 'email' => 'default-tab@example.com']);
    $helper->assignRole('Helper');
    $wl = EmployeeWhitelist::resolveOrCreateForUser($helper);

    $this->actingAs($helper);

    // 0 routines for today -> defaults activeTab to 'request'
    Livewire::test(Dashboard::class)
        ->assertSeeHtml("activeTab: 'request'");

    // Once a routine item exists for today -> defaults activeTab to 'routine'
    $group = HelperJobdeskRoutineGroup::create([
        'employee_whitelists_id' => $wl->id,
        'employee_whitelists_name' => $wl->name,
        'day' => $todayDay,
        'name' => 'Grup Pagi',
        'sort_order' => 1,
    ]);
    HelperJobdeskRoutine::create([
        'helper_jobdesk_routine_group_id' => $group->id,
        'employee_whitelists_id' => $wl->id,
        'day' => $todayDay,
        'activity_name' => 'Buka Pintu',
        'sort_order' => 1,
    ]);

    Livewire::test(Dashboard::class)
        ->assertSeeHtml("activeTab: 'routine'");
});

test('dashboard hides sidebar and top header navbar for helper role while keeping them for admin', function () {
    $helper = User::factory()->create(['name' => 'Helper No Nav', 'email' => 'helper-nonav@example.com']);
    $helper->assignRole('Helper');

    $this->actingAs($helper)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('id="sidebar"', false)
        ->assertDontSee('Toggle Mobile Menu')
        ->assertDontSee(route('logout'))
        ->assertSee('Rutinitas')
        ->assertSee('Request');

    $admin = User::factory()->create(['name' => 'Admin With Nav', 'email' => 'admin-nav@example.com']);
    $admin->assignRole('Admin');

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="sidebar"', false)
        ->assertSee('Toggle Mobile Menu');
});
