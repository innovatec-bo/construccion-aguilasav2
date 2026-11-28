<?php

namespace App\Http\Controllers\api\v1;

use App\CustomLibraries\MaterialSummaryPaginationHandler;
use Illuminate\Http\Request;

class MaterialSummaryApiController extends BaseApiController
{
    /**
     * Listado paginado del resumen de materiales y almacén.
     *
     * GET /api/v1/material-summary
     *
     * Query params opcionales:
     *   - per_page / limit               (int, default 15)
     *   - page                           (int, default 1)
     *   - project_id / project-id        (int)
     *   - reservation_number / reservation-number (string)
     *   - material_ids / material-ids    (array|string separado por coma/espacio/salto de línea)
     *   - material_codes / material-codes(array|string separado por coma/espacio/salto de línea)
     *   - project_status_id / project-status-id (array|string separado por coma/espacio)
     *   - show_material_pending_in_cre / show-material-pending-in-cre (0|1)
     *   - fiscal_responsible_id / fiscal-responsible-id (int)
     */
    public function index(Request $request)
    {
        try {
            $perPage = $request->filled('per_page')
                ? (int) $request->input('per_page')
                : ($request->filled('limit') ? (int) $request->input('limit') : 15);

            $perPage = max(1, min($perPage, 500));
            $page = max(1, (int) $request->input('page', 1));

            $handler = $this->_buildHandler($request, $page, $perPage);

            $rows = $handler->search();
            $total = $handler->searchTotalCount();

            $lastPage = (int) max(1, ceil($total / $perPage));

            $payload = [
                'data' => $rows,
                'meta' => [
                    'current_page' => $page,
                    'per_page'     => $perPage,
                    'total'        => (int) $total,
                    'last_page'    => $lastPage,
                    'from'         => $total > 0 ? (($page - 1) * $perPage) + 1 : 0,
                    'to'           => min($page * $perPage, (int) $total),
                ],
            ];

            return $this->sendResponse($payload, '');
        } catch (\Throwable $e) {
            return $this->sendError(
                'Error al consultar el resumen de materiales.',
                ['error' => $e->getMessage()],
                500
            );
        }
    }

    /**
     * Respuesta formateada para componente Select2.
     *
     * GET /api/v1/material-summary/select2
     */
    public function select2(Request $request)
    {
        try {
            $perPage = $request->filled('per_page')
                ? (int) $request->input('per_page')
                : ($request->filled('limit') ? (int) $request->input('limit') : 15);

            $perPage = max(1, min($perPage, 500));
            $page = max(1, (int) $request->input('page', 1));

            $handler = $this->_buildHandler($request, $page, $perPage);

            return response()->json($handler->getResponseForSelect2($page), 200);
        } catch (\Throwable $e) {
            return $this->sendError(
                'Error al consultar materiales para Select2.',
                ['error' => $e->getMessage()],
                500
            );
        }
    }

    /**
     * Construye y configura MaterialSummaryPaginationHandler a partir del Request.
     * Soporta tanto snake_case (estilo API) como kebab-case (estilo handler).
     */
    private function _buildHandler(Request $request, int $page, int $perPage): MaterialSummaryPaginationHandler
    {
        $handler = new MaterialSummaryPaginationHandler();

        // Ajusta estos setters según los métodos públicos de tu BasePaginationHandler
        if (method_exists($handler, 'setLimit')) {
            $handler->setLimit($perPage);
        } elseif (property_exists($handler, '_limit')) {
            $handler->_limit = $perPage;
        }

        $offset = ($page - 1) * $perPage;
        if (method_exists($handler, 'setOffset')) {
            $handler->setOffset($offset);
        } elseif (property_exists($handler, '_offset')) {
            $handler->_offset = $offset;
        }

        if (method_exists($handler, 'setPage')) {
            $handler->setPage($page);
        }

        $additionalParams = [];

        $projectId = $this->_pickParam($request, ['project-id', 'project_id']);
        if ($projectId !== null && $projectId !== '') {
            $additionalParams['project-id'] = $projectId;
        }

        $reservationNumber = $this->_pickParam($request, ['reservation-number', 'reservation_number']);
        if ($reservationNumber !== null && trim((string) $reservationNumber) !== '') {
            $additionalParams['reservation-number'] = trim((string) $reservationNumber);
        }

        $materialIds = $this->_pickParam($request, ['material-ids', 'material_ids']);
        if ($materialIds !== null && $materialIds !== '') {
            $additionalParams['material-ids'] = is_array($materialIds)
                ? $materialIds
                : self::_parseList((string) $materialIds);
        }

        $materialCodes = $this->_pickParam($request, ['material-codes', 'material_codes']);
        if ($materialCodes !== null && $materialCodes !== '') {
            $additionalParams['material-codes'] = is_array($materialCodes)
                ? $materialCodes
                : self::_parseList((string) $materialCodes);
        }

        $projectStatusId = $this->_pickParam($request, ['project-status-id', 'project_status_id']);
        if ($projectStatusId !== null && $projectStatusId !== '') {
            $additionalParams['project-status-id'] = is_array($projectStatusId)
                ? $projectStatusId
                : self::_parseList((string) $projectStatusId);
        }

        $showPendingInCre = $this->_pickParam($request, ['show-material-pending-in-cre', 'show_material_pending_in_cre']);
        if ($showPendingInCre !== null && $showPendingInCre !== '') {
            $additionalParams['show-material-pending-in-cre'] = (int) $showPendingInCre;
        }

        $fiscalResponsibleId = $this->_pickParam($request, ['fiscal-responsible-id', 'fiscal_responsible_id']);
        if ($fiscalResponsibleId !== null && $fiscalResponsibleId !== '') {
            $additionalParams['fiscal-responsible-id'] = $fiscalResponsibleId;
        }

        if (!empty($additionalParams) && method_exists($handler, 'setAdditionalParameters')) {
            $handler->setAdditionalParameters($additionalParams);
        }

        return $handler;
    }

    /**
     * Obtiene el primer parámetro presente entre una lista de alias.
     */
    private function _pickParam(Request $request, array $keys)
    {
        foreach ($keys as $key) {
            if ($request->has($key) && $request->input($key) !== null) {
                return $request->input($key);
            }
        }

        return null;
    }

    /**
     * Convierte un string de lista (separado por comas, espacios o saltos
     * de línea) en un array limpio de valores.
     */
    private static function _parseList(string $value): array
    {
        $value = str_replace(["\r\n", "\r", "\n", ","], " ", $value);
        $parts = preg_split('/\s+/', trim($value));

        return array_values(array_filter($parts, fn ($v) => $v !== ''));
    }
}