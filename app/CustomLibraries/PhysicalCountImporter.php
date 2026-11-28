<?php
namespace App\CustomLibraries;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Carga de una toma de inventario fisico como UN movimiento de tipo 12 (Ajuste).
 *
 * Lo que se carga es la pestana "Ajuste" del archivo: es OBLIGATORIA (sin ella el archivo se rechaza). Debe tener una
 * fila de encabezados con "Codigo", "Ajuste NVO", "Ajuste MEO" y "Ajuste RBE" (opcionales: "Nombre del Material" y
 * "Observaciones..."). Cada valor es la cantidad CON SIGNO a sumar al almacen (NVO = estado 1, MEO = 2, RBE = 3); las
 * celdas pueden ser formulas (se calculan) o valores escritos a mano.
 *
 * La pestana "Inventario" (saldo y conteo) es opcional y solo sirve para verificar: si existe, se compara
 * conteo - saldo contra lo que dice "Ajuste" y las diferencias se muestran como avisos; tambien permite avisar de los
 * movimientos hechos despues de generar la planilla.
 *
 * Uso:
 *   $importer = new PhysicalCountImporter();
 *   $preview = $importer->preview($path);                      // no escribe nada
 *   $summaryId = $importer->commit($path, '2026-11-20', $userId, $originalName);
 */
class PhysicalCountImporter
{
	/** Proyecto que recibe los ajustes (codigo en wfl_projects.code_pro) */
	const PROJECT_CODE = 'zz.99.9999';
	const SUMMARY_TYPE_ADJUSTMENT = 12;
	/** Pestana obligatoria (se compara sin tildes, mayusculas ni espacios de mas) */
	const ADJUSTMENT_SHEET = 'ajuste';
	const INVENTORY_SHEET = 'inventario';
	/** Sufijo de columna => mat_material_status.id_mst */
	const STATUS_COLUMNS = ['nvo' => 1, 'meo' => 2, 'rbe' => 3];
	const EPSILON = 0.005;

	const MONTHS = [
		'ENERO' => 1, 'FEBRERO' => 2, 'MARZO' => 3, 'ABRIL' => 4, 'MAYO' => 5, 'JUNIO' => 6, 'JULIO' => 7,
		'AGOSTO' => 8, 'SEPTIEMBRE' => 9, 'SETIEMBRE' => 9, 'OCTUBRE' => 10, 'NOVIEMBRE' => 11, 'DICIEMBRE' => 12
	];

	/**
	 * Lee y valida el archivo y arma la vista previa. No escribe nada.
	 *
	 * @return array{
	 *   file_hash:string, detected_date:?string, lines:array, materials:int, unchanged:int, moved_since:int,
	 *   negative_after:int, errors:string[], warnings:string[], already_loaded:?int
	 * }
	 */
	public function preview(string $path) : array
	{
		$errors = array();
		$warnings = array();
		$file = $this->readFile($path, $errors, $warnings);
		$entries = $file['adjustments'];
		$inventory = $file['inventory'];

		// ---- materiales del sistema ----
		$codes = array_map('strval', array_keys($entries));
		$materials = array();
		if (count($codes) > 0)
		{
			$found = DB::table('mat_materials')->whereIn('code_mat', $codes)->get(['id_mat', 'code_mat', 'description_mat']);
			foreach ($found as $m)
				$materials[trim((string)$m->code_mat)][] = $m;
		}

		$resolved = array();
		foreach ($entries as $code => $entry)
		{
			if (!isset($materials[$code]))
			{
				$errors[] = "Fila {$entry['row']}: el codigo {$code} no existe en el sistema.";
				continue;
			}
			if (count($materials[$code]) > 1)
			{
				$errors[] = "Fila {$entry['row']}: el codigo {$code} esta repetido en el catalogo de materiales.";
				continue;
			}
			$material = $materials[$code][0];
			if ($entry['name'] !== '' && $this->squash($entry['name']) !== $this->squash((string)$material->description_mat))
				$warnings[] = "Fila {$entry['row']}: el nombre del archivo ({$entry['name']}) no coincide con el del sistema ({$material->description_mat}) para el codigo {$code}.";
			$resolved[$code] = array('material' => $material, 'entry' => $entry);
		}

		// ---- verificacion cruzada con la pestana Inventario (si existe) ----
		if (count($inventory) > 0)
			$this->crossCheck($entries, $inventory, $warnings);

		// ---- saldo actual del sistema ----
		$ids = array();
		foreach ($resolved as $item)
			$ids[] = (int)$item['material']->id_mat;
		$systemNow = WarehouseStock::balances($ids);

		// ---- lineas ----
		$lines = array();
		$moved = 0;
		$negative = 0;
		$adjustedMaterials = array();
		foreach ($resolved as $code => $item)
		{
			$material = $item['material'];
			foreach ($item['entry']['adjustments'] as $statusId => $adjustment)
			{
				if (abs($adjustment) < self::EPSILON)
					continue;

				$now = round((float)($systemNow[WarehouseStock::key($material->id_mat, $statusId)] ?? 0.0), 2);
				$final = round($now + $adjustment, 2);

				// con la pestana Inventario se sabe que saldo tenia el sistema al generar la planilla
				$saldo = $inventory[$code][$statusId]['saldo'] ?? null;
				$conteo = $inventory[$code][$statusId]['conteo'] ?? null;
				$hasMoved = $saldo !== null && abs($now - $saldo) > self::EPSILON;
				$isNegative = $final < -self::EPSILON;
				if ($hasMoved)
					$moved++;
				if ($isNegative)
					$negative++;

				$adjustedMaterials[$code] = true;
				$lines[] = array(
					'row' => $item['entry']['row'],
					'material_id' => (int)$material->id_mat,
					'code' => (string)$code,
					'name' => $material->description_mat,
					'status_id' => $statusId,
					'status' => $this->statusLabel($statusId),
					'saldo' => $saldo,
					'conteo' => $conteo,
					'adjustment' => $adjustment,
					'system_now' => $now,
					'final' => $final,
					'moved_since' => $hasMoved,
					'negative_after' => $isNegative
				);
			}
		}

		if ($moved > 0)
			$warnings[] = "{$moved} linea(s) tienen movimientos posteriores a la toma (el saldo actual ya no es el de la planilla). Se carga el ajuste tal como esta en la pestana Ajuste.";
		if ($negative > 0)
			$warnings[] = "{$negative} linea(s) quedarian con saldo negativo despues del ajuste (columna Saldo final): hubo salidas posteriores a la toma que superan lo contado. Revisalas antes de cargar.";

		$hash = sha1_file($path);
		return array(
			'file_hash' => $hash,
			'detected_date' => $file['detected_date'],
			'lines' => $lines,
			'materials' => count($adjustedMaterials),
			'unchanged' => count($resolved) - count($adjustedMaterials),
			'moved_since' => $moved,
			'negative_after' => $negative,
			'errors' => $errors,
			'warnings' => $warnings,
			'already_loaded' => $this->findLoaded($hash)
		);
	}

	/**
	 * Crea el movimiento de ajuste (una cabecera tipo 12 con una linea por material y estado, cantidad con signo).
	 *
	 * @param string $entryDate Y-m-d: fecha de la toma
	 * @return int id del movimiento creado (mat_materials_summary.id_msu)
	 * @throws \RuntimeException con un mensaje apto para mostrar al usuario
	 */
	public function commit(string $path, string $entryDate, int $userId, ?string $originalName = null) : int
	{
		$preview = $this->preview($path);
		if (count($preview['errors']) > 0)
			throw new \RuntimeException('El archivo tiene errores; corrigelos antes de cargarlo.');
		if ($preview['already_loaded'] !== null)
			throw new \RuntimeException("Este archivo ya se cargo (movimiento #{$preview['already_loaded']}).");
		if (count($preview['lines']) === 0)
			throw new \RuntimeException('La pestana Ajuste no tiene diferencias: no hay nada que ajustar.');

		$projectId = DB::table('wfl_projects')->where('code_pro', self::PROJECT_CODE)->where('deleted_pro', '!=', 1)->value('id_pro');
		if ($projectId === null)
			throw new \RuntimeException('No existe el proyecto de ajustes ' . self::PROJECT_CODE . '.');

		$date = Carbon::parse($entryDate)->endOfDay()->format('Y-m-d H:i:s');
		$detail = $this->buildDetail($entryDate, $originalName, $preview['file_hash'], $path);
		$hash = $preview['file_hash'];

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

	/**
	 * Fecha de la toma escrita en el titulo ("... REALIZADO EL 20 DE NOVIEMBRE DE 2026") como Y-m-d, o null.
	 */
	public static function parseSpanishDate(string $text) : ?string
	{
		$text = strtoupper(strtr($text, array(
			'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
			'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N'
		)));
		if (!preg_match('/REALIZADO\s+EL\s+(\d{1,2})\s+DE\s+([A-Z]+)\s+DE\s+(\d{4})/', $text, $m))
			return null;
		if (!isset(self::MONTHS[$m[2]]))
			return null;
		$day = (int)$m[1];
		$month = self::MONTHS[$m[2]];
		$year = (int)$m[3];
		return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
	}

	// ------------------------------------------------------------------------------------------------

	/**
	 * Abre el archivo y lee la pestana Ajuste (obligatoria) y, si existe, Inventario.
	 *
	 * @return array{adjustments:array, inventory:array, detected_date:?string}
	 */
	private function readFile(string $path, array &$errors, array &$warnings) : array
	{
		$empty = array('adjustments' => array(), 'inventory' => array(), 'detected_date' => null);

		$reader = IOFactory::createReaderForFile($path);
		$reader->setReadDataOnly(true);
		$spreadsheet = $reader->load($path);

		$adjustSheet = $this->findSheet($spreadsheet, self::ADJUSTMENT_SHEET);
		if ($adjustSheet === null)
		{
			$errors[] = 'El archivo no tiene la pestana "Ajuste", que es obligatoria: de ahi se leen los ajustes que se cargan.';
			return $empty;
		}

		$adjustData = $adjustSheet->toArray(null, true, false, false);
		$detectedDate = null;
		foreach (array_slice($adjustData, 0, 3) as $row)
		{
			foreach ($row as $cell)
			{
				if (is_string($cell) && $detectedDate === null)
					$detectedDate = self::parseSpanishDate($cell);
			}
		}

		$adjustments = $this->parseAdjustSheet($adjustData, $errors);

		$inventory = array();
		$inventorySheet = $this->findSheet($spreadsheet, self::INVENTORY_SHEET);
		if ($inventorySheet !== null)
		{
			try
			{
				$inventory = $this->parseInventorySheet($inventorySheet->toArray(null, true, false, false));
			}
			catch (\Throwable $e)
			{
				$warnings[] = 'No se pudo leer la pestana Inventario para la verificacion cruzada: ' . $e->getMessage();
			}
		}

		return array('adjustments' => $adjustments, 'inventory' => $inventory, 'detected_date' => $detectedDate);
	}

	private function findSheet(Spreadsheet $spreadsheet, string $name) : ?\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
	{
		foreach ($spreadsheet->getSheetNames() as $title)
		{
			if ($this->norm($title) === $name)
				return $spreadsheet->getSheetByName($title);
		}
		return null;
	}

	/** @return array{0:int,1:array<string,int>}|null fila de encabezados y mapa "encabezado normalizado" => columna */
	private function locateHeader(array $data) : ?array
	{
		foreach ($data as $i => $row)
		{
			foreach ($row as $cell)
			{
				if ($this->norm($cell) === 'codigo')
				{
					$cols = array();
					foreach ($row as $c => $label)
						$cols[$this->norm($label)] = $c;
					return array($i, $cols);
				}
			}
		}
		return null;
	}

	/**
	 * Pestana Ajuste => ["codigo" => ['row','name','obs','adjustments' => [statusId => float]]].
	 */
	private function parseAdjustSheet(array $data, array &$errors) : array
	{
		$header = $this->locateHeader($data);
		if ($header === null)
		{
			$errors[] = 'En la pestana "Ajuste" no se encontro la fila de encabezados (una celda con "Codigo").';
			return array();
		}
		list($headerIndex, $cols) = $header;

		$statusCols = array();
		foreach (self::STATUS_COLUMNS as $suffix => $statusId)
		{
			if (!isset($cols['ajuste ' . $suffix]))
			{
				$errors[] = 'En la pestana "Ajuste" falta la columna "Ajuste ' . strtoupper($suffix) . '".';
				continue;
			}
			$statusCols[$statusId] = $cols['ajuste ' . $suffix];
		}
		if (count($statusCols) < count(self::STATUS_COLUMNS))
			return array();

		$nameCol = $cols['nombre del material'] ?? null;
		$obsCol = null;
		foreach ($cols as $label => $c)
		{
			if (strpos((string)$label, 'observaciones') === 0)
				$obsCol = $c;
		}

		$entries = array();
		for ($i = $headerIndex + 1; $i < count($data); $i++)
		{
			$row = $data[$i];
			$excelRow = $i + 1;
			$code = $this->normalizeCode($row[$cols['codigo']] ?? null);
			if ($code === '')
				continue;
			if (isset($entries[$code]))
			{
				$errors[] = "Fila {$excelRow}: el codigo {$code} esta repetido (primera vez en la fila {$entries[$code]['row']}).";
				continue;
			}

			$adjustments = array();
			foreach ($statusCols as $statusId => $col)
			{
				$value = $this->parseNumber($row[$col] ?? null, $ok);
				if (!$ok)
				{
					$errors[] = "Fila {$excelRow}: valor no numerico en Ajuste " . $this->statusLabel($statusId) . " (codigo {$code}): " . $this->printable($row[$col] ?? null);
					continue;
				}
				$adjustments[$statusId] = $value ?? 0.0;
			}

			$entries[$code] = array(
				'row' => $excelRow,
				'name' => $nameCol !== null ? trim((string)($row[$nameCol] ?? '')) : '',
				'obs' => $obsCol !== null ? trim((string)($row[$obsCol] ?? '')) : '',
				'adjustments' => $adjustments
			);
		}

		if (count($entries) === 0)
			$errors[] = 'La pestana "Ajuste" no tiene filas de materiales.';
		return $entries;
	}

	/**
	 * Pestana Inventario (solo verificacion) => ["codigo" => [statusId => ['saldo' => float, 'conteo' => ?float]]].
	 * Lo ilegible se ignora: aqui no se valida nada.
	 */
	private function parseInventorySheet(array $data) : array
	{
		$header = $this->locateHeader($data);
		if ($header === null)
			return array();
		list($headerIndex, $cols) = $header;

		$pairs = array();
		foreach (self::STATUS_COLUMNS as $suffix => $statusId)
		{
			if (isset($cols['saldo ' . $suffix], $cols['conteo ' . $suffix]))
				$pairs[$statusId] = array($cols['saldo ' . $suffix], $cols['conteo ' . $suffix]);
		}

		$inventory = array();
		for ($i = $headerIndex + 1; $i < count($data); $i++)
		{
			$code = $this->normalizeCode($data[$i][$cols['codigo']] ?? null);
			if ($code === '')
				continue;
			foreach ($pairs as $statusId => list($sCol, $nCol))
			{
				$saldo = $this->parseNumber($data[$i][$sCol] ?? null, $okS);
				$conteo = $this->parseNumber($data[$i][$nCol] ?? null, $okN);
				$inventory[$code][$statusId] = array(
					'saldo' => ($okS && $saldo !== null) ? $saldo : 0.0,
					'conteo' => $okN ? $conteo : null
				);
			}
		}
		return $inventory;
	}

	/**
	 * Compara lo que dice "Ajuste" con conteo - saldo de "Inventario". Solo avisa: un ajuste escrito a mano es valido.
	 */
	private function crossCheck(array $entries, array $inventory, array &$warnings) : void
	{
		foreach ($entries as $code => $entry)
		{
			if (!isset($inventory[$code]))
			{
				$warnings[] = "Fila {$entry['row']}: el codigo {$code} esta en la pestana Ajuste pero no en Inventario.";
				continue;
			}
			foreach ($entry['adjustments'] as $statusId => $adjustment)
			{
				$conteo = $inventory[$code][$statusId]['conteo'] ?? null;
				if ($conteo === null)
					continue;
				$expected = round($conteo - $inventory[$code][$statusId]['saldo'], 2);
				if (abs($adjustment - $expected) > self::EPSILON)
				{
					$warnings[] = "Fila {$entry['row']}: codigo {$code} " . $this->statusLabel($statusId)
						. ": la pestana Ajuste dice {$adjustment} pero conteo - saldo en Inventario da {$expected}. Se carga lo de Ajuste.";
				}
			}
		}
		foreach ($inventory as $code => $_)
		{
			if (!isset($entries[$code]))
				$warnings[] = "El codigo {$code} esta en la pestana Inventario pero no en Ajuste: no se ajusta.";
		}
	}

	private function buildDetail(string $entryDate, ?string $originalName, string $hash, string $path) : string
	{
		$text = 'Toma de inventario del ' . Carbon::parse($entryDate)->format('d/m/Y');
		if ($originalName)
			$text .= ' - ' . $originalName;
		$text .= " [sha1:{$hash}]";

		$errors = array();
		$warnings = array();
		$file = $this->readFile($path, $errors, $warnings);
		foreach ($file['adjustments'] as $code => $entry)
		{
			if ($entry['obs'] !== '')
				$text .= "\nObs. {$code}: {$entry['obs']}";
		}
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

	private function statusLabel(int $statusId) : string
	{
		$suffix = array_search($statusId, self::STATUS_COLUMNS, true);
		return $suffix === false ? (string)$statusId : strtoupper($suffix);
	}

	/** "ABC  X" y "abc x" se consideran iguales */
	private function squash(string $text) : string
	{
		return Str::lower(preg_replace('/\s+/', ' ', trim($text)));
	}

	/** texto en minusculas, sin tildes y sin espacios repetidos */
	private function norm($value) : string
	{
		return $this->squash(Str::ascii((string)$value));
	}

	private function printable($value) : string
	{
		return mb_substr(trim((string)$value), 0, 40);
	}

	/** 1, 1.0 y "1" dan "1"; vacio da "" */
	private function normalizeCode($value) : string
	{
		if ($value === null)
			return '';
		if (is_float($value) && floor($value) == $value)
			return (string)(int)$value;
		return trim((string)$value);
	}

	/** null si esta vacio; $ok = false si no es un numero ("13,5" se acepta) */
	private function parseNumber($value, &$ok) : ?float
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
}