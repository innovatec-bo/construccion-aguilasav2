<?php
namespace App\CustomLibraries;

use Illuminate\Support\Facades\DB;

/**
 * Stock GLOBAL del almacen por material + estado (todos los proyectos juntos; la tension no cuenta).
 *
 * Es la regla "no inventarse materiales": un movimiento que reduce el stock no puede dejarlo negativo.
 *  - Entran: 3 retirado de CRE, 9 conciliacion 221, 18 devolucion del constructor, 19 depuracion pendiente en CRE.
 *  - Salen: 4 entrega al constructor, 17 prestamo, 8 devuelto a CRE, 13 egreso por conciliacion 222.
 *  - 12 (ajuste de inventario): cantidad con signo; nunca se valida (es lo que corrige el stock).
 *  - Resto de tipos (listas y solicitudes): no afectan el almacen.
 *
 * Estado NULL = 4 (Indefinido), igual que MaterialSummaryPaginationHandler.
 */
class WarehouseStock
{
	const IN_TYPES = [3, 9, 18, 19];
	const OUT_TYPES = [4, 8, 13, 17];
	const ADJUSTMENT_TYPE = 12;
	const UNDEFINED_STATUS = 4;
	const EPSILON = 0.005;

	/**
	 * +1 si el tipo suma al almacen, -1 si resta, 0 si no lo afecta (el ajuste se trata aparte: lleva signo propio).
	 */
	public static function factor(int $summaryTypeId) : int
	{
		if (in_array($summaryTypeId, self::IN_TYPES, true))
			return 1;
		if (in_array($summaryTypeId, self::OUT_TYPES, true))
			return -1;
		return 0;
	}

	/**
	 * Saldo por material y estado: ["materialId|statusId" => saldo].
	 * Con $excludeSummaryId se calcula como si ese documento no existiera (para validar ediciones y bajas).
	 *
	 * @param int[] $materialIds
	 * @return array<string,float>
	 */
	public static function balances(array $materialIds, ?int $excludeSummaryId = null) : array
	{
		$materialIds = array_values(array_unique(array_map('intval', $materialIds)));
		if (count($materialIds) === 0)
			return array();

		$plus = implode(',', array_merge(self::IN_TYPES, [self::ADJUSTMENT_TYPE]));
		$all = array_merge(self::IN_TYPES, self::OUT_TYPES, [self::ADJUSTMENT_TYPE]);

		$query = DB::table('mat_projects_materials as prm')
			->join('mat_materials_summary as msu', 'msu.id_msu', '=', 'prm.materials_summary_id_prm')
			->where('prm.deleted_prm', '!=', 1)
			->where('msu.deleted_msu', '!=', 1)
			->whereIn('prm.material_id_prm', $materialIds)
			->whereIn('msu.summary_type_id_msu', $all);
		if ($excludeSummaryId !== null)
			$query->where('msu.id_msu', '!=', $excludeSummaryId);

		$rows = $query
			->groupBy('prm.material_id_prm', DB::raw('IFNULL(prm.status_id_prm, ' . self::UNDEFINED_STATUS . ')'))
			->select(
				'prm.material_id_prm as material_id',
				DB::raw('IFNULL(prm.status_id_prm, ' . self::UNDEFINED_STATUS . ') as status_id'),
				DB::raw("SUM(CASE WHEN msu.summary_type_id_msu IN ({$plus}) THEN prm.quantity_prm ELSE -prm.quantity_prm END) AS balance")
			)
			->get();

		$result = array();
		foreach ($rows as $row)
			$result[self::key($row->material_id, $row->status_id)] = round((float)$row->balance, 2);
		return $result;
	}

	/**
	 * Valida un movimiento contra el stock. Devuelve los faltantes (vacio = se puede guardar).
	 *
	 * @param int $summaryTypeId        tipo del documento resultante (en una baja, el tipo del documento que se borra)
	 * @param array $lines              [['material_id'=>int, 'status_id'=>int|null, 'quantity'=>number], ...]; en una baja, vacio
	 * @param int|null $replacesSummaryId  id del documento existente que se edita o se da de baja (se ignora al calcular)
	 * @return array lista de faltantes con material, estado, disponible, solicitado y saldo resultante
	 */
	public static function check(int $summaryTypeId, array $lines, ?int $replacesSummaryId = null) : array
	{
		if ($summaryTypeId === self::ADJUSTMENT_TYPE)
			return array();

		$delta = array();
		$factor = self::factor($summaryTypeId);
		foreach ($lines as $line)
		{
			$key = self::key($line['material_id'], $line['status_id'] ?? null);
			$delta[$key] = ($delta[$key] ?? 0.0) + $factor * (float)$line['quantity'];
		}

		$materialIds = array_map(function ($line) {
			return (int)$line['material_id'];
		}, $lines);

		if ($replacesSummaryId !== null)
		{
			$old = DB::table('mat_projects_materials')
				->where('materials_summary_id_prm', $replacesSummaryId)
				->where('deleted_prm', '!=', 1)
				->pluck('material_id_prm');
			foreach ($old as $id)
				$materialIds[] = (int)$id;
		}

		$current = self::balances($materialIds);
		$without = $replacesSummaryId !== null ? self::balances($materialIds, $replacesSummaryId) : $current;

		return self::describe(self::findShortages($current, $without, $delta));
	}

	/**
	 * Regla pura (sin base de datos). Un material+estado falta cuando el movimiento termina dejando el saldo
	 * negativo Y lo deja por debajo de donde estaba: un saldo que ya era negativo no bloquea una entrada
	 * ni un movimiento que no lo empeora.
	 *
	 * @param array<string,float> $current  saldo con el documento original (o el actual si es uno nuevo)
	 * @param array<string,float> $without  saldo sin el documento original
	 * @param array<string,float> $delta    cambio de stock que produce el documento nuevo
	 * @return array<string,array>
	 */
	public static function findShortages(array $current, array $without, array $delta) : array
	{
		$shortages = array();
		$keys = array_unique(array_merge(array_keys($current), array_keys($without), array_keys($delta)));
		foreach ($keys as $key)
		{
			$now = round((float)($current[$key] ?? 0.0), 2);
			$base = round((float)($without[$key] ?? 0.0), 2);
			$change = round((float)($delta[$key] ?? 0.0), 2);
			$after = round($base + $change, 2);

			if ($after < -self::EPSILON && $after < $now - self::EPSILON)
			{
				$shortages[$key] = array(
					'available' => $base,
					'requested' => round(-$change, 2),
					'after' => $after
				);
			}
		}
		return $shortages;
	}

	/**
	 * @return string "materialId|statusId" (estado NULL = 4)
	 */
	public static function key($materialId, $statusId) : string
	{
		return (int)$materialId . '|' . ($statusId === null || $statusId === '' ? self::UNDEFINED_STATUS : (int)$statusId);
	}

	/**
	 * Agrega codigo y descripcion del material y el codigo del estado a los faltantes.
	 */
	private static function describe(array $shortages) : array
	{
		if (count($shortages) === 0)
			return array();

		$materialIds = array();
		foreach (array_keys($shortages) as $key)
			$materialIds[] = (int)explode('|', $key)[0];

		$materials = DB::table('mat_materials')->whereIn('id_mat', $materialIds)->get(['id_mat', 'code_mat', 'description_mat'])->keyBy('id_mat');
		$statuses = DB::table('mat_material_status')->pluck('code_mst', 'id_mst');

		$list = array();
		foreach ($shortages as $key => $data)
		{
			[$materialId, $statusId] = array_map('intval', explode('|', $key));
			$list[] = array_merge(array(
				'material_id' => $materialId,
				'material_code' => $materials[$materialId]->code_mat ?? null,
				'material_description' => $materials[$materialId]->description_mat ?? null,
				'status_id' => $statusId,
				'status_code' => $statuses[$statusId] ?? null
			), $data);
		}
		return $list;
	}
}
