<div class="row justify-content-center">
    <div class="col-md-12">
        <div class="card shadow-lg">
            <div class="card-header">
                @can('admin.users.create')
                    <a href="{{route('admin.users.create')}}" class="btn btn-xs btn-primary">Nuevo</a>    
                @endcan
                <div class="card-tools">
                    <div class="input-group input-group-sm" style="">
                        <input type="text" name="table_search" class="form-control float-right" wire:model.live.debounce.1500ms="search" placeholder="Buscar..">
                        @can('admin.users.export')
                            <button class="btn btn-primary btn-xs" wire:click="export"><i class="far fa-file-excel"></i> Exportar</button>
                        @endcan
                        <select wire:model.live="roleSelected" class="select-control select-control-sm">
                            <option value="">Todos los roles</option>
                            @foreach($roleList as $role)
                                <option value="{{ $role->name }}">{{ $role->name }}</option>
                            @endforeach
                        </select>
                    </div>

                </div>
            </div>
            <div class="card-body p-0">
                <div class="overlay d-none" wire:loading.class.remove="d-none" wire:target="previousPage, nextPage, gotoPage, search">
                    <div class="spinner-grow" role="status">
                        <span class="visually-hidden">Loading...</span>
                      </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm table-hover table-striped mb-0">
                        <thead>
                            <tr>
                                <th style="width: 10px">ID</th>
                                <th>Nombre completo</th>
                                <th>Roles</th>
                                <th style="width: 130px">Opciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                                <tr>
                                    <td>{{ $user->id_usr }}</td>
                                    <td>
                                        <div class="d-flex justify-content-start align-items-center user-name">
                                            <div class="avatar-wrapper">
                                                <div class="avatar avatar-sm me-4">
                                                    <img src="{{$user->getFirstMediaUrl('default')}}" alt="Avatar" class="rounded-circle">
                                                </div>
                                            </div>
                                            <div class="d-flex flex-column">
                                                <a href="app-user-view-account.html" class="text-heading text-truncate">
                                                    <span class="fw-medium">{{ $user->fullName }}</span>
                                                </a>
                                                <small>{{ $user->email_usr }}</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @foreach ($user->getRoleNames() as $role)
                                            <span class="badge bg-primary">{{$role}}</span>
                                        @endforeach
                                    </td>
                                    <td class="text-center">
                                        <div class="dropdown">
                                            <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti ti-dots-vertical"></i></button>
                                            <div class="dropdown-menu" style="">
                                                <a class="dropdown-item waves-effect" wire:loading.class="disabled" target="_blank" href="http://serebo2.test/administracion/materials-summary/629">
                                                    <i class="ti ti-eye me-1"></i> Ver
                                                </a>
                                            </div>
                                        </div>
                                        {{-- @can('admin.users.edit')
                                            <a wire:loading.class="disabled" class="btn btn-primary btn-sm" href='{{ route('admin.users.edit', $user) }}'"><i class="fas fa-pen"></i></a>    
                                        @endcan
                                        @can('admin.users.show')
                                            <a wire:loading.class="disabled" class="btn btn-secondary btn-sm" href='{{ route('admin.users.show', $user) }}'"><i class="fas fa-eye"></i></a>    
                                        @endcan
                                        @can('admin.users.destroy')
                                            <form method="post" action="{{ route('admin.users.destroy', $user) }}"
                                                class="d-inline">
                                                @method('delete')
                                                @csrf
                                                <button wire:loading.class="disabled" type="submit" onclick="return confirm('Eliminar?')" class="btn btn-danger btn-sm"><i
                                                        class="fas fa-trash-alt"></i></button>
                                            </form>    
                                        @endcan --}}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card-footer clearfix">
                <div class="table-responsive">
                    {{ $users->links() }}
                </div>
            </div>
        </div>
    </div>
</div>
