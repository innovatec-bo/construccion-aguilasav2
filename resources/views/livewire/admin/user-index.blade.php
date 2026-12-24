<div class="row position-relative">
    <div class="overlay d-none" wire:loading.class.remove="d-none" wire:target="previousPage, nextPage, gotoPage, search, roleSelected">
        <div class="spinner-grow" role="status">
            <span class="visually-hidden">Cargando...</span>
        </div>
    </div>

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-6 row-gap-4">
        <div class="d-flex flex-column justify-content-center">
            <h4 class="mb-1">Usuarios</h4>
            <p class="mb-0">Listado de usuarios del sistema</p>
        </div>
        @can('admin.users.create')
            <a href="{{ route('admin.users.create') }}" class="btn btn-sm btn-primary waves-effect">Nuevo usuario</a>
        @endcan
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="form-group">
            <label for="user-search">Buscar usuario</label>
            <input id="user-search" type="search" class="form-control form-control-sm" wire:model.live.debounce.500ms="search" placeholder="Nombre o correo">
        </div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="form-group">
            <label for="user-role">Rol</label>
            <select id="user-role" class="form-select form-select-sm" wire:model.live="roleSelected">
                <option value="">Todos los roles</option>
                @foreach ($roleList as $role)
                    <option value="{{ $role->name }}">{{ $role->name }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="col-md-12 col-lg-4 d-flex align-items-end justify-content-lg-end mb-4">
        @can('admin.users.export')
            <button class="btn btn-sm btn-outline-secondary waves-effect" wire:click="export" wire:loading.class="disabled">
                <i class="icon-base ti tabler-file-export me-1"></i> Exportar
            </button>
        @endcan
    </div>

    <div class="col-md-12 mt-2">
        <div class="card shadow-lg">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover table-sm small mb-0">
                        <thead>
                            <tr>
                                <th style="width: 80px">ID</th>
                                <th>Nombre completo</th>
                                <th>Roles</th>
                                <th class="text-center" style="width: 100px"><i class="icon-base ti tabler-dots-vertical"></i></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($users as $user)
                                <tr wire:key="user-{{ $user->id_usr }}">
                                    <td>{{ $user->id_usr }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-3 py-1">
                                            <div class="avatar avatar-sm">
                                                <img src="{{ $user->getFirstMediaUrl('default') }}" alt="" class="rounded-circle">
                                            </div>
                                            <div class="d-flex flex-column">
                                                <span class="fw-medium text-heading">{{ $user->fullName }}</span>
                                                <small>{{ $user->email_usr }}</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @forelse ($user->getRoleNames() as $role)
                                            <span class="badge bg-primary me-1">{{ $role }}</span>
                                        @empty
                                            <span class="text-muted">Sin roles</span>
                                        @endforelse
                                    </td>
                                    <td class="text-center">
                                        <div class="dropdown">
                                            <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Opciones de {{ $user->fullName }}">
                                                <i class="icon-base ti tabler-dots-vertical"></i>
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-end">
                                                @can('admin.users.edit')
                                                    <a class="dropdown-item" href="{{ route('admin.users.edit', $user) }}"><i class="icon-base ti tabler-edit me-1"></i> Editar</a>
                                                @endcan
                                                @can('admin.users.show')
                                                    <a class="dropdown-item" href="{{ route('admin.users.show', $user) }}"><i class="icon-base ti tabler-eye me-1"></i> Ver</a>
                                                @endcan
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center py-5">No se encontraron usuarios.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-12 mt-4">
        <div class="table-responsive">
            {{ $users->links(data: ['scrollTo' => false]) }}
        </div>
    </div>
</div>
