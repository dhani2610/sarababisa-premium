<?php

namespace App\Http\Livewire;

use Livewire\Component;
use App\Models\StoreSetting;

class ToggleEditTransaksi extends Component
{
    public $is_edit_transaksi_admin = false;
    public $is_edit_transaksi_teknisi = false;
    public $is_edit_transaksi_sales = false;

    public function mount()
    {
        $storeSettings = StoreSetting::where('cabang_id', getCabangId())->first();
        if ($storeSettings) {
            $fallback = (bool) ($storeSettings->is_edit_transaksi ?? false);
            $this->is_edit_transaksi_admin = isset($storeSettings->is_edit_transaksi_admin) ? (bool) $storeSettings->is_edit_transaksi_admin : $fallback;
            $this->is_edit_transaksi_teknisi = isset($storeSettings->is_edit_transaksi_teknisi) ? (bool) $storeSettings->is_edit_transaksi_teknisi : $fallback;
            $this->is_edit_transaksi_sales = isset($storeSettings->is_edit_transaksi_sales) ? (bool) $storeSettings->is_edit_transaksi_sales : $fallback;
        }
    }

    public function render()
    {
        return view('livewire.toggle-edit-transaksi');
    }

    public function saveSetting()
    {
        $storeSettings = StoreSetting::where('cabang_id', getCabangId())->first();
        if ($storeSettings) {
            $anyActive = $this->is_edit_transaksi_admin || $this->is_edit_transaksi_teknisi || $this->is_edit_transaksi_sales;
            $storeSettings->update([
                'is_edit_transaksi' => $anyActive ? 1 : 0,
                'is_edit_transaksi_admin' => $this->is_edit_transaksi_admin ? 1 : 0,
                'is_edit_transaksi_teknisi' => $this->is_edit_transaksi_teknisi ? 1 : 0,
                'is_edit_transaksi_sales' => $this->is_edit_transaksi_sales ? 1 : 0,
            ]);
        }
    }
}
