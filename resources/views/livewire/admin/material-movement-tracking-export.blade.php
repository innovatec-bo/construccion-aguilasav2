<div>
    <div class="modal-content position-relative">
        <div class="overlay d-none" wire:loading.class.remove="d-none" wire:target="downloadMaterialMovementTrackingExport">
            <div class="spinner-grow" role="status">
                <span class="visually-hidden">Loading...</span>
                </div>
        </div>
        <div class="modal-header">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <h5 class="modal-title">Especifique los codigos de materiales que desea descargar o deje en blanco para descargar todos</h5>
        </div>
        <div class="modal-body">
            <div class="row">
                <div class="col-md-12">
                    <textarea class="form-control" wire:model.live="materialCodes" rows="5" placeholder="Ingrese los códigos de materiales separados por comas, ejemplo: 1,2"></textarea>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary text-white" data-bs-dismiss="modal">Cerrar</button>
            <button type="button" class="btn btn-danger text-white" wire:click="downloadMaterialMovementTrackingExport">Descargar</button>
        </div>
    </div>
</div>
