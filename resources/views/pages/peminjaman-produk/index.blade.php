@php
    $role = Auth::user()->role;
    $layoutComponent = match ($role) {
        'Kepala Toko' => 'toko-layout',
        'Admin Toko' => 'admin-layout',
        'Sales' => 'sales-layout',
        'Teknisi' => 'teknisi-layout',
        default => 'toko-layout',
    };
    $isManager = in_array($role, ['Kepala Toko', 'Admin Toko']);
    $isKepalaToko = $role === 'Kepala Toko';
@endphp

@section('title')
    Peminjaman Produk
@endsection

<x-dynamic-component :component="$layoutComponent">
    <div class="px-4 sm:px-6 lg:px-8 py-8 w-full max-w-9xl mx-auto">

        <!-- Page header -->
        <div class="sm:flex sm:justify-between sm:items-center mb-5">
            <div class="mb-4 sm:mb-0">
                <h1 class="text-2xl md:text-3xl text-slate-800 font-bold">Peminjaman Produk ✨</h1>
                <p class="text-sm text-slate-500 mt-1">Riwayat peminjaman produk toko oleh karyawan & status potongan gaji</p>
            </div>
            <div class="flex items-center space-x-2">
                <button type="button" onclick="openAddLoanModal()"
                    class="btn bg-indigo-500 hover:bg-indigo-600 text-white">
                    <svg class="w-4 h-4 fill-current opacity-50 shrink-0" viewBox="0 0 16 16">
                        <path d="M15 7H9V1c0-.6-.4-1-1-1S7 .4 7 1v6H1c-.6 0-1 .4-1 1s.4 1 1 1h6v6c0 .6.4 1 1 1s1-.4 1-1V9h6c.6 0 1-.4 1-1s-.4-1-1-1z" />
                    </svg>
                    <span class="ml-2">Tambah Peminjaman</span>
                </button>
            </div>
        </div>

        @if(session('success'))
            <div class="mb-4 px-4 py-3 rounded bg-emerald-100 border border-emerald-200 text-emerald-700 text-sm">
                {{ session('success') }}
            </div>
        @endif

        <!-- Summary Cards -->
        <div class="grid grid-cols-12 gap-4 mb-6">
            <div class="col-span-full sm:col-span-6 xl:col-span-3 bg-white rounded-lg shadow-sm border border-slate-200 p-4">
                <div class="text-xs font-semibold uppercase text-slate-400">Total Peminjaman</div>
                <div class="text-2xl font-bold text-slate-800 mt-1">{{ $summary['total_item'] }} <span class="text-sm font-normal text-slate-500">Item</span></div>
            </div>
            <div class="col-span-full sm:col-span-6 xl:col-span-3 bg-white rounded-lg shadow-sm border border-amber-200 p-4">
                <div class="text-xs font-semibold uppercase text-amber-500">Sedang Dipinjam</div>
                <div class="text-2xl font-bold text-amber-600 mt-1">{{ $summary['dipinjam_count'] }} <span class="text-sm font-normal text-slate-500">Item</span></div>
            </div>
            <div class="col-span-full sm:col-span-6 xl:col-span-3 bg-white rounded-lg shadow-sm border border-rose-200 p-4">
                <div class="text-xs font-semibold uppercase text-rose-500">Potongan Gaji</div>
                <div class="text-2xl font-bold text-rose-600 mt-1">{{ $summary['potongan_count'] }} <span class="text-sm font-normal text-slate-500">Item</span></div>
                <div class="text-xs text-rose-500 mt-0.5">Rp. {{ number_format($summary['total_potongan'], 0, ',', '.') }}</div>
            </div>
            <div class="col-span-full sm:col-span-6 xl:col-span-3 bg-white rounded-lg shadow-sm border border-indigo-200 p-4">
                <div class="text-xs font-semibold uppercase text-indigo-500">Total Biaya Aktif</div>
                <div class="text-2xl font-bold text-indigo-600 mt-1">Rp. {{ number_format($summary['total_biaya'], 0, ',', '.') }}</div>
                <div class="text-xs text-slate-400 mt-0.5">Dikembalikan: {{ $summary['dikembalikan_count'] }} item</div>
            </div>
        </div>

        <!-- Filter & Table -->
        <div class="bg-white shadow-lg rounded-sm border border-slate-200">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap justify-between items-center gap-3">
                <h2 class="font-semibold text-slate-800">Daftar Peminjaman Produk</h2>
                <div class="flex items-center space-x-2">
                    <label class="text-xs font-medium text-slate-600">Status:</label>
                    <select id="filter-status" class="form-select text-sm py-1">
                        <option value="">Semua Status</option>
                        <option value="Dipinjam">Dipinjam</option>
                        <option value="Dikembalikan">Dikembalikan</option>
                        <option value="Potongan Gaji">Potongan Gaji</option>
                    </select>
                </div>
            </div>

            <div class="p-4 overflow-x-auto">
                <table id="loan-table" class="table-auto w-full text-sm">
                    <thead class="text-xs font-semibold uppercase text-slate-500 bg-slate-50 border-t border-b border-slate-200">
                        <tr>
                            <th class="px-2 py-3 text-left">No</th>
                            <th class="px-2 py-3 text-left">Tgl Pinjam</th>
                            <th class="px-2 py-3 text-left">Karyawan</th>
                            <th class="px-2 py-3 text-left">Produk</th>
                            <th class="px-2 py-3 text-center">Qty</th>
                            <th class="px-2 py-3 text-right">Harga Jual</th>
                            <th class="px-2 py-3 text-right">Total</th>
                            <th class="px-2 py-3 text-left">Tgl Kembali</th>
                            <th class="px-2 py-3 text-center">Status</th>
                            <th class="px-2 py-3 text-left">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Tambah / Edit Peminjaman -->
    <div id="loanModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/50 flex items-center justify-center px-4">
        <div class="bg-white rounded-lg shadow-xl max-w-xl w-full max-h-[90vh] overflow-y-auto">
            <div class="px-5 py-3 border-b border-slate-200 flex justify-between items-center">
                <h3 id="loanModalTitle" class="font-semibold text-slate-800">Tambah Peminjaman Produk</h3>
                <button type="button" onclick="closeLoanModal()" class="text-slate-400 hover:text-slate-600 text-xl leading-none">&times;</button>
            </div>
            <form id="loanForm" method="POST" action="{{ route('peminjaman-produk.store') }}">
                @csrf
                <input type="hidden" name="_method" id="loanFormMethod" value="POST">
                <div class="px-5 py-4 space-y-4">
                    @if ($isManager)
                    <div>
                        <label class="block text-sm font-medium mb-1">Karyawan <span class="text-rose-500">*</span></label>
                        <select id="loan_workers_id" name="workers_id" class="form-select w-full select2-loan" required>
                            <option value="">-- Pilih Karyawan --</option>
                            @foreach ($workers as $w)
                                <option value="{{ $w->id }}">{{ $w->name }} ({{ $w->jabatan ?? 'Karyawan' }})</option>
                            @endforeach
                        </select>
                    </div>
                    @endif

                    <div>
                        <label class="block text-sm font-medium mb-1">Produk <span class="text-rose-500">*</span></label>
                        <select id="loan_products_id" name="products_id" class="form-select w-full select2-loan" required>
                            <option value="">-- Cari & Pilih Produk --</option>
                            @foreach ($products as $p)
                                <option value="{{ $p->id }}" data-harga="{{ $p->harga_jual ?? 0 }}">
                                    {{ $p->product_name }} {{ $p->nomor_seri ? '(IMEI/SN: '.$p->nomor_seri.')' : '' }} - Rp. {{ number_format((float) ($p->harga_jual ?? 0), 0, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium mb-1">Qty <span class="text-rose-500">*</span></label>
                            <input type="number" id="loan_qty" name="qty" value="1" min="1" class="form-input w-full" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">Harga Jual Satuan <span class="text-rose-500">*</span></label>
                            <div class="relative">
                                <input type="text" id="loan_harga_jual" name="harga_jual" value="0" class="form-input w-full pl-10 input-currency" required>
                                <div class="absolute inset-0 right-auto flex items-center pointer-events-none">
                                    <span class="text-sm text-slate-400 font-medium px-3">Rp.</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium mb-1">Tanggal Pinjam <span class="text-rose-500">*</span></label>
                            <input type="date" id="loan_tanggal_pinjam" name="tanggal_pinjam" value="{{ date('Y-m-d') }}" class="form-input w-full" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">Tanggal Dikembalikan <span class="text-xs text-slate-400">(Opsional)</span></label>
                            <input type="date" id="loan_tanggal_kembali" name="tanggal_kembali" class="form-input w-full">
                        </div>
                    </div>

                    <div id="loan_status_wrapper" class="hidden">
                        <label class="block text-sm font-medium mb-1">Status</label>
                        <select id="loan_status" name="status" class="form-select w-full">
                            <option value="Dipinjam">Dipinjam</option>
                            <option value="Dikembalikan">Dikembalikan</option>
                            @if ($isKepalaToko)
                                <option value="Potongan Gaji">Potongan Gaji</option>
                            @endif
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium mb-1">Keterangan</label>
                        <textarea id="loan_keterangan" name="keterangan" rows="2" class="form-textarea w-full" placeholder="Catatan tambahan (opsional)"></textarea>
                    </div>
                </div>
                <div class="px-5 py-3 border-t border-slate-200 flex justify-end space-x-2">
                    <button type="button" onclick="closeLoanModal()" class="btn-sm border-slate-200 hover:border-slate-300 text-slate-600">Batal</button>
                    <button type="submit" class="btn-sm bg-indigo-500 hover:bg-indigo-600 text-white">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Konfirmasi Aksi -->
    <div id="confirmModal" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/50 flex items-center justify-center px-4">
        <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-5">
            <h3 class="text-lg font-semibold text-slate-800 mb-2">Konfirmasi</h3>
            <p id="confirmMessage" class="text-sm text-slate-600 mb-5"></p>
            <form id="confirmForm" method="POST">
                @csrf
                <input type="hidden" name="_method" id="confirmMethod" value="POST">
                <div class="flex justify-end space-x-2">
                    <button type="button" onclick="closeConfirmModal()" class="btn-sm border-slate-200 hover:border-slate-300 text-slate-600">Batal</button>
                    <button type="submit" class="btn-sm bg-rose-500 hover:bg-rose-600 text-white">Ya, Lanjutkan</button>
                </div>
            </form>
        </div>
    </div>

    @push('styles')
        <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
        <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
        <style>
            .select2-container { width: 100% !important; }
            .select2-container--default .select2-selection--single {
                height: 38px; padding: 4px 8px; border-color: #cbd5e1;
            }
        </style>
    @endpush

    @push('scripts')
        <script src="https://code.jquery.com/jquery-3.7.0.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
        <script>
            function formatRupiah(angka) {
                let s = String(angka || 0).replace(/\D/g, '');
                return s.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            }

            $(document).ready(function () {
                $('.select2-loan').select2({ dropdownParent: $('#loanModal') });

                var table = $('#loan-table').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: "{{ route('peminjaman-produk.data') }}",
                        data: function (d) {
                            d.status = $('#filter-status').val();
                        }
                    },
                    columns: [
                        { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                        { data: 'tanggal_pinjam', name: 'tanggal_pinjam' },
                        { data: 'karyawan', name: 'worker.name', orderable: false },
                        { data: 'product_name', name: 'product_name' },
                        { data: 'qty', name: 'qty', className: 'text-center' },
                        { data: 'harga_jual', name: 'harga_jual', className: 'text-right' },
                        { data: 'total_harga', name: 'total_harga', className: 'text-right font-semibold' },
                        { data: 'tanggal_kembali', name: 'tanggal_kembali' },
                        { data: 'status', name: 'status', className: 'text-center' },
                        { data: 'aksi', name: 'aksi', orderable: false, searchable: false }
                    ],
                    language: {
                        search: "Cari:",
                        lengthMenu: "Tampilkan _MENU_ data",
                        info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data",
                        paginate: { next: "Lanjut", previous: "Kembali" }
                    }
                });

                $('#filter-status').on('change', function () {
                    table.ajax.reload();
                });

                $('#loan_products_id').on('change', function () {
                    let harga = $(this).find(':selected').data('harga') || 0;
                    $('#loan_harga_jual').val(formatRupiah(harga));
                });

                $(document).on('input', '.input-currency', function () {
                    this.value = formatRupiah(this.value);
                });
            });

            function openAddLoanModal() {
                $('#loanModalTitle').text('Tambah Peminjaman Produk');
                $('#loanForm').attr('action', "{{ route('peminjaman-produk.store') }}");
                $('#loanFormMethod').val('POST');
                $('#loan_workers_id').val('').trigger('change');
                $('#loan_products_id').val('').trigger('change');
                $('#loan_qty').val(1);
                $('#loan_harga_jual').val('0');
                $('#loan_tanggal_pinjam').val("{{ date('Y-m-d') }}");
                $('#loan_tanggal_kembali').val('');
                $('#loan_keterangan').val('');
                $('#loan_status_wrapper').addClass('hidden');
                $('#loanModal').removeClass('hidden');
            }

            function openEditLoanModal(btn) {
                let d = JSON.parse(btn.getAttribute('data-loan'));
                $('#loanModalTitle').text('Edit Peminjaman Produk');
                $('#loanForm').attr('action', "{{ url('/peminjaman-produk') }}/" + d.id);
                $('#loanFormMethod').val('PUT');
                if ($('#loan_workers_id').length) {
                    $('#loan_workers_id').val(d.workers_id).trigger('change');
                }
                $('#loan_products_id').val(d.products_id).trigger('change');
                $('#loan_qty').val(d.qty);
                $('#loan_harga_jual').val(formatRupiah(d.harga_jual));
                $('#loan_tanggal_pinjam').val(d.tanggal_pinjam);
                $('#loan_tanggal_kembali').val(d.tanggal_kembali || '');
                $('#loan_keterangan').val(d.keterangan || '');
                $('#loan_status').val(d.status);
                $('#loan_status_wrapper').removeClass('hidden');
                $('#loanModal').removeClass('hidden');
            }

            function closeLoanModal() {
                $('#loanModal').addClass('hidden');
            }

            function confirmAction(url, message, method) {
                $('#confirmMessage').text(message);
                $('#confirmForm').attr('action', url);
                $('#confirmMethod').val(method || 'POST');
                $('#confirmModal').removeClass('hidden');
            }

            function closeConfirmModal() {
                $('#confirmModal').addClass('hidden');
            }
        </script>
    @endpush
</x-dynamic-component>
