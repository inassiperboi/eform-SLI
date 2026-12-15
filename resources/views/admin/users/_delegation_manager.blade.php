@php
    $employeePayload = $delegatableEmployees->map(static fn ($emp): array => [
        'id' => (int) $emp->id,
        'name' => (string) $emp->name,
        'employee_id' => (string) ($emp->employee_id ?? 'N/A'),
        'position' => (string) ($emp->position?->name ?? 'Staff'),
        'division' => (string) ($emp->division?->name ?? '-'),
    ])->values()->all();

    $menuPayload = $formMenus->map(static fn ($menu): array => [
        'id' => (int) $menu->id,
        'code' => (string) $menu->code,
        'name' => (string) $menu->name,
        'category' => (string) ($menu->category ?? 'Umum'),
    ])->values()->all();

    $allowHppInAllMenus = isset($user) && $user->canAccessHpp();

    $rawOldDelegations = old('delegations');
    if (is_array($rawOldDelegations)) {
        $initialDelegations = collect($rawOldDelegations)->map(static fn ($row): array => [
            'represented_employee_id' => (int) ($row['represented_employee_id'] ?? 0),
            'form_menu_id' => (int) ($row['form_menu_id'] ?? 0),
            'is_active' => filter_var($row['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
        ])->filter(fn (array $r): bool => $r['represented_employee_id'] > 0 && $r['form_menu_id'] > 0)->values()->all();
    } elseif (isset($existingDelegations)) {
        $initialDelegations = $existingDelegations->map(static fn ($d): array => [
            'represented_employee_id' => (int) $d->represented_employee_id,
            'form_menu_id' => (int) $d->form_menu_id,
            'is_active' => (bool) $d->is_active,
        ])->values()->all();
    } else {
        $initialDelegations = [];
    }
@endphp

<div class="pt-4 border-t border-slate-100 space-y-3"
     x-data="{
         employees: {{ json_encode($employeePayload) }},
         menus: {{ json_encode($menuPayload) }},
         allowHppInAll: {{ $allowHppInAllMenus ? 'true' : 'false' }},
         rows: {{ json_encode($initialDelegations) }},
         empSearch: '',
         empDropdownOpen: false,
         selectedEmployeeId: '',
         selectedEmployeeLabel: '',
         menuSearch: '',
         menuDropdownOpen: false,
         selectedMenuId: '',
         selectedMenuLabel: '',
         newRowActive: true,
         errorMsg: '',
         get filteredEmployees() {
             const q = this.empSearch.trim().toLowerCase();
             if (!q) return this.employees.slice(0, 30);
             return this.employees.filter(e =>
                 e.name.toLowerCase().includes(q) ||
                 e.employee_id.toLowerCase().includes(q) ||
                 e.position.toLowerCase().includes(q) ||
                 e.division.toLowerCase().includes(q)
             ).slice(0, 30);
         },
         get filteredMenus() {
             const q = this.menuSearch.trim().toLowerCase();
             if (!q) return this.menus;
             return this.menus.filter(m =>
                 m.code.toLowerCase().includes(q) ||
                 m.name.toLowerCase().includes(q) ||
                 m.category.toLowerCase().includes(q)
             );
         },
         pickEmployee(emp) {
             this.selectedEmployeeId = emp.id;
             this.selectedEmployeeLabel = emp.name + ' (' + emp.employee_id + ')';
             this.empSearch = this.selectedEmployeeLabel;
             this.empDropdownOpen = false;
             this.errorMsg = '';
         },
         pickMenu(menu) {
             this.selectedMenuId = menu.id;
             this.selectedMenuLabel = '[' + menu.code + '] ' + menu.name;
             this.menuSearch = this.selectedMenuLabel;
             this.menuDropdownOpen = false;
             this.errorMsg = '';
         },
         get bulkEligibleMenus() {
             return this.menus.filter(m => this.allowHppInAll || String(m.code).toUpperCase() !== 'HPP1');
         },
         pickAllMenus() {
             this.selectedMenuId = '__ALL__';
             this.selectedMenuLabel = 'Seluruh Form (' + this.bulkEligibleMenus.length + ' Menu)';
             this.menuSearch = this.selectedMenuLabel;
             this.menuDropdownOpen = false;
             this.errorMsg = '';
         },
         showAllMenuOption() {
             const q = this.menuSearch.trim().toLowerCase();
             if (!q || q === this.selectedMenuLabel.toLowerCase()) return true;
             return 'seluruh form semua jenis menu'.includes(q);
         },
         findEmployee(id) {
             return this.employees.find(e => Number(e.id) === Number(id)) || { name: 'Pegawai #' + id, employee_id: '-', position: '-', division: '-' };
         },
         findMenu(id) {
             return this.menus.find(m => Number(m.id) === Number(id)) || { code: '-', name: 'Menu #' + id, category: '-' };
         },
         addEntry() {
             this.errorMsg = '';
             const empId = Number(this.selectedEmployeeId);
             if (!empId) {
                 this.errorMsg = 'Pilih pegawai yang boleh dibuatkan form terlebih dahulu.';
                 return;
             }
             if (this.selectedMenuId === '__ALL__') {
                 let addedCount = 0;
                 this.bulkEligibleMenus.forEach(m => {
                     const mId = Number(m.id);
                     const exists = this.rows.some(r => Number(r.represented_employee_id) === empId && Number(r.form_menu_id) === mId);
                     if (!exists) {
                         this.rows.push({
                             represented_employee_id: empId,
                             form_menu_id: mId,
                             is_active: Boolean(this.newRowActive),
                         });
                         addedCount++;
                     }
                 });
                 if (addedCount === 0) {
                     this.errorMsg = 'Seluruh menu formulir untuk pegawai tersebut sudah ada di daftar delegasi.';
                     return;
                 }
                 this.selectedMenuId = '';
                 this.selectedMenuLabel = '';
                 this.menuSearch = '';
                 return;
             }
             const menuId = Number(this.selectedMenuId);
             if (!menuId) {
                 this.errorMsg = 'Pilih menu / jenis formulir yang didelegasikan terlebih dahulu.';
                 return;
             }
             const exists = this.rows.some(r => Number(r.represented_employee_id) === empId && Number(r.form_menu_id) === menuId);
             if (exists) {
                 this.errorMsg = 'Kombinasi pegawai dan menu formulir tersebut sudah ada di daftar delegasi.';
                 return;
             }
             this.rows.push({
                 represented_employee_id: empId,
                 form_menu_id: menuId,
                 is_active: Boolean(this.newRowActive),
             });
             this.selectedMenuId = '';
             this.selectedMenuLabel = '';
             this.menuSearch = '';
         },
         removeEntry(idx) {
             this.rows.splice(idx, 1);
         }
     }">

    <input type="hidden" name="delegations_present" value="1">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <span class="text-xs font-bold text-slate-800 uppercase tracking-wider block">Akses Delegasi Pembuatan Form</span>
            <p class="text-[11px] text-slate-500 mt-0.5">
                Tentukan pegawai lain dan menu formulir tertentu yang boleh dibuatkan oleh user ini atas nama pegawai tersebut (tanpa memberi akses login ke akun lain atau mengubah role utama).
            </p>
        </div>
        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-[#f7f5ef] text-[#007c36] border border-[#ded8cb] self-start sm:self-auto"
              x-text="rows.filter(r => r.is_active).length + ' Aktif / ' + rows.length + ' Total'"></span>
    </div>

    <!-- Searchable Add Row Controls -->
    <div class="p-4 rounded-xl bg-[#fbf9f5] border border-[#ded8cb] space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <!-- Searchable Employee Dropdown -->
            <div class="md:col-span-5 relative" @click.away="empDropdownOpen = false">
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Pegawai yang Boleh Dibuatkan Form</label>
                <div class="relative">
                    <input type="text"
                           x-model="empSearch"
                           @focus="empDropdownOpen = true"
                           @input="empDropdownOpen = true; selectedEmployeeId = ''"
                           placeholder="Cari nama, NIP, jabatan, atau divisi..."
                           autocomplete="off"
                           class="w-full pl-3 pr-8 py-2 bg-white border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <button type="button" @click="empDropdownOpen = !empDropdownOpen" class="absolute inset-y-0 right-0 px-2.5 text-slate-400 hover:text-slate-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </button>
                </div>
                <div x-show="empDropdownOpen" x-cloak
                     class="absolute z-30 mt-1 w-full max-h-60 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg divide-y divide-slate-100">
                    <template x-for="emp in filteredEmployees" :key="emp.id">
                        <button type="button"
                                @click="pickEmployee(emp)"
                                class="w-full text-left px-3 py-2 hover:bg-emerald-50 transition text-xs">
                            <div class="font-bold text-slate-900" x-text="emp.name + ' (' + emp.employee_id + ')'"></div>
                            <div class="text-[10px] text-slate-500" x-text="emp.position + ' &bull; ' + emp.division"></div>
                        </button>
                    </template>
                    <div x-show="filteredEmployees.length === 0" class="px-3 py-3 text-center text-[11px] text-slate-400">
                        Tidak ada pegawai yang cocok.
                    </div>
                </div>
            </div>

            <!-- Searchable Menu Dropdown -->
            <div class="md:col-span-5 relative" @click.away="menuDropdownOpen = false">
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Menu / Jenis Form yang Diizinkan</label>
                <div class="relative">
                    <input type="text"
                           x-model="menuSearch"
                           @focus="menuDropdownOpen = true"
                           @input="menuDropdownOpen = true; selectedMenuId = ''"
                           placeholder="Cari kode/nama form (mis. HPP1, Cuti, FPRD)..."
                           autocomplete="off"
                           class="w-full pl-3 pr-8 py-2 bg-white border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-[#007c36]">
                    <button type="button" @click="menuDropdownOpen = !menuDropdownOpen" class="absolute inset-y-0 right-0 px-2.5 text-slate-400 hover:text-slate-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                    </button>
                </div>
                <div x-show="menuDropdownOpen" x-cloak
                     class="absolute z-30 mt-1 w-full max-h-60 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg divide-y divide-slate-100">
                    <button type="button"
                            x-show="showAllMenuOption()"
                            @click="pickAllMenus()"
                            class="w-full text-left px-3 py-2.5 bg-emerald-50/70 hover:bg-emerald-100/80 transition text-xs border-b border-emerald-200">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-extrabold text-emerald-950">Seluruh Form</span>
                            <span class="px-1.5 py-0.5 rounded bg-[#007c36] text-white font-mono text-[9px] font-bold">SEMUA</span>
                        </div>
                        <div class="text-[10px] text-emerald-800" x-text="'Tambahkan semua jenis form aktif sekaligus (' + bulkEligibleMenus.length + ' menu' + (allowHppInAll ? '' : ', kecuali HPP 1') + ')'"></div>
                    </button>
                    <template x-for="m in filteredMenus" :key="m.id">
                        <button type="button"
                                @click="pickMenu(m)"
                                class="w-full text-left px-3 py-2 hover:bg-emerald-50 transition text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-slate-900" x-text="m.name"></span>
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[9px] font-bold" x-text="m.code"></span>
                            </div>
                            <div class="text-[10px] text-slate-500" x-text="m.category"></div>
                        </button>
                    </template>
                    <div x-show="filteredMenus.length === 0" class="px-3 py-3 text-center text-[11px] text-slate-400">
                        Tidak ada menu formulir yang cocok.
                    </div>
                </div>
            </div>

            <!-- Add Button -->
            <div class="md:col-span-2 flex items-center gap-2">
                <button type="button"
                        @click="addEntry()"
                        class="w-full py-2 px-3 bg-[#007c36] hover:bg-[#00632b] text-white font-bold rounded-xl text-xs shadow-xs transition">
                    + Tambah
                </button>
            </div>
        </div>

        <div x-show="errorMsg" x-cloak class="text-[11px] font-semibold text-rose-600" x-text="errorMsg"></div>
    </div>

    <!-- Granted Delegations List -->
    <div class="border border-slate-200 rounded-xl overflow-hidden bg-white">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold uppercase text-slate-600">
                <tr>
                    <th class="py-2.5 px-3">Pegawai (Atas Nama)</th>
                    <th class="py-2.5 px-3">Menu / Jenis Formulir</th>
                    <th class="py-2.5 px-3 text-center">Status Delegasi</th>
                    <th class="py-2.5 px-3 text-right">Hapus</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-if="rows.length === 0">
                    <tr>
                        <td colspan="4" class="py-4 px-3 text-center text-slate-400 text-[11px]">
                            Belum ada akses delegasi pembuatan form yang diberikan untuk akun ini.
                        </td>
                    </tr>
                </template>
                <template x-for="(row, idx) in rows" :key="row.represented_employee_id + '-' + row.form_menu_id">
                    <tr class="hover:bg-slate-50/70">
                        <td class="py-2.5 px-3">
                            <input type="hidden" :name="'delegations[' + idx + '][represented_employee_id]'" :value="row.represented_employee_id">
                            <input type="hidden" :name="'delegations[' + idx + '][form_menu_id]'" :value="row.form_menu_id">
                            <input type="hidden" :name="'delegations[' + idx + '][is_active]'" :value="row.is_active ? '1' : '0'">
                            <div class="font-bold text-slate-900" x-text="findEmployee(row.represented_employee_id).name"></div>
                            <div class="text-[10px] text-slate-500 font-mono"
                                 x-text="findEmployee(row.represented_employee_id).employee_id + ' • ' + findEmployee(row.represented_employee_id).position"></div>
                        </td>
                        <td class="py-2.5 px-3">
                            <div class="flex items-center gap-1.5">
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold"
                                      x-text="findMenu(row.form_menu_id).code"></span>
                                <span class="font-semibold text-slate-800" x-text="findMenu(row.form_menu_id).name"></span>
                            </div>
                            <div class="text-[10px] text-slate-400" x-text="findMenu(row.form_menu_id).category"></div>
                        </td>
                        <td class="py-2.5 px-3 text-center">
                            <button type="button"
                                    @click="row.is_active = !row.is_active"
                                    :class="row.is_active ? 'bg-emerald-100 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200'"
                                    class="px-2.5 py-1 rounded-full text-[10px] font-bold border transition"
                                    x-text="row.is_active ? 'Aktif' : 'Nonaktif'"></button>
                        </td>
                        <td class="py-2.5 px-3 text-right">
                            <button type="button"
                                    @click="removeEntry(idx)"
                                    class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-[11px] transition">
                                Hapus
                            </button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</div>
