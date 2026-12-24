<div class="row position-relative">
    <div class="overlay d-none" wire:loading.class.remove="d-none" wire:target="previousPage, nextPage, gotoPage, projectCode, workAreaSelected, statusSelected, loadedSelected, visibleColumns">
        <div class="spinner-grow" role="status">
            <span class="visually-hidden">Loading...</span>
          </div>
    </div>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-6 row-gap-4">

        <div class="d-flex flex-column justify-content-center">
          <h4 class="mb-1">Proyectos</h4>
          <p class="mb-0">Listado de todos los proyectos del sistema</p>
        </div>
        <div class="d-flex align-content-center flex-wrap gap-4">
            <div class="d-flex gap-4">
                <button class="btn btn-primary waves-effect"
                wire:click="$dispatch('showModal', {data: {'alias' : 'admin.incident-create','size':'modal-sm','params' :{} }})"
                >Registrar incidencia</button>
                @can('admin.projects.create')
                    <a href="{{route('admin.projects.create')}}" class="btn btn-primary waves-effect">Nuevo proyecto</a>
                @endcan
            </div>
        </div>

    </div>
    <div class="col-md-2">
        <div class="form-group">
            <label>COD Proyecto</label>
            <input type="text" name="table_search" class="form-control form-control-sm" wire:model.live.debounce.1500ms="projectCode" placeholder="Buscar..">
        </div>
    </div>
    <div class="col-md-2">
        <div class="form-group">
            <label>Area de trabajo</label>
            <select class="form-select form-select-sm" wire:model.live="workAreaSelected">
                <option value="">--Todos--</option>
                <option value="gir">GIR</option>
                <option value="gis">GIS</option>
            </select>
        </div>
    </div>
    {{-- <div class="col-md-2">
        <div class="form-group">
            <label>Fiscal</label>
            <select class="form-control" wire:model.live="fiscalSelected">
                <option value="">--Todos--</option>
                @foreach ($fiscalList as $user)
                    <option value="{{$user->id_usr}}">{{$user->fullName}}</option>
                @endforeach
            </select>
        </div>
    </div> --}}
    <div class="col-md-2">
        <div class="form-group">
            <label>Estado</label>
            <select class="form-select form-select-sm" wire:model.live="statusSelected">
                <option value="">--Todos--</option>
                @foreach ($statusList as $status)
                    <option value="{{$status->id_pst}}">{{$status->status_name_pst}}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="col-md-2">
        <div class="form-group">
            <label>Reserva</label>
            <select class="form-select form-select-sm" wire:model.live="loadedSelected">
                <option value="">--Todos--</option>
                <option value="si">Cargada</option>
                <option value="no">No cargada</option>
            </select>
        </div>
    </div>

    {{-- Selector de columnas. wire:ignore evita que Livewire cierre el dropdown al re-renderizar. --}}
    <div class="col-md-4 d-flex align-items-end justify-content-md-end mt-4 mt-md-0" wire:ignore>
        <div class="dropdown">
            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle waves-effect" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                <i class="icon-base ti tabler-columns me-1"></i> Columnas
            </button>
            <div class="dropdown-menu dropdown-menu-end p-3" style="min-width: 260px;">
                @foreach (collect($columns)->groupBy('group', true) as $group => $items)
                    <h6 class="dropdown-header px-0 {{ $loop->first ? '' : 'mt-3' }}">
                        {{ $group === 'almacen' ? 'Seguimiento de almacén' : 'Datos del proyecto' }}
                    </h6>
                    @foreach ($items as $key => $column)
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" id="col-{{ $key }}" value="{{ $key }}" wire:model.live="visibleColumns">
                            <label class="form-check-label" for="col-{{ $key }}">{{ $column['label'] }}</label>
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>
    </div>

    <div class="col-md-12 mt-4">
        <div class="card shadow-lg">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover table-sm small mb-0">
                        <thead>
                            <tr>
                                <th>C&oacute;digo</th>
                                @isset($cols['entry_date']) <th>Ingreso<br>en sistema</th> @endisset
                                @isset($cols['status_date']) <th>Ingreso<br>en estado</th> @endisset
                                @isset($cols['system']) <th>Sistema</th> @endisset
                                @isset($cols['distance']) <th>Distancia<br>y puntos</th> @endisset
                                @isset($cols['fiscal']) <th>Fiscal<br>de CRE</th> @endisset
                                @isset($cols['address']) <th>Direcci&oacute;n</th> @endisset
                                @isset($cols['budget']) <th>Importe</th> @endisset
                                @isset($cols['loaded']) <th>Cargado<br>(reserva)</th> @endisset
                                @isset($cols['pickup']) <th>Retirado<br>de CRE</th> @endisset
                                @isset($cols['delivered']) <th>Entregado a<br>constructor</th> @endisset
                                @isset($cols['built']) <th>Construido</th> @endisset
                                @isset($cols['conciliated']) <th>Conciliado</th> @endisset
                                <th class="text-center"><i class="icon-base ti tabler-dots-vertical"></i></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($projects as $project)
                                <tr wire:key="project-{{ $project->id_pro }}">
                                    <td class="stacked-info px-2">
                                        {{ $project->code_pro }}
                                        <p class="mb-0 text-info small">{{ $project->status_name_pst }}</p>
                                    </td>
                                    @isset($cols['entry_date'])
                                        <td class="stacked-info px-2">
                                            {{ $project->entry_date_pro->format('d/m/Y') }}
                                            <p class="mb-0 text-info small">{{ $project->entry_date_pro->diffForHumans() }}</p>
                                        </td>
                                    @endisset
                                    @isset($cols['status_date'])
                                        <td class="stacked-info px-2">
                                            @if ($project->status_log_manual_entry_date)
                                                {{ $project->status_log_manual_entry_date->format('d/m/Y') }}
                                                <p class="mb-0 text-info small">{{ $project->status_log_manual_entry_date->diffForHumans() }}</p>
                                            @endif
                                        </td>
                                    @endisset
                                    @isset($cols['system'])
                                        <td class="px-2">
                                            {{ $project->system_pro }}
                                        </td>
                                    @endisset
                                    @isset($cols['distance'])
                                        <td class="px-2">{{ $project->points_pro }}p/{{ $project->distance_pro }}Km</td>
                                    @endisset
                                    @isset($cols['fiscal'])
                                        <td class="px-2">
                                            {{ $project->cre_fiscal_pro }}
                                        </td>
                                    @endisset
                                    @isset($cols['address'])
                                        @if ($project->project_latitude != '')
                                            <td class="stacked-info px-2">
                                                {{ $project->address_pro }}
                                                <a class="small d-block" target="_blank" href="https://www.google.com/maps/search/?q={{ $project->project_latitude }},{{ $project->project_longitude }}">Ver en google maps</a>
                                            </td>
                                        @else
                                            <td class="px-2">
                                                {{ $project->address_pro }}
                                            </td>
                                        @endif
                                    @endisset
                                    @isset($cols['budget'])
                                        <td class="text-end fw-bold px-2">{{ number_format((float) $project->project_current_budget, 2, '.', ',') }}</td>
                                    @endisset

                                    @foreach (\App\Livewire\Admin\ProjectIndex2::TRACKING_KEYS as $key)
                                        @isset($cols[$key])
                                            @php $step = $tracking[$project->id_pro][$key]; @endphp
                                            <td class="stacked-info px-2">
                                                <span class="badge {{ $step['class'] }}">{{ $step['label'] }}</span>
                                                @if ($step['detail'])
                                                    <p class="mb-0 text-info small">{{ $step['detail'] }}</p>
                                                @endif
                                            </td>
                                        @endisset
                                    @endforeach

                                    <td class="text-center px-2">
                                        <div class="dropdown">
                                            <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown" aria-expanded="false" wire:loading.class="disabled"><i class="icon-base ti tabler-dots-vertical"></i></button>
                                            <div class="dropdown-menu" style="">
                                                @can('admin.projects.edit')
                                                    <a class="dropdown-item waves-effect" target="_blank" wire:loading.class="disabled" href="{{ route('admin.projects.edit', $project->id_pro) }}">Editar</a>
                                                @endcan
                                                @can('admin.projects.status-management')
                                                    <a class="dropdown-item waves-effect" wire:loading.class="disabled" target="_blank" href="{{route('admin.projects.status-management', $project->id_pro)}}">Administraci&oacute;n de estados</a>
                                                @endcan
                                                {{-- Antes: !$project->project_has_returned_materials_to_cre && status_pro == 34.
                                                     La caché no trae ese flag; se usa materials_delivered_to_cre (materiales devueltos a CRE) como equivalente. --}}
                                                @if ((float) $project->materials_delivered_to_cre <= 0 && $project->project_status_id == 34 && $enableManualApprovementForConciliations)
                                                    <a class="dropdown-item waves-effect" wire:loading.class="disabled" href="javascript:void(0);"
                                                    wire:click="$dispatch('showModal', {data: {'alias' : 'admin.conciliation-manual-approvement','size':'modal-sm','params' :{project:{{ $project->id_pro }} }}})"
                                                    >Aprobar conciliaci&oacute;n</a>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- <div class="card-footer clearfix">

            </div> --}}
        </div>
    </div>
    <div class="col-md-12 mt-4">
        <div class="table-responsive">
            {{ $projects->links(data: ['scrollTo' => false]) }}
        </div>
    </div>
</div>