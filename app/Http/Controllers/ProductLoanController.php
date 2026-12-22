<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductLoan;
use App\Models\Worker;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Yajra\DataTables\Facades\DataTables;

class ProductLoanController extends Controller
{
    private function baseQuery()
    {
        $cabangId = getCabangId();
        $user = Auth::user();
        $query = ProductLoan::with(['worker', 'product'])
            ->where('cabang_id', $cabangId);

        // Isolasi data: Kepala Toko & Admin Toko melihat semua data di cabang aktif;
        // Sales & Teknisi hanya melihat data miliknya sendiri
        if (!in_array($user->role, ['Kepala Toko', 'Admin Toko'])) {
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if (!empty($user->workers_id)) {
                    $q->orWhere('workers_id', $user->workers_id);
                }
            });
        }

        return $query;
    }

    public function index()
    {
        $cabangId = getCabangId();
        $user = Auth::user();

        if (in_array($user->role, ['Kepala Toko', 'Admin Toko'])) {
            $workers = Worker::forActiveCabang($cabangId);
        } else {
            $workers = !empty($user->workers_id)
                ? Worker::where('id', $user->workers_id)->get()
                : collect();
        }

        $products = Product::where('cabang_id', $cabangId)
            ->orderBy('product_name', 'asc')
            ->get();

        $allLoans = $this->baseQuery()->get();
        $summary = [
            'total_item' => $allLoans->count(),
            'dipinjam_count' => $allLoans->where('status', 'Dipinjam')->count(),
            'potongan_count' => $allLoans->where('status', 'Potongan Gaji')->count(),
            'dikembalikan_count' => $allLoans->where('status', 'Dikembalikan')->count(),
            'total_biaya' => $allLoans->whereIn('status', ['Dipinjam', 'Potongan Gaji'])->sum('total_harga'),
            'total_potongan' => $allLoans->where('status', 'Potongan Gaji')->sum('total_harga'),
        ];

        return view('pages.peminjaman-produk.index', compact('workers', 'products', 'summary'));
    }

    public function getData(Request $request)
    {
        $query = $this->baseQuery()->latest('tanggal_pinjam')->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $isKepalaToko = Auth::user()->role === 'Kepala Toko';

        return DataTables::of($query)
            ->addIndexColumn()
            ->editColumn('tanggal_pinjam', function ($row) {
                return $row->tanggal_pinjam ? Carbon::parse($row->tanggal_pinjam)->format('d/m/Y') : '-';
            })
            ->editColumn('tanggal_kembali', function ($row) {
                return $row->tanggal_kembali ? Carbon::parse($row->tanggal_kembali)->format('d/m/Y') : '-';
            })
            ->addColumn('karyawan', function ($row) {
                return $row->worker->name ?? ($row->user->name ?? '-');
            })
            ->editColumn('harga_jual', function ($row) {
                return 'Rp. ' . number_format($row->harga_jual, 0, ',', '.');
            })
            ->editColumn('total_harga', function ($row) {
                return 'Rp. ' . number_format($row->total_harga, 0, ',', '.');
            })
            ->editColumn('status', function ($row) {
                if ($row->status === 'Dikembalikan') {
                    return '<span class="inline-flex font-medium rounded-full text-center px-2.5 py-0.5 text-xs bg-emerald-100 text-emerald-700">Dikembalikan</span>';
                } elseif ($row->status === 'Potongan Gaji') {
                    return '<span class="inline-flex font-medium rounded-full text-center px-2.5 py-0.5 text-xs bg-rose-100 text-rose-700">Potongan Gaji</span>';
                }
                return '<span class="inline-flex font-medium rounded-full text-center px-2.5 py-0.5 text-xs bg-amber-100 text-amber-700">Dipinjam</span>';
            })
            ->addColumn('aksi', function ($row) use ($isKepalaToko) {
                $editData = htmlspecialchars(json_encode([
                    'id' => $row->id,
                    'workers_id' => $row->workers_id,
                    'products_id' => $row->products_id,
                    'product_name' => $row->product_name,
                    'qty' => $row->qty,
                    'harga_jual' => $row->harga_jual,
                    'tanggal_pinjam' => $row->tanggal_pinjam,
                    'tanggal_kembali' => $row->tanggal_kembali,
                    'status' => $row->status,
                    'keterangan' => $row->keterangan,
                ]), ENT_QUOTES, 'UTF-8');

                $btns = '<div class="flex items-center space-x-1">';
                $btns .= '<button type="button" onclick="openEditLoanModal(this)" data-loan="' . $editData . '" class="btn-xs bg-indigo-500 hover:bg-indigo-600 text-white px-2 py-1 rounded text-xs">Edit</button>';

                if ($row->status !== 'Dikembalikan') {
                    $btns .= '<button type="button" onclick="confirmAction(\'' . route('peminjaman-produk.dikembalikan', $row->id) . '\', \'Tandai produk ini sudah dikembalikan?\', \'POST\')" class="btn-xs bg-emerald-500 hover:bg-emerald-600 text-white px-2 py-1 rounded text-xs">Kembalikan</button>';
                }

                if ($isKepalaToko && $row->status !== 'Potongan Gaji') {
                    $btns .= '<button type="button" onclick="confirmAction(\'' . route('peminjaman-produk.potongan-gaji', $row->id) . '\', \'Set status menjadi Potongan Gaji? Nominal akan otomatis dipotong di slip gaji.\', \'POST\')" class="btn-xs bg-amber-500 hover:bg-amber-600 text-white px-2 py-1 rounded text-xs">Potong Gaji</button>';
                }

                $btns .= '<button type="button" onclick="confirmAction(\'' . route('peminjaman-produk.destroy', $row->id) . '\', \'Yakin ingin menghapus data peminjaman ini?\', \'DELETE\')" class="btn-xs bg-rose-500 hover:bg-rose-600 text-white px-2 py-1 rounded text-xs">Hapus</button>';
                $btns .= '</div>';

                return $btns;
            })
            ->rawColumns(['status', 'aksi'])
            ->make(true);
    }

    public function store(Request $request)
    {
        $request->validate([
            'products_id' => 'required',
            'qty' => 'required|integer|min:1',
            'harga_jual' => 'required',
            'tanggal_pinjam' => 'required|date',
        ]);

        $user = Auth::user();
        $cabangId = getCabangId();

        if (in_array($user->role, ['Kepala Toko', 'Admin Toko'])) {
            $workerId = $request->workers_id;
            $worker = Worker::find($workerId);
            $targetUser = $worker ? $worker->user_account : null;
            $targetUserId = $targetUser ? $targetUser->id : null;
        } else {
            $workerId = $user->workers_id;
            $targetUserId = $user->id;
        }

        $product = Product::find($request->products_id);
        $hargaJual = (int) preg_replace('/[^0-9]/', '', (string) $request->harga_jual);
        $qty = max(1, (int) $request->qty);

        ProductLoan::create([
            'cabang_id' => $cabangId,
            'workers_id' => $workerId,
            'user_id' => $targetUserId,
            'products_id' => $product ? $product->id : $request->products_id,
            'product_name' => $product ? $product->product_name : ($request->product_name ?? 'Produk'),
            'qty' => $qty,
            'harga_jual' => $hargaJual,
            'total_harga' => $hargaJual * $qty,
            'tanggal_pinjam' => $request->tanggal_pinjam,
            'tanggal_kembali' => $request->tanggal_kembali ?: null,
            'status' => 'Dipinjam',
            'keterangan' => $request->keterangan,
            'created_by' => $user->id,
        ]);

        // Kurangi stok produk saat peminjaman dibuat
        if ($product) {
            $product->decrement('stok', $qty);
        }

        return redirect()->route('peminjaman-produk.index')->with('success', 'Data peminjaman produk berhasil ditambahkan dan stok telah dikurangi.');
    }

    public function update(Request $request, $id)
    {
        $loan = $this->baseQuery()->findOrFail($id);
        $user = Auth::user();

        $oldProductId = $loan->products_id;
        $oldQty = (int) $loan->qty;
        $oldStatus = $loan->status;

        if (in_array($user->role, ['Kepala Toko', 'Admin Toko']) && $request->filled('workers_id')) {
            $worker = Worker::find($request->workers_id);
            $loan->workers_id = $request->workers_id;
            $loan->user_id = $worker && $worker->user_account ? $worker->user_account->id : $loan->user_id;
        }

        if ($request->filled('products_id')) {
            $product = Product::find($request->products_id);
            $loan->products_id = $request->products_id;
            if ($product) {
                $loan->product_name = $product->product_name;
            }
        }

        $hargaJual = (int) preg_replace('/[^0-9]/', '', (string) $request->harga_jual);
        $qty = max(1, (int) $request->qty);

        $loan->qty = $qty;
        $loan->harga_jual = $hargaJual;
        $loan->total_harga = $hargaJual * $qty;
        $loan->tanggal_pinjam = $request->tanggal_pinjam;
        $loan->tanggal_kembali = $request->tanggal_kembali ?: null;
        $loan->keterangan = $request->keterangan;

        if ($request->filled('status')) {
            if ($request->status === 'Potongan Gaji' && $user->role !== 'Kepala Toko') {
                // Hanya Kepala Toko yang dapat set ke Potongan Gaji
            } else {
                $loan->status = $request->status;
            }
        }

        $loan->save();

        // Sinkronisasi stok berdasarkan perubahan status / produk / qty
        $wasOut = $oldStatus !== 'Dikembalikan';
        $isOut = $loan->status !== 'Dikembalikan';

        if ($wasOut && $oldProductId) {
            $oldProd = Product::find($oldProductId);
            if ($oldProd) {
                $oldProd->increment('stok', $oldQty);
            }
        }
        if ($isOut && $loan->products_id) {
            $newProd = Product::find($loan->products_id);
            if ($newProd) {
                $newProd->decrement('stok', $qty);
            }
        }

        return redirect()->route('peminjaman-produk.index')->with('success', 'Data peminjaman produk berhasil diperbarui.');
    }

    public function setPotonganGaji($id)
    {
        if (Auth::user()->role !== 'Kepala Toko') {
            abort(403, 'Hanya Kepala Toko yang dapat mengubah status menjadi Potongan Gaji.');
        }

        $loan = $this->baseQuery()->findOrFail($id);
        $wasReturned = $loan->status === 'Dikembalikan';
        $loan->status = 'Potongan Gaji';
        $loan->save();

        // Jika sebelumnya sudah dikembalikan lalu diubah ke Potongan Gaji, kurangi stok lagi
        if ($wasReturned && $loan->products_id) {
            $product = Product::find($loan->products_id);
            if ($product) {
                $product->decrement('stok', (int) $loan->qty);
            }
        }

        return redirect()->route('peminjaman-produk.index')->with('success', 'Status peminjaman diubah menjadi Potongan Gaji.');
    }

    public function setDikembalikan($id)
    {
        $loan = $this->baseQuery()->findOrFail($id);
        $wasOut = $loan->status !== 'Dikembalikan';
        $loan->status = 'Dikembalikan';
        if (empty($loan->tanggal_kembali)) {
            $loan->tanggal_kembali = now()->format('Y-m-d');
        }
        $loan->save();

        // Kembalikan stok produk
        if ($wasOut && $loan->products_id) {
            $product = Product::find($loan->products_id);
            if ($product) {
                $product->increment('stok', (int) $loan->qty);
            }
        }

        return redirect()->route('peminjaman-produk.index')->with('success', 'Produk ditandai sudah dikembalikan dan stok telah bertambah kembali.');
    }

    public function destroy($id)
    {
        $loan = $this->baseQuery()->findOrFail($id);
        // Jika masih Dipinjam / Potongan Gaji, kembalikan stok produk saat dihapus
        if ($loan->status !== 'Dikembalikan' && $loan->products_id) {
            $product = Product::find($loan->products_id);
            if ($product) {
                $product->increment('stok', (int) $loan->qty);
            }
        }
        $loan->delete();

        return redirect()->route('peminjaman-produk.index')->with('success', 'Data peminjaman produk berhasil dihapus.');
    }
}
