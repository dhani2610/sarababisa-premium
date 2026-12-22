<div>
    <h3 class="text-xl leading-snug text-slate-800 font-bold mb-1">Akses Edit Transaksi</h3>
    <div class="text-sm text-slate-600">Atur role mana saja yang diperbolehkan mengedit transaksi yang sudah lewat tanggal transaksi.</div>

    <div class="mt-4 grid grid-cols-12 gap-3">
        <!-- Admin Toko -->
        <div class="col-span-full sm:col-span-4 flex items-center justify-between p-3 bg-slate-50 border border-slate-200 rounded-lg">
            <div>
                <div class="text-sm font-semibold text-slate-800">Admin Toko</div>
                <div class="text-xs text-slate-500">{{ $is_edit_transaksi_admin ? 'Aktif' : 'Tidak Aktif' }}</div>
            </div>
            <div class="form-switch">
                <input type="checkbox" id="toggleEditAdmin" class="sr-only" wire:model="is_edit_transaksi_admin" wire:change="saveSetting" />
                <label class="bg-slate-400" for="toggleEditAdmin">
                    <span class="bg-white shadow-sm" aria-hidden="true"></span>
                    <span class="sr-only">Akses Edit Admin Toko</span>
                </label>
            </div>
        </div>

        <!-- Teknisi -->
        <div class="col-span-full sm:col-span-4 flex items-center justify-between p-3 bg-slate-50 border border-slate-200 rounded-lg">
            <div>
                <div class="text-sm font-semibold text-slate-800">Teknisi</div>
                <div class="text-xs text-slate-500">{{ $is_edit_transaksi_teknisi ? 'Aktif' : 'Tidak Aktif' }}</div>
            </div>
            <div class="form-switch">
                <input type="checkbox" id="toggleEditTeknisi" class="sr-only" wire:model="is_edit_transaksi_teknisi" wire:change="saveSetting" />
                <label class="bg-slate-400" for="toggleEditTeknisi">
                    <span class="bg-white shadow-sm" aria-hidden="true"></span>
                    <span class="sr-only">Akses Edit Teknisi</span>
                </label>
            </div>
        </div>

        <!-- Sales -->
        <div class="col-span-full sm:col-span-4 flex items-center justify-between p-3 bg-slate-50 border border-slate-200 rounded-lg">
            <div>
                <div class="text-sm font-semibold text-slate-800">Sales</div>
                <div class="text-xs text-slate-500">{{ $is_edit_transaksi_sales ? 'Aktif' : 'Tidak Aktif' }}</div>
            </div>
            <div class="form-switch">
                <input type="checkbox" id="toggleEditSales" class="sr-only" wire:model="is_edit_transaksi_sales" wire:change="saveSetting" />
                <label class="bg-slate-400" for="toggleEditSales">
                    <span class="bg-white shadow-sm" aria-hidden="true"></span>
                    <span class="sr-only">Akses Edit Sales</span>
                </label>
            </div>
        </div>
    </div>
</div>
