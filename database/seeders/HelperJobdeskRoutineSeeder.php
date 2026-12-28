<?php

namespace Database\Seeders;

use App\Imports\DailyJobdeskRoutineImport;
use App\Models\EmployeeWhitelist;
use App\Models\HelperJobdeskRoutine;
use App\Models\HelperJobdeskRoutineGroup;
use Illuminate\Database\Seeder;

class HelperJobdeskRoutineSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $musaLines = [
            'Group: Pagi Buka Kantor',
            'Buka gembok & pintu Ruko Exata',
            'Matikan Lampu Teras & nyalakan lampu lantai 1',
            'Keluarkan Rak Sepatu',
            'keluarkan motor',
            'Sapu Teras & Halaman Exata',

            'Group: Sapu & Lap Exata',
            'Nyalakan Lampu Dan Ac Lantai 1 Exata',
            'lap meja Lantai 1 bagian depan',
            'Sapu Lantai 1 Exata',
            'lap meja pak Novi',
            'Sapu ruangan pak Novi',
            'Nyalain Monitor Cctv Pak Novi',
            'Nyalakan Pengharum Ruangan pak Novi',
            'Nyalakan Pengharum Ruangan JP Smart',
            'lap meja jp smart',
            'Sapu ruangan JP Smart',
            'letakkan piring dan gelas dari meja meeting Lantai  ke rak',
            'lap Meja Kursi ruang meeting Lantai 1 Untuk Sarapan',
            'Sapu ruangan meeting Lantai 1',
            'Bersihkan Meja Pantri',
            'Buang Sampah Pantri',
            'Nyalakan Lampu Dan Ac Lantai 2 Exata',
            'Nyalakan Pengharum Ruangan Exata Lantai 2',
            'lap meja Lantai 2',
            'Sapu Lantai 2 Exata',
            'lap meja makan Lantai 3',
            'lap meja Meeting room Lantai 3',
            'Sapu Lantai 3 Exata',
            'Cuci Gelas & Piring sisa shift malam',
            'Rapikan Piring Yang Sudah Ditiriskan Ke Rak Piring',

            'Group: Bersihin Toilet Lantai 1 (Pagi)',
            'bersihin urinion',
            'bersihin closet',
            'bersihin kaca',
            'bersihin lantai',
            'bersihin wastafel',
            'isi sabun',
            'isi tissue',
            'isi plastik',

            'Group: Bersihin Toilet Lantai 2 (Pagi)',
            'bersihin urinion',
            'bersihin closet',
            'bersihin kaca',
            'bersihin lantai',
            'bersihin wastafel',
            'isi sabun',
            'isi tissue',
            'isi plastik',

            'Group: Yanoshi',
            'buang sampah Lantai 3',
            'lap Lantai 3',
            'sapu Lantai 3',
            'pel Lantai 3',
            'buang sampah Lantai 2',
            'lap Meja & kursi Lantai 2',
            'sapu Lantai 2',
            'pel Lantai 2',
            'lap Lantai 1',
            'sapu Lantai 1',
            'pel Lantai 1',
            'lap kaca pintu Lantai 1',
            'sapu halaman Lantai 1',

            'Group: Bersihin Toilet Lantai 2 (Yanoshi)',
            'bersihin urinion',
            'bersihin closet',
            'bersihin kaca',
            'bersihin lantai 2',
            'bersihin wastafel',
            'isi sabun',
            'isi tissue',
            'isi plastik',

            'Group: Bersihin Toilet Lantai 1 (Yanoshi)',
            'bersihin urinion',
            'bersihin closet',
            'bersihin kaca',
            'bersihin lantai 2',
            'bersihin wastafel',
            'isi sabun',
            'isi tissue',
            'isi plastik',

            'Group: Siapin Catering Exata',
            'bawa catering ke Lantai ',
            'bawa sendok & gelas ke Lantai ',
            'Bikin minum',
            'isi es batu',
            'bawa minum ke Lantai ',
            'Membersihkan Meja Sehabis Makan meeting Lantai 3',
            'Sapu & pel Lantai  & meeting room',
            'rapikan kotak makan ke kursi depan',
            'Sapu Lantai ',
            'Pel Ruang Tamu Lantai ',
            'Cuci Gelas & Piring',
            'Rapikan Piring Yang Sudah Ditiriskan Ke Rak Piring',

            'Group: Bersihin Toilet Lantai 1 (Sore)',
            'bersihin urinion',
            'bersihin closet',
            'bersihin kaca',
            'bersihin lantai',
            'bersihin wastafel',
            'isi sabun',
            'isi tissue',
            'isi plastik',
            'Sapu Lantai ',

            'Group: Bersihin Toilet Lantai 2 (Sore)',
            'bersihin urinion',
            'bersihin closet',
            'bersihin kaca',
            'bersihin lantai',
            'bersihin wastafel',
            'isi sabun',
            'isi tissue',
            'isi plastik',

            'Group: Sapu, Lap & Pel Exata',
            'Cuci Gelas & Piring',
            'sapu Lantai 2',
            'pel Lantai 2',
            'Buang Sampah Lantai 2',
            'lap Meja Kursi ruang meeting Lantai 1',
            'Sapu ruangan meeting Lantai 1',
            'pel ruangan meeting Lantai 1',
            'Buang Sampah ruangan meeting Lantai 1',
            'Sapu ruangan JP Smart',
            'pel ruangan JP Smart',
            'Bersihkan Meja Pantri',
            'Buang Sampah Pantri',
            'sapu Lantai 1',
            'pel Lantai 1',
            'Buang Sampah Lantai 1',
            'lap meja pak Novi',
            'Sapu ruangan pak Novi',
            'Matikan Monitor Cctv Pak Novi',
            'Matikan Pengharum Ruangan pak Novi',
            'Kunci Ruangan Pak Novi',

            'Group: Sore Tutup Kantor',
            'Masukkan motor',
            'Masukkan Rak Sepatu',
            'Matikan Lampu Dan Ac Lantai 1 Exata',
            'Hidupkan Lampu Teras',
            'kunci pintu Ruko Exata',
        ];

        $days = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu'];

        HelperJobdeskRoutine::truncate();
        HelperJobdeskRoutineGroup::truncate();

        $musaWhitelist = EmployeeWhitelist::where('email', 'musa@exata-indonesia.id')->first();
        if ($musaWhitelist) {
            $this->seedHelperSchedule($musaWhitelist, $musaLines, $days);
        }
    }

    /**
     * Seed parsed routine groups and items for a specific helper across days.
     *
     * @param  array<int, string>  $lines
     * @param  array<int, string>  $days
     */
    protected function seedHelperSchedule(EmployeeWhitelist $whitelist, array $lines, array $days): void
    {
        $parsed = DailyJobdeskRoutineImport::parseLines($lines, false);

        foreach ($days as $day) {
            $groupOrder = 1;
            foreach ($parsed['groups'] as $groupData) {
                $group = HelperJobdeskRoutineGroup::create([
                    'employee_whitelists_id' => $whitelist->id,
                    'employee_whitelists_name' => $whitelist->name,
                    'day' => $day,
                    'name' => $groupData['name'],
                    'note' => null,
                    'sort_order' => $groupOrder++,
                ]);

                $itemOrder = 1;
                foreach ($groupData['items'] as $activityName) {
                    HelperJobdeskRoutine::create([
                        'helper_jobdesk_routine_group_id' => $group->id,
                        'employee_whitelists_id' => $whitelist->id,
                        'day' => $day,
                        'activity_name' => $activityName,
                        'note' => null,
                        'sort_order' => $itemOrder++,
                    ]);
                }
            }
        }
    }
}
