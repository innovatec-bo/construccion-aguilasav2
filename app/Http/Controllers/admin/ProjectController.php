<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Imports\ManpowerImport;
use App\Models\LaborDetail;
use App\Models\NextStatus;
use App\Models\Project;
use App\Models\Workflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

use Maatwebsite\Excel\Facades\Excel;

class ProjectController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:admin.projects.index', ['only' => ['index']]);
        $this->middleware('permission:admin.projects.create', ['only' => ['create', 'store']]);
        $this->middleware('permission:admin.projects.edit', ['only' => ['edit','update']]);
        $this->middleware('permission:admin.projects.show', ['only' => ['show']]); 
        $this->middleware('permission:admin.projects.delete', ['only' => ['destroy']]); 
    }
    
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('admin.projects.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('admin.projects.create');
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
     * @param  \App\Models\Project  $project
     * @return \Illuminate\Http\Response
     */
    public function show(Project $project)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Project  $project
     * @return \Illuminate\Http\Response
     */
    public function edit(Project $project)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Project  $project
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Project $project)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Project  $project
     * @return \Illuminate\Http\Response
     */
    public function destroy(Project $project)
    {
        //
    }

    public function rectifyManpower()
    {
        return view('admin.projects.rectify-manpower');   
    }

    public function updateManpower(Request $request)
    {
        // echo "<pre>";var_dump($request->rectify_type);exit;
        $project = Project::where('code_pro', $request->get('project-code'))->first();
        switch ($request->rectify_type) 
        {
            case 'partial':
                $import = new ManpowerImport();
                $data = Excel::toArray($import, $request->file('file'));
                LaborDetail::updatePrices($project, $data);
                break;
            case 'total':
                // $project->laborDetailDesign->delete();
                // echo "<pre>";print_r($project);exit;
                break;
        }
        
        return redirect()->route('admin.projects.rectify-manpower');
    }

    public function statusManagement(Project $project)
    {
        // dd($project->statusLogResponsibles);
        $nextStatusList = NextStatus::where('parent_status_id', $project->status_pro)->get();
        return view('admin.projects.status-management', compact('project', 'nextStatusList'));
    }

    public function select2(Request $request)
    {
        if (! $request->ajax())
        {
            return response('Forbidden.', 403);
        }
        $objects = Workflow::when($request->term, function(Builder $query, $term){
            $query->where('code_pro','like','%'.$term.'%');
        })
        ->orderBy('code_pro')
        ->paginate($request->limit,['*'],'page', $request->page);

        $objectsArray = [];
        foreach ($objects->items() as $row)
        {
            $objectsArray[] = ["id" => $row->id_pro, "text" => $row->code_pro, 'approved_reservation_number' => $row->approved_reservation_number, 'status_name' => $row->status_name_pst];
        }

        $results = array(
            "results" => $objectsArray,
            "pagination" => array(
                "more" => ($request->page * $request->limit) < $objects->total()
            )
        );
        return response()->json($results);
    }
}
