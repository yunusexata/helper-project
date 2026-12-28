@php
    $totalGroups = $routineGroups->count();
    $completedGroups = $routineGroups->filter(fn ($g) => $g->is_completed)->count();
    $totalItems = $routineGroups->sum('total_items');
    $completedItems = $routineGroups->sum('completed_items');
    $percent = $totalItems > 0 ? round(($completedItems / $totalItems) * 100) : 0;
    $defaultTab = $totalItems > 0 ? 'routine' : 'request';

    $orderedGroups = $routineGroups->values();
    $activeIndex = $orderedGroups->search(fn ($g) => $g->id === $selectedGroupId);
    $activeGroup = $activeIndex !== false ? $orderedGroups->get($activeIndex) : null;
    $nextGroup = $activeIndex !== false ? $orderedGroups->get($activeIndex + 1) : null;
@endphp

<div x-data="{ activeTab: '{{ $defaultTab }}' }"
     x-init="$watch('activeTab', tab => { if (tab === 'request') $nextTick(() => document.getElementById('request-activity')?.focus()) })"
     class="p-1 max-w-lg mx-auto space-y-2">

    <!-- Header & Progress Card -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl p-2 px-4 border border-slate-200 dark:border-slate-800 shadow-sm space-y-2">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-base font-extrabold text-slate-900 dark:text-white">{{ auth()->user()->name }}</h1>
                <p class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mt-0.5">
                    {{ now('Asia/Jakarta')->locale('id')->isoFormat('dddd, D MMMM Y') }}
                </p>
            </div>
            <span class="text-[10px] font-bold text-blue-600 bg-blue-50 dark:bg-blue-950/30 dark:text-blue-400 px-2.5 py-1 rounded-full">
                Helper
            </span>
        </div>
    </div>

    <!-- Segmented Navigation Tabs -->
    <div class="grid grid-cols-2 p-1 bg-slate-100 dark:bg-slate-800/70 rounded-2xl border border-slate-200/70 dark:border-slate-800 gap-1">
        <button @click="activeTab = 'routine'" type="button"
            class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl font-bold text-xs transition-all duration-200 cursor-pointer"
            :class="activeTab === 'routine' ? 'bg-white dark:bg-slate-900 text-blue-600 dark:text-blue-400 shadow-sm' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'">
            <span class="material-symbols-outlined text-lg">checklist</span>
            <span>Rutinitas</span>
            {{-- <span class="text-[10px] px-1.5 py-0.5 rounded-full font-extrabold"
                :class="activeTab === 'routine' ? 'bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400' : 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">
                {{ $completedItems }}/{{ $totalItems }}
            </span> --}}
        </button>

        <button @click="activeTab = 'request'; $nextTick(() => document.getElementById('request-activity')?.focus())" type="button"
            class="flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl font-bold text-xs transition-all duration-200 relative cursor-pointer"
            :class="activeTab === 'request' ? 'bg-white dark:bg-slate-900 text-blue-600 dark:text-blue-400 shadow-sm' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'">
            <span class="material-symbols-outlined text-lg">assignment_add</span>
            <span>Request</span>
            @if($activeRequest)
                <span class="size-2 rounded-full bg-blue-600 animate-pulse"></span>
            @elseif($todayRequests->isNotEmpty())
                <span class="text-[10px] px-1.5 py-0.5 rounded-full font-extrabold"
                    :class="activeTab === 'request' ? 'bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400' : 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">
                    {{ $todayRequests->count() }}
                </span>
            @endif
        </button>
    </div>

    <!-- ============================================================= -->
    <!-- TAB 1: RUTINITAS (Per-Item Manual Checklist Inside Groups)    -->
    <!-- ============================================================= -->
    <div x-show="activeTab === 'routine'" @if($defaultTab !== 'routine') x-cloak @endif class="space-y-4">
        @if($routineGroups->isEmpty())
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-8 border border-slate-200 dark:border-slate-800 text-center space-y-2 shadow-sm">
                <span class="material-symbols-outlined text-4xl text-slate-400">event_busy</span>
                <h2 class="text-sm font-bold text-slate-800 dark:text-slate-200">Belum Ada Jadwal Rutinitas Hari Ini</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Hubungi admin jika jadwal harian Anda belum diatur.</p>
            </div>
        @else
            <!-- ROW 1: Vertical Scrollable Group Selector (Active group on top + 2 next groups below) -->
            <div
                x-data="{
                    scrollToActive(smooth = true) {
                        this.$nextTick(() => {
                            const container = this.$refs.groupList;
                            if (!container) return;
                            const activeId = this.$wire.selectedGroupId;
                            const activeEl = container.querySelector(`[data-group-id='${activeId}']`);
                            if (!activeEl) return;
                            const topOffset = Math.max(0, activeEl.offsetTop - 6);
                            container.scrollTo({
                                top: topOffset,
                                behavior: smooth ? 'smooth' : 'auto',
                            });
                        });
                    }
                }"
                x-ref="groupList"
                x-init="
                    scrollToActive(false);
                    $watch('$wire.selectedGroupId', () => scrollToActive(true));
                    $watch('activeTab', (tab) => { if (tab === 'routine') scrollToActive(false); });
                "
                class="relative max-h-[170px] overflow-y-auto w-full p-1.5 flex flex-col gap-1.5 snap-y snap-mandatory scroll-pt-1.5 [&::-webkit-scrollbar]:hidden"
                style="scrollbar-width: none; -ms-overflow-style: none;"
            >
                @foreach($routineGroups as $group)
                    @php
                        $isActive = $selectedGroupId === $group->id;

                        if ($group->is_completed) {
                            $borderColor = 'border-l-emerald-500';
                            $badgeClass = 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400';
                        } elseif ($group->is_in_progress) {
                            $borderColor = 'border-l-blue-500';
                            $badgeClass = 'bg-blue-50 text-blue-700 dark:bg-blue-950/30 dark:text-blue-400';
                        } else {
                            $borderColor = 'border-l-amber-500';
                            $badgeClass = 'bg-amber-50 text-amber-700 dark:bg-amber-950/30 dark:text-amber-400';
                        }

                        $activeClass = $isActive
                            ? 'shadow-sm ring-2 ring-blue-500 border-blue-500 bg-blue-50/15 dark:bg-blue-950/20 z-10'
                            : 'hover:bg-slate-50 dark:hover:bg-slate-800/50';
                    @endphp

                    <button wire:key="helper-group-{{ $group->id }}"
                        data-group-id="{{ $group->id }}"
                        wire:click="selectGroup({{ $group->id }})"
                        type="button"
                        class="w-full h-[48px] shrink-0 snap-start text-left px-3 py-1.5 rounded-xl flex items-center justify-between gap-2 transition-all duration-200 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 border-l-4 {{ $borderColor }} {{ $activeClass }} cursor-pointer">
                        <div class="flex items-center gap-2.5 min-w-0">
                            @if($group->is_completed)
                                <span class="material-symbols-outlined text-emerald-500 shrink-0 text-lg">check_circle</span>
                            @elseif($group->in_progress_items > 0)
                                <span class="material-symbols-outlined text-blue-600 shrink-0 text-lg animate-spin">sync</span>
                            @elseif($group->completed_items > 0)
                                <span class="material-symbols-outlined text-blue-500 shrink-0 text-lg">pending</span>
                            @else
                                <span class="material-symbols-outlined text-amber-500 shrink-0 text-lg">hourglass_empty</span>
                            @endif

                            <div class="min-w-0 leading-tight">
                                <span class="text-xs font-extrabold block uppercase tracking-wide text-slate-900 dark:text-white truncate">
                                    #{{ $group->order }} · {{ $group->name }}
                                </span>
                                @if($group->items->isNotEmpty())
                                    <span class="text-[10px] font-medium truncate block text-slate-500 dark:text-slate-400">
                                        {{ $group->items->first()->activity_name }}
                                    </span>
                                @endif
                            </div>
                        </div>
{{-- 
                        <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full shrink-0 border border-slate-200/50 {{ $badgeClass }}">
                            {{ $group->completed_items }}/{{ $group->total_items }}
                        </span> --}}
                    </button>
                @endforeach
            </div>

            <!-- ROW 2: Active Group Card with Per-Item Manual Checklist -->
            @if($activeGroup)
                @php
                    $groupPercent = $activeGroup->total_items > 0
                        ? round(($activeGroup->completed_items / $activeGroup->total_items) * 100)
                        : 0;
                @endphp

                <div class="bg-white dark:bg-slate-900 rounded-3xl p-4 sm:p-5 border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <!-- Group Header (Informational only — NOT checkable) -->
                    <div class="border-b border-slate-100 dark:border-slate-800 pb-0 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-bold text-blue-600 bg-blue-50 dark:bg-blue-950/30 dark:text-blue-400 px-2.5 py-1 rounded-full uppercase">
                                <h2 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white leading-snug">
                                    {{ $activeGroup->name }}
                                </h2>
                            </span>
                            {{-- <span class="text-xs font-extrabold {{ $activeGroup->is_completed ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-600 dark:text-slate-300' }}">
                                {{ $activeGroup->completed_items }} / {{ $activeGroup->total_items }} Selesai
                            </span> --}}
                        </div>

                        <div>
                            @if($activeGroup->note)
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $activeGroup->note }}</p>
                            @endif
                        </div>

                        <div class="w-full bg-slate-100 dark:bg-slate-800 h-2 rounded-full overflow-hidden">
                            <div class="{{ $activeGroup->is_completed ? 'bg-emerald-500' : 'bg-blue-600' }} h-full rounded-full transition-all duration-300" style="width: {{ $groupPercent }}%"></div>
                        </div>
                    </div>

                    <!-- Per-Item Manual Checklist Rows -->
                    @if($activeGroup->items->isEmpty())
                        <div class="py-6 text-center text-xs text-slate-400">
                            Belum ada item checklist di grup ini.
                        </div>
                    @else
                        @php
                            $latestCompletedItem = $activeGroup->items
                                ->filter(fn ($i) => $i->is_completed)
                                ->sortByDesc(fn ($i) => [$i->finish_at?->timestamp ?? 0, $i->history_id ?? 0])
                                ->first();

                            $focusItem = $activeGroup->items->firstWhere('id', $expandedItemId)
                                ?? $latestCompletedItem
                                ?? $activeGroup->items->first(fn ($i) => $i->is_in_progress)
                                ?? $activeGroup->items->first();
                            $focusItemId = $focusItem?->id;

                            $nextPendingItemId = $activeGroup->items->first(fn ($i) => ! $i->is_completed)?->id;
                        @endphp

                        <div
                            wire:key="helper-items-list-{{ $activeGroup->id }}"
                            data-focus-item-id="{{ $focusItemId ?? '' }}"
                            x-data="{
                                lastFocusId: null,
                                scrollToFocus(smooth = true) {
                                    this.$nextTick(() => {
                                        const container = this.$refs.itemList;
                                        if (!container) return;
                                        const focusId = container.dataset.focusItemId;
                                        if (!focusId) return;
                                        const targetEl = container.querySelector(`[data-item-id='${focusId}']`);
                                        if (!targetEl) return;
                                        const topOffset = Math.max(0, targetEl.offsetTop - 6);
                                        container.scrollTo({
                                            top: topOffset,
                                            behavior: smooth ? 'smooth' : 'auto',
                                        });
                                        this.lastFocusId = focusId;
                                    });
                                }
                            }"
                            x-ref="itemList"
                            x-init="
                                scrollToFocus(false);
                                const observer = new MutationObserver(() => {
                                    const nextId = $refs.itemList?.dataset.focusItemId || '';
                                    if (nextId && nextId !== lastFocusId) {
                                        scrollToFocus(true);
                                    }
                                });
                                observer.observe($refs.itemList, { attributes: true, attributeFilter: ['data-focus-item-id'] });
                                $watch('activeTab', (tab) => { if (tab === 'routine') scrollToFocus(false); });
                                $cleanup = () => observer.disconnect();
                            "
                            class="relative max-h-[320px] overflow-y-auto w-full p-1.5 flex flex-col gap-1.5 scroll-pt-1.5 [&::-webkit-scrollbar]:hidden"
                            style="scrollbar-width: none; -ms-overflow-style: none;"
                        >
                            @foreach($activeGroup->items as $item)
                                @php
                                    $isExpanded = $expandedItemId === $item->id;
                                    $isNextPending = $nextPendingItemId === $item->id && ! $item->is_completed;
                                    $itemCardClass = $item->is_completed
                                        ? 'bg-emerald-50/50 dark:bg-emerald-950/15 border-emerald-200/80 dark:border-emerald-900/40'
                                        : ($item->is_in_progress
                                            ? 'bg-blue-50/40 dark:bg-blue-950/15 border-blue-300 dark:border-blue-800 ring-1 ring-blue-400/40'
                                            : ($isNextPending
                                                ? 'bg-slate-50/90 dark:bg-slate-800/60 border-blue-300/80 dark:border-blue-800/70'
                                                : 'bg-slate-50/70 dark:bg-slate-800/40 border-slate-200/80 dark:border-slate-700/70'));
                                @endphp

                                <div wire:key="helper-item-{{ $item->id }}"
                                     data-item-id="{{ $item->id }}"
                                     class="rounded-2xl border p-3 shrink-0 transition {{ $itemCardClass }} space-y-2.5">
                                    <!-- Top Row: Checkbox + Full-Width Activity Name -->
                                    <div class="flex gap-2.5 items-start">
                                        <!-- Manual Checklist Toggle Button -->
                                        @if($item->is_completed)
                                            <button type="button"
                                                @click="
                                                    Swal.fire({
                                                        title: 'Batalkan Centang?',
                                                        text: 'Kembalikan ' + @js($item->activity_name) + ' ke status belum selesai?',
                                                        icon: 'question',
                                                        showCancelButton: true,
                                                        confirmButtonColor: '#e11d48',
                                                        cancelButtonColor: '#64748b',
                                                        confirmButtonText: 'Ya, Batalkan',
                                                        cancelButtonText: 'Tutup'
                                                    }).then((result) => {
                                                        if (result.isConfirmed) {
                                                            $wire.cancelRoutineItem({{ $item->id }});
                                                        }
                                                    });
                                                "
                                                class="mt-0.5 shrink-0 text-emerald-600 dark:text-emerald-400 hover:opacity-80 transition cursor-pointer"
                                                title="Batalkan status selesai">
                                                <span class="material-symbols-outlined text-2xl">check_box</span>
                                            </button>
                                        @elseif($item->is_in_progress)
                                            <button wire:click="completeRoutineItem({{ $item->id }}, {{ $isExpanded ? 'true' : 'false' }})"
                                                wire:loading.attr="disabled"
                                                wire:target="completeRoutineItem({{ $item->id }}, {{ $isExpanded ? 'true' : 'false' }})"
                                                type="button"
                                                class="mt-0.5 shrink-0 text-blue-600 dark:text-blue-400 hover:text-emerald-600 transition cursor-pointer"
                                                title="Tandai selesai">
                                                <span class="material-symbols-outlined text-2xl">indeterminate_check_box</span>
                                            </button>
                                        @else
                                            <button wire:click="completeRoutineItem({{ $item->id }}, false)"
                                                wire:loading.attr="disabled"
                                                wire:target="completeRoutineItem({{ $item->id }}, false)"
                                                type="button"
                                                class="mt-0.5 shrink-0 text-slate-400 hover:text-emerald-600 dark:text-slate-500 dark:hover:text-emerald-400 transition cursor-pointer"
                                                title="Centang selesai">
                                                <span class="material-symbols-outlined text-2xl">check_box_outline_blank</span>
                                            </button>
                                        @endif

                                        <!-- Full-Width Item Text, Timestamps & Details -->
                                        <div class="flex-1 min-w-0 w-full">
                                            <p class="w-full text-sm font-bold leading-snug break-words uppercase {{ $item->is_completed ? 'line-through text-slate-500 dark:text-slate-400' : 'text-slate-900 dark:text-white' }}">
                                                {{ $item->activity_name }}
                                            </p>

                                            @if($item->instruction_note)
                                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                                    {{ $item->instruction_note }}
                                                </p>
                                            @endif

                                            <!-- Status / Live Timer Strip -->
                                            @if($item->is_in_progress && $item->start_at)
                                                <div x-data="{
                                                        startMs: {{ $item->start_at->timestamp * 1000 }},
                                                        elapsed: '00:00',
                                                        update() {
                                                            const diff = Math.max(0, Math.floor((Date.now() - this.startMs) / 1000));
                                                            const hrs = Math.floor(diff / 3600);
                                                            const mins = Math.floor((diff % 3600) / 60);
                                                            const secs = diff % 60;
                                                            const pad = (n) => String(n).padStart(2, '0');
                                                            this.elapsed = hrs > 0 ? `${pad(hrs)}:${pad(mins)}:${pad(secs)}` : `${pad(mins)}:${pad(secs)}`;
                                                        }
                                                    }"
                                                    x-init="update(); const t = setInterval(() => update(), 1000); $cleanup = () => clearInterval(t)"
                                                    class="inline-flex items-center gap-1.5 mt-1.5 text-[11px] font-bold text-blue-700 dark:text-blue-300 bg-blue-100/70 dark:bg-blue-900/40 px-2 py-0.5 rounded-full">
                                                    <span class="material-symbols-outlined text-xs animate-spin">sync</span>
                                                    <span>Mulai {{ $item->start_at->setTimezone('Asia/Jakarta')->format('H:i') }}</span>
                                                    <span>•</span>
                                                    <span x-text="elapsed"></span>
                                                </div>
                                            @elseif($item->is_completed && $item->start_at && $item->finish_at)
                                                {{-- <div class="inline-flex items-center gap-1 mt-1 text-[10px] font-bold text-emerald-700 dark:text-emerald-400"> --}}
                                                    {{-- <span class="material-symbols-outlined text-xs">schedule</span>
                                                    <span>
                                                        {{ $item->start_at->setTimezone('Asia/Jakarta')->format('H:i') }}
                                                        @if($item->start_at->format('H:i') !== $item->finish_at->format('H:i'))
                                                            – {{ $item->finish_at->setTimezone('Asia/Jakarta')->format('H:i') }}
                                                        @endif
                                                        WIB
                                                    </span> --}}
                                                {{-- </div> --}}
                                            @endif

                                            <!-- Completed Note & Photo Thumbnails -->
                                            @if($item->is_completed && $item->logged_note)
                                                <p class="text-[11px] text-slate-600 dark:text-slate-300 italic bg-white/80 dark:bg-slate-900/70 px-2.5 py-1.5 rounded-xl border border-emerald-100 dark:border-emerald-900/40 mt-2">
                                                    "{{ $item->logged_note }}"
                                                </p>
                                            @endif

                                            @if($item->is_completed && $item->attachments->isNotEmpty())
                                                <div class="flex gap-1.5 overflow-x-auto mt-2">
                                                    @foreach($item->attachments as $att)
                                                        <a href="{{ asset('storage/' . $att->path) }}" target="_blank" class="size-11 rounded-lg border border-slate-200 dark:border-slate-700 overflow-hidden shrink-0 bg-slate-100">
                                                            <img src="{{ asset('storage/' . $att->path) }}" class="object-cover w-full h-full" alt="Bukti">
                                                        </a>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Bottom Action Row (Below activity_name for Pending & In-Progress Items) -->
                                    @if(!$item->is_completed)
                                        <div class="flex items-center gap-2 pt-2 border-t border-slate-200/60 dark:border-slate-700/60">
                                            @if(!$item->is_in_progress)
                                                <button wire:click="startRoutineItem({{ $item->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="startRoutineItem({{ $item->id }})"
                                                    type="button"
                                                    class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-2xs transition cursor-pointer"
                                                    title="Mulai Timer">
                                                    <span class="material-symbols-outlined text-base">play_arrow</span>
                                                    <span>Mulai</span>
                                                </button>

                                            @else
                                                <button wire:click="toggleItemDetail({{ $item->id }})"
                                                    type="button"
                                                    class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl border border-blue-200 dark:border-blue-800 text-blue-600 dark:text-blue-300 bg-white dark:bg-slate-800 text-xs font-bold transition cursor-pointer"
                                                    title="Catatan & Foto">
                                                    <span class="material-symbols-outlined text-base">{{ $isExpanded ? 'expand_less' : 'add_a_photo' }}</span>
                                                    <span>{{ $isExpanded ? 'Tutup Catatan' : 'Catatan / Foto' }}</span>
                                                </button>

                                                <button type="button"
                                                    @click="
                                                        Swal.fire({
                                                            title: 'Batalkan Mulai?',
                                                            text: 'Batalkan timer untuk ' + @js($item->activity_name) + '?',
                                                            icon: 'warning',
                                                            showCancelButton: true,
                                                            confirmButtonColor: '#e11d48',
                                                            cancelButtonColor: '#64748b',
                                                            confirmButtonText: 'Ya, Batalkan',
                                                            cancelButtonText: 'Kembali'
                                                        }).then((result) => {
                                                            if (result.isConfirmed) {
                                                                $wire.cancelRoutineItem({{ $item->id }});
                                                            }
                                                        });
                                                    "
                                                    class="inline-flex items-center justify-center gap-1 px-3 py-1.5 rounded-xl border border-rose-200/80 dark:border-rose-900/50 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30 text-xs font-bold transition cursor-pointer"
                                                    title="Batalkan Mulai">
                                                    <span class="material-symbols-outlined text-base">close</span>
                                                    <span>Batal</span>
                                                </button>
                                            @endif
                                        </div>
                                    @endif

                                    <!-- Inline Note & Photo Proof Drawer (Only for Expanded Item) -->
                                    @if(!$item->is_completed && $isExpanded)
                                        <div class="pt-3 mt-1 border-t border-slate-200/70 dark:border-slate-700/70 space-y-3">
                                            <div>
                                                <label for="item-note-{{ $item->id }}" class="block text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">
                                                    Catatan Laporan (Opsional)
                                                </label>
                                                <textarea id="item-note-{{ $item->id }}" wire:model="note" rows="2"
                                                    placeholder="Tulis keterangan hasil pengerjaan atau kendala..."
                                                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white"></textarea>
                                                @error('note') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
                                            </div>

                                            <div>
                                                <label class="flex items-center justify-center gap-2 border border-dashed border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900/60 rounded-xl py-3 px-3 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/60 transition">
                                                    <span class="material-symbols-outlined text-lg text-blue-600">photo_camera</span>
                                                    <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">Ambil / Pilih Bukti Foto (Opsional)</span>
                                                    <input type="file" wire:model="attachments" accept="image/*" class="hidden" multiple>
                                                </label>
                                                @error('attachments.*') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror

                                                <div wire:loading wire:target="attachments" class="text-[11px] text-blue-600 dark:text-blue-400 mt-1.5 flex items-center gap-1">
                                                    <span class="material-symbols-outlined text-xs animate-spin">sync</span>
                                                    <span>Sedang mengunggah foto...</span>
                                                </div>

                                                @if(!empty($attachments))
                                                    <div class="grid grid-cols-4 gap-2 mt-2.5">
                                                        @foreach($attachments as $idx => $tempFile)
                                                            <div wire:key="att-preview-{{ $idx }}" class="relative aspect-square rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700">
                                                                <img src="{{ $tempFile->temporaryUrl() }}" class="object-cover w-full h-full" alt="Preview">
                                                                <button wire:click="removeAttachment({{ $idx }})" type="button"
                                                                    class="absolute top-1 right-1 size-5 rounded-full bg-slate-900/75 text-white flex items-center justify-center hover:bg-rose-600 transition cursor-pointer">
                                                                    <span class="material-symbols-outlined text-xs">close</span>
                                                                </button>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>

                                            <button wire:click="completeRoutineItem({{ $item->id }}, true)"
                                                wire:loading.attr="disabled"
                                                wire:target="completeRoutineItem,attachments"
                                                type="button"
                                                class="w-full flex items-center justify-center gap-1.5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-xs transition disabled:opacity-50 cursor-pointer">
                                                <span wire:loading.remove wire:target="completeRoutineItem" class="flex items-center gap-1">
                                                    <span class="material-symbols-outlined text-sm">check_circle</span>
                                                    <span>Simpan &amp; Selesai ✓</span>
                                                </span>
                                                <span wire:loading wire:target="completeRoutineItem" class="flex items-center gap-1">
                                                    <span class="material-symbols-outlined text-sm animate-spin">sync</span>
                                                    <span>Menyimpan...</span>
                                                </span>
                                            </button>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- Group Complete Banner -->
                    @if($activeGroup->is_completed)
                        <div class="bg-emerald-50/70 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-900/40 rounded-2xl p-3.5 text-center">
                            <div class="flex items-center justify-center gap-2 text-emerald-700 dark:text-emerald-400 font-extrabold text-sm">
                                <span class="material-symbols-outlined text-xl">verified</span>
                                <span>Semua Item di Grup Ini Tuntas!</span>
                            </div>
                        </div>
                    @endif

                    <!-- Always-Visible Direct Next Group Button -->
                    @if($nextGroup)
                        <div class="pt-3 border-t border-slate-100 dark:border-slate-800">
                            <button wire:click="selectNextGroup" wire:loading.attr="disabled" wire:target="selectNextGroup" type="button"
                                class="w-full flex items-center justify-center gap-1.5 py-2.5 px-4 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-xs transition disabled:opacity-50 cursor-pointer">
                                <span>Lanjut ke Job Berikutnya</span>
                                {{-- <span class="text-[10px] font-semibold opacity-90 truncate max-w-[160px]">
                                    (#{{ $nextGroup->order }} · {{ $nextGroup->name }})
                                </span> --}}
                                <span class="material-symbols-outlined text-base shrink-0">arrow_forward</span>
                            </button>
                        </div>
                    @endif
                </div>
            @endif
        @endif
    </div>

    <!-- ============================================================= -->
    <!-- TAB 2: REQUEST (Ad-hoc Tasks)                                 -->
    <!-- ============================================================= -->
    <div x-show="activeTab === 'request'" @if($defaultTab !== 'request') x-cloak @endif class="space-y-5">
        @if($activeRequest)
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 border-2 border-blue-500 shadow-md space-y-5">
                <div class="border-b border-slate-100 dark:border-slate-800 pb-4">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-[10px] font-bold text-blue-600 bg-blue-50 dark:bg-blue-950/40 px-2.5 py-1 rounded-full uppercase">Pekerjaan Request Aktif</span>
                            @if($activeRequest->type)
                                <span class="text-[10px] font-bold text-purple-700 bg-purple-50 dark:bg-purple-950/40 dark:text-purple-300 border border-purple-200/60 px-2.5 py-1 rounded-full">
                                    {{ $activeRequest->type }}
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-1.5 text-xs font-bold text-blue-600">
                            <span class="material-symbols-outlined text-base animate-spin">sync</span>
                            <span>Sedang Dikerjakan</span>
                        </div>
                    </div>

                    <h2 class="text-lg font-extrabold text-slate-900 dark:text-white mt-3">{{ $activeRequest->activity_name }}</h2>

                    @if($activeRequestHistory?->start_at)
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                            Mulai: {{ $activeRequestHistory->start_at->setTimezone('Asia/Jakarta')->format('H:i') }} WIB
                        </p>
                    @endif
                </div>

                <!-- Input Note & Attachments for finishing request -->
                <div class="space-y-4">
                    <div>
                        <label for="request-note" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-2">Catatan Laporan (Opsional)</label>
                        <textarea id="request-note" wire:model="requestNote" rows="3" placeholder="Tuliskan hasil pengerjaan request atau kendala..."
                            class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-white"></textarea>
                        @error('requestNote') <p class="text-xs text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <span class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-2">Ambil Bukti Foto (Opsional)</span>
                        <label class="flex flex-col items-center justify-center border-2 border-dashed border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/30 rounded-2xl p-6 cursor-pointer hover:bg-slate-100/50 dark:hover:bg-slate-800/50 transition relative">
                            <span class="material-symbols-outlined text-4xl text-blue-600 mb-2">photo_camera</span>
                            <span class="text-sm font-semibold text-slate-700 dark:text-slate-300">Ambil Foto / Pilih Gambar</span>
                            <span class="text-[10px] text-slate-400 dark:text-slate-500 mt-1">Buka kamera langsung atau pilih dari galeri</span>
                            <input type="file" wire:model="requestAttachments" accept="image/*" class="hidden" multiple>
                        </label>
                        @error('requestAttachments') <p class="text-xs text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
                        @error('requestAttachments.*') <p class="text-xs text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror

                        <div wire:loading wire:target="requestAttachments" class="text-xs text-blue-600 dark:text-blue-400 mt-2 flex items-center gap-1">
                            <span class="material-symbols-outlined text-sm animate-spin">sync</span>
                            <span>Sedang mengunggah foto...</span>
                        </div>

                        @if(!empty($requestAttachments))
                            <div class="grid grid-cols-4 gap-2.5 mt-4">
                                @foreach($requestAttachments as $idx => $tempFile)
                                    <div wire:key="req-att-preview-{{ $idx }}" class="relative aspect-square rounded-xl overflow-hidden border border-slate-200">
                                        <img src="{{ $tempFile->temporaryUrl() }}" class="object-cover w-full h-full" alt="Preview Request">
                                        <button wire:click="removeRequestAttachment({{ $idx }})" type="button"
                                            class="absolute top-1 right-1 size-5 rounded-full bg-slate-900/75 text-white flex items-center justify-center hover:bg-rose-600 transition cursor-pointer">
                                            <span class="material-symbols-outlined text-xs">close</span>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Complete Button -->
                <div class="space-y-2 pt-2">
                    <button wire:click="completeRequest" wire:loading.attr="disabled" wire:target="completeRequest" type="button"
                        class="w-full flex items-center justify-center py-4 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl font-extrabold text-lg shadow-md transition disabled:opacity-50 cursor-pointer">
                        <span class="flex items-center gap-2" wire:loading.remove wire:target="completeRequest">
                            Selesai Kerja ✓
                        </span>
                        <span class="flex items-center gap-2" wire:loading wire:target="completeRequest">
                            <span class="material-symbols-outlined text-2xl animate-spin">sync</span> Menyimpan...
                        </span>
                    </button>

                    <button type="button"
                        @click="
                            Swal.fire({
                                title: 'Batalkan Request?',
                                text: 'Apakah Anda yakin ingin membatalkan pekerjaan request ini?',
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonColor: '#e11d48',
                                cancelButtonColor: '#64748b',
                                confirmButtonText: 'Ya, Batalkan',
                                cancelButtonText: 'Kembali'
                            }).then((result) => {
                                if (result.isConfirmed) {
                                    $wire.cancelRequest();
                                }
                            });
                        "
                        class="w-full py-2.5 text-xs text-slate-400 hover:text-rose-500 font-semibold transition text-center cursor-pointer">
                        Batalkan Request Ini
                    </button>
                </div>
            </div>
        @else
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 border border-slate-200 dark:border-slate-800 shadow-sm space-y-5">
                <div class="border-b border-slate-100 dark:border-slate-800 pb-4">
                    <h2 class="text-lg font-extrabold text-slate-900 dark:text-white mt-2">Buat Pekerjaan Request</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Catat dan mulai tugas atau request yang tidak ada di daftar rutinitas harian.</p>
                </div>

                <div class="space-y-2">
                    <label for="request-type" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                        Jenis Pekerjaan <span class="text-rose-500">*</span>
                    </label>
                    <select id="request-type" wire:model="requestType" required
                        class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                        <option value="">Pilih</option>
                        @foreach(\App\Enums\HelperJobdeskRequestType::cases() as $typeOption)
                            <option value="{{ $typeOption->value }}">{{ $typeOption->value }}</option>
                        @endforeach
                    </select>
                    @error('requestType') <p class="text-xs text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2">
                    <label for="request-activity" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                        Nama Pekerjaan
                        <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="request-activity" wire:model="requestActivityName" rows="3"
                        placeholder="Contoh: perbaiki kran wastafel pantri, belanja perlengkapan mendadak..."
                        class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-white"></textarea>
                    @error('requestActivityName') <p class="text-xs text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
                </div>

                <button wire:click="startRequest" wire:loading.attr="disabled" wire:target="startRequest" type="button"
                    class="w-full flex items-center justify-center gap-2 py-4 bg-emerald-600 hover:bg-emerald-700 text-white rounded-2xl font-extrabold text-lg shadow-md transition disabled:opacity-50 cursor-pointer">
                    <span class="flex items-center gap-2" wire:loading.remove wire:target="startRequest">
                        <span class="material-symbols-outlined text-2xl">play_circle</span> Mulai Kerja
                    </span>
                    <span class="flex items-center gap-2" wire:loading wire:target="startRequest">
                        <span class="material-symbols-outlined text-2xl animate-spin">sync</span> Memproses...
                    </span>
                </button>
            </div>
        @endif

        <!-- Today's Request History -->
        @if($todayRequests->isNotEmpty())
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-5 border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-blue-600 text-lg">history</span>
                        <h3 class="text-xs font-extrabold text-slate-900 dark:text-white uppercase tracking-wider">Riwayat Request Hari Ini</h3>
                    </div>
                    <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded-full">
                        {{ $todayRequests->count() }} Request
                    </span>
                </div>

                <div class="space-y-3">
                    @foreach($todayRequests as $req)
                        @php
                            $hist = $req->dailyHistories->where('employee_whitelists_id', $whitelist?->id)->first();
                            $isDone = $hist !== null && $hist->finish_at !== null;
                        @endphp
                        <div wire:key="today-request-{{ $req->id }}"
                             class="p-3.5 rounded-2xl border border-slate-200/80 dark:border-slate-800 {{ $isDone ? 'border-l-4 border-l-emerald-500 bg-slate-50/50 dark:bg-slate-800/40' : 'border-l-4 border-l-blue-500 bg-blue-50/20 dark:bg-blue-950/10' }} space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    @if($req->type)
                                        <span class="inline-flex items-center px-2 py-0.5 mb-1 rounded-full text-[10px] font-bold bg-purple-50 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300 border border-purple-200/60">
                                            {{ $req->type }}
                                        </span>
                                    @endif
                                    <h4 class="text-xs font-bold text-slate-900 dark:text-white">{{ $req->activity_name }}</h4>
                                    @if($hist)
                                        <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">
                                            Mulai: {{ $hist->start_at?->setTimezone('Asia/Jakarta')->format('H:i') ?? '-' }}
                                            @if($hist->finish_at)
                                                | Selesai: {{ $hist->finish_at->setTimezone('Asia/Jakarta')->format('H:i') }}
                                            @else
                                                | <span class="text-blue-600 font-bold">Sedang Berjalan</span>
                                            @endif
                                        </p>
                                    @endif
                                </div>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full shrink-0 {{ $isDone ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-400' : 'bg-blue-100 text-blue-800 dark:bg-blue-950/40 dark:text-blue-400' }}">
                                    {{ $isDone ? 'Selesai' : 'Berjalan' }}
                                </span>
                            </div>

                            @if($hist && $hist->note)
                                <p class="text-[11px] text-slate-600 dark:text-slate-400 bg-white dark:bg-slate-800/80 p-2.5 rounded-xl border border-slate-100 dark:border-slate-700 italic">
                                    "{{ $hist->note }}"
                                </p>
                            @endif

                            @if($hist && $hist->attachments && $hist->attachments->isNotEmpty())
                                <div class="flex gap-2 overflow-x-auto pt-1">
                                    @foreach($hist->attachments as $att)
                                        <a href="{{ asset('storage/' . $att->path) }}" target="_blank" class="size-12 rounded-lg border border-slate-200 overflow-hidden shrink-0 bg-slate-100">
                                            <img src="{{ asset('storage/' . $att->path) }}" class="object-cover w-full h-full" alt="Lampiran Request">
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
