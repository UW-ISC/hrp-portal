/* Tabella AI setup: scripted guidance + explicit connection checks, not live chat. */
(function () {
    'use strict';
    function init() {
        var config = window.wdtTabellaSetup;
        if (!config) return;
        document.querySelectorAll('[data-wdt-tabella-setup]').forEach(function (panel) {
            var initial;
            try { initial = JSON.parse(panel.dataset.status); } catch (e) { return; }
            var status = panel.querySelector('.wdt-tabella-status');
            var connection = panel.querySelector('.wdt-tabella-connection');
            var select = panel.querySelector('.wdt-tabella-model');
            var test = panel.querySelector('.wdt-tabella-test');
            var refresh = panel.querySelector('.wdt-tabella-refresh');
            var testButton = panel.querySelector('.wdt-tabella-test-button');
            var settings = panel.querySelector('.wdt-tabella-settings');
            var form = document.querySelector('.wdt-ai-start');
            var requestId = 0;
            var busy = false;
            function setComposerReady(ready) {
                document.dispatchEvent(new CustomEvent('wdt-tabella-ready', {detail:{ready:ready}}));
                if (!form) return;
                form.dataset.connected = String(ready);
                var prompt = form.querySelector('textarea');
                prompt.hidden = !ready;
                prompt.disabled = !ready;
                var invitation = form.querySelector('.wdt-setup-invitation');
                if (invitation) invitation.hidden = ready;
                form.querySelectorAll('.wdt-chat-model-label,.wdt-chat-privacy').forEach(function (item) { item.hidden = !ready; });
            }
            function showStatus(data) {
                status.textContent = data.message;
                connection.dataset.state = data.state;
                if (test) test.hidden = !data.available;
                if (settings && data.settingsUrl) {
                    // Only server-issued local admin URLs; don't turn malformed responses into navigation.
                    var url = new URL(data.settingsUrl, location.href);
                    if (url.origin === location.origin) settings.href = url.href;
                    settings.textContent = data.settingsLabel + ' ↗';
                }
                if (select) {
                    select.textContent = '';
                    var models = data.models || [];
                    if (!models.length) select.add(new Option(config.labels.defaultModel, ''));
                    models.forEach(function (model) { select.add(new Option((model.provider ? model.provider + ' · ' : '') + model.name, model.id)); });
                    var remembered = ''; try { remembered = window.localStorage.getItem('wdtTabellaModel') || ''; } catch (e) {}
                    var preferred = models.some(function (m) { return m.id === remembered; }) ? remembered : data.defaultModel;
                    if (models.some(function (m) { return m.id === preferred; })) select.value = preferred;
                    // Only the model the server verified may show as verified.
                    if (data.verified && select.value !== data.defaultModel) { data.verified = false; connection.dataset.state = 'configured'; status.textContent = config.labels.configured; }
                }
                document.dispatchEvent(new CustomEvent('wdt-tabella-models', {detail:data}));
                setComposerReady(!!data.available);
                if (form) {
                    form.querySelector('button[type="submit"]').textContent = (data.available ? config.labels.continue : config.labels.setup) + ' →';
                    var line = document.querySelector('.wdt-connection-status-text');
                    if (line) line.textContent = data.verified ? config.labels.verified : (data.available ? config.labels.configured : config.labels.offline);
                    var dot = document.querySelector('.wdt-connection-dot');
                    if (dot) dot.classList.toggle('is-ready', !!data.available);
                }
            }
            function resetVerification(failed) {
                var line = document.querySelector('.wdt-connection-status-text');
                if (line) line.textContent = failed ? config.labels.connectionError : (initial.verified ? config.labels.verified : (initial.available ? config.labels.configured : config.labels.offline));
                if (failed) setComposerReady(false);
                var indicator = document.querySelector('.wdt-connection-dot');
                if (indicator) indicator.classList.toggle('is-ready', !failed && !!initial.available);
                if (failed && form) {
                    form.querySelector('button[type="submit"]').textContent = config.labels.setup + ' →';
                    var dot = document.querySelector('.wdt-connection-dot');
                    if (dot) dot.classList.remove('is-ready');
                }
            }
            document.addEventListener('wdt-tabella-model-change', function (event) {
                if (select) { select.value = event.detail.model; select.dispatchEvent(new Event('change')); }
            });
            document.addEventListener('wdt-tabella-verification-failed', function () { initial.verified = false; resetVerification(false); var dot = document.querySelector('.wdt-connection-dot'); if (dot) dot.classList.remove('is-ready'); });
            document.addEventListener('wdt-tabella-verified', function () {
                initial.verified = true;
                var line = document.querySelector('.wdt-connection-status-text');
                if (line) line.textContent = config.labels.verified;
                var dot = document.querySelector('.wdt-connection-dot');
                if (dot) dot.classList.add('is-ready');
            });
            showStatus(initial);
            if (select) select.addEventListener('change', function () {
                try { window.localStorage.setItem('wdtTabellaModel', select.value); } catch (e) {}
                document.dispatchEvent(new CustomEvent('wdt-tabella-selected-model', {detail:{model:select.value}}));
                initial.verified = false;
                connection.dataset.state = 'configured';
                status.textContent = config.labels.configured;
                resetVerification(false);
            });
            panel.querySelectorAll('[data-tabella-question]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var answer = panel.querySelector('.wdt-tabella-answer');
                    var source = panel.querySelector('template[data-tabella-answer="' + button.dataset.tabellaQuestion + '"]');
                    answer.textContent = source.content.textContent;
                    answer.hidden = false;
                    panel.querySelectorAll('[data-tabella-question]').forEach(function (item) { item.setAttribute('aria-pressed', String(item === button)); });
                });
            });
            panel.querySelectorAll('[data-tabella-idea]').forEach(function (button) {
                button.addEventListener('click', function () {
                    if (!form) return;
                    var prompt = form.querySelector('textarea');
                    prompt.value = button.dataset.tabellaIdea;
                    prompt.dispatchEvent(new Event('input', {bubbles: true}));
                    prompt.focus();
                });
            });
            async function request(kind) {
                if (busy) return;
                busy = true;
                resetVerification(false);
                var id = ++requestId;
                var controller = new AbortController();
                var timeout = setTimeout(function () { controller.abort(); }, 45000);
                if (refresh) refresh.disabled = true;
                if (testButton) testButton.disabled = true;
                if (select) select.disabled = true;
                panel.setAttribute('aria-busy', 'true');
                panel.dataset.activity = kind === 'test' ? 'testing' : 'checking';
                status.textContent = config.labels[kind === 'test' ? 'testing' : 'checking'];
                try {
                    var response = await fetch(config.restUrl + (kind === 'test' ? 'test' : 'connection'), {
                        method: kind === 'test' ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                        headers: {'X-WP-Nonce': config.nonce, 'Content-Type': 'application/json'},
                        body: kind === 'test' ? JSON.stringify({model: select.value}) : undefined
                    });
                    var data = await response.json();
                    if (id !== requestId) return;
                    if (!response.ok) {
                        connection.dataset.state = 'error';
                        resetVerification(true);
                        status.textContent = response.status === 401 || response.status === 403 ? config.labels.sessionError : (data.message || config.labels.networkError);
                        return;
                    }
                    if (kind === 'test') {
                        initial.verified = true;
                        connection.dataset.state = 'verified';
                        setComposerReady(true);
                        if (form) {
                            form.querySelector('button[type="submit"]').textContent = config.labels.continue + ' →';
                            var dot = document.querySelector('.wdt-connection-dot');
                            if (dot) dot.classList.add('is-ready');
                        }
                        status.textContent = data.message;
                        var line = document.querySelector('.wdt-connection-status-text');
                        if (line) line.textContent = config.labels.verified;
                    } else { initial = data; showStatus(data); }
                } catch (e) {
                    connection.dataset.state = 'error';
                        resetVerification(true);
                    status.textContent = config.labels.networkError;
                } finally {
                    clearTimeout(timeout);
                    busy = false;
                    panel.removeAttribute('aria-busy');
                    panel.dataset.activity = 'idle';
                    if (refresh) refresh.disabled = false;
                    if (testButton) testButton.disabled = false;
                    if (select) select.disabled = false;
                }
            }
            if (refresh) refresh.addEventListener('click', function () { request('status'); });
            if (testButton) testButton.addEventListener('click', function () { request('test'); });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
