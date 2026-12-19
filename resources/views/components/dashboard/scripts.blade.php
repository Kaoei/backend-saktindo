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

    // Global anti-accidental-submit guard for multi-item ERP forms (prevents Enter key / scanner from auto-saving mid-entry)
    (function () {
        function markExplicitSubmit(form) {
            if (!form) return;
            form.dataset.allowExplicitSubmit = '1';
            clearTimeout(form._explicitSubmitTimer);
            form._explicitSubmitTimer = setTimeout(function () {
                delete form.dataset.allowExplicitSubmit;
            }, 2500);
        }

        function isSubmitControl(el) {
            if (!el || !el.closest) return false;
            return Boolean(el.closest('button[type="submit"], input[type="submit"]'));
        }

        // Capture mouse/touch click on actual submit buttons
        ['pointerdown', 'mousedown', 'click'].forEach(function (evtName) {
            document.addEventListener(evtName, function (e) {
                const submitBtn = e.target && e.target.closest ? e.target.closest('button[type="submit"], input[type="submit"]') : null;
                if (!submitBtn) return;
                const form = submitBtn.form || submitBtn.closest('form[data-prevent-enter-submit="true"]');
                if (form && form.getAttribute('data-prevent-enter-submit') === 'true') {
                    markExplicitSubmit(form);
                }
            }, true);
        });

        // Layer 1: Block Enter key inside inputs/selects on guarded forms (allow Enter in textarea & on focused submit button)
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' && e.keyCode !== 13) return;
            const target = e.target;
            if (!target || !target.closest) return;

            const form = target.closest('form[data-prevent-enter-submit="true"]');
            if (!form) return;

            const tag = (target.tagName || '').toUpperCase();
            if (tag === 'TEXTAREA') return;

            if (isSubmitControl(target)) {
                markExplicitSubmit(form);
                return;
            }

            // Allow Select2 search input to select highlighted option without submitting the form
            if (target.classList && target.classList.contains('select2-search__field')) {
                return;
            }

            e.preventDefault();
        }, true);

        // Layer 2: Block any implicit submit that did NOT originate from explicitly activating a submit button
        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form || !form.getAttribute || form.getAttribute('data-prevent-enter-submit') !== 'true') return;

            const isExplicit = form.dataset.allowExplicitSubmit === '1';
            const activeIsSubmit = isSubmitControl(document.activeElement);

            if (!isExplicit && !activeIsSubmit) {
                e.preventDefault();
                e.stopImmediatePropagation();
                return false;
            }

            delete form.dataset.allowExplicitSubmit;
        }, true);
    })();
</script>
