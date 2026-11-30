{{-- resources/views/livewire/admin/material-summary-adjustment.blade.php --}}
{{-- Las clases son de Bootstrap (card, table, alert, btn...): ajustalas si el admin usa otro framework. --}}
<div>
    @if ($createdSummaryId)
        <div class="alert alert-success">
            <strong>Ajuste cargado.</strong>
            Se creo el movimiento de ajuste #{{ $createdSummaryId }} con {{ $createdLines }} linea(s).
            El saldo del almacen ya refleja el conteo.
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h5 class="mb-1">Cargar toma de inventario fisico</h5>
                    <p class="text-muted mb-0">
                        Sube la planilla de la toma. Se carga lo que dice la hoja <strong>Ajuste</strong> (obligatoria): la cantidad a sumar
                        o restar por material y estado, que se registra como un movimiento de tipo <em>Ajuste</em> en el proyecto de ajustes.
                        La hoja <em>Inventario</em> solo se usa para mostrar saldo y conteo y para contrastar.
                    </p>
                </div>
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="downloadTemplate" wire:loading.attr="disabled" wire:target="downloadTemplate">
                    Descargar planilla de conteo
                </button>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label" for="adjustment-file">Planilla de la toma (.xlsx)</label>
                    <input id="adjustment-file" type="file" class="form-control" wire:model="file" accept=".xlsx,.xls">
                    <div class="small text-muted" wire:loading wire:target="file">Subiendo y analizando el archivo...</div>
                    <div class="small text-muted" wire:loading.remove wire:target="file">La planilla debe tener una hoja llamada "Ajuste".</div>
                    @error('file')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label" for="adjustment-date">Fecha de la toma</label>
                    <input id="adjustment-date" type="date" class="form-control" wire:model="entryDate" max="{{ now()->toDateString() }}">
                    @error('entryDate')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-12 mb-3">
                    <label class="form-label" for="adjustment-detail">Detalle <span class="text-muted">(opcional)</span></label>
                    <textarea id="adjustment-detail" class="form-control" rows="3" maxlength="2000" wire:model="detail"></textarea>
                    <div class="small text-muted">Se guarda al inicio del detalle del movimiento de ajuste.</div>
                    @error('detail')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>
    </div>

    @if ($preview)
        @if (count($preview['errors']) > 0)
            <div class="alert alert-danger">
                <strong>El archivo tiene {{ count($preview['errors']) }} error(es). Corrigelos y vuelve a subirlo.</strong>
                <ul class="mb-0 mt-2">
                    @foreach (array_slice($preview['errors'], 0, 50) as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
                @if (count($preview['errors']) > 50)
                    <div class="mt-1">... y {{ count($preview['errors']) - 50 }} mas.</div>
                @endif
            </div>
        @endif

        @if ($preview['already_loaded'] !== null)
            <div class="alert alert-warning">
                Este mismo archivo ya se cargo antes (movimiento #{{ $preview['already_loaded'] }}). No se puede cargar dos veces.
            </div>
        @endif

        @if (count($preview['warnings']) > 0)
            <div class="alert alert-warning">
                <strong>{{ count($preview['warnings']) }} aviso(s)</strong> (no impiden la carga):
                <ul class="mb-0 mt-2">
                    @foreach (array_slice($preview['warnings'], 0, 30) as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
                @if (count($preview['warnings']) > 30)
                    <div class="mt-1">... y {{ count($preview['warnings']) - 30 }} mas.</div>
                @endif
            </div>
        @endif

        <div class="card mb-3">
            <div class="card-body">
                <div class="row text-center">
                    <div class="col-6 col-md-3 mb-2">
                        <div class="h4 mb-0">{{ $preview['materials'] }}</div>
                        <div class="text-muted small">materiales a ajustar</div>
                    </div>
                    <div class="col-6 col-md-3 mb-2">
                        <div class="h4 mb-0">{{ count($preview['lines']) }}</div>
                        <div class="text-muted small">lineas de ajuste (material y estado)</div>
                    </div>
                    <div class="col-6 col-md-3 mb-2">
                        <div class="h4 mb-0">{{ $preview['unchanged'] }}</div>
                        <div class="text-muted small">materiales sin diferencia</div>
                    </div>
                    <div class="col-6 col-md-3 mb-2">
                        <div class="h4 mb-0">{{ $preview['moved_since'] }}</div>
                        <div class="text-muted small">con movimientos posteriores a la toma</div>
                    </div>
                </div>
            </div>
        </div>

        @if (count($preview['lines']) > 0)
            <div class="card mb-3">
                <div class="table-responsive" style="max-height: 60vh; overflow: auto;">
                    <table class="table table-sm table-bordered mb-0">
                        <thead>
                            <tr>
                                <th class="text-center">Cod.</th>
                                <th>Material</th>
                                <th class="text-center">Estado</th>
                                <th class="text-end text-right">Saldo (hoja Inventario)</th>
                                <th class="text-end text-right">Ajuste (hoja Ajuste)</th>
                                <th class="text-end text-right" title="Saldo (hoja Inventario) + Ajuste. Es el saldo al momento de la toma, no el de hoy.">Saldo resultante</th>
                                {{-- <th class="text-end text-right">Saldo actual</th> --}}
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['lines'] as $line)
                                <tr @if ($line['moved_since']) class="table-warning" title="El saldo actual ya no es el de la planilla: hubo movimientos despues de la toma" @endif>
                                    <td class="text-center">{{ $line['code'] }}</td>
                                    <td>{{ $line['name'] }}</td>
                                    <td class="text-center">{{ $line['status'] }}</td>
                                    <td class="text-end text-right">{{ $line['saldo'] === null ? '—' : number_format($line['saldo'], 2) }}</td>
                                    <td class="text-end text-right fw-bold font-weight-bold {{ $line['adjustment'] > 0 ? 'text-success' : 'text-danger' }}">
                                        {{ $line['adjustment'] > 0 ? '+' : '' }}{{ number_format($line['adjustment'], 2) }}
                                    </td>
                                    <td class="text-end text-right">
                                        {{ $line['saldo'] === null ? '—' : number_format(round($line['saldo'] + $line['adjustment'], 2), 2) }}
                                    </td>
                                    {{-- <td class="text-end text-right">{{ number_format($line['system_now'], 2) }}</td> --}}
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif (count($preview['errors']) === 0)
            <div class="alert alert-info">La hoja Ajuste no tiene diferencias: no hay nada que ajustar.</div>
        @endif

        <div class="mb-4">
            <button type="button"
                    class="btn btn-primary"
                    wire:click="confirm"
                    wire:loading.attr="disabled"
                    wire:target="confirm"
                    wire:confirm="Se registrara un movimiento de ajuste con {{ count($preview['lines']) }} linea(s) que modifica el saldo del almacen. Continuar?"
                    @disabled(! $this->canConfirm())>
                <span wire:loading.remove wire:target="confirm">Cargar ajuste</span>
                <span wire:loading wire:target="confirm">Guardando...</span>
            </button>
            <button type="button" class="btn btn-outline-secondary" wire:click="cancel" wire:loading.attr="disabled" wire:target="confirm">
                Cancelar
            </button>
        </div>
    @endif
</div>