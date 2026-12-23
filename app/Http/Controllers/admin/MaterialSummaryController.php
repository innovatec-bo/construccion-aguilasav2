<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\MaterialSummary;
use App\Models\Project;
use App\Models\ProjectMaterial;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class MaterialSummaryController extends Controller
{
    public function movementPdf(MaterialSummary $materialsSummary)
    {
        abort_if((int)$materialsSummary->deleted_msu === 1, 404);
        $materialsSummary->load(['project', 'summaryType', 'fiscal', 'builder']);
        $lines = ProjectMaterial::query()
            ->join('mat_materials as m', 'm.id_mat', '=', 'mat_projects_materials.material_id_prm')
            ->where('materials_summary_id_prm', $materialsSummary->getKey())
            ->where('deleted_prm', '!=', 1)
            ->orderBy('m.code_mat')
            ->get(['m.code_mat', 'm.description_mat', 'mat_projects_materials.quantity_prm', 'mat_projects_materials.status_id_prm', 'mat_projects_materials.tension_id_prm']);
        $statuses = DB::table('mat_material_status')->pluck('detail_mst', 'id_mst');
        $tensions = DB::table('mat_material_tensions')->pluck('detail_mte', 'id_mte');

        $pdf = new \FPDF('P', 'mm', 'A4');
        $pdf->SetMargins(18, 16, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $left = 12; $right = 108;
        $this->pdfField($pdf, $left, 20, 'ID', (string)$materialsSummary->getKey());
        $this->pdfField($pdf, $right, 20, 'Fiscal', $this->userName($materialsSummary->fiscal_responsible_msu));
        $this->pdfField($pdf, $left, 31, 'Fecha', $materialsSummary->entry_date_msu?->format('d-m-Y H:i:s') ?? '');
        $this->pdfField($pdf, $right, 31, 'Proyecto', $materialsSummary->project?->code_pro ?? '');
        $this->pdfField($pdf, $left, 42, 'Nro. Correlativo', (string)($materialsSummary->correlative_counter_msu ?? ''));
        if ($materialsSummary->builder_responsible_msu)
            $this->pdfField($pdf, $right, 48, 'Constructor', $this->userName($materialsSummary->builder_responsible_msu));
        $this->pdfField($pdf, $left, 53, 'Tipo de resumen', $materialsSummary->summaryType?->name_mqt ?? '');
        if (!empty($materialsSummary->reservation_number_msu))
            $this->pdfField($pdf, $right, 42, 'Nro. de reserva', (string)$materialsSummary->reservation_number_msu);

        $pdf->SetXY($left, 76); $pdf->SetFont('Arial', '', 8);
        $widths = [18, 80, 24, 24, 19, 22];
        $headers = ['CODIGO', 'DESCRIPCION', "UNIDAD DE\nMEDIDA", 'CANTIDAD', 'STATUS', 'TENSION'];
        foreach ($headers as $i => $label) {
            $x = $pdf->GetX(); $y = $pdf->GetY();
            $pdf->Rect($x, $y, $widths[$i], 14);
            $pdf->SetXY($x + 2, $y + 1); $pdf->MultiCell($widths[$i] - 3, 6, $this->pdfText($label));
            $pdf->SetXY($x + $widths[$i], $y);
        }
        $pdf->SetY(90);
        foreach ($lines as $line) {
            $values = [(string)$line->code_mat, (string)$line->description_mat, 'Pza', number_format((float)$line->quantity_prm, 2, '.', ''), (string)($statuses[$line->status_id_prm] ?? 'Indefinido'), (string)($tensions[$line->tension_id_prm] ?? 'Indefinido')];
            $rowHeight = max(9, ceil($pdf->GetStringWidth($this->pdfText($values[1])) / ($widths[1] - 4)) * 4.5);
            if ($pdf->GetY() + $rowHeight > 270) { $pdf->AddPage(); $pdf->SetY(20); }
            $x = $left; $y = $pdf->GetY();
            foreach ($values as $i => $value) {
                $pdf->Rect($x, $y, $widths[$i], $rowHeight);
                $pdf->SetXY($x + 2, $y + 2); $pdf->MultiCell($widths[$i] - 3, 4.5, $this->pdfText($value), 0, $i === 3 ? 'R' : 'L');
                $x += $widths[$i];
            }
            $pdf->SetY($y + $rowHeight);
        }
        $signatureY = $pdf->GetY() + 16;
        if ($signatureY < 270) {
            $pdf->SetFont('Arial', '', 10);
            $pdf->SetXY(55, $signatureY); $pdf->Cell(30, 8, 'Entregue conforme', 0, 0, 'C');
            $pdf->SetXY(125, $signatureY); $pdf->Cell(30, 8, 'Recibi conforme', 0, 0, 'C');
        }
        return response($pdf->Output('S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="movimiento-' . $materialsSummary->getKey() . '.pdf"']);
    }

    private function pdfField(\FPDF $pdf, float $x, float $y, string $label, string $value): void
    {
        $pdf->SetXY($x, $y); $pdf->SetFont('Arial', 'B', 9); $pdf->Cell(85, 5, $this->pdfText($label));
        $pdf->SetXY($x, $y + 5); $pdf->SetFont('Arial', '', 9); $pdf->MultiCell(85, 5, $this->pdfText($value));
    }

    private function pdfText(?string $value): string
    {
        return iconv('UTF-8', 'Windows-1252//TRANSLIT', (string)$value) ?: '';
    }

    private function userName($id): string
    {
        if (!$id) return 'Sin asignar';
        $user = User::find($id);
        return trim(($user->firstname_usr ?? '') . ' ' . ($user->lastname_usr ?? ''));
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('admin.materials-summary.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('admin.materials-summary.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(MaterialSummary $materialsSummary)
    {
        return view('admin.materials-summary.show', compact('materialsSummary'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(MaterialSummary $materialsSummary)
    {
        return view('admin.materials-summary.edit', compact('materialsSummary'));   
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    public function loadInitialList()
    {
        return view('admin.materials-summary.load-initial-list');
    }

    public function groupedMovements()
    {
        return view('admin.materials-summary.grouped-movements');
    }

    public function groupedMovementDetails(Project $project)
    {
        return view('admin.materials-summary.grouped-movement-details', compact('project'));
    }

    public function duplicateOutputs()
    {
        set_time_limit(300);
		ini_set('memory_limit','256M');

        $materialsSummary = DB::select("
            select 
                id_pro,
                code_pro,
                id_msu,
                entry_date_msu,
                name_mqt,
                keyword_mqt,
                movement_type_mqt,
                code_mat,
                description_mat,
                id_prm,
                quantity_prm,
                concat(id_pro,'-',code_mat) project_material,
                0 balance,
                '' balance_string,
                0 quantity_assigned,
                0 movements,
                '' pattern,
                0 uniform_movement
            from 
                mat_materials_summary
            LEFT JOIN mat_projects_materials on id_msu = materials_summary_id_prm
            LEFT JOIN mat_materials_summary_types on id_mqt = summary_type_id_msu
            LEFT join mat_materials on mat_projects_materials.material_id_prm = id_mat
            LEFT JOIN wfl_projects on id_pro = project_id_msu
            where
                deleted_prm != 1
                and mat_projects_materials.deleted_at is null
                and deleted_msu != 1
                and mat_materials_summary.deleted_at is null
                and keyword_mqt in ('materials_picked_up_from_cre', 'materials_delivered_to_builder', 'materials_delivered_to_builder_loan')
                -- and code_pro = 'ro.21.0670'
            
            group by project_id_msu, id_prm
            -- having project_material in ('2153-2739','2153-447','2146-783')
            -- having project_material in ('2146-783')
            order by project_id_msu, id_mat, entry_date_msu
        ");

        foreach ($materialsSummary as $key => $item) 
        {
            //Existing previous element
            if(isset($materialsSummary[$key-1]) && $item->project_material == $materialsSummary[$key-1]->project_material)
            {
                switch ($item->movement_type_mqt) 
                {
                    case 'in':
                        $item->balance = $item->quantity_prm + $materialsSummary[$key-1]->balance;
                        $item->balance_string .= $materialsSummary[$key-1]->balance_string." (+$item->quantity_prm)";
                        $item->pattern .= $materialsSummary[$key-1]->pattern." +";
                        break;
                    case 'out':
                        $item->balance = $materialsSummary[$key-1]->balance - $item->quantity_prm;
                        $item->balance_string .= $materialsSummary[$key-1]->balance_string." (-$item->quantity_prm)";
                        $item->pattern .= $materialsSummary[$key-1]->pattern." -";
                        break;
                }
                $item->uniform_movement = $materialsSummary[$key-1]->uniform_movement.",$item->quantity_prm";
                $item->movements = $materialsSummary[$key-1]->movements + 1;
            }
            //Not existing previous element
            else
            {
                switch ($item->movement_type_mqt) 
                {
                    case 'in':
                        $item->balance += $item->quantity_prm;
                        $item->balance_string .= "(+$item->quantity_prm)";
                        $item->pattern .= "+";
                        break;
                    case 'out':
                        $item->balance -= $item->quantity_prm;
                        $item->balance_string .= "(-$item->quantity_prm)";
                        $item->pattern .= "-";
                        break;
                }
                $item->uniform_movement = $item->quantity_prm;
                $item->movements++;
            }
        }

        foreach ($materialsSummary as $key => &$item) 
        {
            $list = explode(',',$item->uniform_movement);
            $sameValues = count(array_unique($list)) == 1?'SI':'NO';
            $item->uniform_movement = $sameValues;
        }
        
        $materialsSummaryToDelete = collect($materialsSummary)->where('balance','<',0)->where('pattern','+ - -')->where('movements','>=', 3)->where('uniform_movement','SI')->toArray();
        $idsToDelete = [];
        foreach ($materialsSummaryToDelete as $value) {
            $idsToDelete[] = $value->id_prm;
        }
        
        if(count($idsToDelete) > 0)
        {
            ProjectMaterial::destroy($idsToDelete);
        }

        $materialsSummary = collect($materialsSummary)->where('balance','<',0)->where('movements','>',1)->toArray();

        return view('admin.materials-summary.duplicate-outputs', compact('materialsSummary'));
    }

    public function loadAdjustment()
    {
        return view('admin.materials-summary.load-adjustment');
    }
}
