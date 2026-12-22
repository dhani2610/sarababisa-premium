<?php

namespace App\Http\Controllers\KepalaToko;

use Carbon\Carbon;
use App\Models\Debt;
use App\Models\User;
use App\Models\Budget;
use App\Models\Salary;
use App\Models\Refund;
use App\Models\ServiceTransaction;
use App\Models\TeknisiServis;
use App\Models\Izin;
use App\Models\Worker;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\KepalaToko\WorkerRequest;
use App\Models\Attendance;
use App\Models\Incident;
use App\Models\Overtime;
use App\Models\OrderDetail;
use App\Models\Shift;
use Yajra\DataTables\Facades\DataTables;

class KaryawanController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $workers = Worker::where('cabang_id',getCabangId())->with('worker_users', 'user');
        $debts = Worker::where('cabang_id',getCabangId())->with('debt')->get();
        return view('pages/kepalatoko/karyawan/index', compact('workers', 'debts'));
    }


    public function getData(Request $request)
    {
        // 1. Ambil Filter dari Request
        $filterYear = $request->input('filter_year', date('Y')); // Default tahun sekarang
        $filterMonth = $request->input('filter_month'); // Bisa null (semua bulan) atau 1-12

        // 2. Ambil semua worker aktif di cabang ini
        if (auth()->user()->role == 'Kepala Toko') {
            $workers = Worker::with(['user'])
                ->where('cabang_id', getCabangId())
                ->get();
        }else{
            $workers = Worker::with(['user'])
                ->where('cabang_id', getCabangId())
                ->where('id',auth()->user()->workers_id)
                ->get();
        }

        // Pre-fetch related worker IDs (lintas cabang) serta kasbon & insiden tahun terkait
        $workerMeta = [];
        $allRelatedIds = [];
        foreach ($workers as $w) {
            $u = $w->user_account;
            $cIds = $u ? ($u->assigned_cabang_ids ?: [$w->cabang_id]) : [$w->cabang_id];
            $relIds = $w->getRelatedWorkerIds($cIds);
            $workerMeta[$w->id] = [
                'user' => $u,
                'cabang_ids' => $cIds,
                'related_ids' => $relIds,
            ];
            $allRelatedIds = array_merge($allRelatedIds, $relIds);
        }
        $allRelatedIds = array_values(array_unique($allRelatedIds));

        $allDebts = !empty($allRelatedIds)
            ? Debt::whereIn('workers_id', $allRelatedIds)
                ->where('is_approve', 'Setuju')
                ->where(function ($q) use ($filterYear) {
                    $q->whereYear('created_at', $filterYear)
                      ->orWhereYear('tgl_disetujui', $filterYear);
                })
                ->get()
            : collect();

        $allIncidents = !empty($allRelatedIds)
            ? Incident::whereIn('workers_id', $allRelatedIds)
                ->whereYear('created_at', $filterYear)
                ->get()
            : collect();

        $data = collect();

        // 3. Tentukan range bulan yang akan di-loop
        // Jika filter bulan dipilih, loop 1 bulan itu saja. Jika tidak, loop 1-12.
        $months = $filterMonth ? [$filterMonth] : range(1, 12);

        foreach ($workers as $worker) {
            $meta = $workerMeta[$worker->id];
            $user = $meta['user'];
            $assignedCabangIds = $meta['cabang_ids'];
            $relatedWorkerIds = $meta['related_ids'];

            foreach ($months as $m) {
                // Buat objek Carbon untuk periode ini
                $dateObj = Carbon::createFromDate($filterYear, $m, 1);

                // Skip jika bulan belum terjadi (opsional, jika tidak ingin menampilkan masa depan)
                // if ($dateObj->isFuture()) continue;

                $startDate = $dateObj->copy()->startOfMonth()->format('Y-m-d');
                $endDate = $dateObj->copy()->endOfMonth()->format('Y-m-d');
                $periodeLabel = $dateObj->format('F Y'); // Contoh: Januari 2025
                $periodeValue = $dateObj->format('Y-m'); // Untuk value input: 2025-01

                // 4. Hitung Bonus (sinkron per cabang dengan Laporan)
                $bonus = 0;
                if ($user) {
                    $bonus = calculateBonusForCabang($user, $worker->cabang_id, $startDate, $endDate);
                }

                // 5. Hitung Data Lain (Kasbon & Insiden per bulan tersebut lintas cabang penugasan)
                $kasbonBulanIni = $allDebts
                    ->whereIn('workers_id', $relatedWorkerIds)
                    ->filter(function ($d) use ($filterYear, $m, $assignedCabangIds) {
                        if (!empty($d->cabang_id) && !in_array($d->cabang_id, $assignedCabangIds)) {
                            return false;
                        }
                        $dt = $d->created_at ?? $d->tgl_disetujui;
                        return Carbon::parse($dt)->year == $filterYear &&
                            Carbon::parse($dt)->month == $m;
                    })->sum('total');

                $insidenBulanIni = $allIncidents
                    ->whereIn('workers_id', $relatedWorkerIds)
                    ->filter(function ($i) use ($filterYear, $m, $assignedCabangIds) {
                        if (!empty($i->cabang_id) && !in_array($i->cabang_id, $assignedCabangIds)) {
                            return false;
                        }
                        return Carbon::parse($i->created_at)->year == $filterYear &&
                            Carbon::parse($i->created_at)->month == $m;
                    })->sum('biaya_teknisi');

                // 6. Siapkan Data Row
                $row = new \stdClass();
                $row->id = $worker->id;
                $row->name = $worker->name;
                $row->jabatan = $worker->jabatan;
                $row->periode_label = $periodeLabel; // Kolom baru untuk Tampilan
                $row->periode_value = $periodeValue; // Data hidden untuk Modal
                $row->bonus = $bonus;

                // Logic Gaji Pokok (Fallback ke worker->gaji jika shift kosong)
                $shift = \App\Models\Shift::where('worker_id', $worker->id)->first();
                $gajiPokok = (!empty($shift->nominal_gaji) && $shift->nominal_gaji > 0) ? $shift->nominal_gaji : ($worker->gaji ?? 0);
                $row->gaji = $gajiPokok;

                $row->absen = $worker->absen;
                $row->bpjs = $worker->bpjs;
                $row->kasbon_total = $kasbonBulanIni;
                $row->insiden_total = $insidenBulanIni;
                $row->hp = $user->nomor_hp ?? '';

                // Masukkan ke collection utama
                $data->push($row);
            }
        }

        // Return ke DataTables
        return DataTables::of($data)
            ->addIndexColumn()
            ->addColumn('checkbox', function ($row) {
                return '<input type="checkbox" class="table-item form-checkbox" value="' . $row->id . '" />';
            })
            ->addColumn('periode', function ($row) {
                return '<span class="font-bold text-indigo-600">' . $row->periode_label . '</span>';
            })
            ->editColumn('gaji', fn($row) => 'Rp ' . number_format($row->gaji, 0, ',', '.'))
            ->editColumn('bonus', fn($row) => 'Rp ' . number_format($row->bonus, 0, ',', '.')) // Kolom Bonus Baru
            ->editColumn('absen', fn($row) => 'Rp ' . number_format($row->absen, 0, ',', '.'))
            ->editColumn('bpjs', fn($row) => 'Rp ' . number_format($row->bpjs, 0, ',', '.'))
            ->editColumn('kasbon_total', fn($row) => 'Rp ' . number_format($row->kasbon_total, 0, ',', '.'))
            ->editColumn('insiden_total', fn($row) => 'Rp ' . number_format($row->insiden_total, 0, ',', '.'))
            ->addColumn('aksi', function ($row) {
                $editUrl = route('karyawan.edit', $row->id);
                $deleteUrl = route('karyawan.destroy', $row->id);
                $csrf = csrf_field();
                $method = method_field('DELETE');
                if (auth()->user()->role == 'Kepala Toko') {
                    $hide = '';
                } else {
                    $hide = 'style="display:none;"';
                }
                return '
                    <div class="flex space-x-1 items-center">
                        <a href="' . $editUrl . '" '.$hide.' class=" text-slate-400 hover:text-slate-500" title="Edit">
                            <svg class="w-6 h-6 fill-current" viewBox="0 0 32 32"><path d="M19.7 8.3c-.4-.4-1-.4-1.4 0l-10 10c-.2.2-.3.4-.3.7v4c0 .6.4 1 1 1h4c.3 0 .5-.1.7-.3l10-10c.4-.4.4-1 0-1.4l-4-4zM12.6 22H10v-2.6l6-6 2.6 2.6-6 6zm7.4-7.4L17.4 12l1.6-1.6 2.6 2.6-1.6 1.6z" /></svg>
                        </a>

                         <div x-data="{ modalOpen: false }">
                            <button class="text-rose-500 hover:text-rose-600 rounded-full" @click.prevent="modalOpen = true" title="Hapus">
                                <span class="sr-only">Delete</span>
                                <svg class="w-8 h-8 fill-current" viewBox="0 0 32 32">
                                    <path d="M13 15h2v6h-2zM17 15h2v6h-2z" />
                                    <path d="M20 9c0-.6-.4-1-1-1h-6c-.6 0-1 .4-1 1v2H8v2h1v10c0 .6.4 1 1 1h12c.6 0 1-.4 1-1V13h1v-2h-4V9zm-6 1h4v1h-4v-1zm7 3v9H11v-9h10z" />
                                </svg>
                            </button>
                            <div class="fixed inset-0 bg-slate-900 bg-opacity-30 z-50 transition-opacity" x-show="modalOpen" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition ease-out duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" aria-hidden="true" x-cloak></div>
                            <div class="fixed inset-0 z-50 overflow-hidden flex items-center my-4 justify-center px-4 sm:px-6" role="dialog" aria-modal="true" x-show="modalOpen" x-transition:enter="transition ease-in-out duration-200" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in-out duration-200" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 translate-y-4" x-cloak>
                                <div class="bg-white rounded shadow-lg overflow-auto max-w-lg w-full max-h-full" @click.outside="modalOpen = false">
                                    <div class="p-5 flex space-x-4">
                                        <div class="w-10 h-10 rounded-full flex items-center justify-center shrink-0 bg-rose-100"><svg class="w-4 h-4 shrink-0 fill-current text-rose-500" viewBox="0 0 16 16"><path d="M8 0C3.6 0 0 3.6 0 8s3.6 8 8 8 8-3.6 8-8-3.6-8-8-8zm0 12c-.6 0-1-.4-1-1s.4-1 1-1 1 .4 1 1-.4 1-1 1zm1-3H7V4h2v5z" /></svg></div>
                                        <div>
                                            <div class="mb-2"><div class="text-lg font-semibold text-slate-800">Hapus Data?</div></div>
                                            <div class="text-sm mb-10"><div class="space-y-2"><p>Data yang dihapus tidak dapat dikembalikan.</p></div></div>
                                            <div class="flex flex-wrap justify-end space-x-2">
                                                <button class="btn-sm border-slate-200 hover:border-slate-300 text-slate-600" @click="modalOpen = false">Batal</button>
                                                <form action="' . $deleteUrl . '" method="POST">
                                                    ' . $csrf . $method . '
                                                    <button type="submit" class="btn-sm bg-rose-500 hover:bg-rose-600 text-white">Ya, Hapus</button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="text-slate-400 hover:text-slate-500"
                            onclick="openPrintModal(\'' . $row->id . '\', \'' . addslashes($row->name) . '\', \'' . $row->hp . '\', \'' . $row->periode_value . '\')"
                            title="Cetak Slip Gaji Bulan Ini">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-sky-500" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                <path d="M17 17h2a2 2 0 0 0 2 -2v-4a2 2 0 0 0 -2 -2h-14a2 2 0 0 0 -2 2v4a2 2 0 0 0 2 2h2" />
                                <path d="M17 9v-4a2 2 0 0 0 -2 -2h-6a2 2 0 0 0 -2 2v4" />
                                <rect x="7" y="13" width="10" height="8" rx="2" />
                            </svg>
                        </button>
                    </div>
                ';
            })
            ->rawColumns(['checkbox', 'aksi', 'periode'])
            ->make(true);
    }
    // public function getData(Request $request)
    // {
    //     // Eager load relasi untuk menghitung sum dan mencegah N+1 query
    //     $query = Worker::with(['user', 'debt', 'incident'])
    //         ->where('cabang_id', getCabangId())
    //         ->latest();
    //     // dd($query);

    //     return DataTables::of($query)
    //         ->addIndexColumn()
    //         ->addColumn('checkbox', function ($row) {
    //             return '<input type="checkbox" class="table-item form-checkbox" value="' . $row->id . '" />';
    //         })
    //         ->editColumn('gaji', function ($row) {

    //             $user = User::where('workers_id',$row->id)->first();
    //             if(empty($user->shift_id)){
    //                 return 'Rp ' . number_format(0, 0, ',', '.');
    //             }
    //             $shift = Shift::where('id',$user->shift_id)->first();

    //             return 'Rp ' . number_format($shift->nominal_gaji ?? 0, 0, ',', '.');
    //         })
    //         ->editColumn('absen', function ($row) {
    //             return 'Rp ' . number_format($row->absen, 0, ',', '.');
    //         })
    //         ->editColumn('bpjs', function ($row) {
    //             return 'Rp ' . number_format($row->bpjs, 0, ',', '.');
    //         })
    //         ->addColumn('kasbon_total', function ($row) {
    //             // Menghitung total kasbon yang disetujui (logic sesuai controller lama)
    //             $total = $row->debt->where('is_approve', 'Setuju')->sum('total'); // Atau sum total semua tergantung kebutuhan view lama
    //             // Di view lama: $item->debt->sum('total') (ambil semua relasi debt yg di load)
    //             return 'Rp ' . number_format($row->debt->sum('total'), 0, ',', '.');
    //         })
    //         ->addColumn('insiden_total', function ($row) {
    //             return 'Rp ' . number_format($row->incident->sum('biaya_teknisi'), 0, ',', '.');
    //         })
    //         ->addColumn('aksi', function ($row) {
    //             $editUrl = route('karyawan.edit', $row->id);
    //             $deleteUrl = route('karyawan.destroy', $row->id);
    //             $csrf = csrf_field();
    //             $method = method_field('DELETE');

    //             // Ambil No HP dari relasi User
    //             // $hp = $row->user->nomor_hp ?? '';

    //             $hp = \App\Models\User::where('workers_id',$row->id)->first()->nomor_hp ?? '';


    //             return '
    //                 <div class="flex space-x-1">
    //                     <a href="' . $editUrl . '">
    //                         <button class="text-slate-400 hover:text-slate-500 rounded-full" title="Edit">
    //                             <span class="sr-only">Edit</span>
    //                             <svg class="w-8 h-8 fill-current" viewBox="0 0 32 32">
    //                                 <path d="M19.7 8.3c-.4-.4-1-.4-1.4 0l-10 10c-.2.2-.3.4-.3.7v4c0 .6.4 1 1 1h4c.3 0 .5-.1.7-.3l10-10c.4-.4.4-1 0-1.4l-4-4zM12.6 22H10v-2.6l6-6 2.6 2.6-6 6zm7.4-7.4L17.4 12l1.6-1.6 2.6 2.6-1.6 1.6z" />
    //                             </svg>
    //                         </button>
    //                     </a>

    //                     <div x-data="{ modalOpen: false }">
    //                         <button class="text-rose-500 hover:text-rose-600 rounded-full" @click.prevent="modalOpen = true" title="Hapus">
    //                             <span class="sr-only">Delete</span>
    //                             <svg class="w-8 h-8 fill-current" viewBox="0 0 32 32">
    //                                 <path d="M13 15h2v6h-2zM17 15h2v6h-2z" />
    //                                 <path d="M20 9c0-.6-.4-1-1-1h-6c-.6 0-1 .4-1 1v2H8v2h1v10c0 .6.4 1 1 1h12c.6 0 1-.4 1-1V13h1v-2h-4V9zm-6 1h4v1h-4v-1zm7 3v9H11v-9h10z" />
    //                             </svg>
    //                         </button>
    //                         <div class="fixed inset-0 bg-slate-900 bg-opacity-30 z-50 transition-opacity" x-show="modalOpen" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition ease-out duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" aria-hidden="true" x-cloak></div>
    //                         <div class="fixed inset-0 z-50 overflow-hidden flex items-center my-4 justify-center px-4 sm:px-6" role="dialog" aria-modal="true" x-show="modalOpen" x-transition:enter="transition ease-in-out duration-200" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in-out duration-200" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 translate-y-4" x-cloak>
    //                             <div class="bg-white rounded shadow-lg overflow-auto max-w-lg w-full max-h-full" @click.outside="modalOpen = false">
    //                                 <div class="p-5 flex space-x-4">
    //                                     <div class="w-10 h-10 rounded-full flex items-center justify-center shrink-0 bg-rose-100"><svg class="w-4 h-4 shrink-0 fill-current text-rose-500" viewBox="0 0 16 16"><path d="M8 0C3.6 0 0 3.6 0 8s3.6 8 8 8 8-3.6 8-8-3.6-8-8-8zm0 12c-.6 0-1-.4-1-1s.4-1 1-1 1 .4 1 1-.4 1-1 1zm1-3H7V4h2v5z" /></svg></div>
    //                                     <div>
    //                                         <div class="mb-2"><div class="text-lg font-semibold text-slate-800">Hapus Data?</div></div>
    //                                         <div class="text-sm mb-10"><div class="space-y-2"><p>Data yang dihapus tidak dapat dikembalikan.</p></div></div>
    //                                         <div class="flex flex-wrap justify-end space-x-2">
    //                                             <button class="btn-sm border-slate-200 hover:border-slate-300 text-slate-600" @click="modalOpen = false">Batal</button>
    //                                             <form action="' . $deleteUrl . '" method="POST">
    //                                                 ' . $csrf . $method . '
    //                                                 <button type="submit" class="btn-sm bg-rose-500 hover:bg-rose-600 text-white">Ya, Hapus</button>
    //                                             </form>
    //                                         </div>
    //                                     </div>
    //                                 </div>
    //                             </div>
    //                         </div>
    //                     </div>

    //                     <button type="button" class="text-slate-400 hover:text-slate-500 rounded-full"
    //                         onclick="openPrintModal(\'' . $row->id . '\', \'' . addslashes($row->name) . '\', \'' . $hp . '\')"
    //                         title="Cetak / WA">
    //                         <span class="sr-only">Cetak</span>
    //                         <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-tabler icon-tabler-printer w-6 h-6 mt-1" viewBox="0 0 24 24" stroke-width="1.5" stroke="#00abfb" fill="none" stroke-linecap="round" stroke-linejoin="round">
    //                             <path stroke="none" d="M0 0h24v24H0z" fill="none" />
    //                             <path d="M17 17h2a2 2 0 0 0 2 -2v-4a2 2 0 0 0 -2 -2h-14a2 2 0 0 0 -2 2v4a2 2 0 0 0 2 2h2" />
    //                             <path d="M17 9v-4a2 2 0 0 0 -2 -2h-6a2 2 0 0 0 -2 2v4" />
    //                             <rect x="7" y="13" width="10" height="8" rx="2" />
    //                         </svg>
    //                     </button>
    //                 </div>
    //             ';
    //         })
    //         ->rawColumns(['checkbox', 'aksi'])
    //         ->make(true);
    // }

    public function deleteBatch(Request $request)
    {
        $selectedIds  = $request->input('ids');

        $hasRelation = Worker::whereIn('id', $selectedIds)
            ->where(function ($query) {
                $query->whereHas('relasiDebt')
                    ->orWhereHas('relasiSalary');
            })
            ->exists();

        // if ($hasRelation) {
        //     return response()->json(['message' => 'Gagal! Beberapa data Karyawan memiliki riwayat bonus/kasbon.'], 422);
        // }

        Worker::whereIn('id', $selectedIds)->delete();
        return response()->json(['message' => 'Data Karyawan berhasil dihapus.']);
    }

    public function deleteSelected(Request $request)
    {
        $selectedIds  = $request->input('selectedIds');

        $hasRelation = Worker::whereIn('id', $selectedIds)
            ->where(function ($query) {
                $query->whereHas('relasiDebt')
                    ->orWhereHas('relasiSalary');
            })
            ->exists();

        // if ($hasRelation) {
        //     return response()->json(['message' => 'Data Karyawan yang memiliki riwayat bonus/kasbon tidak bisa dihapus.']);
        // }

        Worker::whereIn('id', $selectedIds)->delete();
        return response()->json(['message' => 'Data Karyawan berhasil dihapus.']);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {

        $request->merge([
            'gaji' => str_replace('.', '', $request->gaji),
            'absen' => str_replace('.', '', $request->absen),
            'bpjs' => str_replace('.', '', $request->bpjs),
        ]);
        $data = $request->all();
        $data['cabang_id'] = getCabangId();
        $item = Worker::create($data);

        if ((int)$item->status_shift == 1) {
            $jamMasuk = '00:00:00';
            $jamPulang = '23:59:59';
        }else{
            $jamMasuk = '10:00:00';
            $jamPulang = '21:00:00';
        }

        $shiftCheck = Shift::where('worker_id',$item->id)->first();
        if (!empty($shiftCheck)) {
            $shiftCheck->nominal_gaji = $request->gaji;
            $shiftCheck->jam_masuk = $jamMasuk;
            $shiftCheck->jam_pulang = $jamPulang;
            $shiftCheck->save();
        }else{
            $newShift = new Shift();
            $newShift->nama_shift = 'SHIFT '.$item->name;
            $newShift->jam_masuk = $jamMasuk;
            $newShift->jam_pulang = $jamPulang;
            $newShift->nominal_gaji = $request->gaji;
            $newShift->potongan_terlambat = 0;
            $newShift->potongan_tidak_masuk = 0;
            $newShift->potongan_izin = 0;
            $newShift->potongan_cuti = 0;
            $newShift->potongan_sakit = 0;
            $newShift->cabang_id = $item->cabang_id;
            $newShift->worker_id = $item->id;
            $newShift->save();
        }

        // dd($data,$newShift);

        return redirect()->route('karyawan.index');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    public function cetak(Request $request, $id)
    {
        $tanggal = $request->penanggalan;
        $type = $request->input('type', 'bulanan');
        $periode = $request->input('periode');

        if ($type === 'rentang') {
            $start_date = $request->input('start_date');
            $end_date = $request->input('end_date');
            $date = Carbon::parse($start_date);
            $namaBulanFile = $start_date . ' sd ' . $end_date;
        } else {
            $date = Carbon::createFromFormat('Y-m', $periode);

            // Trick: Gabungkan periode ke dalam request sebagai 'filter_month'
            // agar fungsi query di Model User (seperti filteredTargetServis) mengambil bulan yang sesuai dengan slip gaji.
            $request->merge(['filter_month' => $periode]);

            $start_date = $date->copy()->startOfMonth()->format('Y-m-d');
            $end_date   = $date->copy()->endOfMonth()->format('Y-m-d');

            $namaBulanFile = Carbon::now()->translatedFormat('F Y');
        }

        $items = Worker::findOrFail($id);

        $salaries = Salary::where('workers_id', $id)
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->get();

        $bonusOld = Salary::where('workers_id', $id)
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->sum('bonus');

        $user = $items->user_account;

        $bonus = 0;
        $bonusTarget = 0; // Inisialisasi bonus target

        if($user) {
            $bonus = calculateBonus($user->id, $start_date, $end_date);

            // Bonus Pencapaian Target hanya berlaku untuk mode Bulanan (targetnya per bulan kalender)
            if ($type !== 'rentang') {
                $targetStats = $user->getTargetTeknisiStats($bonus, $items->cabang_id, $start_date, $end_date);
                $bonusTarget = $targetStats['reward'] ?? 0;
            }
        }

        $assignedCabangIds = $user ? $user->assigned_cabang_ids : [$items->cabang_id];
        if (empty($assignedCabangIds)) {
            $assignedCabangIds = [$items->cabang_id];
        }

        $bonusBreakdown = $user ? getBonusBreakdownByCabang($user, $start_date, $end_date) : [];

        if ($items->cabang_id == 1) {
            $users = User::find(1);
        }else{
            $users = User::where('cabang_id',$items->cabang_id)->where('id','!=',1)->where('role','Kepala Toko')->orderBy('id','asc')->first();
        }

        if (empty($users)) {
            toast('Silahkan bikin akun kepala toko terlebih dahulu untuk cabang ini. lalu setting kop di pengaturan toko melalui akun kepala toko', 'error');
            return redirect('/akun')->with('error', 'Silahkan bikin akun kepala toko terlebih dahulu untuk cabang ini.');
        }

        $relatedWorkerIds = $items->getRelatedWorkerIds($assignedCabangIds);

        $debts = Debt::whereIn('workers_id', $relatedWorkerIds)
            ->where('is_approve', 'Setuju')
            ->where(function($q) use ($start_date, $end_date) {
                $q->where(function($sub) use ($start_date, $end_date) {
                    $sub->whereNotNull('created_at')
                        ->whereDate('created_at', '>=', $start_date)
                        ->whereDate('created_at', '<=', $end_date);
                })->orWhere(function($sub) use ($start_date, $end_date) {
                    $sub->whereNull('created_at')
                        ->whereDate('tgl_disetujui', '>=', $start_date)
                        ->whereDate('tgl_disetujui', '<=', $end_date);
                });
            })
            ->where(function($q) use ($assignedCabangIds) {
                $q->whereIn('cabang_id', $assignedCabangIds)
                  ->orWhereNull('cabang_id');
            })
            ->get();

        $incidents = Incident::whereIn('workers_id', $relatedWorkerIds)
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->where(function($q) use ($assignedCabangIds) {
                $q->whereIn('cabang_id', $assignedCabangIds)
                  ->orWhereNull('cabang_id');
            })
            ->get();

        $totalkasbon = Debt::whereIn('workers_id', $relatedWorkerIds)
            ->where('is_approve', 'Setuju')
            ->where(function($q) use ($start_date, $end_date) {
                $q->where(function($sub) use ($start_date, $end_date) {
                    $sub->whereNotNull('created_at')
                        ->whereDate('created_at', '>=', $start_date)
                        ->whereDate('created_at', '<=', $end_date);
                })->orWhere(function($sub) use ($start_date, $end_date) {
                    $sub->whereNull('created_at')
                        ->whereDate('tgl_disetujui', '>=', $start_date)
                        ->whereDate('tgl_disetujui', '<=', $end_date);
                });
            })
            ->where(function($q) use ($assignedCabangIds) {
                $q->whereIn('cabang_id', $assignedCabangIds)
                  ->orWhereNull('cabang_id');
            })
            ->sum('total');

        $totalinsiden = Incident::whereIn('workers_id', $relatedWorkerIds)
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->where(function($q) use ($assignedCabangIds) {
                $q->whereIn('cabang_id', $assignedCabangIds)
                  ->orWhereNull('cabang_id');
            })
            ->sum('biaya_teknisi');

        $potonganServis = $user ? Refund::where('teknisi_id', $user->id)
            ->whereDate('period', '>=', $start_date)
            ->whereDate('period', '<=', $end_date)
            ->where(function($q) use ($assignedCabangIds) {
                $q->whereIn('cabang_id', $assignedCabangIds)
                  ->orWhereNull('cabang_id');
            })
            ->get() : collect();

        $totalPotonganServis = $potonganServis;
        $namaKaryawan = $items->name;

        $izin = $user ? Izin::where('status',1)->where('user_id',$user->id)
            ->whereDate('tanggal', '>=', $start_date)
            ->whereDate('tanggal', '<=', $end_date)->get()->sum('nominal_potongan') : 0;

        $overtime = $user ? Overtime::where('id_user',$user->id)
            ->whereDate('tanggal', '>=', $start_date)
            ->whereDate('tanggal', '<=', $end_date)->get()->sum('nominal_overtime') : 0;

        $potongan_telat = $user ? Attendance::where('user_id',$user->id)
            ->whereDate('tanggal', '>=', $start_date)
            ->whereDate('tanggal', '<=', $end_date)->where('telat',1)->get()->sum('nominal_potongan') : 0;

        // Hitung potongan jika tidak absen pada hari kerja yang dipilih di setting Shift karyawan
        $shift = Shift::where('worker_id', $id)->first();
        $jumlah_hari_tidak_absen = 0;
        $nominal_potongan_per_hari = $shift->potongan_tidak_masuk ?? 0;
        $potongan_tidak_absen = 0;

        if ($shift && $nominal_potongan_per_hari > 0 && $user) {
            $hariWajib = is_array($shift->hari_kerja) 
                ? $shift->hari_kerja 
                : (json_decode($shift->hari_kerja, true) ?? ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']);

            $dayMap = [
                1 => 'Senin',
                2 => 'Selasa',
                3 => 'Rabu',
                4 => 'Kamis',
                5 => 'Jumat',
                6 => 'Sabtu',
                0 => 'Minggu',
            ];

            $pStart = Carbon::parse($start_date)->startOfDay();
            $pEnd = Carbon::parse($end_date)->endOfDay();
            $today = Carbon::today();
            $checkEnd = $pEnd->greaterThan($today) ? $today : $pEnd;

            // KONDISI 1: Tanggal mulai kerja (bulankerja)
            // Karyawan hanya wajib absen sejak tanggal mulai kerja, bukan dari awal bulan
            $tglMasuk = null;
            if (!empty($items->bulankerja)) {
                $tglMasuk = Carbon::parse($items->bulankerja)->startOfDay();
            } elseif (!empty($user->bulankerja)) {
                $tglMasuk = Carbon::parse($user->bulankerja)->startOfDay();
            } elseif (!empty($items->created_at)) {
                $tglMasuk = Carbon::parse($items->created_at)->startOfDay();
            }

            if ($tglMasuk && $tglMasuk->gt($pStart)) {
                $pStart = $tglMasuk->copy();
            }

            // KONDISI 2: Tanggal keluar / nonaktif (deleted_at)
            $tglKeluar = null;
            if (!empty($items->deleted_at)) {
                $tglKeluar = Carbon::parse($items->deleted_at)->startOfDay();
            } elseif (!empty($user->deleted_at)) {
                $tglKeluar = Carbon::parse($user->deleted_at)->startOfDay();
            }

            if ($tglKeluar && $tglKeluar->lt($checkEnd)) {
                $checkEnd = $tglKeluar->copy();
            }

            // Pengecekan hanya jika tanggal mulai kerja <= batas akhir periode pengecekan
            if ($pStart->lte($checkEnd)) {
                for ($currDate = $pStart->copy(); $currDate->lte($checkEnd); $currDate->addDay()) {
                    $dayName = $dayMap[$currDate->dayOfWeek] ?? '';
                    if (in_array($dayName, $hariWajib)) {
                        $dateStr = $currDate->format('Y-m-d');
                        
                        // Cek apakah ada absensi di tanggal ini
                        $hasAttendance = Attendance::where('user_id', $user->id)
                            ->whereDate('tanggal', $dateStr)
                            ->exists();

                        // Cek apakah ada izin/sakit/cuti/alfa yang disetujui (agar tidak dobel potongan)
                        $hasIzin = Izin::where('user_id', $user->id)
                            ->where('status', 1)
                            ->whereDate('tanggal', $dateStr)
                            ->exists();

                        // KONDISI 3: Hari Ini (Today)
                        // Jika hari ini belum berakhir dan karyawan belum absen, jangan hitung tidak absen jika jam shift belum lewat
                        if ($currDate->isToday() && !$hasAttendance) {
                            $jamPulangShift = null;
                            if (!empty($shift->jam_pulang)) {
                                $jpArr = is_array($shift->jam_pulang) ? $shift->jam_pulang : json_decode($shift->jam_pulang, true);
                                if (!empty($jpArr) && is_array($jpArr)) {
                                    $jamPulangShift = end($jpArr);
                                } elseif (is_string($shift->jam_pulang)) {
                                    $jamPulangShift = $shift->jam_pulang;
                                }
                            }

                            if ($jamPulangShift) {
                                $waktuPulangHariIni = Carbon::parse($dateStr . ' ' . $jamPulangShift);
                                if (Carbon::now()->lt($waktuPulangHariIni)) {
                                    continue; // Shift hari ini belum berakhir
                                }
                            } else {
                                continue; // Hari ini masih berjalan
                            }
                        }

                        if (!$hasAttendance && !$hasIzin) {
                            $jumlah_hari_tidak_absen++;
                        }
                    }
                }
            }

            $potongan_tidak_absen = $jumlah_hari_tidak_absen * $nominal_potongan_per_hari;
        }

        // Potongan Peminjaman Produk (status = Potongan Gaji, mendukung multi-cabang)
        $pinjamanProduk = collect();
        $totalPinjamanProduk = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('product_loans')) {
            $pinjamanProduk = \App\Models\ProductLoan::where('status', 'Potongan Gaji')
                ->where(function ($q) use ($relatedWorkerIds, $user) {
                    $q->whereIn('workers_id', $relatedWorkerIds);
                    if ($user) {
                        $q->orWhere('user_id', $user->id);
                    }
                })
                ->whereDate('tanggal_pinjam', '>=', $start_date)
                ->whereDate('tanggal_pinjam', '<=', $end_date)
                ->where(function ($q) use ($assignedCabangIds) {
                    $q->whereIn('cabang_id', $assignedCabangIds)
                      ->orWhereNull('cabang_id');
                })
                ->get();
            $totalPinjamanProduk = $pinjamanProduk->sum('total_harga');
        }

        $pdf = PDF::loadView('pages.kepalatoko.karyawan.cetak', [
            'overtime' => $overtime,
            'izin' => $izin,
            'tanggal' => $tanggal,
            'type' => $type,
            'periode' => $periode,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'users' => $users,
            'items' => $items,
            'salaries' => $salaries,
            'bonus' => $bonus,
            'bonusBreakdown' => $bonusBreakdown,
            'bonusTarget' => $bonusTarget, // Teruskan ke view
            'debts' => $debts,
            'incidents' => $incidents,
            'shift' => $shift,
            'totalkasbon' => $totalkasbon,
            'totalPotonganServis' => $totalPotonganServis,
            'totalinsiden' => $totalinsiden,
            'potongan_telat' => $potongan_telat,
            'jumlah_hari_tidak_absen' => $jumlah_hari_tidak_absen,
            'nominal_potongan_per_hari' => $nominal_potongan_per_hari,
            'potongan_tidak_absen' => $potongan_tidak_absen,
            'pinjamanProduk' => $pinjamanProduk,
            'totalPinjamanProduk' => $totalPinjamanProduk,
        ]);

        $filename = 'Slip Gaji ' . $namaKaryawan . ' ' . '(' . $namaBulanFile . ')' . '.pdf';

        return $pdf->setPaper('a4', 'portrait')->setOption(['dpi' => 150, 'defaultFont' => 'sans-serif', 'isRemoteEnabled', true])->stream($filename);
    }

    // Tambahkan parameter $customDate (opsional)
    public function calculateBonus($id, $start_date, $end_date)
    {
        $user = User::find($id);
        $bonus = 0;

        if ($user->role === 'Teknisi') {

            // 1. Ambil transaksi menggunakan helper multi-teknisi
            $transactions = ServiceTransaction::whereIn('id', servisIdMultiTeknisi($user->id))
                ->whereDate('tgl_disetujui', '>=', $start_date)
                ->whereDate('tgl_disetujui', '<=', $end_date)
                ->where('cabang_id', getCabangId())
                ->where('status_servis', 'Sudah Diambil')
                ->where('is_approve', 'Setuju')
                ->get();

            return servisIdMultiTeknisi($user->id);

            // 2. Map data untuk override value dari tabel teknisi_servis
            $transactions->map(function ($service) use ($user) {
                $relasiTeknisi = \App\Models\TeknisiServis::where('service_transactions_id', $service->id)
                    ->where('users_id', $user->id)
                    ->first();

                if ($relasiTeknisi) {
                    $tipeInterface = ['Interface Leveling', 'Interface', 'Interface Persentase'];

                    // Cek apakah akun tersebut Teknisi Interface
                    if ($user->bagian_teknisi == 'Teknisi Interface' && in_array($relasiTeknisi->tipe, $tipeInterface)) {
                        $service->bonus_interface = $relasiTeknisi->bonus_interface;
                    } else {
                        $service->bonus_interface = 0;
                    }

                    // Override value utama agar hitungan per teknisi akurat
                    $service->tipe = $relasiTeknisi->tipe;
                    $service->profit = $relasiTeknisi->profit;

                } else {
                    $service->bonus_interface = 0;
                    $service->profit = 0;
                    $service->tipe = null;
                }

                return $service;
            });

            // 3. Hitung total dari collection yang sudah di-override
            $total_profit_interface = $transactions->whereIn('tipe', ['Interface', 'Interface Leveling', 'Interface Persentase'])
                ->sum('bonus_interface');

            $total_profit = $transactions->where('tipe', 'Hardware')
                ->sum('profit');

            // 4. Kalkulasi hasil akhir
            $total_bonus_prof = ($total_profit / 100) * $user->persen;
            $bonus = $total_bonus_prof + $total_profit_interface;

        } elseif ($user->role === 'Sales') {
            $data = OrderDetail::where('users_id', $user->id)
            ->whereHas('order', function ($query) use ($start_date, $end_date) {
                $query->where('is_approve', 'Setuju')
                    ->where('cabang_id', getCabangId())
                    ->whereDate('tgl_disetujui', '>=', $start_date)
                    ->whereDate('tgl_disetujui', '<=', $end_date);
            })->get();

            $bonus = $data->sum('profit') / 100;
            $bonus *= $user->persen;

        } else {
            $tipeBonusNota = $user->tipe_bonus_admin ?? 'Persen'; // default biar aman
            $persen = $user->persen ?? 0;
            $nominalBonus = $user->nominal_bonus_admin ?? 0;

            $service = ServiceTransaction::where('admin_id', $user->id)
            ->where('status_servis', 'Sudah Diambil')
            ->where('is_approve', 'Setuju')
            ->where('cabang_id', getCabangId())
            ->whereDate('tgl_disetujui', '>=', $start_date)
            ->whereDate('tgl_disetujui', '<=', $end_date)
            ->get();

            $sale = OrderDetail::where('admin_id', $user->id)
            ->whereHas('order', function ($query) use ($start_date, $end_date) {
                $query->where('is_approve', 'Setuju')
                    ->where('cabang_id', getCabangId())
                    ->whereDate('tgl_disetujui', '>=', $start_date)
                    ->whereDate('tgl_disetujui', '<=', $end_date);
            })->get();

            $totalProfitService = $service->sum('profit');
            $totalProfitSale = $sale->sum('profit');
            $totalNotaService = $service->count();
            $totalNotaSale = $sale->count();

            if ($tipeBonusNota === 'Persen') {
                $bonus = (($totalProfitService + $totalProfitSale) / 100) * $persen;
            } elseif ($tipeBonusNota === 'Tetap') {
                $totalNota = $totalNotaService + $totalNotaSale;
                $bonus = $totalNota * $nominalBonus;
            } else {
                $bonus = 0;
            }
        }

        return $bonus;
    }
    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $item = Worker::findOrFail($id);
        $budgets = Budget::where('cabang_id',getCabangId())->get();

        return view('pages.kepalatoko.karyawan.edit', [
            'item' => $item,
            'budgets' => $budgets
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        // dd($request->all());
        $request->merge([
            'gaji' => str_replace('.', '', $request->gaji),
            'absen' => str_replace('.', '', $request->absen),
            'bpjs' => str_replace('.', '', $request->bpjs),
        ]);
        $item = Worker::findOrFail($id);

        $data = $request->all();

        $item->update($data);
        if ((int)$item->status_shift == 1) {
            $jamMasuk = '00:00:00';
            $jamPulang = '23:59:59';
        }else{
            $jamMasuk = '10:00:00';
            $jamPulang = '21:00:00';
        }

        $shiftCheck = Shift::where('worker_id',$item->id)->first();
        if (!empty($shiftCheck)) {
            $shiftCheck->nominal_gaji = $request->gaji;
            $shiftCheck->jam_masuk = $jamMasuk;
            $shiftCheck->jam_pulang = $jamPulang;
            $shiftCheck->save();
        }else{
            $newShift = new Shift();
            $newShift->nama_shift = 'SHIFT '.$item->name;
            $newShift->jam_masuk = $jamMasuk;
            $newShift->jam_pulang = $jamPulang;
            $newShift->nominal_gaji = $request->gaji;
            $newShift->potongan_terlambat = 0;
            $newShift->potongan_tidak_masuk = 0;
            $newShift->potongan_izin = 0;
            $newShift->potongan_cuti = 0;
            $newShift->potongan_sakit = 0;
            $newShift->cabang_id = $item->cabang_id;
            $newShift->worker_id = $item->id;
            $newShift->save();
        }


        return redirect()->route('karyawan.index');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $item = Worker::findOrFail($id);

        $item->delete();

        toast('Data Karyawan berhasil dihapus.', 'success');

        return redirect()->route('karyawan.index');
    }
}
