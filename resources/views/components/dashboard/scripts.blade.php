@php
    $themeBase = 'DashboardKit-main';
@endphp

<script src="{{ asset($themeBase.'/js/vendor-all.min.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="{{ asset($themeBase.'/js/bootstrap.min.js') }}"></script>
<script src="{{ asset($themeBase.'/js/feather.min.js') }}"></script>
<script src="{{ asset($themeBase.'/js/pcoded.min.js') }}"></script>

<script>
    // Compatibility bridge for Bootstrap 5.0.0-alpha3 (which uses data-toggle/data-dismiss and lacks getOrCreateInstance)
    if (typeof bootstrap !== 'undefined') {
        ['Modal', 'Dropdown', 'Collapse', 'Tab', 'Alert', 'Tooltip', 'Popover'].forEach(function (name) {
            const Ctor = bootstrap[name];
            if (Ctor && typeof Ctor.getOrCreateInstance !== 'function') {
                Ctor.getOrCreateInstance = function (element, config) {
                    return (typeof Ctor.getInstance === 'function' ? Ctor.getInstance(element) : null) || new Ctor(element, config);
                };
            }
        });
    }

    $(document).ready(function() {
        function initSelect2(elements) {
            $(elements || 'select:not(.no-select2)').each(function() {
                // If it is already initialized, skip
                if ($(this).hasClass("select2-hidden-accessible")) return;
                
                $(this).select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    dropdownParent: $(this).closest('.modal').length ? $(this).closest('.modal') : $(document).find('body')
                });
            });
        }

        // Initialize on load
        initSelect2();

        // Listen for bootstrap modals / dynamic elements
        $(document).on('shown.bs.modal', '.modal', function() {
            initSelect2($(this).find('select:not(.no-select2)'));
        });

        // Expose initSelect2 globally
        window.initSelect2 = initSelect2;

        // Global Bootstrap 5 -> 5.0.0-alpha3 attribute polyfills (skip elements that already carry native data-toggle/data-dismiss to avoid double-firing)
        $(document).on('click', '[data-bs-toggle="modal"]:not([data-toggle="modal"])', function(e) {
            const target = $(this).attr('data-bs-target') || $(this).attr('data-target') || $(this).attr('href');
            if (target && target.startsWith('#')) {
                const $targetModal = $(target);
                if ($targetModal.length) {
                    e.preventDefault();
                    if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                        bootstrap.Modal.getOrCreateInstance($targetModal[0]).show();
                    } else if (typeof $.fn.modal !== 'undefined') {
                        $targetModal.modal('show');
                    }
                }
            }
        });

        $(document).on('click', '[data-bs-dismiss="modal"]:not([data-dismiss="modal"])', function(e) {
            const $modal = $(this).closest('.modal');
            if ($modal.length) {
                e.preventDefault();
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const inst = bootstrap.Modal.getInstance($modal[0]);
                    if (inst) inst.hide();
                    else if (typeof $.fn.modal !== 'undefined') $modal.modal('hide');
                } else if (typeof $.fn.modal !== 'undefined') {
                    $modal.modal('hide');
                }
            }
        });

        $(document).on('click', '[data-bs-dismiss="alert"]:not([data-dismiss="alert"])', function(e) {
            const $alert = $(this).closest('.alert');
            if ($alert.length) {
                e.preventDefault();
                if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                    bootstrap.Alert.getOrCreateInstance($alert[0]).close();
                } else {
                    $alert.fadeOut(150, function () { $(this).remove(); });
                }
            }
        });

        $(document).on('click', '[data-bs-toggle="dropdown"]:not([data-toggle="dropdown"])', function(e) {
            if (typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
                e.preventDefault();
                e.stopPropagation();
                bootstrap.Dropdown.getOrCreateInstance(this).toggle();
            }
        });

        $(document).on('click', '[data-bs-toggle="collapse"]:not([data-toggle="collapse"])', function(e) {
            const target = $(this).attr('data-bs-target') || $(this).attr('data-target') || $(this).attr('href');
            if (target && target.startsWith('#') && typeof bootstrap !== 'undefined' && bootstrap.Collapse) {
                const el = document.querySelector(target);
                if (el) {
                    e.preventDefault();
                    bootstrap.Collapse.getOrCreateInstance(el).toggle();
                }
            }
        });

        $(document).on('click', '[data-bs-toggle="tab"]:not([data-toggle="tab"]), [data-bs-toggle="pill"]:not([data-toggle="pill"])', function(e) {
            if (typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                e.preventDefault();
                bootstrap.Tab.getOrCreateInstance(this).show();
            }
        });
    });
</script>
