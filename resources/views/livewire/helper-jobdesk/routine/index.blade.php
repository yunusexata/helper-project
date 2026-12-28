<div class="p-4 sm:p-6 max-w-5xl mx-auto space-y-6">
    <!-- Top Header Bar -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Rencana Kerja Harian (Daily Routine)</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                Kelola daftar kelompok tugas dan checklist aktivitas rutin per petugas (Helper) dan hari kerja.
            </p>
        </div>

        @if($canCreate)
            <div class="flex flex-wrap items-center gap-2">
                <button wire:click="openImportModal" type="button"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition cursor-pointer">
                    <span class="material-symbols-outlined text-base">upload_file</span>
                    <span>Import Excel</span>
                </button>

                <button wire:click="openCopyModal" type="button"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 shadow-xs transition cursor-pointer">
                    <span class="material-symbols-outlined text-base">content_copy</span>
                    <span>Salin Jadwal</span>
                </button>

                <flux:button wire:click="openAddGroupModal" variant="primary" icon="plus" class="shadow-sm font-semibold">
                    Tambah Grup
                </flux:button>
            </div>
        @endif
    </div>

    <!-- Owner & Day Filter Card -->
    <div class="bg-white dark:bg-slate-900 p-4 sm:p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="helper-owner-select" class="block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1.5">
                    Pemilik Jadwal (Helper)
                </label>
                <select id="helper-owner-select" wire:model.live="selectedHelperId"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-xs focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                    <option value="">-- Pilih Petugas (Helper) --</option>
                    @foreach($helpersList as $helper)
                        <option value="{{ $helper->id }}">{{ $helper->name }} ({{ $helper->email }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="day-select" class="block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1.5">
                    Hari Kerja
                </label>
                <select id="day-select" wire:model.live="day"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-xs focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                    @foreach($days as $dayKey => $dayLabel)
                        <option value="{{ $dayKey }}">{{ $dayLabel }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <!-- Quick Stats Bar -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center gap-3.5">
            <div class="size-10 rounded-xl bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined text-xl">folder_managed</span>
            </div>
            <div>
                <div class="text-xl font-extrabold text-slate-900 dark:text-white">{{ $totalGroups }} Grup</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Kelompok Tugas {{ $selectedHelper?->name ?? '-' }}</div>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center gap-3.5">
            <div class="size-10 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined text-xl">checklist</span>
            </div>
            <div>
                <div class="text-xl font-extrabold text-slate-900 dark:text-white">{{ $totalActivities }} Item</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Total Checklist Aktivitas</div>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center gap-3.5">
            <div class="size-10 rounded-xl bg-purple-50 dark:bg-purple-950/40 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined text-xl">calendar_today</span>
            </div>
            <div>
                <div class="text-xl font-extrabold text-slate-900 dark:text-white">{{ $days[$day] ?? ucfirst($day) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Jadwal Aktif Terpilih</div>
            </div>
        </div>
    </div>

    <!-- Grouped Cards Container -->
    @if(!$selectedHelper)
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 p-12 text-center space-y-2">
            <span class="material-symbols-outlined text-4xl text-slate-400">person_search</span>
            <h3 class="font-bold text-slate-800 dark:text-slate-200 text-base">Pilih Petugas (Helper) Terlebih Dahulu</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400">Setiap helper memiliki jadwal rutinitas hariannya masing-masing.</p>
        </div>
    @elseif($routineGroups->isEmpty())
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-12 text-center space-y-4 shadow-sm">
            <div class="size-14 mx-auto rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-400">
                <span class="material-symbols-outlined text-3xl">playlist_add</span>
            </div>
            <div>
                <h3 class="font-bold text-slate-800 dark:text-slate-200 text-base">
                    Belum Ada Rutinitas untuk {{ $selectedHelper->name }} pada Hari {{ $days[$day] ?? ucfirst($day) }}
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">
                    Tambahkan grup tugas baru, impor langsung dari file Excel, atau salin dari jadwal hari/petugas lain.
                </p>
            </div>
            @if($canCreate)
                <div class="flex flex-wrap items-center justify-center gap-2">
                    <flux:button wire:click="openAddGroupModal" variant="primary" icon="plus" size="sm">
                        Tambah Grup Pertama
                    </flux:button>
                    <button wire:click="openImportModal" type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 transition cursor-pointer">
                        <span class="material-symbols-outlined text-sm">upload_file</span> Import Excel
                    </button>
                </div>
            @endif
        </div>
    @else
        <div class="space-y-5">
            @foreach($routineGroups as $group)
                <div wire:key="group-card-{{ $group->id }}"
                    class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden transition hover:border-slate-300 dark:hover:border-slate-700">

                    <!-- Card Group Header (Non-checkable container) -->
                    <div class="bg-slate-50/80 dark:bg-slate-800/50 px-5 py-3.5 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <span class="inline-flex items-center justify-center min-w-8 h-8 px-2 rounded-xl bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-400 font-extrabold text-xs shrink-0">
                                #{{ $group->sort_order }}
                            </span>
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="font-extrabold text-slate-900 dark:text-white text-sm tracking-tight">{{ $group->name }}</h3>
                                    <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-slate-200/70 text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                                        Grup Header
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400 mt-0.5 flex-wrap">
                                    <span class="font-semibold text-blue-600 dark:text-blue-400">{{ $group->routines->count() }} Item Checklist</span>
                                    @if($group->note)
                                        <span>•</span>
                                        <span class="italic">{{ $group->note }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- Group Header Actions -->
                        <div class="flex items-center gap-1.5 self-end sm:self-center flex-wrap">
                            @if($canCreate)
                                <button wire:click="openAddRoutineModal({{ $group->id }})" type="button"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 dark:bg-blue-950/40 dark:text-blue-300 dark:hover:bg-blue-900/40 transition cursor-pointer">
                                    <span class="material-symbols-outlined text-xs">add</span> Tambah Item
                                </button>
                            @endif

                            @if($canUpdate)
                                <button wire:click="openEditGroupModal({{ $group->id }})" type="button"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-600 hover:text-blue-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 transition cursor-pointer"
                                    title="Ubah Grup">
                                    <span class="material-symbols-outlined text-xs">edit</span> Edit Grup
                                </button>
                            @endif

                            @if($canDelete)
                                <button type="button"
                                    @click="
                                        Swal.fire({
                                            title: 'Hapus Kelompok Tugas?',
                                            text: 'Hapus grup ' + @js($group->name) + ' beserta {{ $group->routines->count() }} item checklist di dalamnya?',
                                            icon: 'warning',
                                            showCancelButton: true,
                                            confirmButtonColor: '#e11d48',
                                            cancelButtonColor: '#64748b',
                                            confirmButtonText: 'Ya, Hapus Grup',
                                            cancelButtonText: 'Batal'
                                        }).then((result) => {
                                            if (result.isConfirmed) {
                                                $wire.deleteGroup({{ $group->id }});
                                            }
                                        });
                                    "
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition cursor-pointer">
                                    <span class="material-symbols-outlined text-xs">delete</span> Hapus Grup
                                </button>
                            @endif
                        </div>
                    </div>

                    <!-- Sub-Activities Checklist Items -->
                    @if($group->routines->isEmpty())
                        <div class="px-5 py-6 text-center text-xs text-slate-400">
                            Belum ada item aktivitas di dalam grup ini. Klik <strong>Tambah Item</strong> untuk menambahkan checklist.
                        </div>
                    @else
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($group->routines as $activity)
                                <li wire:key="routine-item-{{ $activity->id }}"
                                    class="px-5 py-3 flex items-center justify-between gap-4 hover:bg-slate-50/50 dark:hover:bg-slate-850/30 transition">

                                    <div class="flex items-start gap-3 min-w-0">
                                        <!-- Group-Scoped Order Badge -->
                                        <span class="shrink-0 size-6 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold text-xs flex items-center justify-center mt-0.5">
                                            {{ $activity->sort_order }}
                                        </span>

                                        <!-- Activity Title & Note -->
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200 leading-snug break-words">
                                                {{ $activity->activity_name }}
                                            </p>
                                            @if($activity->note)
                                                <p class="text-xs text-slate-500 dark:text-slate-400 italic mt-0.5">
                                                    "{{ $activity->note }}"
                                                </p>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Item Action Buttons -->
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        @if($canUpdate)
                                            <button wire:click="openEditRoutineModal({{ $activity->id }})" type="button"
                                                class="p-1.5 text-slate-500 hover:text-blue-600 dark:text-slate-400 dark:hover:text-blue-400 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg transition cursor-pointer"
                                                title="Ubah Aktivitas">
                                                <span class="material-symbols-outlined text-base">edit</span>
                                            </button>
                                        @endif

                                        @if($canDelete)
                                            <button type="button"
                                                @click="
                                                    Swal.fire({
                                                        title: 'Hapus Aktivitas?',
                                                        text: 'Yakin ingin menghapus aktivitas ' + @js($activity->activity_name) + '?',
                                                        icon: 'warning',
                                                        showCancelButton: true,
                                                        confirmButtonColor: '#e11d48',
                                                        cancelButtonColor: '#64748b',
                                                        confirmButtonText: 'Ya, Hapus',
                                                        cancelButtonText: 'Batal'
                                                    }).then((result) => {
                                                        if (result.isConfirmed) {
                                                            $wire.deleteRoutine({{ $activity->id }});
                                                        }
                                                    });
                                                "
                                                class="p-1.5 text-slate-400 hover:text-rose-600 dark:text-slate-500 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/20 rounded-lg transition cursor-pointer"
                                                title="Hapus Aktivitas">
                                                <span class="material-symbols-outlined text-base">delete</span>
                                            </button>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <!-- Modal 1: Create / Edit Group -->
    <x-ui.modal modalId="routine-group-modal" class="max-w-md p-6 sm:p-8" :showCloseButton="true"
        @open-group-modal.window="open = true"
        @close-group-modal.window="open = false">
        <div class="space-y-5">
            <div>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white">
                    {{ $editingGroupId ? 'Ubah Grup Tugas' : 'Tambah Grup Tugas' }}
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Grup bertindak sebagai judul/bagian (tidak perlu dicentang oleh helper) untuk {{ $selectedHelper?->name }} — Hari {{ $days[$day] ?? ucfirst($day) }}.
                </p>
            </div>

            <flux:field>
                <flux:label>Nama Grup</flux:label>
                <flux:input wire:model="groupName" placeholder="Contoh: Pagi Buka Kantor, Bersihin Toilet lt 1" />
                <flux:error name="groupName" />
            </flux:field>

            <flux:field>
                <flux:label>Keterangan Grup (Opsional)</flux:label>
                <flux:textarea wire:model="groupNote" placeholder="Catatan singkat untuk grup tugas ini..." rows="2" />
                <flux:error name="groupNote" />
            </flux:field>

            <flux:field>
                <flux:label>Urutan Grup</flux:label>
                <flux:input type="number" wire:model="groupOrder" min="1" />
                <flux:error name="groupOrder" />
            </flux:field>

            <div class="flex space-x-2 justify-end pt-4 border-t border-slate-100 dark:border-slate-800">
                <flux:button wire:click="closeGroupModal" variant="ghost">Batal</flux:button>
                <flux:button wire:click="saveGroup" variant="primary">Simpan Grup</flux:button>
            </div>
        </div>
    </x-ui.modal>

    <!-- Modal 2: Create / Edit Routine Checklist Item -->
    <x-ui.modal modalId="routine-item-modal" class="max-w-md p-6 sm:p-8" :showCloseButton="true"
        @open-routine-modal.window="open = true"
        @close-routine-modal.window="open = false">
        <div class="space-y-5">
            <div>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white">
                    {{ $editingRoutineId ? 'Ubah Item Aktivitas' : 'Tambah Item Aktivitas' }}
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Item ini akan dicentang satu per satu oleh helper pada hari {{ $days[$day] ?? ucfirst($day) }}.
                </p>
            </div>

            <flux:field>
                <flux:label>Kelompok Tugas (Grup)</flux:label>
                <select wire:model="routineGroupId"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                    <option value="">-- Pilih Grup --</option>
                    @foreach($routineGroups as $grp)
                        <option value="{{ $grp->id }}">#{{ $grp->sort_order }} · {{ $grp->name }}</option>
                    @endforeach
                </select>
                <flux:error name="routineGroupId" />
            </flux:field>

            <flux:field>
                <flux:label>Nama Aktivitas</flux:label>
                <flux:input wire:model="activityName" placeholder="Contoh: Buka gembok & pintu Ruko Exata" />
                <flux:error name="activityName" />
            </flux:field>

            <flux:field>
                <flux:label>Catatan / Instruksi (Opsional)</flux:label>
                <flux:textarea wire:model="activityNote" placeholder="Instruksi tambahan untuk item ini..." rows="2" />
                <flux:error name="activityNote" />
            </flux:field>

            <flux:field>
                <flux:label>Urutan Item di Dalam Grup</flux:label>
                <flux:input type="number" wire:model="activityOrder" min="1" />
                <flux:error name="activityOrder" />
            </flux:field>

            <div class="flex space-x-2 justify-end pt-4 border-t border-slate-100 dark:border-slate-800">
                <flux:button wire:click="closeRoutineModal" variant="ghost">Batal</flux:button>
                <flux:button wire:click="saveRoutine" variant="primary">Simpan Item</flux:button>
            </div>
        </div>
    </x-ui.modal>

    <!-- Modal 3: Copy Schedule (Salin Jadwal) -->
    <x-ui.modal modalId="copy-schedule-modal" class="max-w-md p-6 sm:p-8" :showCloseButton="true"
        @open-copy-modal.window="open = true"
        @close-copy-modal.window="open = false">
        <div class="space-y-5">
            <div>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <span class="material-symbols-outlined text-blue-600">content_copy</span>
                    <span>Salin Jadwal Rutinitas</span>
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Salin seluruh grup dan item dari <strong>{{ $selectedHelper?->name }}</strong> ({{ $days[$day] ?? ucfirst($day) }}) ke petugas dan hari tujuan.
                </p>
            </div>

            <div>
                <label for="copy-target-helper" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                    Petugas Tujuan
                </label>
                <select id="copy-target-helper" wire:model="copyTargetHelperId"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                    <option value="">-- Pilih Petugas Tujuan --</option>
                    @foreach($helpersList as $helper)
                        <option value="{{ $helper->id }}">{{ $helper->name }} ({{ $helper->email }})</option>
                    @endforeach
                </select>
                @error('copyTargetHelperId') <p class="text-xs text-rose-500 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <span class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Pilih Hari Tujuan</span>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                    @foreach($days as $dayKey => $dayLabel)
                        <label class="flex items-center gap-2 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800">
                            <input type="checkbox" wire:model="copyTargetDays" value="{{ $dayKey }}" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                            <span>{{ $dayLabel }}</span>
                        </label>
                    @endforeach
                </div>
                @error('copyTargetDays') <p class="text-xs text-rose-500 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <span class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Mode Salin</span>
                <div class="grid grid-cols-2 gap-2">
                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold cursor-pointer">
                        <input type="radio" wire:model="copyMode" value="replace" class="text-blue-600 focus:ring-blue-500">
                        <span>Ganti Jadwal (Replace)</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold cursor-pointer">
                        <input type="radio" wire:model="copyMode" value="append" class="text-blue-600 focus:ring-blue-500">
                        <span>Tambahkan (Append)</span>
                    </label>
                </div>
            </div>

            <div class="flex space-x-2 justify-end pt-4 border-t border-slate-100 dark:border-slate-800">
                <flux:button wire:click="closeCopyModal" variant="ghost">Batal</flux:button>
                <flux:button wire:click="copySchedule" variant="primary">Salin Jadwal</flux:button>
            </div>
        </div>
    </x-ui.modal>

    <!-- Modal 4: Import Excel -->
    <x-ui.modal modalId="import-routine-modal" class="max-w-md p-6 sm:p-8" :showCloseButton="true"
        @open-import-modal.window="open = true"
        @close-import-modal.window="open = false">
        <div class="space-y-5">
            <div>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <span class="material-symbols-outlined text-emerald-600">upload_file</span>
                    <span>Import Jadwal dari Excel</span>
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Impor daftar rutinitas ke <strong>{{ $selectedHelper?->name }}</strong> untuk hari <strong>{{ $days[$day] ?? ucfirst($day) }}</strong>.
                </p>
            </div>

            <div class="bg-blue-50/70 dark:bg-blue-950/30 border border-blue-100 dark:border-blue-900/40 rounded-xl p-3 text-[11px] text-blue-800 dark:text-blue-300 space-y-1">
                <p class="font-bold">Aturan Format Kolom A:</p>
                <ul class="list-disc pl-4 space-y-0.5">
                    <li>Baris diawali <code>Group: Nama Grup</code> menjadi header grup (bukan item checklist).</li>
                    <li>Baris di bawahnya menjadi item checklist pada grup tersebut.</li>
                    <li>Baris kosong dan baris bertuliskan <code>Kosong</code> otomatis dilewati; <code>Istirahat</code> tetap disimpan.</li>
                </ul>
            </div>

            <div>
                <label for="import-routine-file" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                    Pilih File Excel (.xlsx, .xls, .csv)
                </label>
                <input id="import-routine-file" type="file" wire:model="importFile" accept=".xlsx,.xls,.csv"
                    class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 dark:file:bg-emerald-950/40 dark:file:text-emerald-300 border border-slate-300 dark:border-slate-700 rounded-xl p-1.5">
                @error('importFile') <p class="text-xs text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror

                <div wire:loading wire:target="importFile" class="text-xs text-blue-600 mt-1.5 flex items-center gap-1">
                    <span class="material-symbols-outlined text-sm animate-spin">sync</span>
                    <span>Mengunggah file...</span>
                </div>
            </div>

            <div>
                <span class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Mode Import</span>
                <div class="grid grid-cols-2 gap-2">
                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold cursor-pointer">
                        <input type="radio" wire:model="importMode" value="replace" class="text-emerald-600 focus:ring-emerald-500">
                        <span>Ganti Jadwal (Replace)</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold cursor-pointer">
                        <input type="radio" wire:model="importMode" value="append" class="text-emerald-600 focus:ring-emerald-500">
                        <span>Tambahkan (Append)</span>
                    </label>
                </div>
            </div>

            <div class="flex space-x-2 justify-end pt-4 border-t border-slate-100 dark:border-slate-800">
                <flux:button wire:click="closeImportModal" variant="ghost">Batal</flux:button>
                <button wire:click="importExcel" wire:loading.attr="disabled" wire:target="importExcel,importFile" type="button"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white shadow-xs transition cursor-pointer">
                    <span wire:loading.remove wire:target="importExcel" class="material-symbols-outlined text-sm">upload</span>
                    <span wire:loading wire:target="importExcel" class="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                    <span>Import Sekarang</span>
                </button>
            </div>
        </div>
    </x-ui.modal>
</div>
