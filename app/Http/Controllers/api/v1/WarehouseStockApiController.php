<?php

namespace App\Http\Controllers\api\v1;

use App\CustomLibraries\WarehouseStock;
use Illuminate\Http\Request;

/**
 * Stock global del almacen (material + estado) y validacion de "no inventarse materiales".
 * Usado por Serebo antes de guardar entregas, prestamos y demas movimientos.
 */
class WarehouseStockApiController extends BaseApiController
{
    /**
     * Saldo por material y estado.
     *
     * GET /api/v1/warehouse/stock?material_ids=12,45,78
     *
     * Respuesta: lista de {material_id, status_id, balance}
     */
    public function index(Request $request)
    {
        $request->validate([
            'material_ids' => 'required|string',
        ]);

        $ids = array_filter(preg_split('/[\s,]+/', $request->material_ids, -1, PREG_SPLIT_NO_EMPTY), 'ctype_digit');

        $list = [];
        foreach (WarehouseStock::balances(array_map('intval', $ids)) as $key => $balance)
        {
            [$materialId, $statusId] = explode('|', $key);
            $list[] = [
                'material_id' => (int)$materialId,
                'status_id'   => (int)$statusId,
                'balance'     => $balance,
            ];
        }

        return $this->sendResponse($list, '');
    }

    /**
     * Valida un movimiento (nuevo, edicion o baja) contra el stock del almacen. No escribe nada.
     *
     * POST /api/v1/warehouse/stock/check
     *
     * Body JSON:
     * {
     *   "summary_type_id": 4,                 // tipo del documento resultante (en una baja, el del documento que se borra)
     *   "lines": [ {"material_id": 12, "status_id": 1, "quantity": 5} ],   // en una baja: []
     *   "replaces_summary_id": null           // id del documento que se edita o se da de baja
     * }
     *
     * Respuesta: {ok: bool, shortages: [{material_code, material_description, status_code, available, requested, after}]}
     */
    public function check(Request $request)
    {
        $data = $request->validate([
            'summary_type_id'      => 'required|integer',
            'lines'                => 'present|array',
            'lines.*.material_id'  => 'required|integer',
            'lines.*.status_id'    => 'nullable|integer',
            'lines.*.quantity'     => 'required|numeric|min:0',
            'replaces_summary_id'  => 'nullable|integer',
        ]);

        try
        {
            $shortages = WarehouseStock::check(
                (int)$data['summary_type_id'],
                $data['lines'],
                isset($data['replaces_summary_id']) ? (int)$data['replaces_summary_id'] : null
            );

            return $this->sendResponse([
                'ok'        => count($shortages) === 0,
                'shortages' => $shortages,
            ], '');
        }
        catch (\Throwable $e)
        {
            return $this->sendError(
                'Error al validar el stock del almacen.',
                ['error' => $e->getMessage()],
                500
            );
        }
    }
}