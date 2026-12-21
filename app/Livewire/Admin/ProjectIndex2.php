<?php

namespace App\Livewire\Admin;

use App\Models\ProjectStatus;
use App\Models\User;
use App\Models\Workflow;
use App\Settings\StatusManagementSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithPagination;

class ProjectIndex2 extends Component
{
    use WithPagination;

    // Proyecto donde se cargan los ajustes de inventario: no es un proyecto real.
    const ADJUSTMENT_PROJECT_CODE = 'zz.99.9999';

    // Tipos de movimiento de salida hacia el constructor (lista de entrega, afectan el stock).
    const DELIVERY_TYPES = [4, 17];

    // Columnas que el usuario puede mostrar u ocultar. "Código" y las acciones siempre se ven.
    const COLUMNS = [
        'entry_date'  => ['label' => 'Ingreso en sistema',     'group' => 'base'],
        'status_date' => ['label' => 'Ingreso en estado',      'group' => 'base'],
        'system'      => ['label' => 'Sistema',                'group' => 'base'],
        'distance'    => ['label' => 'Distancia y puntos',     'group' => 'base'],
        'fiscal'      => ['label' => 'Fiscal de CRE',          'group' => 'base'],
        'address'     => ['label' => 'Dirección',              'group' => 'base'],
        'budget'      => ['label' => 'Importe',                'group' => 'base'],
        'loaded'      => ['label' => 'Cargado (reserva)',      'group' => 'almacen'],
        'pickup'      => ['label' => 'Retirado de CRE',        'group' => 'almacen'],
        'delivered'   => ['label' => 'Entregado a constructor', 'group' => 'almacen'],
        'built'       => ['label' => 'Construido',             'group' => 'almacen'],
        'conciliated' => ['label' => 'Conciliado',             'group' => 'almacen'],
    ];

    const TRACKING_KEYS = ['loaded', 'pickup', 'delivered', 'built', 'conciliated'];

    public $projectCode;
    public $sort = 'entry_date_pro';
    public $direction = 'desc';
    public $hiddenStatus;
    public $statusList;
    public $statusSelected;
    public $workAreaSelected;
    public $loadedSelected;
    public $fiscalList;
    public $fiscalSelected;
    public $enableManualApprovementForConciliations;

    // Por defecto solo las columnas originales; las de seguimiento de almacén quedan ocultas.
    #[Session(key: 'project-index2.visible-columns')]
    public array $visibleColumns = [
        'entry_date', 'status_date', 'system', 'distance', 'fiscal', 'address', 'budget',
    ];

    protected $queryString = [
        'projectCode' => ['except' => '', 'as' => 'proyecto'],
        'statusSelected' => ['except' => '', 'as' => 'estado'],
        'workAreaSelected' => ['except' => '', 'as' => 'area'],
        'loadedSelected' => ['except' => '', 'as' => 'reserva'],
        'fiscalSelected' => ['except' => '', 'as' => 'fiscal']
    ];

    protected $listeners = [
        'refreshProjectIndex' => 'render'
    ];

    public function mount()
    {
        $this->enableManualApprovementForConciliations = app(StatusManagementSettings::class)->enable_manual_approvement_for_conciliations;
        $this->hiddenStatus = [
            'schedule',
            'approvement'
        ];
        $this->statusList = ProjectStatus::whereNotIn('keyword_pst', $this->hiddenStatus)->get();
        $this->fiscalList = User::role('Fiscal')->get();
    }


    public function updating($attribute)
    {
        $toValidate = ['projectCode', 'statusSelected', 'workAreaSelected', 'loadedSelected'];
        if (array_search($attribute, $toValidate) !== FALSE)
        {
            $this->resetPage();
        }
    }

    public function render()
    {
        // Solo claves conocidas, por si el cliente manda algo raro.
        $cols = array_fill_keys(
            array_intersect($this->visibleColumns, array_keys(self::COLUMNS)),
            true
        );

        $query = Workflow::query()
            ->where('code_pro', '!=', self::ADJUSTMENT_PROJECT_CODE)
            ->when($this->projectCode, function (Builder $query, $projectCode) {
                $query->where('code_pro', 'like', '%' . $projectCode . '%');
            })
            ->when($this->statusSelected, function (Builder $query, $statusSelected) {
                $query->where('project_status_id', $statusSelected);
            })
            ->when($this->workAreaSelected, function (Builder $query, $workAreaSelected) {
                $query->where('work_area_pro', $workAreaSelected);
            })
            ->when($this->loadedSelected === 'si', function (Builder $query) {
                $query->whereNotNull('approved_reservation_number')
                    ->where('approved_reservation_number', '!=', '');
            })
            ->when($this->loadedSelected === 'no', function (Builder $query) {
                $query->where(function (Builder $w) {
                    $w->whereNull('approved_reservation_number')
                        ->orWhere('approved_reservation_number', '');
                });
            });

        // "Entregado a constructor" no está en la tabla workflows: se calcula
        // solo cuando la columna es visible, y solo para los 10 proyectos de la página.
        if (isset($cols['delivered']))
        {
            $deliveries = DB::table('mat_materials_summary as ms')
                ->join('mat_projects_materials as pm', 'pm.materials_summary_id_prm', '=', 'ms.id_msu')
                ->whereColumn('ms.project_id_msu', (new Workflow)->getTable() . '.id_pro')
                ->whereIn('ms.summary_type_id_msu', self::DELIVERY_TYPES);
            $this->notDeleted($deliveries, 'ms.deleted_msu');
            $this->notDeleted($deliveries, 'pm.deleted_prm');

            $query->addSelect([
                'delivered_qty'      => (clone $deliveries)->selectRaw('COALESCE(SUM(pm.quantity_prm), 0)'),
                'last_delivery_date' => (clone $deliveries)->selectRaw('MAX(ms.entry_date_msu)'),
            ]);
        }

        $projects = $query
            ->orderBy($this->sort, $this->direction)
            ->orderBy('id_pro', $this->direction)
            ->paginate(10);

        $tracking = [];
        if (array_intersect_key($cols, array_flip(self::TRACKING_KEYS)))
        {
            foreach ($projects as $project)
            {
                $tracking[$project->id_pro] = $this->buildTracking($project);
            }
        }

        return view('livewire.admin.project-index2', [
            'projects' => $projects,
            'tracking' => $tracking,
            'cols'     => $cols,
            'columns'  => self::COLUMNS,
        ]);
    }

    /**
     * Estado de cada hito del proyecto para Almacén.
     * Cada hito devuelve: label, class (badge) y detail (texto pequeño o null).
     */
    protected function buildTracking(Workflow $p): array
    {
        $attrs = $p->getAttributes();

        // Cargado: ya hay reserva => CRE ya cargó la lista de materiales que se compromete a entregar.
        $loaded = filled($p->approved_reservation_number);

        // Retirado de CRE
        $picked  = (float) $p->quantity_picked_up_from_cre;
        $pending = (float) $p->pending_material_in_cre;
        $total   = (float) $p->quantity_materials_assigned;
        if ($total <= 0)
        {
            $total = $picked + $pending;
        }
        $amounts = number_format($picked, 2, '.', ',') . ' / ' . number_format($total, 2, '.', ',');

        if ($picked <= 0)
        {
            $pickup = ['label' => 'Sin retirar', 'class' => 'bg-label-secondary', 'detail' => null];
        }
        elseif ($pending <= 0)
        {
            $pickup = ['label' => 'Retirado', 'class' => 'bg-label-success', 'detail' => $amounts];
        }
        else
        {
            $pickup = ['label' => 'Parcial', 'class' => 'bg-label-warning', 'detail' => $amounts];
        }

        // Entregado a constructor (calculado en render())
        $deliveredQty = (float) ($attrs['delivered_qty'] ?? 0);
        if ($deliveredQty > 0)
        {
            $last = !empty($attrs['last_delivery_date']) ? \Carbon\Carbon::parse($attrs['last_delivery_date'])->format('d/m/Y') : null;
            $delivered = [
                'label'  => 'Entregado',
                'class'  => 'bg-label-success',
                'detail' => number_format($deliveredQty, 2, '.', ',') . ($last ? ' · ' . $last : ''),
            ];
        }
        else
        {
            $delivered = ['label' => 'Sin entregar', 'class' => 'bg-label-secondary', 'detail' => null];
        }

        // Construido
        if ($p->completed_date)
        {
            $built = ['label' => 'Construido', 'class' => 'bg-label-success', 'detail' => $p->completed_date->format('d/m/Y')];
        }
        elseif ($p->in_progress_date)
        {
            $built = ['label' => 'En construcción', 'class' => 'bg-label-info', 'detail' => $p->in_progress_date->format('d/m/Y')];
        }
        else
        {
            $built = ['label' => 'Pendiente', 'class' => 'bg-label-secondary', 'detail' => null];
        }

        // Conciliado
        if ($p->conciliation_shipment_date)
        {
            $conciliated = ['label' => 'Conciliado', 'class' => 'bg-label-success', 'detail' => $p->conciliation_shipment_date->format('d/m/Y')];
        }
        elseif ($p->conciliation_reception_date)
        {
            $conciliated = ['label' => 'En conciliación', 'class' => 'bg-label-warning', 'detail' => $p->conciliation_reception_date->format('d/m/Y')];
        }
        else
        {
            $conciliated = ['label' => 'Pendiente', 'class' => 'bg-label-secondary', 'detail' => null];
        }

        return [
            'loaded' => $loaded
                ? ['label' => 'Cargado', 'class' => 'bg-label-success', 'detail' => 'Reserva ' . $p->approved_reservation_number]
                : ['label' => 'No cargado', 'class' => 'bg-label-warning', 'detail' => null],
            'pickup'      => $pickup,
            'delivered'   => $delivered,
            'built'       => $built,
            'conciliated' => $conciliated,
        ];
    }

    /**
     * Excluye registros borrados. Acepta que la columna sea flag (0/1) o fecha (NULL = activo).
     */
    protected function notDeleted($query, string $column): void
    {
        $query->where(function ($w) use ($column) {
            $w->whereNull($column)->orWhere($column, 0);
        });
    }
}