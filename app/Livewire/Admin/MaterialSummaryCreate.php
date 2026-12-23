<?php

namespace App\Livewire\Admin;

use App\CustomLibraries\MaterialSummaryPaginationHandler;
use App\CustomLibraries\WarehouseStock;
use App\Models\Material;
use App\Models\MaterialSummary;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\SummaryType;
use App\Warehouse\MovementRejectedException;
use App\Warehouse\MovementType;
use App\Warehouse\Quantity;
use App\Warehouse\RegisterWarehouseMovement;
use App\Warehouse\StockSnapshot;
use DateTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Warehouse movement and request form. MovementValidator enforces business rules,
 * while RegisterWarehouseMovement persists the movement.
 */
class MaterialSummaryCreate extends Component
{
    public array $movementTypes = [];     // ID => name
    public $movementTypeSelected;
    public string $requestId = '';
    public string $entryDate = '';        // d-m-Y (flatpickr)
    public string $projectCode = '';
    public ?int $projectId = null;
    public string $projectLabel = '';
    public string $reservationNumber = '';
    public array $reservationOptions = [];
    #[Validate(as: 'fiscal')]
    public $fiscalId = null;
    #[Validate(as: 'constructor')]
    public $builderId = null;
    public array $lines = [];
    public string $materialSearch = '';
    public bool $allowEmpty = false;
    public array $stockRows = [];         // Display only; stock is reloaded before saving.
    public array $movementErrors = [];    // Errors returned by MovementValidator.
    private bool $loadingRequest = false;

    private const SLIM_COLUMNS = [
        'material_id', 'material_code', 'material_description', 'status_id_prm',
        'quantity_assigned_materials', 'quantity_picked_up_from_cre', 'pending_material_in_cre',
        'quantity_materials_delivered_to_builder', 'quantity_in_warehouse',
    ];

    public function mount()
    {
        $this->movementTypes = SummaryType::whereIn('id_mqt', MovementType::ENABLED)
            ->where('deleted_mqt', '!=', 1)
            ->orderBy('id_mqt')
            ->pluck('name_mqt', 'id_mqt')
            ->all();
        $this->movementTypeSelected = MovementType::PICKED_UP_FROM_CRE;
        $this->entryDate = date('d-m-Y H:i');
    }

    public function render()
    {
        return view('livewire.admin.material-summary-create');
    }

    public function rules(): array
    {
        $typeId = (int) $this->movementTypeSelected;
        $allowedStatusIds = ProjectStatus::whereIn('keyword_pst', MovementType::projectStatusKeywords($typeId))
            ->select('id_pst');
        return [
            'movementTypeSelected' => ['required', 'integer', Rule::in(MovementType::ENABLED)],
            'entryDate' => ['required', 'date_format:d-m-Y H:i'],
            'projectCode' => [
                'required', 'string', 'max:100',
                Rule::exists('wfl_projects', 'code_pro')->where(fn ($query) =>
                    $query->where('deleted_pro', '!=', 1)->whereIn('status_pro', $allowedStatusIds)
                ),
            ],
            'reservationNumber' => [
                Rule::requiredIf(MovementType::requiresReservation($typeId)),
                'nullable', 'string', 'max:100',
            ],
            'fiscalId' => [
                Rule::requiredIf(MovementType::requiresBuilderAndFiscal($typeId)), 'nullable', 'integer',
                Rule::exists('sec_users', 'id_usr')->where(fn ($query) => $query
                    ->where('deleted_usr', '!=', 1)
                    ->whereExists(fn ($roleQuery) => $roleQuery->select(DB::raw(1))
                        ->from('sec_userroles')
                        ->whereColumn('sec_userroles.userid_uro', 'sec_users.id_usr')
                        ->where('sec_userroles.roleid_uro', 8)
                        ->where('sec_userroles.deleted_uro', '!=', 1)
                    )
                ),
            ],
            'builderId' => [
                Rule::requiredIf(MovementType::requiresBuilderAndFiscal($typeId)), 'nullable', 'integer',
                Rule::exists('sec_users', 'id_usr')->where(fn ($query) => $query
                    ->where('deleted_usr', '!=', 1)
                    ->whereExists(fn ($roleQuery) => $roleQuery->select(DB::raw(1))
                        ->from('sec_userroles')
                        ->whereColumn('sec_userroles.userid_uro', 'sec_users.id_usr')
                        ->where('sec_userroles.roleid_uro', 9)
                        ->where('sec_userroles.deleted_uro', '!=', 1)
                    )
                ),
            ],
            'requestId' => [
                Rule::requiredIf($this->loadingRequest),
                'nullable', 'integer',
                Rule::exists('mat_materials_summary', 'id_msu')->where(fn ($query) =>
                    $query->where('deleted_msu', '!=', 1)
                        ->whereIn('summary_type_id_msu', [MovementType::REQUEST_MATERIALS, MovementType::REQUEST_LOAN])
                ),
            ],
            'lines' => ['array'],
            'lines.*.material_id' => [
                'required', 'integer',
                Rule::exists('mat_materials', 'id_mat')->where(fn ($query) => $query->where('deleted_mat', '!=', 1)),
            ],
            'lines.*.status' => ['required', 'integer', Rule::in([1, 2, 3, 4])],
            'lines.*.tension' => ['required', 'integer', Rule::in([1, 2, 3, 4])],
            'lines.*.quantity' => ['nullable', function ($attribute, $value, $fail) {
                if (Quantity::parse($value) === null) {
                    $fail('La cantidad debe ser un número positivo con hasta 2 decimales.');
                }
            }],
            'lines.*.detail' => ['nullable', 'string', 'max:1000'],
            'allowEmpty' => ['boolean'],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'movementTypeSelected' => 'tipo de movimiento',
            'entryDate' => 'fecha',
            'projectCode' => 'proyecto',
            'reservationNumber' => 'número de reserva',
            'requestId' => 'solicitud',
            'lines.*.material_id' => 'material',
            'lines.*.status' => 'estado',
            'lines.*.tension' => 'tensión',
            'lines.*.quantity' => 'cantidad',
            'lines.*.detail' => 'detalle',
        ];
    }

    public function messages(): array
    {
        return [
            'movementTypeSelected.required' => 'Seleccione un tipo de movimiento válido.',
            'projectCode.required' => 'Debe especificar un proyecto.',
            'projectCode.exists' => 'El proyecto no existe o su estado no permite este movimiento.',
            'entryDate.date_format' => 'La fecha debe tener el formato día-mes-año hora:minuto.',
            'reservationNumber.required' => 'Seleccione un número de reserva.',
            'fiscalId.required' => 'Debe seleccionar el fiscal.',
            'builderId.required' => 'Debe seleccionar el constructor.',
            'requestId.exists' => 'La solicitud no existe o no es válida.',
        ];
    }

    // ------------------------------------------------------------------ Catalogs

    #[Computed]
    public function fiscals()
    {
        return $this->usersWithRole(8);
    }

    #[Computed]
    public function builders()
    {
        return $this->usersWithRole(9);
    }

    private function usersWithRole(int $roleId)
    {
        return DB::table('sec_users as u')
            ->join('sec_userroles as r', 'r.userid_uro', '=', 'u.id_usr')
            ->where('r.roleid_uro', $roleId)
            ->where('r.deleted_uro', '!=', 1)
            ->where('u.deleted_usr', '!=', 1)
            ->orderBy('u.firstname_usr')
            ->selectRaw("u.id_usr as id, concat(u.firstname_usr, ' ', u.lastname_usr) as name")
            ->distinct()
            ->get();
    }

    #[Computed]
    public function needsBuilderAndFiscal(): bool
    {
        return MovementType::requiresBuilderAndFiscal((int)$this->movementTypeSelected);
    }

    #[Computed]
    public function needsReservation(): bool
    {
        return MovementType::requiresReservation((int)$this->movementTypeSelected);
    }

    #[Computed]
    public function stock(): StockSnapshot
    {
        return StockSnapshot::fromRows($this->stockRows);
    }

    #[Computed]
    public function generalWarehouseBalances(): array
    {
        $materialIds = array_values(array_unique(array_map(
            fn ($line) => (int)$line['material_id'],
            $this->lines
        )));

        return WarehouseStock::balances($materialIds);
    }

    #[Computed]
    public function materialResults()
    {
        $term = trim($this->materialSearch);
        if (mb_strlen($term) < 2)
            return collect();

        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
        return Material::where('deleted_mat', '!=', 1)
            ->where(function ($q) use ($like) {
                $q->whereRaw("code_mat like ? escape '!'", [$like])
                  ->orWhereRaw("description_mat like ? escape '!'", [$like]);
            })
            ->orderBy('code_mat')
            ->limit(15)
            ->get(['id_mat', 'code_mat', 'description_mat']);
    }

    /** Returns display quantities for a line from the project's stock snapshot. */
    public function lineInfo(array $line): array
    {
        $material = (int)$line['material_id'];
        $status = (int)$line['status'];

        $row = null;
        foreach ($this->stockRows as $candidate)
        {
            if ((int)$candidate['material_id'] === $material && (int)$candidate['status_id_prm'] === $status)
            {
                $row = $candidate;
                break;
            }
        }

        return [
            'assigned' => $row['quantity_assigned_materials'] ?? 0,
            'picked' => $row['quantity_picked_up_from_cre'] ?? 0,
            'pending' => Quantity::format($this->stock()->pending($material)),
            'delivered' => $row['quantity_materials_delivered_to_builder'] ?? 0,
            'available' => Quantity::format($this->stock()->available($material, 0, $status)),
            'general_warehouse' => $this->generalWarehouseBalances[WarehouseStock::key($material, $status)] ?? 0,
        ];
    }

    // ------------------------------------------------------------------ Form events

    public function updatedMovementTypeSelected()
    {
        $this->resetLinesAndErrors();
        $this->requestId = '';
        if ($this->projectId)
        {
            // The allowed project status depends on the movement type.
            $this->resolveProject();
        }
        $this->reservationNumber = '';
        $this->loadStock();
    }

    public function updatedProjectCode()
    {
        $this->resetLinesAndErrors();
        $this->requestId = '';
        $this->resolveProject();
    }

    public function selectProject(?int $projectId): void
    {
        $this->resetLinesAndErrors();
        $this->requestId = '';
        $this->reservationNumber = '';

        if ($projectId === null)
        {
            $this->projectCode = '';
            $this->resolveProject();
            $this->dispatch('project-selection-cleared');
            return;
        }

        $project = Project::where('deleted_pro', '!=', 1)->find($projectId);
        $this->projectCode = (string)($project->code_pro ?? '');
        $this->resolveProject();
    }

    public function updatedReservationNumber()
    {
        // Pending quantities for types 3 and 8 depend on the selected reservation.
        $this->validateOnly('reservationNumber');
        $this->loadStock();
    }

    public function resolveProject()
    {
        $this->projectId = null;
        $this->projectLabel = '';
        $this->reservationOptions = [];
        $this->stockRows = [];
        $this->validateOnly('projectCode');

        $code = trim($this->projectCode);
        if ($code === '')
            return;

        $project = Project::where('code_pro', $code)->where('deleted_pro', '!=', 1)->first();
        if (!$project)
            return;

        $allowedStatusIds = ProjectStatus::whereIn('keyword_pst', MovementType::projectStatusKeywords((int)$this->movementTypeSelected))
            ->pluck('id_pst')
            ->all();
        if (!in_array((int)$project->status_pro, $allowedStatusIds, true))
            return;

        $this->projectId = (int)$project->id_pro;
        $this->projectLabel = $project->code_pro;
        $this->dispatch('project-selected', projectId: $this->projectId, projectCode: $this->projectLabel);
        $this->reservationOptions = MaterialSummary::where('project_id_msu', $this->projectId)
            ->whereIn('summary_type_id_msu', [1, 2])
            ->where('deleted_msu', '!=', 1)
            ->whereNotNull('reservation_number_msu')
            ->where('reservation_number_msu', '!=', '')
            ->distinct()
            ->orderBy('reservation_number_msu')
            ->pluck('reservation_number_msu')
            ->all();
        $this->loadStock();
    }

    private function loadStock()
    {
        unset($this->stock);
        $this->stockRows = [];
        if (!$this->projectId)
            return;

        $rows = RegisterWarehouseMovement::stockRows($this->projectId, (int)$this->movementTypeSelected, $this->reservationNumber);
        $this->stockRows = array_map(function ($row) {
            return array_intersect_key((array)$row, array_flip(self::SLIM_COLUMNS));
        }, $rows);
    }

    private function resetLinesAndErrors()
    {
        $this->lines = [];
        $this->movementErrors = [];
        $this->resetErrorBag();
    }

    // ------------------------------------------------------------------ Lines

    public function addMaterial(int $materialId)
    {
        $this->validateOnly('projectCode');
        if (!$this->projectId)
            return;

        $material = Material::where('deleted_mat', '!=', 1)->find($materialId);
        if ($material)
        {
            $this->lines[] = $this->newLine($material->id_mat, $material->code_mat, $material->description_mat, 4, 1);
        }
        $this->materialSearch = '';
    }

    public function removeLine(int $index)
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        $this->movementErrors = [];
    }

    public function clearLines()
    {
        $this->resetLinesAndErrors();
    }

    /** Fills the table with materials available for the selected movement type. */
    public function showAll()
    {
        $this->validateOnly('projectCode');
        if ($this->needsReservation)
            $this->validateOnly('reservationNumber');
        if (!$this->projectId)
            return;
        if ($this->needsReservation && $this->reservationNumber === '')
            return;

        $type = (int)$this->movementTypeSelected;
        $lines = [];
        $seenMaterials = [];
        foreach ($this->stockRows as $row)
        {
            $material = (int)$row['material_id'];
            // Stock is not split by tension; use "Undefined" as the line's reference value.
            $tension = MaterialSummaryPaginationHandler::UNDEFINED_ID;
            $status = (int)$row['status_id_prm'];

            switch ($type)
            {
                case MovementType::PICKED_UP_FROM_CRE:
                case MovementType::REQUEST_LOAN:
                    // Add one line per material with a pending quantity, defaulting to New.
                    if (Quantity::fromDb($row['pending_material_in_cre']) > 0 && !isset($seenMaterials[$material]))
                    {
                        $seenMaterials[$material] = true;
                        $lines[] = $this->newLine($material, $row['material_code'], $row['material_description'], $tension, 1);
                    }
                    break;

                case MovementType::BUILDER_RETURNS:
                    // Add delivered materials; materials removed from the site can be added with search.
                    if (Quantity::fromDb($row['quantity_materials_delivered_to_builder']) > 0)
                        $lines[] = $this->newLine($material, $row['material_code'], $row['material_description'], $tension, 1);
                    break;

                case MovementType::DELIVERED_TO_BUILDER:
                case MovementType::DELIVERED_TO_BUILDER_LOAN:
                    //Show all materials assigned to the project, even if the available balance is zero; physical availability is validated when saving.
                    if (Quantity::fromDb($row['quantity_assigned_materials']) > 0)
                        $lines[] = $this->newLine($material, $row['material_code'], $row['material_description'], $tension, $status);
                    break;

                default:
                    // Outputs and requests add one line per row with available stock.
                    if (Quantity::fromDb($row['quantity_in_warehouse']) > 0)
                        $lines[] = $this->newLine($material, $row['material_code'], $row['material_description'], $tension, $status);
            }
        }
        $this->lines = $lines;
        $this->movementErrors = [];
    }

    /** Sets the maximum quantity allowed by the movement rules. */
    public function useMax(int $index)
    {
        if (!isset($this->lines[$index]))
            return;

        $line = $this->lines[$index];
        $material = (int)$line['material_id'];
        $tension = (int)$line['tension'];
        $status = (int)$line['status'];
        $type = (int)$this->movementTypeSelected;
        $stock = $this->stock();

        $used = 0; // Quantity already used by other lines with the same limit.
        foreach ($this->lines as $i => $other)
        {
            if ($i === $index)
                continue;
            $sameMaterial = (int)$other['material_id'] === $material;
            $sameRow = $sameMaterial && (int)$other['status'] === $status;
            $cents = Quantity::parse($other['quantity']) ?? 0;

            switch ($type)
            {
                case MovementType::PICKED_UP_FROM_CRE:
                case MovementType::REQUEST_LOAN:
                    if ($sameMaterial) $used += $cents;
                    break;
                case MovementType::BUILDER_RETURNS:
                    if ($sameMaterial && (int)$other['status'] === 1) $used += $cents;
                    break;
                default:
                    if ($sameRow) $used += $cents;
            }
        }

        switch ($type)
        {
            case MovementType::PICKED_UP_FROM_CRE:
            case MovementType::REQUEST_LOAN:
                $max = $stock->pending($material) - $used;
                break;
            case MovementType::BUILDER_RETURNS:
                if ($status !== 1)
                    return; // No limit applies.
                $max = $stock->deliveredNewNet($material) - $used;
                break;
            case MovementType::DELIVERED_TO_BUILDER:
            case MovementType::DELIVERED_TO_BUILDER_LOAN:
            case MovementType::DELIVERED_TO_CRE:
                $balance = $this->generalWarehouseBalances[WarehouseStock::key($material, $status)] ?? 0;
                $max = Quantity::fromDb($balance) - $used;
                break;
            default:
                $max = $stock->available($material, $tension, $status) - $used;
        }

        $this->lines[$index]['quantity'] = Quantity::format(max(0, $max));
    }

    private function newLine(int $materialId, string $code, ?string $description, int $tension, int $status, $quantity = ''): array
    {
        return [
            'uid' => uniqid('l', true),
            'material_id' => $materialId,
            'code' => $code,
            'description' => (string)$description,
            'tension' => $tension,
            'status' => $status,
            'quantity' => $quantity,
            'detail' => '',
        ];
    }

    // ------------------------------------------------------------------ Source request

    public function loadRequest()
    {
        $this->loadingRequest = true;
        try {
            $this->validateOnly('requestId');
        } finally {
            $this->loadingRequest = false;
        }
        $this->resetLinesAndErrors();
        $request = app(RegisterWarehouseMovement::class)->loadRequest((int)$this->requestId);
        if (!$request)
            return;

        // Map each request type to its corresponding delivery type.
        $deliveryType = [MovementType::REQUEST_MATERIALS => MovementType::DELIVERED_TO_BUILDER, MovementType::REQUEST_LOAN => MovementType::DELIVERED_TO_BUILDER_LOAN][$request['type_id']] ?? null;
        if ($deliveryType === null)
            return;

        $summary = MaterialSummary::find($request['id']);
        $project = Project::find($request['project_id']);
        $this->movementTypeSelected = $deliveryType;
        $this->projectCode = (string)($project->code_pro ?? '');
        $this->fiscalId = $summary->fiscal_responsible_msu;
        $this->builderId = $summary->builder_responsible_msu;
        $this->resolveProject();

        $descriptions = Material::whereIn('id_mat', array_column($request['lines'], 'material_id'))->get()->keyBy('id_mat');
        foreach ($request['lines'] as $line)
        {
            $material = $descriptions->get($line['material_id']);
            $this->lines[] = $this->newLine(
                $line['material_id'],
                (string)($material->code_mat ?? $line['material_id']),
                $material->description_mat ?? '',
                $line['tension'],
                $line['status'],
                Quantity::format(Quantity::fromDb($line['quantity']))
            );
        }
    }

    // ------------------------------------------------------------------ Save

    public function save()
    {
        $this->authorizeMovement();
        $this->validate();
        $this->movementErrors = [];

        $projectId = (int) Project::where('code_pro', $this->projectCode)
            ->where('deleted_pro', '!=', 1)
            ->value('id_pro');
        $this->projectId = $projectId;

        $entryDate = $this->entryDateForDb();

        $header = [
            'type_id' => (int)$this->movementTypeSelected,
            'project_id' => $projectId,
            'builder_id' => $this->builderId ? (int)$this->builderId : null,
            'fiscal_id' => $this->fiscalId ? (int)$this->fiscalId : null,
            'reservation_number' => $this->reservationNumber,
            'entry_date' => $entryDate,
            'allow_empty' => $this->allowEmpty,
        ];
        $lines = array_map(fn ($l) => [
            'material_id' => $l['material_id'],
            'material_code' => $l['code'],
            'tension' => $l['tension'],
            'status' => $l['status'],
            'quantity' => $l['quantity'],
            'detail' => $l['detail'] ?? null,
        ], array_values($this->lines));

        try
        {
            $summary = app(RegisterWarehouseMovement::class)->execute(
                $header,
                $lines,
                auth()->id(),
                $this->requestId !== '' ? (int)$this->requestId : null
            );
        }
        catch (MovementRejectedException $e)
        {
            $this->movementErrors = $e->errors();
            return;
        }

        $message = 'El movimiento se registro correctamente. Codigo: ' . $summary->getKey();
        session()->flash('success', $message);
        $this->dispatch('movement-saved', url: route('admin.materials-summary.movement-pdf', $summary->getKey()));
        return redirect()->route('admin.materials-summary.index');
    }

    /** Authorization hook for the movement policy. */
    protected function authorizeMovement(): void
    {
        // $this->authorize('create', MaterialSummary::class);
    }

    /** Converts d-m-Y (flatpickr) to Y-m-d. */
    private function entryDateForDb(): string
    {
        $date = DateTime::createFromFormat('d-m-Y H:i', $this->entryDate);
        if (!$date || $date->format('d-m-Y H:i') !== $this->entryDate)
            return '';
        return $date->format('Y-m-d H:i:s');
    }

}
