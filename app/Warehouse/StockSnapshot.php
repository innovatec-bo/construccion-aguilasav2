<?php

namespace App\Warehouse;

/**
 * Foto del stock de UN proyecto, construida con las filas de MaterialSummaryPaginationHandler (v5).
 * La tension es informativa: el stock se agrupa por material + estado.
 *
 *  - available(): disponible en almacen por material + estado, sumando todas las tensiones.
 *  - pending(): pendiente en CRE por proyecto + material (pending_material_in_cre, igual en todas las filas del par).
 *  - deliveredNewNet(): entregado al constructor neto de devoluciones Nuevo, por proyecto + material
 *    (suma de quantity_materials_delivered_to_builder de todas las filas del material).
 */
final class StockSnapshot
{
	/** @var array<string,int> material|estado */
	private array $available = [];
	/** @var array<int,int> */
	private array $pending = [];
	/** @var array<int,int> */
	private array $deliveredNet = [];

	public static function key(int $materialId, int $tension, int $status) : string
	{
		// Se conserva el argumento de tension por compatibilidad; no forma parte de la clave de stock.
		return $materialId . '|' . $status;
	}

	/**
	 * @param iterable<array|object> $rows filas del handler
	 */
	public static function fromRows(iterable $rows) : self
	{
		$snapshot = new self();
		foreach ($rows as $row)
		{
			$row = (array)$row;
			$material = (int)$row['material_id'];
			$key = self::key($material, 0, (int)$row['status_id_prm']);

			$snapshot->available[$key] = ($snapshot->available[$key] ?? 0) + Quantity::fromDb($row['quantity_in_warehouse']);
			// repetido en cada fila del par: basta con tomarlo una vez
			if (!array_key_exists($material, $snapshot->pending))
				$snapshot->pending[$material] = Quantity::fromDb($row['pending_material_in_cre']);
			$snapshot->deliveredNet[$material] = ($snapshot->deliveredNet[$material] ?? 0)
				+ Quantity::fromDb($row['quantity_materials_delivered_to_builder']);
		}
		return $snapshot;
	}

	public function available(int $materialId, int $tension, int $status) : int
	{
		return $this->available[self::key($materialId, 0, $status)] ?? 0;
	}

	public function pending(int $materialId) : int
	{
		return $this->pending[$materialId] ?? 0;
	}

	public function deliveredNewNet(int $materialId) : int
	{
		return $this->deliveredNet[$materialId] ?? 0;
	}
}
