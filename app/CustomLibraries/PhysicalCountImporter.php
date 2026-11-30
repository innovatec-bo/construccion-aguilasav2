<?php
namespace App\CustomLibraries;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Carga de una toma de inventario fisico como UN movimiento de tipo 12 (Ajuste).
 *
 * La planilla DEBE tener la hoja "Ajuste": es lo que se carga. Sin esa hoja el archivo se rechaza (no se usa
 * ninguna otra hoja como reemplazo). Columnas de "Ajuste": Codigo, "Ajuste NVO", "Ajuste MEO", "Ajuste RBE"
 * (opcional: Nombre del Material y Observaciones). Cada valor es la cantidad CON SIGNO a registrar: positivo suma
 * al almacen, negativo resta; vacio = 0. En la planilla actual son formulas (Conteo - Saldo de la hoja Inventario);
 * se leen sus valores calculados.
 *
 * La hoja "Inventario" es opcional y solo informativa: aporta Saldo y Conteo a la vista previa, permite avisar si el
 * saldo actual ya no es el de la toma y sirve de contraste (si el ajuste de la hoja "Ajuste" no coincide con
 * Conteo - Saldo, o si una diferencia de Inventario no aparece en "Ajuste"). Lo que se graba sale siempre de "Ajuste".
 *
 * Estados: NVO = 1, MEO = 2, RBE = 3 (mat_material_status). La tension no se toma en cuenta.
 *
 * Uso:
 *   $importer = new PhysicalCountImporter();
 *   $preview = $importer->preview($path);                      // no escribe nada
 *   $summaryId = $importer->commit($path, '2026-11-20', $userId, $originalName);
 *
 * La lectura de las hojas, el analisis y la validacion son funciones estaticas sobre arreglos (sheetIndex,
 * parseAdjustRows, parseInventoryRows y analyze): no dependen de la base de datos ni de PhpSpreadsheet.
 */
class PhysicalCountImporter
{
	/** Proyecto que recibe los ajustes (codigo en wfl_projects.code_pro) */
	const PROJECT_CODE = 'zz.99.9999';
	const SUMMARY_TYPE_ADJUSTMENT = 12;
	/** Hoja obligatoria: es la que se carga */
	const ADJUSTMENT_SHEET = 'Ajuste';
	/** Hoja opcional: saldo y conteo, solo para mostrar y contrastar */
	const INVENTORY_SHEET = 'Inventario';
	/** Sufijo de columna => mat_material_status.id_mst */
	const STATUS_COLUMNS = ['nvo' => 1, 'meo' => 2, 'rbe' => 3];
	const EPSILON = 0.005;

	/**
	 * Lee y valida el archivo y calcula los ajustes. No escribe nada.
	 *
	 * @return array{
	 *   file_hash:string, lines:array, materials:int, unchanged:int, moved_since:int,
	 *   errors:string[], warnings:string[], observations:array<string,string>, already_loaded:?int
	 * }
	 */
	public function preview(string $path) : array
	{
		$errors = array();
		$warnings = array();
		$book = $this->readWorkbook($path, $errors, $warnings);

		// ---- materiales del sistema y saldo actual ----
		$materials = array();
		$systemNow = array();
		if (count($book['adjustments']) > 0)
		{
			$codes = array_map('strval', array_keys($book['adjustments']));
			$found = DB::table('mat_materials')->whereIn('code_mat', $codes)->get(['id_mat', 'code_mat', 'description_mat']);
			$ids = array();
			foreach ($found as $m)
			{
				$materials[trim((string)$m->code_mat)][] = $m;
				$ids[] = (int)$m->id_mat;
			}
			$systemNow = WarehouseStock::balances($ids);
		}

		$analysis = self::analyze($book['adjustments'], $book['inventory'], $materials, $systemNow);

		$hash = sha1_file($path);
		return array(
			'file_hash' => $hash,
			'lines' => $analysis['lines'],
			'materials' => $analysis['materials'],
			'unchanged' => $analysis['unchanged'],
			'moved_since' => $analysis['moved_since'],
			'errors' => array_merge($errors, $analysis['errors']),
			'warnings' => array_merge($warnings, $analysis['warnings']),
			'observations' => $analysis['observations'],
			'already_loaded' => $this->findLoaded($hash)
		);
	}

	/**
	 * Crea el movimiento de ajuste (una cabecera tipo 12 con una linea por material y estado, cantidad con signo).
	 *
	 * @param string $entryDate Y-m-d: fecha de la toma
	 * @param string|null $userDetail texto libre del usuario: va al inicio de detail_msu (la marca sha1 y las observaciones siguen despues)
	 * @return int id del movimiento creado (mat_materials_summary.id_msu)
	 * @throws \RuntimeException con un mensaje apto para mostrar al usuario
	 */
	public function commit(string $path, string $entryDate, int $userId, ?string $originalName = null, ?string $userDetail = null) : int
	{
		$preview = $this->preview($path);
		if (count($preview['errors']) > 0)
			throw new \RuntimeException('El archivo tiene errores; corrigelos antes de cargarlo.');
		if ($preview['already_loaded'] !== null)
			throw new \RuntimeException("Este archivo ya se cargo (movimiento #{$preview['already_loaded']}).");
		if (count($preview['lines']) === 0)
			throw new \RuntimeException('No hay diferencias en la hoja "' . self::ADJUSTMENT_SHEET . '": no hay nada que ajustar.');

		$projectId = DB::table('wfl_projects')->where('code_pro', self::PROJECT_CODE)->where('deleted_pro', '!=', 1)->value('id_pro');
		if ($projectId === null)
			throw new \RuntimeException('No existe el proyecto de ajustes ' . self::PROJECT_CODE . '.');

		$date = Carbon::parse($entryDate)->endOfDay()->format('Y-m-d H:i:s');
		$hash = $preview['file_hash'];
		$detail = self::buildDetail($entryDate, $originalName, $hash, $preview['observations'], $userDetail);

		return DB::transaction(function () use ($preview, $projectId, $date, $detail, $userId, $hash) {
			$summaries = DB::table('mat_materials_summary')
				->where('project_id_msu', $projectId)
				->where('summary_type_id_msu', self::SUMMARY_TYPE_ADJUSTMENT)
				->where('deleted_msu', '!=', 1)
				->lockForUpdate();

			// mismo criterio que Serebo: correlativo = cantidad de documentos del proyecto y tipo + 1
			$correlative = $summaries->count() + 1;

			if ($this->findLoaded($hash) !== null)
				throw new \RuntimeException('Este archivo ya se cargo.');

			$now = Carbon::now()->format('Y-m-d H:i:s');
			$summaryId = DB::table('mat_materials_summary')->insertGetId(array(
				'project_status_log_id_msu' => null,
				'tension_level_msu' => 'TODOS',
				'project_id_msu' => $projectId,
				'applicant_project_id_msu' => $projectId,
				'graph_number_msu' => '',
				'destiny_msu' => '',
				'entry_date_msu' => $date,
				'detail_msu' => $detail,
				'builder_responsible_msu' => null,
				'summary_type_id_msu' => self::SUMMARY_TYPE_ADJUSTMENT,
				'reservation_number_msu' => null,
				'file_id_msu' => null,
				'parent_summary_id_msu' => null,
				'is_loan_msu' => 0,
				'correlative_counter_msu' => $correlative,
				'fiscal_responsible_msu' => null,
				'deleted_msu' => 0,
				'createdon_msu' => $now,
				'createdby_msu' => $userId,
				'created_by' => $userId,
				'created_at' => $now
			));

			$rows = array();
			foreach ($preview['lines'] as $line)
			{
				$rows[] = array(
					'materials_summary_id_prm' => $summaryId,
					'material_id_prm' => $line['material_id'],
					'quantity_prm' => $line['adjustment'],
					'status_id_prm' => $line['status_id'],
					'tension_id_prm' => null,
					'deleted_prm' => 0,
					'createdon_prm' => $now,
					'createdby_prm' => $userId,
					'created_by' => $userId,
					'created_at' => $now
				);
			}
			foreach (array_chunk($rows, 200) as $chunk)
				DB::table('mat_projects_materials')->insert($chunk);

			return (int)$summaryId;
		});
	}

	// ------------------------------------------------------------------------------------------------
	// Lectura del archivo (unica parte que usa PhpSpreadsheet)
	// ------------------------------------------------------------------------------------------------

	/**
	 * Abre el libro y devuelve ['adjustments' => [...], 'inventory' => [...]|null].
	 * Sin la hoja "Ajuste" agrega un error y 'adjustments' queda vacio.
	 */
	private function readWorkbook(string $path, array &$errors, array &$warnings) : array
	{
		$result = array('adjustments' => array(), 'inventory' => null);

		try
		{
			$reader = IOFactory::createReaderForFile($path);
			$reader->setReadDataOnly(true);
			$book = $reader->load($path);

			$names = $book->getSheetNames();
			$adjustIndex = self::sheetIndex($names, self::ADJUSTMENT_SHEET);
			if ($adjustIndex === null)
			{
				$errors[] = 'La planilla no tiene la hoja "' . self::ADJUSTMENT_SHEET . '", que es obligatoria. Hojas encontradas: '
					. (count($names) > 0 ? implode(', ', $names) : '(ninguna)') . '.';
				$book->disconnectWorksheets();
				return $result;
			}

			// calculateFormulas = true: la hoja "Ajuste" son formulas (=Inventario!E4-Inventario!D4)
			$result['adjustments'] = self::parseAdjustRows($book->getSheet($adjustIndex)->toArray(null, true, false, false), $errors);

			$inventoryIndex = self::sheetIndex($names, self::INVENTORY_SHEET);
			if ($inventoryIndex !== null)
				$result['inventory'] = self::parseInventoryRows($book->getSheet($inventoryIndex)->toArray(null, true, false, false), $errors, $warnings);

			$book->disconnectWorksheets();
		}
		catch (\Throwable $e)
		{
			$errors[] = 'No se pudo leer el archivo: ' . $e->getMessage();
			$result['adjustments'] = array();
		}
		return $result;
	}

	// ------------------------------------------------------------------------------------------------
	// Logica pura (sin base de datos ni PhpSpreadsheet)
	// ------------------------------------------------------------------------------------------------

	/**
	 * Posicion de la hoja con ese nombre (sin distinguir mayusculas, tildes ni espacios sobrantes), o null.
	 *
	 * @param string[] $names
	 */
	public static function sheetIndex(array $names, string $wanted) : ?int
	{
		$wanted = self::norm($wanted);
		foreach (array_values($names) as $i => $name)
		{
			if (self::norm($name) === $wanted)
				return $i;
		}
		return null;
	}

	/**
	 * Filas de la hoja "Ajuste" => ["codigo" => ['row','name','obs','statuses' => [statusId => cantidad con signo]]].
	 * Una celda vacia vale 0. Solo hay claves de estado para las columnas "Ajuste XXX" que existen.
	 *
	 * @param array $data resultado de Worksheet::toArray() (fila 0 = fila 1 de Excel)
	 */
	public static function parseAdjustRows(array $data, array &$errors) : array
	{
		$sheet = '"' . self::ADJUSTMENT_SHEET . '"';
		$header = self::locateHeader($data);
		if ($header === null)
		{
			$errors[] = "La hoja {$sheet} no tiene la fila de encabezados (una celda con \"Codigo\").";
			return array();
		}
		list($headerIndex, $cols) = $header;

		$statusCols = array();
		foreach (self::STATUS_COLUMNS as $suffix => $statusId)
		{
			if (isset($cols['ajuste ' . $suffix]))
				$statusCols[$statusId] = $cols['ajuste ' . $suffix];
		}
		if (count($statusCols) === 0)
		{
			$errors[] = "La hoja {$sheet} no tiene ninguna columna \"Ajuste NVO\", \"Ajuste MEO\" o \"Ajuste RBE\".";
			return array();
		}
		$nameCol = $cols['nombre del material'] ?? null;
		$obsCol = self::observationsColumn($cols);

		$entries = array();
		for ($i = $headerIndex + 1; $i < count($data); $i++)
		{
			$row = $data[$i];
			$excelRow = $i + 1;
			$code = self::normalizeCode($row[$cols['codigo']] ?? null);
			if ($code === '')
				continue;
			if (isset($entries[$code]))
			{
				$errors[] = "Hoja {$sheet}, fila {$excelRow}: el codigo {$code} esta repetido (primera vez en la fila {$entries[$code]['row']}).";
				continue;
			}

			$statuses = array();
			foreach ($statusCols as $statusId => $col)
			{
				$value = self::parseNumber($row[$col] ?? null, $ok);
				if (!$ok)
				{
					$errors[] = "Hoja {$sheet}, fila {$excelRow}: valor no numerico (" . self::cellText($row[$col] ?? null) . ") en " . self::statusLabel($statusId) . " del codigo {$code}.";
					continue;
				}
				$statuses[$statusId] = $value ?? 0.0;
			}

			$entries[$code] = array(
				'row' => $excelRow,
				'name' => $nameCol !== null ? trim((string)($row[$nameCol] ?? '')) : '',
				'obs' => $obsCol !== null ? trim((string)($row[$obsCol] ?? '')) : '',
				'statuses' => $statuses
			);
		}

		if (count($entries) === 0)
			$errors[] = "La hoja {$sheet} no tiene filas de materiales.";
		return $entries;
	}

	/**
	 * Filas de la hoja "Inventario" => ["codigo" => ['row','obs','statuses' => [statusId => ['saldo'=>float,'conteo'=>?float]]]].
	 * Saldo vacio = 0; conteo vacio = null. Devuelve null si la hoja no se puede usar (solo se pierde el contraste).
	 *
	 * @param array $data resultado de Worksheet::toArray()
	 */
	public static function parseInventoryRows(array $data, array &$errors, array &$warnings) : ?array
	{
		$sheet = '"' . self::INVENTORY_SHEET . '"';
		$header = self::locateHeader($data);
		if ($header === null)
		{
			$warnings[] = "La hoja {$sheet} no tiene la fila de encabezados: se ignora (no se mostraran saldo y conteo).";
			return null;
		}
		list($headerIndex, $cols) = $header;

		$pairs = array();
		foreach (self::STATUS_COLUMNS as $suffix => $statusId)
		{
			if (isset($cols['saldo ' . $suffix]) && isset($cols['conteo ' . $suffix]))
				$pairs[$statusId] = array($cols['saldo ' . $suffix], $cols['conteo ' . $suffix]);
		}
		if (count($pairs) === 0)
		{
			$warnings[] = "La hoja {$sheet} no tiene columnas \"Saldo XXX\" y \"Conteo XXX\": se ignora (no se mostraran saldo y conteo).";
			return null;
		}
		$obsCol = self::observationsColumn($cols);

		$entries = array();
		for ($i = $headerIndex + 1; $i < count($data); $i++)
		{
			$row = $data[$i];
			$excelRow = $i + 1;
			$code = self::normalizeCode($row[$cols['codigo']] ?? null);
			if ($code === '')
				continue;
			if (isset($entries[$code]))
			{
				$warnings[] = "Hoja {$sheet}, fila {$excelRow}: el codigo {$code} esta repetido; se usa la fila {$entries[$code]['row']}.";
				continue;
			}

			$statuses = array();
			foreach ($pairs as $statusId => list($saldoCol, $conteoCol))
			{
				$saldo = self::parseNumber($row[$saldoCol] ?? null, $okSaldo);
				$conteo = self::parseNumber($row[$conteoCol] ?? null, $okConteo);
				if (!$okSaldo || !$okConteo)
				{
					$warnings[] = "Hoja {$sheet}, fila {$excelRow}: valor no numerico en " . self::statusLabel($statusId) . " del codigo {$code}; no se contrasta ese estado.";
					continue;
				}
				if ($conteo !== null && $conteo < 0)
				{
					$errors[] = "Hoja {$sheet}, fila {$excelRow}: conteo negativo en " . self::statusLabel($statusId) . " del codigo {$code}.";
					continue;
				}
				$statuses[$statusId] = array('saldo' => $saldo ?? 0.0, 'conteo' => $conteo);
			}

			$entries[$code] = array(
				'row' => $excelRow,
				'obs' => $obsCol !== null ? trim((string)($row[$obsCol] ?? '')) : '',
				'statuses' => $statuses
			);
		}
		return $entries;
	}

	/**
	 * Cruza la hoja "Ajuste" con el catalogo, el saldo actual y (si existe) la hoja "Inventario".
	 * Lo que se graba sale SIEMPRE de $adjust; $inventory solo aporta saldo, conteo y avisos.
	 *
	 * @param array $adjust         parseAdjustRows()
	 * @param array|null $inventory parseInventoryRows() o null si no hay hoja Inventario utilizable
	 * @param array $materialsByCode ["codigo" => [objeto/arreglo con id_mat, code_mat, description_mat, ...]]
	 * @param array $systemNow      WarehouseStock::balances(): ["materialId|statusId" => saldo actual]
	 * @return array{lines:array, materials:int, unchanged:int, moved_since:int, errors:string[], warnings:string[], observations:array}
	 */
	public static function analyze(array $adjust, ?array $inventory, array $materialsByCode, array $systemNow) : array
	{
		$errors = array();
		$warnings = array();
		$lines = array();
		$observations = array();
		$moved = 0;
		$unchanged = 0;
		$materialsWithLines = 0;
		$sheet = '"' . self::ADJUSTMENT_SHEET . '"';

		foreach ($adjust as $code => $entry)
		{
			$code = (string)$code;
			$matches = $materialsByCode[$code] ?? array();
			if (count($matches) === 0)
			{
				$errors[] = "Hoja {$sheet}, fila {$entry['row']}: el codigo {$code} no existe en el sistema.";
				continue;
			}
			if (count($matches) > 1)
			{
				$errors[] = "Hoja {$sheet}, fila {$entry['row']}: el codigo {$code} esta repetido en el catalogo de materiales.";
				continue;
			}
			$material = (object)$matches[0];
			if ($entry['name'] !== '' && self::squash($entry['name']) !== self::squash((string)$material->description_mat))
				$warnings[] = "Hoja {$sheet}, fila {$entry['row']}: el nombre del archivo ({$entry['name']}) no coincide con el del sistema ({$material->description_mat}) para el codigo {$code}.";

			$inv = $inventory[$code] ?? null;
			$obs = $entry['obs'] !== '' ? $entry['obs'] : ($inv['obs'] ?? '');
			if ($obs !== '')
				$observations[$code] = $obs;

			$hasLines = false;
			foreach ($entry['statuses'] as $statusId => $quantity)
			{
				$quantity = round($quantity, 2);
				if (abs($quantity) < self::EPSILON)
					continue;
				$hasLines = true;

				$counts = $inv['statuses'][$statusId] ?? null;
				$saldo = $counts !== null ? $counts['saldo'] : null;
				$conteo = $counts !== null ? $counts['conteo'] : null;
				$now = round((float)($systemNow[WarehouseStock::key($material->id_mat, $statusId)] ?? 0.0), 2);
				$hasMoved = $saldo !== null && abs($now - $saldo) > self::EPSILON;
				if ($hasMoved)
					$moved++;

				$lines[] = array(
					'row' => $entry['row'],
					'material_id' => (int)$material->id_mat,
					'code' => $code,
					'name' => $material->description_mat,
					'status_id' => $statusId,
					'status' => self::statusLabel($statusId),
					'saldo' => $saldo,
					'conteo' => $conteo,
					'adjustment' => $quantity,
					'system_now' => $now,
					'moved_since' => $hasMoved
				);
			}
			if ($hasLines)
				$materialsWithLines++;
			else
				$unchanged++;
		}

		// ---- contraste con la hoja Inventario (no cambia lo que se graba) ----
		if ($inventory === null)
		{
			$warnings[] = 'La planilla no tiene una hoja "' . self::INVENTORY_SHEET . '" utilizable: no se muestran saldo y conteo ni se detectan movimientos posteriores a la toma.';
		}
		else
		{
			foreach ($inventory as $code => $inv)
			{
				$code = (string)$code;
				foreach ($inv['statuses'] as $statusId => $counts)
				{
					$label = self::statusLabel($statusId);
					if ($counts['conteo'] === null && abs($counts['saldo']) > self::EPSILON)
						$errors[] = "Hoja \"" . self::INVENTORY_SHEET . "\", fila {$inv['row']}: el codigo {$code} tiene saldo {$counts['saldo']} en {$label} pero el conteo esta vacio (escribe 0 si no hay material).";

					$expected = round(($counts['conteo'] ?? 0.0) - $counts['saldo'], 2);
					$actual = $adjust[$code]['statuses'][$statusId] ?? null;
					if ($actual === null)
					{
						if (abs($expected) > self::EPSILON)
							$errors[] = "Hoja \"" . self::INVENTORY_SHEET . "\", fila {$inv['row']}: el codigo {$code} tiene una diferencia de {$expected} en {$label}, pero la hoja {$sheet} no la incluye (falta la fila o la columna); no se ajustaria.";
					}
					elseif (abs(round($actual, 2) - $expected) > self::EPSILON)
					{
						$warnings[] = "Hoja {$sheet}, fila {$adjust[$code]['row']}: el ajuste de {$code} en {$label} es " . round($actual, 2) . " pero Conteo - Saldo de la hoja \"" . self::INVENTORY_SHEET . "\" da {$expected}. Se carga " . round($actual, 2) . " (el de la hoja {$sheet}).";
					}
				}
			}
			foreach ($adjust as $code => $entry)
			{
				if (!isset($inventory[(string)$code]))
					$warnings[] = "Hoja {$sheet}, fila {$entry['row']}: el codigo {$code} no aparece en la hoja \"" . self::INVENTORY_SHEET . "\".";
			}
		}

		if ($moved > 0)
			$warnings[] = "{$moved} linea(s) tienen movimientos posteriores a la toma (el saldo actual ya no es el de la hoja \"" . self::INVENTORY_SHEET . "\"). El ajuste de la hoja {$sheet} se carga tal cual.";

		return array(
			'lines' => $lines,
			'materials' => $materialsWithLines,
			'unchanged' => $unchanged,
			'moved_since' => $moved,
			'errors' => $errors,
			'warnings' => $warnings,
			'observations' => $observations
		);
	}

	// ------------------------------------------------------------------------------------------------

	/**
	 * detail_msu: el detalle del usuario (si lo hay), luego la linea de la toma con la marca [sha1:...] (evita cargar
	 * dos veces el mismo archivo: findLoaded() la busca ahi) y las observaciones de la planilla.
	 */
	private static function buildDetail(string $entryDate, ?string $originalName, string $hash, array $observations, ?string $userDetail = null) : string
	{
		$text = '';
		$userDetail = trim(str_replace("\r\n", "\n", (string)$userDetail));
		if ($userDetail !== '')
			$text .= $userDetail . "\n";
		$text .= 'Toma de inventario del ' . Carbon::parse($entryDate)->format('d/m/Y');
		if ($originalName)
			$text .= ' - ' . $originalName;
		$text .= " [sha1:{$hash}]";
		foreach ($observations as $code => $obs)
			$text .= "\nObs. {$code}: {$obs}";
		return $text;
	}

	/** id del movimiento que ya cargo este archivo (mismo hash), o null */
	private function findLoaded(string $hash) : ?int
	{
		$id = DB::table('mat_materials_summary')
			->where('summary_type_id_msu', self::SUMMARY_TYPE_ADJUSTMENT)
			->where('deleted_msu', '!=', 1)
			->where('detail_msu', 'like', '%[sha1:' . $hash . ']%')
			->value('id_msu');
		return $id === null ? null : (int)$id;
	}

	/** [indice de la fila de encabezados, ["encabezado normalizado" => columna]] buscando una celda "Codigo", o null */
	private static function locateHeader(array $data) : ?array
	{
		foreach ($data as $i => $row)
		{
			foreach ($row as $cell)
			{
				if (self::norm($cell) === 'codigo')
				{
					$cols = array();
					foreach ($row as $c => $label)
					{
						$key = self::norm($label);
						if ($key !== '' && !isset($cols[$key]))
							$cols[$key] = $c;
					}
					return array($i, $cols);
				}
			}
		}
		return null;
	}

	private static function observationsColumn(array $cols) : ?int
	{
		foreach ($cols as $label => $c)
		{
			if (strpos($label, 'observaciones') === 0)
				return $c;
		}
		return null;
	}

	private static function statusLabel(int $statusId) : string
	{
		$suffix = array_search($statusId, self::STATUS_COLUMNS, true);
		return $suffix === false ? (string)$statusId : strtoupper($suffix);
	}

	/** "ABC  X" y "abc x" se consideran iguales */
	private static function squash(string $text) : string
	{
		return mb_strtolower(preg_replace('/\s+/u', ' ', trim($text)));
	}

	/** minusculas, sin tildes y sin espacios repetidos */
	private static function norm($value) : string
	{
		$text = strtr((string)$value, array(
			'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
			'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n'
		));
		return self::squash($text);
	}

	/** 1, 1.0 y "1" dan "1"; vacio da "" */
	private static function normalizeCode($value) : string
	{
		if ($value === null)
			return '';
		if (is_float($value) && floor($value) == $value)
			return (string)(int)$value;
		return trim((string)$value);
	}

	/** null si esta vacio; $ok = false si no es un numero ("13,5" se acepta) */
	private static function parseNumber($value, &$ok) : ?float
	{
		$ok = true;
		if ($value === null || (is_string($value) && trim($value) === ''))
			return null;
		if (is_numeric($value))
			return round((float)$value, 2);
		if (is_string($value) && preg_match('/^-?\d+,\d+$/', trim($value)))
			return round((float)str_replace(',', '.', trim($value)), 2);
		$ok = false;
		return null;
	}

	/** texto corto de una celda para mensajes de error */
	private static function cellText($value) : string
	{
		return is_scalar($value) ? mb_substr((string)$value, 0, 30) : gettype($value);
	}
}