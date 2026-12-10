<!DOCTYPE html>
<html lang="en">
<head>
    <x-dashboard.head :title="$title ?? null" />
</head>

<body class="">
    <div class="loader-bg">
        <div class="loader-track">
            <div class="loader-fill"></div>
        </div>
    </div>

    <x-dashboard.header />
    <x-dashboard.sidebar />

    <div class="pc-container">
        <div class="pc-content pcoded-content">
            @isset($pageTitle)
                <div class="page-header">
                    <div class="page-block">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <div class="page-header-title">
                                    <h5 class="m-b-10">{{ $pageTitle }}</h5>
                                </div>
                                @isset($breadcrumb)
                                    <ul class="breadcrumb">{!! $breadcrumb !!}</ul>
                                @endisset
                            </div>
                        </div>
                    </div>
                </div>
            @endisset

            {{ $slot ?? '' }}
            @yield('content')
        </div>
    </div>

    <x-dashboard.scripts />
    <script>
        (function () {
            const KEY = 'saktindo_sidebar_collapsed';
            const btn = document.getElementById('desktop-sidebar-toggle');
            if (!btn) return;

            function applyState(collapsed) {
                document.body.classList.toggle('sidebar-collapsed', collapsed);
                btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            }

            try {
                if (localStorage.getItem(KEY) === '1') {
                    applyState(true);
                }
            } catch (e) {}

            btn.addEventListener('click', function () {
                const next = !document.body.classList.contains('sidebar-collapsed');
                applyState(next);
                try {
                    localStorage.setItem(KEY, next ? '1' : '0');
                } catch (e) {}
            });
        })();
    </script>
    @stack('scripts')
</body>
</html>
