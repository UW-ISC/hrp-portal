var duplicate_table_id = '';

(function ($) {
    $(document).ready(function () {
        if (document.querySelector('.wdt-dashboard-refresh, .wdt-utility-refresh, .wdt-editor-refresh')) return;

        /**
         * Delete item action alert
         */
        $(document).on('click', '.wdt-submit-delete', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            $('#wdt-delete-modal').modal('show');

            var href = $(this).attr('href');

            $('#wdt-browse-delete-button').click(function () {
                window.location = href;
            });
        });

        /**
         * Search tables and charts in backend
         */
        $(document).on("keyup input", "input#search_id-search-input", _.debounce(function () {
                $("button#search-submit").click();
            }, 800)
        );

        /**
         * Bulk action alert
         */
        $(document).on('click', '#doaction, #doaction2', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            var select_box = $(this).siblings('div.wpdt-bulk-select').find('select.wpdt-bulk-select').val();

            if (select_box == -1) {
                return;
            }

            if ($('#wdt-datatables-browse-table table.widefat input[type="checkbox"]:checked').length == 0) {
                return;
            }

            $('#wdt-delete-modal').modal('show');

            $('#wdt-browse-delete-button').click(function () {
                $('#wdt-datatables-browse-table').submit();
            });
        });

        /**
         * Display a duplicate table modal
         */
        $(document).on('click', '.wdt-duplicate-table', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            duplicate_table_id = $(this).data('table_id');
            if ($(this).data('table_type') === 'manual') {
                $('.wdt-duplicate-manual-table').show();
            } else {
                $('.wdt-duplicate-manual-table').hide();
            }

            $('input.wdt-duplicate-table-name').val($(this).data('table_name') + '_' + wpdatatables_browse_strings.copyBrowser.toLowerCase());

            $('#wdt-duplicate-table-modal').modal('show');
        });

        /**
         * A duplicate table action
         */
        $(document).on('click', 'button.duplicate-table-button', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            $('#wdt-preload-layer').show();
            var new_table_name = $(this).closest('.modal-content').find('input.wdt-duplicate-table-name').val();
            var manual_duplicate_input = ($('input[name=wdt-duplicate-database]').is(':checked')) ? 1 : 0;
            var wdtNonce = $('#wdt-duplicate-table-modal #wdtNonce').val();

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'wpdatatables_duplicate_table',
                    table_id: duplicate_table_id,
                    new_table_name: new_table_name,
                    manual_duplicate_input: manual_duplicate_input,
                    wdtNonce: wdtNonce
                },
                success: function () {
                    window.location.reload();
                }
            });

            $('#wdt-duplicate-table-modal').modal('hide');

        });

        /**
         * Display a duplicate chart modal
         */
        $(document).on('click', '.wdt-duplicate-chart', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            duplicate_chart_id = $(this).data('chart_id');

            $('input.wdt-duplicate-chart-name').val($(this).data('chart_name') + '_' + wpdatatables_browse_strings.copyBrowser.toLowerCase());

            $('#wdt-duplicate-chart-modal').modal('show');
        });

        /**
         * A duplicate chart action
         */
        $(document).on('click', 'button.duplicate-chart-button', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            $('#wdt-preload-layer').show();
            var new_chart_name = $(this).closest('.modal-content').find('input.wdt-duplicate-chart-name').val();
            var wdtNonce = $('#wdt-duplicate-chart-modal #wdtNonce').val();

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'wpdatatables_duplicate_chart',
                    chart_id: duplicate_chart_id,
                    new_chart_name: new_chart_name,
                    wdtNonce: wdtNonce
                },
                success: function () {
                    window.location.reload();
                }
            });

            $('#wdt-duplicate-table-modal').modal('hide');

        });

        /**
         * Highlight a row when checkbox is active
         */
        $(document).on('click', '.wdt-datatables-admin-wrap .card.wdt-browse-table table tbody :checkbox', function () {
            var parent_tr = $(this).closest('tr');
            var btnDelete = $('#doaction');
            if ($(this).is(':checked')) {
                parent_tr.addClass('checked-row');
            } else {
                parent_tr.removeClass('checked-row');
            }
            var numOfCheckedTR = $('#wdt-datatables-browse-table table tr.checked-row');
            if (numOfCheckedTR.length) {
                btnDelete.removeClass('disabled').html('<i class="wpdt-icon-trash-reg"></i>' + wpdatatables_browse_strings.deleteSelectedBrowser);
            } else {
                btnDelete.addClass('disabled').html('<i class="wpdt-icon-trash-reg"></i>' + wpdatatables_browse_strings.deleteBrowser);
            }
        });

        /**
         * Highlight all rows when the select all checkbox is active
         */
        $(document).on('click', '.wdt-datatables-admin-wrap .card.wdt-browse-table table thead :checkbox, .wdt-datatables-admin-wrap .card.wdt-browse-table table tfoot :checkbox', function () {
            var all_tr = $(this).closest('table').find('tbody tr');
            var btnDelete = $('#doaction');

            if ($(this).is(':checked')) {
                all_tr.addClass('checked-row');
                btnDelete.removeClass('disabled').html('<i class="wpdt-icon-trash-reg"></i>' + wpdatatables_browse_strings.deleteSelectedBrowser);
            } else {
                all_tr.removeClass('checked-row');
                btnDelete.addClass('disabled').html('<i class="wpdt-icon-trash-reg"></i>' + wpdatatables_browse_strings.deleteBrowser);
            }
        });

        /**
         * Hide folders upgrade notice
         */
        $(document).on('click', '.wdt-dismiss-folders-btn', function (e) {
            e.preventDefault();
            $.ajax({
                url: ajaxurl,
                method: "POST",
                data: {
                    'action': 'wdtDismissFoldersNotice'
                },
                dataType: "json",
                success: function (e) {
                    if (e == "success") {
                        $('.wdt-folders-upgrade-notice').slideUp('fast');
                    }
                }
            });
        })
    });
})(jQuery);

/* Progressive presentation enhancements for the opt-in Browse Tables preview. */
(function ($) {
    'use strict';
    $(function () {
        document.querySelectorAll('.wdt-try-refresh, .wdt-classic-link').forEach(function (link) {
            link.addEventListener('click', function (event) {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault(); event.stopImmediatePropagation(); window.location.assign(link.href);
            });
        });
        var root = document.querySelector('.wdt-browse-refresh');
        if (!root) return;
        // A menu left open would stay visible behind the dialog.
        $(document).on('show.bs.modal', function (event) {
            $('.sort-menu, .columns-menu').addClass('hidden');
            $('.bootstrap-select.open, .dropdown.open').not($(event.target).find('.open')).removeClass('open')
                .find('[data-toggle="dropdown"]').attr('aria-expanded', 'false');
        });
        // Decorative only: no provider requests or task-state changes on hover.
        root.querySelectorAll('.wdt-tabella-character, .wdt-role-character').forEach(function (character) {
            var confetti = document.createElement('span');
            confetti.className = 'wdt-character-confetti';
            confetti.setAttribute('aria-hidden', 'true');
            ['table', 'chart', 'number'].forEach(function (kind) {
                var piece = document.createElement('i');
                piece.className = 'wdt-confetti-' + kind;
                if (kind === 'number') piece.textContent = '42';
                confetti.appendChild(piece);
            });
            character.appendChild(confetti);
        });

        document.body.classList.add('wdt-browse-preview-active');
        // Layout preferences need no success toast; keep operation/error notifications.
        if (typeof window.wdtNotify === 'function' && !window.wdtNotify.wdtQuietFolders) {
            var originalNotify = window.wdtNotify;
            var quietFolderNotify = function (title, message, type) {
                var strings = window.wpdatatables_folder_strings || {};
                var quiet = ['collapseFolders', 'showFolders', 'showAllFolders', 'closeAllFolders'];
                if (type === 'success' && quiet.some(function (key) { return strings[key] && message === strings[key]; })) return;
                return originalNotify.apply(this, arguments);
            };
            quietFolderNotify.wdtQuietFolders = true;
            window.wdtNotify = quietFolderNotify;
        }

        var cloudHost = document.getElementById('wpcontent');
        if (cloudHost && !cloudHost.querySelector('.wdt-cloud-sky')) {
            var cloudSky = document.createElement('div');
            cloudSky.className = 'wdt-cloud-sky';
            cloudSky.setAttribute('aria-hidden', 'true');
            cloudHost.prepend(cloudSky);
        }

        var themeButton = root.querySelector('.wdt-theme-toggle');
        var setTheme = function (dark) {
            root.dataset.theme = dark ? 'dark' : 'light';
            document.body.classList.toggle('wdt-browse-dark', dark);
            document.documentElement.dataset.wdtTheme = dark ? 'dark' : 'light';
            var label = themeButton.getAttribute(dark ? 'data-light-label' : 'data-dark-label');
            themeButton.querySelector('.wdt-theme-label').textContent = label;
            themeButton.setAttribute('aria-label', label);
        };
        var savedTheme;
        try { savedTheme = localStorage.getItem('wdt-browse-theme'); } catch (e) {}
        setTheme(savedTheme === 'dark' || (!savedTheme && window.matchMedia('(prefers-color-scheme: dark)').matches));
        themeButton.addEventListener('click', function () {
            var dark = root.dataset.theme !== 'dark';
            setTheme(dark);
            try { localStorage.setItem('wdt-browse-theme', dark ? 'dark' : 'light'); } catch (e) {}
        });
        document.querySelectorAll('#adminmenu a[href]').forEach(function (link) {
            var url = new URL(link.href, location.href);
            if (url.origin === location.origin && ['wpdatatables-dashboard','wpdatatables-administration','wpdatatables-charts','wpdatatables-settings','wpdatatables-system-info','wpdatatables_permissions','wpdatatables-support','wpdatatables-getting-started','wpdatatables-add-ons','wpdatatables-constructor','wpdatatables-chart-wizard'].indexOf(url.searchParams.get('page')) !== -1) {
                url.searchParams.set('wdt_ui','preview'); link.href=url.href;
            }
        });
        if ((root.classList.contains('wdt-utility-refresh') || root.classList.contains('wdt-editor-refresh'))) {
            root.querySelectorAll('a[href]').forEach(function (link) {
                if (link.classList.contains('wdt-classic-link') || link.getAttribute('href').charAt(0) === '#') return;
                var url = new URL(link.href, location.href);
                if (url.origin === location.origin && ['wpdatatables-dashboard','wpdatatables_permissions','wpdatatables-constructor','wpdatatables-administration'].indexOf(url.searchParams.get('page')) !== -1) {
                    url.searchParams.set('wdt_ui','preview'); link.href = url.href;
                }
            });
            return;
        }
        var home = root.querySelector('.wdt-ai-start');
        var homeNotices = root.classList.contains('wdt-dashboard-refresh') ? root.querySelector('.wdt-browse-notices') : null;
        if (homeNotices) {
            var placeHomeNotices = function () {
                (root.closest('#wpbody-content') || root).querySelectorAll('.wpdt-license-activation-notice, .wpdt-bundles-notice, .wpdt-ivyforms-promo-notice, .wdt-folders-upgrade-notice').forEach(function (notice) {
                    if (!homeNotices.contains(notice)) homeNotices.appendChild(notice);
                });
            };
            placeHomeNotices();
            new MutationObserver(placeHomeNotices).observe(root, {childList:true, subtree:true});
        }
        if (!home && root.classList.contains('wdt-dashboard-refresh')) {
            // Dashboard without Tabella: only keep the preview flag on in-page links.
            root.querySelectorAll('a[href]').forEach(function (link) {
                if (link.classList.contains('wdt-classic-link')) return;
                var url = new URL(link.href, window.location.href);
                if (url.origin === location.origin && ['wpdatatables-administration','wpdatatables-charts','wpdatatables-constructor','wpdatatables-chart-wizard'].indexOf(url.searchParams.get('page')) !== -1) {
                    url.searchParams.set('wdt_ui','preview'); link.href=url.href;
                }
            });
            return;
        }
        if (home) {
            var greeting = root.querySelector('#wdt-home-title');
            if (greeting && greeting.dataset.greetingCookie) {
                // No text replacement after paint. This non-sensitive counter only chooses the next greeting.
                document.cookie = greeting.dataset.greetingCookie + '=' + greeting.dataset.nextGreeting
                    + '; Path=' + greeting.dataset.cookiePath + '; Max-Age=31536000; SameSite=Lax'
                    + (location.protocol === 'https:' ? '; Secure' : '');
            }

            var prompt = home.querySelector('textarea');
            var setup = root.querySelector('#wdt-ai-setup');
            var setupToggle = root.querySelector('.wdt-setup-toggle');
            var draftKey = 'wdtTabellaHomeDraft' + (root.dataset.draftScope ? '-' + root.dataset.draftScope : '');
            var saveDraft = function () { try { sessionStorage.setItem(draftKey, prompt.value); } catch (e) {} };
            try { prompt.value = sessionStorage.getItem(draftKey) || ''; } catch (e) {}
            prompt.addEventListener('input', saveDraft);
            var openSetup = function () {
                var opening = setup.hidden;
                setup.hidden = false;
                setupToggle.setAttribute('aria-expanded', 'true');
                if (opening && setup.animate && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    var height = setup.getBoundingClientRect().height;
                    var style = getComputedStyle(setup);
                    setup.animate([
                        {height:'0px', opacity:0, transform:'translateY(-8px)', paddingTop:'0px', paddingBottom:'0px', overflow:'hidden'},
                        {height:height+'px', opacity:1, transform:'translateY(0)', paddingTop:style.paddingTop, paddingBottom:style.paddingBottom, overflow:'hidden'}
                    ], {duration:300, easing:'cubic-bezier(.2,.7,.2,1)'});
                }
                setup.focus();
            };
            setupToggle.addEventListener('click', function () {
                if (setup.hidden) openSetup();
                else { setup.hidden = true; setupToggle.setAttribute('aria-expanded', 'false'); }
            });
            var check = root.querySelector('.wdt-check-connection');
            if (check) check.addEventListener('click', function () { saveDraft(); window.location.reload(); });
            home.addEventListener('submit', function (event) {
                event.preventDefault(); saveDraft();
                if (home.dataset.connected !== 'true') { openSetup(); return; }
                if (!prompt.value.trim()) { prompt.focus(); prompt.setCustomValidity(root.dataset.promptRequired); prompt.reportValidity(); return; }
                prompt.setCustomValidity('');
                if (window.wdtTabellaChat) { window.wdtTabellaChat.send(prompt.value.trim()); return; }
                try {
                    sessionStorage.setItem(home.dataset.task === 'chart' ? 'wdtTabellaChartPrompt' : 'wdtTabellaConstructorPrompt', JSON.stringify({text:prompt.value.trim(),created:Date.now()}));
                    window.location.assign(home.action);
                } catch (e) {
                    home.querySelector('.wdt-ai-draft-status').textContent = root.dataset.storageError;
                }
            });
            prompt.addEventListener('input', function () { prompt.setCustomValidity(''); });
            root.querySelectorAll('a[href]').forEach(function (link) {
                if (link.classList.contains('wdt-classic-link')) return;
                var url = new URL(link.href, window.location.href);
                if (url.origin === location.origin && ['wpdatatables-administration','wpdatatables-charts','wpdatatables-constructor','wpdatatables-chart-wizard'].indexOf(url.searchParams.get('page')) !== -1) {
                    url.searchParams.set('wdt_ui','preview'); link.href=url.href;
                }
            });
            return;
        }
        var chat = root.querySelector('#wdt-tabella-chat');
        var chatToggle = root.querySelector('.wdt-tabella-toggle');
        chatToggle.addEventListener('click', function () { if (!chat.open) chat.showModal(); });
        chat.querySelectorAll('.wdt-tabella-close, .wdt-tabella-return').forEach(function (button) {
            button.addEventListener('click', function () { chat.close(); });
        });
        chat.addEventListener('close', function () { if (!chat.dataset.wdtMediaSuspended) chatToggle.focus(); });
        var form = root.querySelector('#wdt-datatables-browse-table');
        var updateSelection = function () {
            var selected = form.querySelectorAll('tbody input[type="checkbox"]:checked').length > 0;
            root.classList.toggle('wdt-has-selection', selected);
        };
        var enhance = function () {
            updateSelection();
            var notices = root.querySelector('.wdt-browse-notices');
            root.querySelectorAll('.wpdt-license-activation-notice, .wpdt-bundles-notice, .wpdt-ivyforms-promo-notice, .wdt-folders-upgrade-notice').forEach(function (notice) {
                if (!notices.contains(notice)) notices.appendChild(notice);
            });
            var documentation = form.querySelector('.wdt-documentation');
            var headerTools = root.querySelector('.wdt-header-tools');
            if (documentation) {
                if (headerTools.querySelector('.wdt-documentation')) documentation.remove();
                else headerTools.insertBefore(documentation, headerTools.firstChild);
            }
            var table = form.querySelector('table.wp-list-table');
            if (table && !table.parentElement.classList.contains('wdt-table-scroll')) {
                var scroll = document.createElement('div');
                scroll.className = 'wdt-table-scroll';
                scroll.tabIndex = 0;
                scroll.setAttribute('role', 'region');
                scroll.setAttribute('aria-label', root.querySelector('h1').textContent);
                table.parentNode.insertBefore(scroll, table);
                scroll.appendChild(table);
            }
            // Folders replaces the list with existing server-rendered HTML after AJAX.
            // Keep opt-in navigation and accessible names after every such replacement.
            root.querySelectorAll('a[href]').forEach(function (link) {
                if (link.classList.contains('wdt-classic-link')) return;
                var url = new URL(link.href, window.location.href);
                if (url.origin === window.location.origin && ['wpdatatables-administration', 'wpdatatables-charts', 'wpdatatables-constructor','wpdatatables-chart-wizard'].indexOf(url.searchParams.get('page')) !== -1) {
                    url.searchParams.set('wdt_ui', 'preview');
                    if (link.href !== url.href) link.href = url.href;
                }
            });
            root.querySelectorAll('[data-toggle="tooltip"]').forEach(function (control) {
                var label = control.getAttribute('data-original-title') || control.getAttribute('title');
                if (label && !control.getAttribute('aria-label')) control.setAttribute('aria-label', label.trim());
            });
            var search = form.querySelector('input[type="search"]');
            if (search) {
                search.setAttribute('aria-label', root.getAttribute('data-search-label'));
                search.setAttribute('placeholder', root.getAttribute('data-search-label'));
                var empty = form.querySelector('.no-items td');
                var message = root.getAttribute('data-no-results');
                if (empty && search.value.trim() && empty.textContent !== message) empty.textContent = message;
            }
            form.querySelectorAll('tbody input[type="checkbox"]').forEach(function (input) {
                var title = input.closest('tr').querySelector('.column-title');
                if (title) input.setAttribute('aria-label', title.textContent.trim());
            });
            var folderToggle = root.querySelector('.close-folders-card');
            if (folderToggle) {
                if (folderToggle.parentElement.classList.contains('collapsed')) root.classList.remove('wdt-folders-start-collapsed');
                folderToggle.parentElement.style.removeProperty('min-width');
                folderToggle.parentElement.style.removeProperty('padding');
                folderToggle.tabIndex = 0;
                folderToggle.setAttribute('role', 'button');
                folderToggle.setAttribute('aria-expanded', String(!folderToggle.parentElement.classList.contains('collapsed')));
                var folderLabel = folderToggle.parentElement.classList.contains('collapsed') ? (root.getAttribute('data-expand-folders') || 'Expand folders') : (root.getAttribute('data-collapse-folders') || 'Collapse folders');
                folderToggle.setAttribute('aria-label', folderLabel);
                folderToggle.setAttribute('title', folderLabel);
                folderToggle.setAttribute('data-original-title', folderLabel);
                // A tooltip inside the collapsed card is hidden with its other children.
                if ($.fn.tooltip && !folderToggle.dataset.wdtTooltipReady) {
                    folderToggle.dataset.wdtTooltipReady = 'true';
                    var folderTooltip = $(folderToggle).data('bs.tooltip');
                    if (folderTooltip) {
                        folderTooltip.options.container = 'body';
                        folderTooltip.options.placement = 'right';
                    } else {
                        $(folderToggle).tooltip({container: 'body', placement: 'right', trigger: 'hover focus'});
                    }
                }


            }

            root.querySelectorAll('#wpdt-folder-tree .jstree-anchor').forEach(function (anchor) {
                Array.from(anchor.childNodes).forEach(function (node) {
                    if (node.nodeType !== 3 || !node.textContent.trim()) return;
                    var label = document.createElement('span');
                    label.className = 'wdt-folder-label';
                    label.textContent = node.textContent;
                    label.title = node.textContent;
                    anchor.replaceChild(label, node);
                });
            });
            root.querySelectorAll('.pagination li').forEach(function (li) {
                var a = li.querySelector('a');
                if (!a) return;
                if (li.classList.contains('disabled')) { a.setAttribute('aria-disabled', 'true'); a.tabIndex = -1; }
                if (li.classList.contains('active')) a.setAttribute('aria-current', 'page');
            });
        };
        $(root).on('shown.bs.modal', '.modal', function () { this.setAttribute('aria-hidden', 'false'); });
        $(root).on('hidden.bs.modal', '.modal', function () { this.setAttribute('aria-hidden', 'true'); });
        $(root).on('dragstart', '.wpdt-move-table,.wpdt-move-chart,.wpdt-move-multiple-tables,.wpdt-move-multiple-charts', function (event, ui) {
            if (!ui || !ui.helper) return;
            var count = root.querySelectorAll('tbody input[type="checkbox"]:checked').length;
            var row = this.closest('tr');
            var title = row && row.querySelector('.column-title');
            var bulkHandle = this.classList.contains('wpdt-move-multiple-tables') || this.classList.contains('wpdt-move-multiple-charts');
            var label = count > 0 ? ((count === 1 ? root.getAttribute('data-selected-one') : root.getAttribute('data-selected-many')) || '%d selected items').replace('%d', count) : (bulkHandle ? (root.getAttribute('data-select-to-move') || 'Select items to move') : (title ? title.textContent.trim() : (root.getAttribute('data-selected-item') || 'Selected item')));
            ui.helper.addClass('wdt-folder-drag-preview').empty().append($('<span>').text(label));
        });
        $(root).on('change', 'input[type=checkbox]', function () { window.requestAnimationFrame(updateSelection); });
        enhance();
        // The listing is already server-rendered; do not wait for external fonts/images to reveal it.
        $(root).find('.wdt-browse-table > .wdt-preload-layer').hide();
        new MutationObserver(enhance).observe(root, {childList:true, subtree:true});
        $(root).on('keydown', '.close-folders-card', function (event) {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); $(this).trigger('click'); enhance(); }
        });
        $(root).on('click', '.close-folders-card', function () {
            if ($.fn.tooltip) $(this).tooltip('hide');
            window.requestAnimationFrame(enhance);
        });
    });
})(jQuery);
