<?php

namespace App\Livewire\Admin;

use App\CustomLibraries\PhysicalCountImporter;
use App\Exports\MaterialPhysicalInventoryExport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Carga de una toma de inventario fisico como un movimiento de tipo 12 (Ajuste).
 *
 * Flujo: se sube la planilla de la toma, que DEBE tener la hoja "Ajuste" (es la que se carga; la hoja "Inventario" es opcional
 * y solo aporta saldo y conteo). Se muestra una vista previa con los ajustes por material y estado y, al confirmar,
 * PhysicalCountImporter crea UN movimiento de ajuste en el proyecto de ajustes, en una transaccion.
 *
 * Toda la logica de lectura, validacion y escritura esta en PhysicalCountImporter; aqui solo hay interfaz.
 * La vista previa se guarda en una propiedad bloqueada (el navegador no puede alterarla) y, de todas formas,
 * commit() vuelve a leer y validar el archivo: lo que se guarda nunca sale de la vista previa.
 */
class MaterialSummaryAdjustment extends Component
{
    use WithFileUploads;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $file;

    /** Fecha de la toma (Y-m-d): es la fecha del movimiento de ajuste */
    public string $entryDate = '';

    /** Detalle opcional: se guarda al inicio de detail_msu del movimiento de ajuste */
    public string $detail = '';

    /** Resultado de PhysicalCountImporter::preview() */
    #[Locked]
    public ?array $preview = null;

    #[Locked]
    public ?int $createdSummaryId = null;

    #[Locked]
    public int $createdLines = 0;

    public function mount(): void
    {
        $this->entryDate = now()->toDateString();
    }

    protected function rules(): array
    {
        return [
            'file'      => 'required|file|mimes:xlsx,xls|max:10240',
            'entryDate' => 'required|date|before_or_equal:today',
            'detail'    => 'nullable|string|max:2000',
        ];
    }

    protected function messages(): array
    {
        return [
            'file.required'             => 'Selecciona la planilla de la toma de inventario.',
            'file.file'                 => 'No se pudo subir el archivo.',
            'file.uploaded'             => 'No se pudo subir el archivo.',
            'file.mimes'                => 'El archivo debe ser una planilla de Excel (.xlsx o .xls) con una hoja llamada "Ajuste".',
            'file.max'                  => 'El archivo no puede superar los 10 MB.',
            'entryDate.required'        => 'Indica la fecha de la toma.',
            'entryDate.date'            => 'La fecha de la toma no es valida.',
            'entryDate.before_or_equal' => 'La fecha de la toma no puede ser futura.',
            'detail.string'             => 'El detalle no es valido.',
            'detail.max'                => 'El detalle no puede superar los 2000 caracteres.',
        ];
    }

    /** Al elegir un archivo se analiza de inmediato (no escribe nada) */
    public function updatedFile(): void
    {
        $this->createdSummaryId = null;
        $this->preview = null;
        $this->resetErrorBag();

        $this->validateOnly('file');

        try
        {
            $this->preview = (new PhysicalCountImporter())->preview($this->file->getRealPath());
        }
        catch (\Throwable $e)
        {
            Log::error('[MaterialSummaryAdjustment] No se pudo leer la planilla: ' . $e->getMessage());
            $this->addError('file', 'No se pudo leer el archivo: ' . $e->getMessage());
        }
    }

    /** Se puede confirmar solo si no hay errores, el archivo no se cargo antes y hay algo que ajustar */
    public function canConfirm(): bool
    {
        return $this->preview !== null
            && count($this->preview['errors']) === 0
            && $this->preview['already_loaded'] === null
            && count($this->preview['lines']) > 0;
    }

    public function confirm(): void
    {
        $this->validate();

        if (!$this->canConfirm())
        {
            return;
        }

        try
        {
            $summaryId = (new PhysicalCountImporter())->commit(
                $this->file->getRealPath(),
                $this->entryDate,
                (int)Auth::id(),
                $this->file->getClientOriginalName(),
                $this->detail
            );
        }
        catch (\RuntimeException $e)
        {
            // mensajes pensados para el usuario (errores del archivo, ya cargado, falta el proyecto de ajustes)
            $this->addError('file', $e->getMessage());
            return;
        }
        catch (\Throwable $e)
        {
            Log::error('[MaterialSummaryAdjustment] Error al cargar el ajuste: ' . $e->getMessage());
            $this->addError('file', 'Ocurrio un error al cargar el ajuste. No se guardo nada.');
            return;
        }

        $this->createdSummaryId = $summaryId;
        $this->createdLines = count($this->preview['lines']);
        $this->cancel();
        $this->reset('detail');
    }

    /** Descarta el archivo y la vista previa */
    public function cancel(): void
    {
        $this->reset('file', 'preview');
        $this->resetErrorBag();
    }

    /** Planilla para hacer el conteo: saldo actual del sistema y columnas de conteo vacias */
    public function downloadTemplate()
    {
        return Excel::download(
            new MaterialPhysicalInventoryExport(),
            'toma-de-inventario-' . now()->format('Y-m-d_His') . '.xlsx'
        );
    }

    public function render()
    {
        return view('livewire.admin.material-summary-adjustment');
    }
}