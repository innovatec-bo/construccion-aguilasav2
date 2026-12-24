<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
    <div class="app-brand demo">
        <a href="{{route('admin.home.index')}}" class="app-brand-link">
            <span class="app-brand-logo demo">
                <img src="{{ $systemSettings->getFaviconUrl() }}" style="max-height: 26px;" alt="">
            </span>
            <span class="app-brand-text demo menu-text fw-bold">{{ENV('APP_NAME')}}</span>
        </a>

        <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto">
            <i class="icon-base ti menu-toggle-icon d-none d-xl-block ti-sm align-middle"></i>
            <i class="icon-base ti tabler-x d-block d-xl-none ti-sm align-middle"></i>
        </a>
    </div>
    <div class="menu-inner-shadow"></div>
    <ul class="menu-inner py-1">
        @foreach ($menu as $item)
            <x-menu-item :item="$item" :user="$user"/>
        @endforeach
    </ul>
</aside>
