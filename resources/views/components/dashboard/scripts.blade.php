@php
    $themeBase = 'DashboardKit-main';
@endphp

<script src="{{ asset($themeBase.'/js/vendor-all.min.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="{{ asset($themeBase.'/js/bootstrap.min.js') }}"></script>
<script src="{{ asset($themeBase.'/js/feather.min.js') }}"></script>
<script src="{{ asset($themeBase.'/js/pcoded.min.js') }}"></script>

<script>
    // Compatibility polyfill for Bootstrap 5.0.0-alpha3 (getOrCreateInstance was added in Bootstrap 5.0.2+)
    if (typeof bootstrap !== 'undefined' && bootstrap.Modal && typeof bootstrap.Modal.getOrCreateInstance !== 'function') {
        bootstrap.Modal.getOrCreateInstance = function (element, config) {
            return bootstrap.Modal.getInstance(element) || new bootstrap.Modal(element, config);
        };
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

        // Global polyfill for modal toggles & dismisses to eliminate dead buttons across all pages
        $(document).on('click', '[data-bs-toggle="modal"], [data-toggle="modal"]', function(e) {
            const target = $(this).attr('data-bs-target') || $(this).attr('data-target') || $(this).attr('href');
            if (target && target.startsWith('#')) {
                const $targetModal = $(target);
                if ($targetModal.length) {
                    if (typeof $.fn.modal !== 'undefined') {
                        $targetModal.modal('show');
                    } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                        const inst = bootstrap.Modal.getInstance($targetModal[0]) || new bootstrap.Modal($targetModal[0]);
                        inst.show();
                    }
                }
            }
        });

        $(document).on('click', '[data-bs-dismiss="modal"], [data-dismiss="modal"]', function(e) {
            const $modal = $(this).closest('.modal');
            if ($modal.length) {
                if (typeof $.fn.modal !== 'undefined') {
                    $modal.modal('hide');
                } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    const inst = bootstrap.Modal.getInstance($modal[0]);
                    if (inst) inst.hide();
                }
            }
        });
    });
</script>
