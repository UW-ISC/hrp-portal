/** Modern skin popup ownership. Loaded alongside the native runtime, including bundled mode. */
(function ($) {
    'use strict';
    function modernSkin(skin) { return skin === 'wdt-skin-prism' || skin === 'wdt-skin-aurora' || skin === 'wdt-skin-editorial'; }
    function modernSelector(suffix) { return ['prism', 'aurora', 'editorial'].map(function (skin) { return '.wdt-skin-' + skin + suffix; }).join(', '); }
    function skins(node) {
        return Array.from(node.classList).filter(function (name) { return /^wdt-skin-[a-z-]+$/.test(name); });
    }
    function assign(node, skin) {
        skins(node).forEach(function (name) { node.classList.remove(name); });
        if (skin) node.classList.add(skin);
    }
    function owner(node) {
        while (node && node !== document.body) {
            if (node.classList) {
                var names = skins(node);
                if (names.length) return names[names.length - 1];
            }
            node = node.parentElement;
        }
        return null;
    }
    // Buttons prints a standalone table, without its skin-owning ancestors.
    // Keep its native export and popup lifecycle, and compose customer callbacks.
    function installPrintSkin() {
        var print = $.fn.dataTable && $.fn.dataTable.ext.buttons.print;
        if (!print || !print.action || print.action.wdtPrismPrint) return;
        var nativeAction = print.action;
        function action(event, dt, button, config) {
            if (!modernSkin(owner(dt.table().node()))) return nativeAction.apply(this, arguments);
            var args = Array.prototype.slice.call(arguments);
            var customize = config.customize;
            args[3] = $.extend({}, config, {
                customize: function (win) {
                    win.document.body.classList.add('wdt-prism-print');
                    if (typeof customize === 'function') return customize.apply(this, arguments);
                }
            });
            return nativeAction.apply(this, args);
        }
        action.wdtPrismPrint = true;
        print.action = action;
    }
    installPrintSkin();
    $(installPrintSkin);
    $(document).on('preInit.dt.wdtPrism', installPrintSkin);
    function installFixedHeaderSemantics() {
        var fixedHeader = $.fn.dataTable && $.fn.dataTable.FixedHeader;
        var prototype = fixedHeader && fixedHeader.prototype;
        if (!prototype || !prototype._modeChange || prototype._modeChange.wdtPrismSemantics) return;
        var nativeModeChange = prototype._modeChange;
        function modeChange(mode, item) {
            var result = nativeModeChange.apply(this, arguments);
            if (!modernSkin(owner(this.s.dt.table().node()))) return result;
            var section = this.dom[item];
            // Native FixedHeader moves the live header (and listeners) into its
            // floating table. Only the sizing placeholder is a decorative copy.
            if (section && section.floating) section.floating.removeAttr('aria-hidden');
            if (section && section.placeholder) {
                section.placeholder.attr({'aria-hidden': 'true', inert: ''});
                section.placeholder.find('a, button, input, select, textarea, [tabindex]').attr('tabindex', '-1');
            }
            return result;
        }
        modeChange.wdtPrismSemantics = true;
        prototype._modeChange = modeChange;
    }
    installFixedHeaderSemantics();
    $(installFixedHeaderSemantics);
    $(document).on('preInit.dt.wdtPrism', installFixedHeaderSemantics);
    var prismModals = new WeakSet();
    $(document).on('shown.bs.modal.wdtPrism', '#wdt-frontend-modal, #wdt-delete-modal', function () {
        if (!modernSkin(owner(this))) return;
        prismModals.add(this);
        this.setAttribute('aria-hidden', 'false');
    }).on('hidden.bs.modal.wdtPrism', '#wdt-frontend-modal, #wdt-delete-modal', function () {
        // Native close handlers may already have removed the owning skin class.
        if (!prismModals.has(this)) return;
        this.setAttribute('aria-hidden', 'true');
        prismModals.delete(this);
    });
    function responsiveNames() {
        var label = (window.wpdatatables_frontend_strings || {}).optionHideWCAG_wpdatatables;
        $(modernSelector(' span.responsiveExpander')).each(function () {
            var active = $(this).closest('table').hasClass('has-columns-hidden');
            this.setAttribute('role', 'button');
            this.setAttribute('tabindex', active ? '0' : '-1');
            this.setAttribute('aria-expanded', String(active && $(this).closest('tr').hasClass('detail-show')));
            if (label && !(this.getAttribute('aria-label') || '').trim()) this.setAttribute('aria-label', label);
        });
    }
    $(responsiveNames);
    $(document).on('init.dt.wdtPrism draw.dt.wdtPrism', function () { setTimeout(responsiveNames, 0); });
    $(window).on('resize.wdtPrism', function () { setTimeout(responsiveNames, 0); });
    $(document).on('keydown.wdtPrism', modernSelector(' span.responsiveExpander'), function (event) {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        if (!$(this).closest('table').hasClass('has-columns-hidden')) return;
        event.preventDefault();
        if (event.repeat) return;
        // Delegate to the native icon/cell/row handler; do not duplicate row rendering.
        this.click();
        responsiveNames();
    });
    function paginationNames() {
        var strings = window.wpdatatables_frontend_strings || {};
        var labels = {first: strings.firstPageWCAG_wpdatatables, last: strings.lastPageWCAG_wpdatatables,
            next: strings.nextPageWCAG_wpdatatables, previous: strings.previousPageWCAG_wpdatatables};
        $(modernSelector(' .dataTables_paginate .paginate_button')).each(function () {
            var button = this;
            if ((button.getAttribute('aria-label') || '').trim()) return;
            Object.keys(labels).some(function (key) {
                if (!button.classList.contains(key) || !labels[key]) return false;
                button.setAttribute('aria-label', labels[key]);
                return true;
            });
        });
    }
    function loadingNames() {
        var label = (window.wpdatatables_frontend_strings || {}).sLoadingRecords_wpdatatables;
        if (!label) return;
        $(modernSelector(' .wdt-preload-layer') + ', ' + modernSelector(' .wdt-timeline-item')).each(function () {
            this.setAttribute('data-wdt-loading-label', label);
            this.setAttribute('role', 'status');
            this.setAttribute('aria-label', label);
        });
    }
    $(function () { paginationNames(); loadingNames(); });
    $(document).on('init.dt.wdtPrism draw.dt.wdtPrism', function () { setTimeout(paginationNames, 0); });
    // Native handlers attach to the controls themselves. Capture their owner before
    // they render, then correct only their popup after native handlers finish.
    function capture(event) {
        if (!document.querySelector(modernSelector(''))) return;
        if (event.type === 'keypress' && event.key !== 'Enter' && event.which !== 13) return;
        var skin = owner(event.target);
        if (!skin) return;
        var collections = Array.from(document.querySelectorAll('.dt-button-collection'));
        var previous = collections.map(skins);
        var modals = ['wdt-frontend-modal', 'wdt-delete-modal'].map(function (id) { return document.getElementById(id); }).filter(Boolean);
        var modalBefore = modals.map(function (node) { return node.className; });
        setTimeout(function () {
            document.querySelectorAll('.dt-button-collection').forEach(function (node) {
                var index = collections.indexOf(node);
                if (index === -1) {
                    assign(node, skin);
                    if (modernSkin(skin)) {
                        var rect = node.getBoundingClientRect();
                        var overflow = rect.right - document.documentElement.clientWidth + 12;
                        var left = parseFloat(node.style.left);
                        if (overflow > 0 && Number.isFinite(left)) node.style.left = (left - overflow) + 'px';
                    }
                }
                else {
                    // Older runtime adds its skin to every collection. Preserve the
                    // previous owner's classes on collections it did not create.
                    skins(node).forEach(function (name) { node.classList.remove(name); });
                    previous[index].forEach(function (name) { node.classList.add(name); });
                }
            });
            modals.forEach(function (modal, index) {
                if (modal.className !== modalBefore[index] && modal.classList.contains(skin)) assign(modal, skin);
            });
            loadingNames();
            responsiveNames();
        }, 0);
    }
    document.addEventListener('click', capture, true);
    document.addEventListener('keypress', capture, true);
    $(document).on('shown.bs.select.wdtPrism', 'select', function () {
        var skin = owner(this), picker = $(this).data('selectpicker');
        if (skin && picker && picker.$bsContainer && picker.$bsContainer[0] &&
            (modernSkin(skin) || modernSkin(owner(picker.$bsContainer[0])))) {
            assign(picker.$bsContainer[0], skin);
        }
    });
    $(document).on('dp.show.wdtPrism', 'input', function () {
        var skin = owner(this);
        if (skin) $(this).parent().find('.bootstrap-datetimepicker-widget').each(function () {
            if (modernSkin(skin) || modernSkin(owner(this))) assign(this, skin);
        });
    });
})(jQuery);
