<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\MaterialMovementTrackingExport;

class MaterialMovementTrackingExportPreference extends Component
{
    public string $materialCodes;

    public function mount()
    {
        $this->materialCodes = '';
    }

    public function render()
    {
        return view('livewire.admin.material-movement-tracking-export');
    }

    public function downloadMaterialMovementTrackingExport()
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);
        $fileName = now()->format('Y-m-d H.i.s') . ' - Kardex.xlsx';
        return Excel::download(new MaterialMovementTrackingExport(null, $this->materialCodes), $fileName);
    }
}