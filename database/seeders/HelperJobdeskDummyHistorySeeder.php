<?php

namespace Database\Seeders;

use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskDailyHistory;
use App\Models\HelperJobdeskRequest;
use App\Models\HelperJobdeskRoutine;
use App\Models\HelperJobdeskRoutineGroup;
use App\Models\User;
use App\Services\HelperJobdesk\DailyJobdeskQueryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class HelperJobdeskDummyHistorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $helperUser = User::role('Helper')->first();

        if (! $helperUser) {
            $helperUser = User::firstOrCreate(
                ['email' => 'musa@exata-indonesia.id'],
                [
                    'name' => 'Pak Musa',
                    'password' => Hash::make('123exata'),
                    'email_verified_at' => now(),
                ]
            );

            if (! $helperUser->hasRole('Helper')) {
                $helperUser->assignRole('Helper');
            }
        }

        $whitelist = EmployeeWhitelist::resolveOrCreateForUser($helperUser);

        $startDate = Carbon::today('Asia/Jakarta')->subDays(7);
        $endDate = Carbon::today('Asia/Jakarta')->addDays(2);

        HelperJobdeskDailyHistory::where('employee_whitelists_id', $whitelist->id)
            ->whereBetween('work_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->delete();

        HelperJobdeskRequest::where('employee_whitelists_id', $whitelist->id)
            ->whereBetween('work_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->delete();

        $sampleRequestActivities = [
            'Bantu angkat berkas arsip ke ruang rapat lantai 2',
            'Beli galon tambahan dan tisu dapur ke minimarket',
            'Bersihkan kaca depan dan pintu masuk lobby utama',
            'Rapikan tumpukan kardus paket di area ekspedisi',
        ];

        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $dayName = DailyJobdeskQueryService::indonesianDayName($date);
            $workDate = $date->toDateString();

            $routineGroups = HelperJobdeskRoutineGroup::forOwner($whitelist->id)
                ->forDay($dayName)
                ->with('routines')
                ->orderBy('sort_order')
                ->get();

            if ($routineGroups->isEmpty()) {
                continue;
            }

            if ($date->lt(Carbon::today('Asia/Jakarta'))) {
                $hour = 8;
                $minute = 0;

                foreach ($routineGroups->take(3) as $group) {
                    foreach ($group->routines as $routine) {
                        $startTime = $date->copy()->setTime($hour, $minute, 0);
                        $durationMinutes = rand(3, 12);
                        $finishTime = $startTime->copy()->addMinutes($durationMinutes);

                        HelperJobdeskDailyHistory::create([
                            'employee_whitelists_id' => $whitelist->id,
                            'employee_whitelists_name' => $whitelist->name,
                            'work_date' => $workDate,
                            'subject_id' => $routine->id,
                            'subject_type' => HelperJobdeskRoutine::class,
                            'task_group_order' => $group->sort_order,
                            'task_group_name' => $group->name,
                            'activity_name_snapshot' => $routine->activity_name,
                            'start_at' => $startTime,
                            'finish_at' => $finishTime,
                            'note' => null,
                        ]);

                        $minute += $durationMinutes + 2;
                        if ($minute >= 60) {
                            $hour += intdiv($minute, 60);
                            $minute = $minute % 60;
                        }
                    }
                }

                $reqActivity = $sampleRequestActivities[$date->day % count($sampleRequestActivities)];
                $reqStartTime = $date->copy()->setTime(11, 15, 0);
                $reqFinishTime = $reqStartTime->copy()->addMinutes(25);

                $request = HelperJobdeskRequest::create([
                    'day' => $dayName,
                    'work_date' => $workDate,
                    'employee_whitelists_id' => $whitelist->id,
                    'employee_whitelists_name' => $whitelist->name,
                    'activity_name' => $reqActivity,
                ]);

                HelperJobdeskDailyHistory::create([
                    'employee_whitelists_id' => $whitelist->id,
                    'employee_whitelists_name' => $whitelist->name,
                    'work_date' => $workDate,
                    'subject_id' => $request->id,
                    'subject_type' => HelperJobdeskRequest::class,
                    'task_group_name' => 'Request',
                    'activity_name_snapshot' => $request->activity_name,
                    'start_at' => $reqStartTime,
                    'finish_at' => $reqFinishTime,
                    'note' => 'Permintaan ad-hoc telah selesai dibantu.',
                ]);
            } elseif ($date->isToday()) {
                $firstGroup = $routineGroups->first();
                foreach ($firstGroup->routines->take(3) as $index => $routine) {
                    $startTime = $date->copy()->setTime(8, $index * 10, 0);
                    $finishTime = $startTime->copy()->addMinutes(7);

                    HelperJobdeskDailyHistory::create([
                        'employee_whitelists_id' => $whitelist->id,
                        'employee_whitelists_name' => $whitelist->name,
                        'work_date' => $workDate,
                        'subject_id' => $routine->id,
                        'subject_type' => HelperJobdeskRoutine::class,
                        'task_group_order' => $firstGroup->sort_order,
                        'task_group_name' => $firstGroup->name,
                        'activity_name_snapshot' => $routine->activity_name,
                        'start_at' => $startTime,
                        'finish_at' => $finishTime,
                        'note' => 'Selesai dikerjakan.',
                    ]);
                }
            }
        }
    }
}
