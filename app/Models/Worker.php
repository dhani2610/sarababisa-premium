<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Worker extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'jabatan',
        'status',
        'bulankerja',
        'gaji',
        'absen',
        'bpjs',
        'cabang_id',
        'status_shift',
        'nominal_insiden_toko',
        'persentase_potongan_insiden',
    ];

    public function user()
    {
        return $this->hasOne(User::class, 'workers_id');
    }

    public function getUserAccountAttribute()
    {
        return User::where('workers_id', $this->id)->first()
            ?? User::where('name', $this->name)->where('cabang_id', $this->cabang_id)->first()
            ?? User::forCabang($this->cabang_id)->where('name', $this->name)->first()
            ?? User::where('name', $this->name)->first();
    }

    /**
     * Ambil daftar worker aktif untuk cabang tertentu, termasuk karyawan yang ditugaskan via user_cabang.
     */
    public static function forActiveCabang($cabangId = null, $jabatanLike = null)
    {
        $cabangId = $cabangId ?? getCabangId();
        $assignedUserWorkerIds = User::whereHas('cabangs', function ($cb) use ($cabangId) {
            $cb->where('cabangs.id', $cabangId);
        })->whereNotNull('workers_id')->pluck('workers_id')->toArray();

        $query = self::where(function ($q) use ($cabangId, $assignedUserWorkerIds) {
            $q->where('cabang_id', $cabangId);
            if (!empty($assignedUserWorkerIds)) {
                $q->orWhereIn('id', $assignedUserWorkerIds);
            }
        });

        if ($jabatanLike !== null) {
            $query->where('jabatan', 'like', '%' . $jabatanLike . '%');
        }

        return $query->get();
    }

    /**
     * Kumpulkan semua ID worker aktif yang merepresentasikan karyawan yang sama lintas cabang penugasan.
     */
    public function getRelatedWorkerIds(?array $assignedCabangIds = null): array
    {
        $ids = [$this->id];
        $user = $this->user_account;

        if ($user) {
            if (!empty($user->workers_id)) {
                $ids[] = (int) $user->workers_id;
            }
            if (empty($assignedCabangIds)) {
                $assignedCabangIds = $user->assigned_cabang_ids ?: [$this->cabang_id];
            }
        } elseif (empty($assignedCabangIds)) {
            $assignedCabangIds = [$this->cabang_id];
        }

        $sameNameIds = self::where('name', $this->name)
            ->whereIn('cabang_id', $assignedCabangIds)
            ->pluck('id')
            ->toArray();

        return array_values(array_unique(array_filter(array_merge($ids, $sameNameIds))));
    }

    // one to many
    public function salary()
    {
        $currentMonth = now()->month;
        return $this->hasMany(Salary::class, 'workers_id')
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', $currentMonth);
    }

    public function debt()
    {
        $currentMonth = now()->month;
        return $this->hasMany(Debt::class, 'workers_id')
            ->where('is_approve', 'Setuju')
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', $currentMonth);
    }

    public function incident()
    {
        $currentMonth = now()->month;
        return $this->hasMany(Incident::class, 'workers_id')
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', $currentMonth);
    }

    public function relasiDebt()
    {
        return $this->hasMany(Debt::class, 'workers_id');
    }

    public function relasiSalary()
    {
        return $this->hasMany(Salary::class, 'workers_id');
    }
}
