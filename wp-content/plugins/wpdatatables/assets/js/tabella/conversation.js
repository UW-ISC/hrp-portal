/* Shared Free/paid conversation. No generation on load/check; no executable tools. */
(function () {
    'use strict';
    function init() {
        var panel = document.querySelector('.wdt-tabella-conversation');
        var setup = document.querySelector('[data-wdt-tabella-setup]');
        var config = window.wdtTabellaSetup;
        if (!panel || !setup || !config || panel.dataset.initialized) return;
        panel.dataset.initialized = 'true';
        var contextKey=config.editorContext ? config.editorContext.kind+'-'+(config.editorContext.id||'new') : '';
        if(config.editorContext){panel.querySelector('header h2').textContent=config.editorContext.id?config.labels.editorChatTitle:config.labels.newChatTitle;panel.querySelector('.wdt-chat-message p').textContent=config.editorContext.id?config.labels.editorGreeting:config.labels.newGreeting;panel.querySelector('.wdt-chat-suggestions').replaceChildren();}
        var home = document.querySelector('.wdt-ai-start');
        var form = home || panel.querySelector('form'), input = form.querySelector('textarea');
        var modelPicker = form.querySelector('.wdt-chat-model');
        function rememberedModel() { try { return window.localStorage.getItem('wdtTabellaModel') || ''; } catch (e) { return ''; } }
        function models(data) {
            if (!modelPicker) return;
            modelPicker.textContent = '';
            (data.models || []).forEach(function (model) { modelPicker.add(new Option(model.name, model.id)); });
            if (!modelPicker.options.length) modelPicker.add(new Option(config.labels.defaultModel, ''));
            var preferred = rememberedModel() || data.defaultModel;
            if (!Array.from(modelPicker.options).some(function (option) { return option.value === preferred; })) preferred = data.defaultModel;
            if (Array.from(modelPicker.options).some(function (option) { return option.value === preferred; })) modelPicker.value = preferred;
        }
        document.addEventListener('wdt-tabella-models', function (event) { models(event.detail); });
        document.addEventListener('wdt-tabella-selected-model', function (event) { if (modelPicker) modelPicker.value = event.detail.model; });
        if (modelPicker) modelPicker.addEventListener('change', function () { try { window.localStorage.setItem('wdtTabellaModel', modelPicker.value); } catch (e) {} document.dispatchEvent(new CustomEvent('wdt-tabella-model-change', {detail:{model:modelPicker.value}})); });
        var log = panel.querySelector('.wdt-chat-log'), progress = panel.querySelector('.wdt-chat-progress');
        var suggestions = panel.querySelector('.wdt-chat-suggestions');
        var welcome = log.firstElementChild.cloneNode(true);
        var startingPoints = Array.from(suggestions.children).map(function (child) { return child.cloneNode(true); });
        var history = [], busy = false, ready = false, draft = {}, loading = true;
        var liveToggle = null, liveControls = null, liveUndo = null;
        function liveAdapter() {
            return window.wdtTabellaLiveSimple && window.wdtTabellaLiveSimple.owns() ? window.wdtTabellaLiveSimple : window.wdtTabellaLiveAppearance;
        }
        function liveError(error) {
            if (!error || error.message !== 'column_panel_dirty') return config.labels.liveAppearanceStale;
            var names = []; (error.fields || []).forEach(function (key) { var name = (config.labels.columnFieldLabels || {})[key] || key; if (names.indexOf(name) === -1) names.push(name); });
            if (!names.length || !config.labels.liveAppearanceColumnPanelFields) return config.labels.liveAppearanceColumnPanel.replace('%s', function () { return error.column; });
            return config.labels.liveAppearanceColumnPanelFields.replace('%1$s', function () { return error.column; }).replace('%2$s', function () { return names.join(', '); });
        }
        function liveUnavailable() {
            var simple = window.wdtTabellaLiveSimple, why = simple && simple.owns() && simple.unavailable ? simple.unavailable() : null;
            if (why && why.code === 'cells') return config.labels.liveSimpleTooLarge.replace('%1$d', String(why.cells)).replace('%2$d', String(why.limit));
            if (why && why.code === 'size') return config.labels.liveSimpleTooHeavy;
            if (why && why.code === 'editing') return config.labels.liveSimpleEditing;
            return config.labels.liveAppearanceUnavailable;
        }
        function liveSnapshot() {
            if (!liveToggle || !liveToggle.checked || !liveAdapter()) return null;
            return liveAdapter().read();
        }
        function refreshLiveControls() {
            if (!liveControls) return;
            var snapshot = liveAdapter().read();
            liveControls.hidden = !snapshot;
            liveToggle.disabled = busy || loading || !snapshot;
            liveUndo.disabled = busy || loading || !snapshot || !liveAdapter().state().canUndo;
        }
        function initLiveControls() {
            if (liveControls || !config.editorContext || config.editorContext.kind !== 'table' || !config.editorContext.id || !liveAdapter() || !liveAdapter().read()) return;
            liveControls = document.createElement('div'); liveControls.className = 'wdt-live-appearance-controls';
            var label = document.createElement('label'); liveToggle = document.createElement('input'); liveToggle.type = 'checkbox'; liveToggle.checked = true;
            if (liveAdapter() === window.wdtTabellaLiveSimple) { liveToggle.hidden = true; if (editor) { editor.destroy(); editor=null; editorLock(false); } if (draftPanel) draftPanel.replaceChildren(); panel.classList.remove('wdt-has-editor'); }
            label.append(liveToggle, document.createTextNode(' ' + (liveAdapter()===window.wdtTabellaLiveSimple?config.labels.liveSimple:config.labels.liveAppearance)));
            var help = document.createElement('p'); help.textContent = liveAdapter()===window.wdtTabellaLiveSimple?config.labels.liveSimpleHelp:config.labels.liveAppearanceHelp;
            if (liveAdapter()===window.wdtTabellaLiveSimple) help.hidden=true;
            liveUndo = document.createElement('button'); liveUndo.type = 'button'; liveUndo.textContent = config.labels.liveAppearanceUndo; liveUndo.disabled = true;
            liveUndo.addEventListener('click', function () {
                if (busy || loading) return;
                try { liveAdapter().undo(); delete liveUndo.dataset.available; progress.textContent = liveAdapter()===window.wdtTabellaLiveSimple ? config.labels.liveSimpleUndone : config.labels.liveAppearanceUndone; }
                catch (error) { progress.textContent = liveError(error); }
                refreshLiveControls();
            });
            liveControls.append(label, help, liveUndo);
            if (liveAdapter()===window.wdtTabellaLiveSimple) {
                var nativeSave=document.createElement('button'); nativeSave.type='button'; nativeSave.textContent=config.labels.liveSimpleSave;
                nativeSave.addEventListener('click',function(){if(!busy && !loading) document.dispatchEvent(new CustomEvent('wdt-tabella-native-save'));});
                liveControls.append(nativeSave);
            }
            form.prepend(liveControls);
            function updateLiveContext() {
                var context = document.querySelector('.wdt-editor-ai-context');
                if (context) { if (!context.dataset.original) context.dataset.original=context.textContent; context.textContent=liveToggle.checked ? help.textContent : context.dataset.original; }
                var dirtyNotice = document.querySelector('.wdt-editor-ai-dirty');
                if (dirtyNotice && liveToggle.checked) dirtyNotice.hidden=true;
            }
            liveToggle.addEventListener('change', updateLiveContext);
            updateLiveContext();
            refreshLiveControls();
        }
        window.addEventListener('load', initLiveControls);
        document.addEventListener('click', function (event) { if (event.target.closest('.wdt-editor-ai-toggle,[data-wdt-open-tabella]')) initLiveControls(); });
        document.addEventListener('wdt-tabella-live-appearance-ready', initLiveControls);
        document.addEventListener('wdt-tabella-live-appearance', refreshLiveControls);
        var draftPanel = document.createElement('section'); draftPanel.className = 'wdt-chat-draft'; log.after(draftPanel);
        function reveal() {
            panel.hidden = false;

        }
        var browseSettings = document.querySelector('.wdt-browse-setup-toggle');
        if (browseSettings) browseSettings.addEventListener('click', function () {
            setup.hidden = !setup.hidden; browseSettings.setAttribute('aria-expanded', String(!setup.hidden));
        });
        function availability(value) {
            if (browseSettings) { browseSettings.hidden = !value; setup.hidden = value; browseSettings.setAttribute('aria-expanded', String(!value)); }
            ready = value; updateNext();
            panel.hidden = !value;
            if (value) {
                reveal();
                var container = document.querySelector('#wdt-ai-setup');
                if (container) { container.hidden = true; document.querySelector('.wdt-setup-toggle').setAttribute('aria-expanded', 'false'); }
            }
        }
        document.addEventListener('wdt-tabella-ready', function (event) { availability(!!event.detail.ready); });
        try { var initial = JSON.parse(setup.dataset.status); models(initial); availability(!!initial.available); } catch (e) {}
        function message(role, text) {
            var item = document.createElement('article'); item.className = 'wdt-chat-message'; item.dataset.role = role;
            var label = document.createElement('strong'); label.textContent = config.labels[role === 'user' ? 'you' : 'assistant']; item.appendChild(label);
            var body = document.createElement('div'); body.textContent = text || ''; item.appendChild(body); log.appendChild(item);
            return {item:item, body:body};
        }
        // Defense in depth: rebuild only formatting nodes, never attributes/links/media/code.
        function formatted(target, html) {
            var parsed = new DOMParser().parseFromString(html, 'text/html');
            function copy(source, destination) {
                Array.from(source.childNodes).forEach(function (node) {
                    if (node.nodeType === 3) destination.appendChild(document.createTextNode(node.textContent));
                    else if (node.nodeType === 1 && ['P','STRONG','EM','UL','OL','LI','BR'].indexOf(node.tagName) !== -1) {
                        var safe = document.createElement(node.tagName.toLowerCase()); copy(node, safe); destination.appendChild(safe);
                    }
                });
            }
            copy(parsed.body, target);
        }
        function references(target, data) {
            if (!Array.isArray(data.resources) || !data.resources.length) return;
            var details = document.createElement('details'); details.className = 'wdt-chat-references'; details.open = data.resources.length <= 5;
            var summary = document.createElement('summary'); summary.textContent = config.labels.openItems + ' (' + data.resources.length + ')'; details.appendChild(summary);
            var list = document.createElement('ul');
            data.resources.forEach(function (item) {
                try {
                    var url = new URL(item.editorUrl, location.href); if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) return;
                    var li = document.createElement('li'), choose=document.createElement('button'), link = document.createElement('a');
                    choose.type='button';choose.textContent=item.title+' · #'+item.id;
                    choose.addEventListener('click',function(){if(!busy&&!loading)send((item.kind==='chart'?config.labels.useChart:config.labels.useTable).replace('%d',String(item.id)));});
                    link.href=url.href;link.textContent=config.labels.openEditor;link.target='_blank';link.rel='noopener noreferrer';
                    li.appendChild(choose);li.appendChild(link);list.appendChild(li);
                } catch (error) {}
            }); details.appendChild(list); target.appendChild(details);
        }
        // Comparison link for a Premium feature: the address comes from the server, is shown once per conversation and must be an admin page of this site.
        var premiumShown = false;
        function premiumLink(target, notice) {
            if (!notice || typeof notice !== 'object') return;
            if (typeof notice.message === 'string' && notice.message) { var said = document.createElement('p'); said.textContent = notice.message; target.appendChild(said); }
            if (premiumShown || typeof notice.url !== 'string' || !notice.url || typeof notice.label !== 'string') return;
            try {
                var url = new URL(notice.url, location.href); if (url.origin !== location.origin || url.pathname.indexOf('/wp-admin/') === -1) return;
                var line = document.createElement('p'), link = document.createElement('a'); line.className = 'wdt-tabella-premium';
                link.href = url.href; link.textContent = notice.label; link.target = '_blank'; link.rel = 'noopener noreferrer'; line.appendChild(link); target.appendChild(line); premiumShown = true;
            } catch (error) {}
        }
        function fill(value) { input.value = value; input.dispatchEvent(new Event('input', {bubbles:true})); input.focus({preventScroll:true}); }
        suggestions.addEventListener('click', function (event) { var button = event.target.closest('button'); if (button && !busy) fill(button.dataset.prompt || button.textContent); });
        function contextCurrent() {
            if (!config.editorContext) return true;
            var id = Number(new URL(location.href).searchParams.get(config.editorContext.kind === 'chart' ? 'chart_id' : 'table_id')) || 0;
            if (id === (config.editorContext.id || 0)) return true;
            // Native Save can replace the URL without reloading. Keep the old draft in its own
            // context and require a reload before using the newly saved resource's conversation.
            loading = true; editorBusy(true); progress.textContent = config.labels.editorReload;
            panel.querySelector('.wdt-chat-reset').disabled = true; input.disabled = true;
            form.querySelectorAll('button,select').forEach(function(button){button.disabled = true;});
            var reload = document.querySelector('.wdt-editor-ai-reload'); if (reload) reload.hidden = false;
            return false;
        }
        function renderRowReview(target, review) {
            if (!review || !Array.isArray(review.items) || !config.editorContext || review.table_id !== config.editorContext.id) return;
            var box=document.createElement('section');box.className='wdt-row-review';
            var title=document.createElement('h3');title.textContent=config.labels.rowReview;box.append(title);
            researchSources(box, review.research);
            var names=review.labels && typeof review.labels==='object' ? review.labels : {};
            if (review.research) {
                var facts=document.createElement('p');facts.className='wdt-row-review-facts';
                var when=review.research.retrievedAt ? new Date(review.research.retrievedAt) : null;
                var tally={update:0,insert:0,'delete':0};review.items.forEach(function(item){if(tally[item.action]!=null)tally[item.action]++;});
                facts.textContent=config.labels.rowReplaceCount.replace('%1$d',tally.update).replace('%2$d',tally.insert).replace('%3$d',tally['delete'])+(when && !isNaN(when) ? ' '+config.labels.researchRetrieved.replace('%s',when.toLocaleString()) : '');box.append(facts);
                if (Array.isArray(review.mapping) && review.mapping.length) {
                    var matching=document.createElement('details'),matchingTitle=document.createElement('summary'),pairs=document.createElement('dl');matching.className='wdt-row-review-mapping';matching.open=true;
                    matchingTitle.textContent=config.labels.researchMappingTitle;matching.append(matchingTitle);
                    review.mapping.forEach(function(pair){var from=document.createElement('dt'),to=document.createElement('dd');from.textContent=pair.source;to.textContent='→ '+pair.field;pairs.append(from,to);});
                    matching.append(pairs);box.append(matching);
                }
            }
            function rowEntry(item, into) {
                var entry=document.createElement('details'),caption=document.createElement('summary'),gone=item.action==='delete',shown=gone?(item.before||{}):item.values;
                caption.textContent=item.action==='insert'?config.labels.rowInsert:(gone?config.labels.rowDelete:config.labels.rowUpdate)+' #'+item.row_id;entry.append(caption);entry.open=gone;
                var list=document.createElement('dl');Object.keys(shown).forEach(function(key){var term=document.createElement('dt'),value=document.createElement('dd');term.textContent=typeof names[key]==='string' && names[key] ? names[key] : key;value.textContent=gone?(shown[key]==null?'':shown[key]):(item.before && item.before[key] != null ? item.before[key]+' → ' : '')+item.values[key];list.append(term,value);});entry.append(list);into.append(entry);
            }
            review.items.forEach(function(item){if(item.action!=='delete')rowEntry(item,box);});
            var removed=review.items.filter(function(item){return item.action==='delete';}),confirmDelete=null;
            if (removed.length) {
                // Deleting is permanent, so it gets its own block and its own explicit confirmation.
                var danger=document.createElement('section'),dangerTitle=document.createElement('h4'),agree=document.createElement('label');danger.className='wdt-row-review-deletes';
                dangerTitle.textContent=config.labels.rowDeleteTitle.replace('%d',removed.length);danger.append(dangerTitle);
                removed.forEach(function(item){rowEntry(item,danger);});
                confirmDelete=document.createElement('input');confirmDelete.type='checkbox';agree.append(confirmDelete,' '+config.labels.rowDeleteConfirm.replace('%d',removed.length));danger.append(agree);box.append(danger);
            }
            var actions=document.createElement('div');actions.className='wdt-row-review-actions';
            var apply=document.createElement('button'),dismiss=document.createElement('button');apply.type=dismiss.type='button';apply.textContent=config.labels.rowApply;dismiss.textContent=config.labels.rowDiscard;actions.append(apply,dismiss);box.append(actions);
            // The panel re-enables its buttons after every request; an unconfirmed deletion must stay locked.
            function gate(){var locked=!!confirmDelete&&!confirmDelete.checked;apply.disabled=locked;if(locked)apply.dataset.wdtLocked='1';else delete apply.dataset.wdtLocked;}
            if (confirmDelete) { gate(); confirmDelete.addEventListener('change',gate); }
            var status=document.createElement('p');status.className='wdt-row-review-status';status.setAttribute('role','status');box.append(status);
            // Forget it on the server too, or the dismissed review would come back after a reload.
            dismiss.addEventListener('click',function(){box.remove();request('rows-discard',{table_id:review.table_id,token:review.token},20000).catch(function(){});});
            apply.addEventListener('click',async function(){
                if(busy||loading||!contextCurrent()||(confirmDelete&&!confirmDelete.checked))return;
                if(!document.dispatchEvent(new CustomEvent('wdt-tabella-before-request',{cancelable:true})))return;
                busy=true;apply.disabled=dismiss.disabled=true;if(confirmDelete)confirmDelete.disabled=true;
                status.textContent='';
                try {await request('rows-apply',confirmDelete?{table_id:review.table_id,token:review.token,confirm_deletes:removed.length}:{table_id:review.table_id,token:review.token},60000);actions.replaceChildren();var note=document.createElement('p');note.textContent=config.labels.rowApplied;var reload=document.createElement('button');reload.type='button';reload.textContent=config.labels.rowReload;reload.addEventListener('click',function(){location.reload();});actions.append(note,reload);document.dispatchEvent(new CustomEvent('wdt-tabella-applied'));}
                catch(error){
                    // The review itself says what happened; only outcomes that can still succeed keep Apply.
                    status.textContent=error.name==='AbortError'?config.labels.rowApplyTimeout:error.message;dismiss.disabled=false;
                    if(['tabella_rows_stale','tabella_rows_expired','tabella_rows_failed','tabella_rows_unconfirmed'].indexOf(error.code)!==-1)apply.remove();else{if(confirmDelete)confirmDelete.disabled=false;gate();}
                }
                finally{busy=false;}
            });target.append(box);
        }
        function editorContext() { return config.editorContext ? {kind:config.editorContext.kind,id:config.editorContext.id || 0} : null; }
        async function request(path, data, limit) {
            if (!contextCurrent()) throw new Error(config.labels.editorReload);
            var stop = limit ? new AbortController() : null, timer = stop ? setTimeout(function () { stop.abort(); }, limit) : 0, response, result;
            try {
                response = await fetch(config.restUrl + path, {method:data ? 'POST' : 'GET', credentials:'same-origin', cache:'no-store', signal:stop ? stop.signal : undefined, headers:{'X-WDT-Context':contextKey,'X-WP-Nonce':config.nonce,'Content-Type':'application/json'}, body:data ? JSON.stringify(data) : undefined});
                try { result = await response.json(); } catch (parseError) { if (parseError.name === 'AbortError') throw parseError; result = null; }
            } finally { clearTimeout(timer); }
            if (!contextCurrent()) throw new Error(config.labels.editorReload);
            if (!response.ok || !result) { var failure = new Error((result && result.message) || config.labels.chatError); failure.code = (result && result.code) || ''; throw failure; }
            return result;
        }
        var editor = null, editorEditing = false;
        var homeAnchor = document.createComment('composer-home'); if(home) home.before(homeAnchor);
        function updateNext() { var next = planPanel && planPanel.querySelector('.wdt-plan-continue'); if (next) next.disabled = busy || loading || editorEditing || !ready; }
        function editorLock(value) { editorEditing = value; panel.querySelector('.wdt-chat-reset').disabled=value; input.disabled = value || !ready; form.querySelectorAll('button,select').forEach(function(b){b.disabled=value;}); updateNext(); }
        async function editorAction(path, data) {
            if (busy || loading) throw new Error(config.labels.editorWait);
            if (['edit-apply','bulk-apply'].includes(path) && !document.dispatchEvent(new CustomEvent('wdt-tabella-before-request',{cancelable:true}))) throw new Error(config.labels.editorReload);
            busy = true;
            try { var result = await request(path, Object.assign({revision:draft.revision || ''}, data || {})); showDraft(result.draft); return result; }
            catch(error) {
                if(path === 'chart-apply' || path === 'source-apply' || path === 'source-prepare' || path === 'source-map' || path === 'bulk-apply' || path === 'edit-apply' || path === 'apply' || path === 'editor-change' || path === 'editor-undo') {
                    try { showDraft((await request('draft')).draft); }
                    catch(ignored) { loading = true; }
                }
                throw error;
            } finally { busy = false; editorBusy(loading); updateNext(); }
        }
        window.addEventListener('beforeunload', function(event){ if(editorEditing){event.preventDefault();event.returnValue='';} });
        function editorBusy(value) { if(editor) editor.setBusy(value); }

        var researchPanel=document.createElement('section');draftPanel.after(researchPanel);
        function researchSources(target, research) {
            research = arguments.length > 1 ? research : draft.research;
            if(!research || !Array.isArray(research.sources))return;
            var section=document.createElement('section');section.className='wdt-research-sources';section.appendChild(node('strong',config.labels.researchSources));
            section.appendChild(node('p',research.summary));
            research.sources.forEach(function(source){var url;try{url=new URL(source.url);}catch(e){return;}if(url.protocol!=='https:')return;var a=node('a',source.title);a.href=url.href;a.target='_blank';a.rel='noopener noreferrer';section.appendChild(a);section.appendChild(document.createElement('br'));});target.appendChild(section);
        }
        var chartCanvas = null, chartLibrary = null;
        function previewChart(canvas, chart) {
            if (!chartLibrary) chartLibrary = window.Chart ? Promise.resolve() : new Promise(function(resolve,reject){
                var script=document.createElement('script'); script.src=config.chartLibraryUrl;script.onload=resolve;script.onerror=reject;document.head.appendChild(script);
            });
            chartLibrary.then(function(){
                if(!canvas.isConnected || !window.Chart)return;
                var table=chart.table, keys=table.columns.map(function(column){return column.name;}), colors=['#ff6384','#36a2eb','#ffce56','#4bc0c0','#9966ff','#ff9f40','#a6cee3','#6a3d9a','#b15928','#fb9a99'];
                var labelIndex=keys.indexOf(chart.columns[0]);
                chartCanvas=new window.Chart(canvas,{type:chart.type==='column'||chart.type==='bar'?'bar':chart.type,data:{labels:table.rows.map(function(row){return row[labelIndex];}),datasets:chart.columns.slice(1).map(function(key,i){return {label:(chart.columnLabels||[])[i+1]||key,data:table.rows.map(function(row){var value=row[keys.indexOf(key)];return value===null||value===''||!Number.isFinite(Number(value))?null:Number(value);}),borderColor:chart.type==='pie'?'#fff':colors[i%colors.length],borderWidth:1,backgroundColor:chart.type==='pie'?colors:colors[i%colors.length]+'33'};})},options:{responsive:true,maintainAspectRatio:false,animation:false,indexAxis:chart.type==='bar'?'y':'x',plugins:{title:{display:true,text:chart.title}}}});
            }).catch(function(){chartLibrary=null;});
        }
        var planPanel = document.createElement('section'); planPanel.className = 'wdt-chat-plan'; planPanel.hidden = true; draftPanel.before(planPanel);
        function showPlan() {
            planPanel.replaceChildren();
            var tracked = draft.executionPlan && draft.executionPlan.version === 1 && Array.isArray(draft.executionPlan.steps);
            var steps = tracked ? draft.executionPlan.steps : (draft.plan || []).map(function(label){return {label:label,status:'pending'};});
            planPanel.hidden = !steps.length;
            if (!steps.length) return;
            planPanel.appendChild(node('strong', config.labels.plan));
            var list = document.createElement('ol');
            var statuses = {pending:'planPending',awaiting_review:'planReview',completed:'planCompleted',blocked:'planBlocked',awaiting_input:'planInput'};
            steps.forEach(function(step) {
                var li = document.createElement('li'), state = Object.prototype.hasOwnProperty.call(statuses,step.status) ? step.status : 'pending';
                li.dataset.state = state;
                li.appendChild(node('span',typeof step.label === 'string' ? step.label : ''));
                var badge = node('small',config.labels[statuses[state]]); li.appendChild(badge); list.appendChild(li);
            });
            planPanel.appendChild(list); planPanel.appendChild(node('p',config.labels.planNote));
            var continuation = draft.continuation;
            if (tracked && continuation && continuation.available === true && typeof continuation.planId === 'string' && typeof continuation.stepId === 'string') {
                var next = node('button', config.labels.continuePlan); next.type = 'button'; next.className = 'wdt-plan-continue';
                next.disabled = busy || loading || editorEditing || !ready;
                next.addEventListener('click', function () { send(config.labels.continuePlan, continuation); });
                planPanel.appendChild(next);
            }
        }
        function showDraft(value) {
            if(chartCanvas){chartCanvas.destroy();chartCanvas=null;}

            var previousState=draft.state;
            draft = value || {};
            showPlan();
            panel.classList.toggle('wdt-has-source',!!draft.source);
            researchPanel.replaceChildren(); researchSources(researchPanel);
            if (!loading && previousState !== draft.state && ['edit_applied','bulk_applied'].includes(draft.state)) document.dispatchEvent(new CustomEvent('wdt-tabella-applied',{detail:draft}));
            if((draft.source||draft.bulk)&&!history.length){suggestions.hidden=true;log.replaceChildren();message('assistant',draft.source?(draft.source.form?config.labels.formNote:config.labels.sourceReady):config.labels.bulkReady);}
            if (draft.chart) {
                if(editor) {editor.destroy();editor=null;}
                panel.classList.remove('wdt-has-editor'); if(home) homeAnchor.after(home);
                draftPanel.replaceChildren(); draftPanel.hidden=false;
                var title=node('h3',config.labels.chartReview); draftPanel.appendChild(title);
                draftPanel.appendChild(node('p',draft.chart.title+' · '+draft.chart.type+' · '+(draft.chart.engine||'chartjs')));
                draftPanel.appendChild(node('p',draft.chart.table ? draft.chart.table.title : draft.chart.sourceTitle));
                draftPanel.appendChild(node('p',(draft.chart.columnLabels||draft.chart.columns).join(' · ')));
                if(draft.chart.snapshot){var shot=draft.chart.snapshot,shotNote=node('p',config.labels.chartSnapshot.replace('%1$s',shot.total).replace('%2$s',shot.typeLabel).replace('%3$s',shot.groupLabel).replace('%4$s',shot.shown).replace('%5$s',shot.groups)+((shot.filter||[]).length?' '+shot.filter.map(function(f){return f.label;}).join('; ')+'.':'')+(shot.repeats?' '+config.labels.chartSnapshotRepeats:''));shotNote.className='wdt-chart-snapshot';draftPanel.appendChild(shotNote);}
                if(draft.chart.table&&draft.chart.table.kind==='wp_posts'){var liveNote=node('p',config.labels.chartLiveSource.replace('%1$s',draft.chart.table.total).replace('%2$s',draft.chart.table.typeLabel||draft.chart.table.postType)+((draft.chart.table.filter||[]).length?' '+draft.chart.table.filter.map(function(f){return f.label;}).join('; '):''));liveNote.className='wdt-chart-live-source';draftPanel.appendChild(liveNote);}
                {
                    var preview=document.createElement('div');preview.style.cssText='height:260px;background:white;border-radius:12px;padding:12px;margin:16px 0';var canvas=document.createElement('canvas');preview.appendChild(canvas);draftPanel.appendChild(preview);
                    var previewNote=node('p',config.labels.chartPreviewLoading);draftPanel.appendChild(previewNote);
                    var chartRevision=draft.revision,chartSpec=draft.chart;
                    request('chart-preview',{revision:chartRevision}).then(function(result){
                        if(!canvas.isConnected||draft.revision!==chartRevision)return;
                        previewChart(canvas,Object.assign({},chartSpec,{table:result.table}));previewNote.textContent=result.live?config.labels.chartLiveSample:(result.sampled?config.labels.chartSample:config.labels.chartVisual);
                    }).catch(function(error){if(canvas.isConnected){preview.remove();previewNote.textContent=error.message;}});
                }
                if(draft.chart.table) {
                    var data=document.createElement('table');var heading=document.createElement('tr');
                    draft.chart.table.columns.forEach(function(c){heading.appendChild(node('th',c.name));});data.appendChild(heading);
                    draft.chart.table.rows.forEach(function(row){var tr=document.createElement('tr');row.forEach(function(v){tr.appendChild(node('td',String(v)));});data.appendChild(tr);});
                    var scroll=document.createElement('div');scroll.className='wdt-draft-scroll';scroll.appendChild(data);draftPanel.appendChild(scroll);
                }
                draftPanel.appendChild(node('p',draft.state==='chart_created'?config.labels.chartCreated:(draft.state==='chart_preview'?config.labels.chartReviewNote:config.labels.reviewCreation)));
                if(draft.state==='chart_created') {
                    var link=node('a',config.labels.openCreatedChart),url=new URL(draft.editorUrl,location.href);
                    if(url.origin===location.origin){link.href=url.href;draftPanel.appendChild(link);}
                    var shortcode=node('p','');shortcode.appendChild(node('code','[wpdatachart id='+draft.chartId+']'));draftPanel.appendChild(shortcode);
                } else if(draft.state==='chart_preview') {
                    var approve=node('button',draft.chart.table?config.labels.chartCreate:config.labels.chartCreateExisting);approve.type='button';approve.className='wdt-draft-create';
                    approve.addEventListener('click',async function(){
                        if(busy||loading||editorEditing)return;busy=true;approve.disabled=true;progress.textContent=config.labels.creating;
                        try{var result=await request('chart-apply',{revision:draft.revision});showDraft(result.draft);progress.textContent=config.labels.chartCreated;}
                        catch(error){progress.textContent=error.message;try{showDraft((await request('draft')).draft);}catch(ignored){loading=true;}}
                        finally{busy=false;approve.disabled=false;updateNext();}
                    });draftPanel.appendChild(approve);
                }
                if(draft.state!=='applying'){var discard=node('button',config.labels.discardDraft);discard.type='button';discard.addEventListener('click',resetConversation);draftPanel.appendChild(discard);}
                return;
            }
            if (draft.edit && draft.edit.kind==='simple' && window.wdtTabellaLiveSimple && window.wdtTabellaLiveSimple.read()) { draftPanel.replaceChildren(); return; }
            if (window.wdtTableEditor && (((draft.source || draft.bulk) && ['source_preview','source_created','bulk_preview','bulk_applied'].includes(draft.state)) || (draft.table && ['preview','created'].includes(draft.state)) || (draft.edit && ['edit_preview','edit_applied'].includes(draft.state)))) {
                if (!editor) { draftPanel.replaceChildren(); editor = window.wdtTableEditor.mount(draftPanel, {request:request,action:editorAction,onEditing:editorLock,labels:config.labels}); }
                draftPanel.hidden = false; panel.hidden = false; panel.classList.add('wdt-has-editor'); if(home) panel.appendChild(home); editor.update(draft); editorBusy(busy || loading); return;
            }
            if(editor) { editor.destroy(); editor=null; editorLock(false); }
            panel.classList.remove('wdt-has-editor'); if(home) homeAnchor.after(home); draftPanel.replaceChildren(); draftPanel.hidden = !draft.table && !(draft.plan || []).length && !['applying','needs_review'].includes(draft.state);
            if (!draftPanel.hidden && draft.state !== 'applying') {
                var discard = document.createElement('button'); discard.type = 'button'; discard.className = 'wdt-draft-discard';
                discard.textContent = config.labels.discardDraft;
                discard.addEventListener('click', resetConversation); draftPanel.appendChild(discard);
            }
            if (!draft.table) {
                if (['applying','needs_review'].includes(draft.state)) { var recovery = document.createElement('p'); recovery.textContent = config.labels.reviewCreation; draftPanel.appendChild(recovery); }
                return;
            }
            var stages = document.createElement('p'); stages.className = 'wdt-draft-stages';
            stages.textContent = draft.state === 'created' ? config.labels.stagesCreated : (['applying','needs_review'].includes(draft.state) ? config.labels.stagesRecovery : config.labels.stagesPreview); draftPanel.appendChild(stages);
            var title = document.createElement('h3'); title.textContent = draft.table.title; draftPanel.appendChild(title);
            var note = document.createElement('p'); note.textContent = draft.state === 'created' ? config.labels.created : (['applying','needs_review'].includes(draft.state) ? config.labels.reviewCreation : config.labels.previewNote); draftPanel.appendChild(note);
            var scroll = document.createElement('div'); scroll.className = 'wdt-draft-scroll';
            var table = document.createElement('table'), head = document.createElement('thead'), row = document.createElement('tr');
            draft.table.columns.forEach(function (column) { var th = document.createElement('th'); th.textContent = column.name + ' · ' + column.type; row.appendChild(th); }); head.appendChild(row); table.appendChild(head);
            var body = document.createElement('tbody'); draft.table.rows.forEach(function (values) { var tr = document.createElement('tr'); values.forEach(function (value) { var td = document.createElement('td'); td.textContent = value; tr.appendChild(td); }); body.appendChild(tr); }); table.appendChild(body); scroll.appendChild(table); draftPanel.appendChild(scroll);
            if (draft.state === 'created') {
                var link = document.createElement('a'); var url = new URL(draft.editorUrl, location.href);
                if (url.origin === location.origin) { link.href = url.href; link.textContent = config.labels.openCreated; draftPanel.appendChild(link); }
            } else if (draft.state === 'preview') {
                var create = document.createElement('button'); create.type = 'button'; create.className = 'wdt-draft-create'; create.textContent = config.labels.createReviewed;
                create.addEventListener('click', async function () {
                    if (busy || loading || editorEditing) return; busy = true; create.disabled = true; progress.textContent = config.labels.creating;
                    try { var result = await request('apply', {revision:draft.revision}); showDraft(result.draft); progress.textContent = config.labels.created; }
                    catch (error) { progress.textContent = error.message; try { showDraft((await request('draft')).draft); } catch (ignored) {} }
                    finally { busy = false; create.disabled = false; updateNext(); }
                }); draftPanel.appendChild(create);
            }
        }
        var dataPanel=document.createElement('section');dataPanel.className='wdt-source-panel';dataPanel.hidden=true;draftPanel.before(dataPanel);
        function node(tag,text){var n=document.createElement(tag);if(text)n.textContent=text;return n;}
        dataPanel.appendChild(node('h3',config.labels.addData));
        var media=node('button',config.labels.chooseMedia);media.type='button';dataPanel.appendChild(media);
        var selected=node('p');dataPanel.appendChild(selected);var attachmentId=0;
        function dataField(label,type){var wrap=node('label',label),field=node(type||'input');wrap.appendChild(field);dataPanel.appendChild(wrap);return field;}
        var sourceUrl=dataField(config.labels.sourceUrl);sourceUrl.type='url';sourceUrl.placeholder='https://';
        var sourceTitle=dataField(config.labels.sourceTitle);sourceTitle.maxLength=200;
        var sourceType=dataField(config.labels.sourceType,'select');[['auto',config.labels.sourceAuto],['csv',config.labels.sourceCsv],['xls',config.labels.sourceExcel],['json',config.labels.sourceJson],['ivyforms','IvyForms'],['forminator','Forminator']].filter(function(item){var e=config.edition,form=item[0]==='ivyforms'||item[0]==='forminator';return !e||item[0]==='auto'||(e.sourceTypes.indexOf(item[0])!==-1&&(!form||e.features.indexOf('forms')!==-1));}).forEach(function(item){sourceType.add(new Option(item[1],item[0]));});
        var advanced=node('details');advanced.className='wdt-source-options';advanced.appendChild(node('summary',config.labels.sourceOptions));dataPanel.appendChild(advanced);advanced.appendChild(sourceTitle.parentElement);advanced.appendChild(sourceType.parentElement);
        var sourceBar=node('div');sourceBar.className='wdt-source-bar';dataPanel.insertBefore(sourceBar,media);sourceBar.appendChild(sourceUrl.parentElement);sourceBar.appendChild(media);
        var formSelect=dataField(config.labels.formSelect,'select');
        var formFields=dataField(config.labels.formFields,'select');formFields.multiple=true;formFields.size=5;
        formSelect.parentElement.hidden=true;formFields.parentElement.hidden=true;
        var formLoad=0;
        async function loadFormFields(){
            var generation=++formLoad;formFields.replaceChildren();previewSource.disabled=true;
            if(!formSelect.value)return;
            try{var response=await request('forms'+(config.restUrl.includes('?')?'&':'?')+'type='+encodeURIComponent(sourceType.value)+'&id='+encodeURIComponent(formSelect.value));
                if(generation!==formLoad)return;
                (response.fields||[]).forEach(function(field){var option=new Option(field.label,field.id);option.selected=formFields.options.length<20;formFields.add(option);});
                sourceStatus.textContent=formFields.options.length?'':config.labels.formEmpty;
            }catch(e){if(generation===formLoad)sourceStatus.textContent=e.message;}
            finally{if(generation===formLoad)previewSource.disabled=!formFields.options.length;}
        }
        async function sourceControls(){
            var isForm=['ivyforms','forminator'].includes(sourceType.value),selectionLoad=++formLoad;
            media.hidden=isForm;selected.hidden=isForm;sourceUrl.parentElement.hidden=isForm;
            formSelect.parentElement.hidden=!isForm;formFields.parentElement.hidden=!isForm;
            previewSource.disabled=false;if(!isForm)return;
            var selectedType=sourceType.value;formSelect.replaceChildren();formFields.replaceChildren();previewSource.disabled=true;sourceStatus.textContent=config.labels.formLoading;
            try{var response=await request('forms');if(sourceType.value!==selectedType||selectionLoad!==formLoad)return;
                (response.forms||[]).filter(function(item){return item.type===selectedType;}).forEach(function(item){formSelect.add(new Option(item.title+' · #'+item.formId,item.formId));});
                sourceStatus.textContent=formSelect.options.length?'':config.labels.formEmpty;await loadFormFields();
            }catch(e){sourceStatus.textContent=e.message;}
        }
        sourceType.addEventListener('change',sourceControls);formSelect.addEventListener('change',loadFormFields);
        var previewSource=node('button',config.labels.sourcePreview);previewSource.type='button';dataPanel.appendChild(previewSource);
        var sourceActions=node('div');sourceActions.className='wdt-source-actions';dataPanel.appendChild(sourceActions);sourceActions.appendChild(previewSource);
        var sourceStatus=node('p');sourceStatus.setAttribute('role','status');dataPanel.appendChild(sourceStatus);
        var fallback=node('a',config.labels.sourceFallback);fallback.href='admin.php?page=wpdatatables-constructor&source&wdt_ui=preview';dataPanel.appendChild(fallback);
        var closeData=node('button',config.labels.sourceClose);closeData.type='button';closeData.addEventListener('click',function(){dataPanel.hidden=true;});sourceActions.appendChild(closeData);sourceUrl.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();previewSource.click();}});
        function openData(url){dataPanel.hidden=false;if(url){attachmentId=0;selected.textContent='';sourceUrl.value=url;sourceType.value='auto';}sourceControls();sourceUrl.focus();dataPanel.scrollIntoView({block:'nearest'});}
        var addData=form.querySelector('.wdt-data-start');if(!addData){addData=node('button',config.labels.addData);addData.type='button';addData.className='wdt-data-start';(form.querySelector('.wdt-browse-chat-actions')||form).prepend(addData);}
        if(!config.sourceSupported&&config.editorContext&&config.editorContext.id)addData.hidden=true;
        addData.addEventListener('click',function(e){if(!config.sourceSupported){if(addData.tagName==='BUTTON')location.href=config.constructorUrl;return;}e.preventDefault();if(!busy&&!loading&&!editorEditing)openData();});
        sourceUrl.addEventListener('input',function(){attachmentId=0;selected.textContent='';sourceType.value='auto';});
        media.addEventListener('click',function(){
            if(!window.wp||!wp.media){sourceStatus.textContent=config.labels.sessionError;return;}
            var picker=wp.media({title:config.labels.chooseMedia,button:{text:config.labels.addData},multiple:false});
            // Native modal dialogs make WordPress's body-level media frame inert.
            // Temporarily yield the top layer; preserve the conversation and data form.
            var dialog=media.closest('dialog[open]');
            if(dialog){dialog.dataset.wdtMediaSuspended='true';dialog.close();}
            picker.on('close',function(){
                setTimeout(function(){
                    if(dialog){delete dialog.dataset.wdtMediaSuspended;if(dialog.isConnected&&!dialog.open)dialog.showModal();}
                    if(media.isConnected)media.focus();
                    picker.remove();
                },0);
            });
            picker.on('select',function(){var file=picker.state().get('selection').first().toJSON();attachmentId=file.id;sourceUrl.value=file.url||'';selected.textContent=file.filename||file.title;sourceTitle.value=file.title||'';sourceType.value='auto';});picker.open();
        });
        previewSource.addEventListener('click',async function(){
            if(busy||loading||editorEditing)return;previewSource.disabled=true;sourceStatus.textContent=config.labels.sourcePreparing;
            // Without a typed name the table is named after the chosen form or the file in the link.
            var fallbackTitle=function(){
                var option=formSelect.selectedOptions[0];
                if((sourceType.value==='ivyforms'||sourceType.value==='forminator')&&option&&option.textContent)return option.textContent.replace(/\s·\s#\d+$/,'');
                try{var name=decodeURIComponent(new URL(sourceUrl.value,location.href).pathname.split('/').pop()).replace(/\.[a-z0-9]{2,5}$/i,'').replace(/[-_+]+/g,' ').trim();if(name)return name.slice(0,80);}catch(e){}
                return config.labels.sourceUntitled;
            };
            try{await editorAction('source-prepare',{source:{attachmentId:attachmentId,url:sourceUrl.value,type:sourceType.value,title:sourceTitle.value||fallbackTitle(),formId:Number(formSelect.value),fieldIds:Array.from(formFields.selectedOptions).map(function(option){return option.value;})}});sourceStatus.textContent='';dataPanel.hidden=true;}
            catch(e){sourceStatus.textContent=e.message;}finally{previewSource.disabled=false;}
        });
        function restoreHistory() {
            history = [];
            log.replaceChildren(welcome.cloneNode(true));
            if (draft.history && draft.history.length) {
                history = draft.history; log.replaceChildren();
                history.forEach(function (entry, index) {
                    if (index === history.length - 1 && entry.role === 'assistant' && draft.reply && draft.reply.html) { var restored = message('assistant').body; formatted(restored, draft.reply.html); references(restored, draft.reply); }
                    else message(entry.role, entry.content);
                });
                suggestions.hidden = true;
                // A restored conversation opens on its latest message; again after layout, once the draft panel has its size.
                log.scrollTop = log.scrollHeight;
                window.requestAnimationFrame(function () { log.scrollTop = log.scrollHeight; });
                // A closed chat has no layout to scroll, so the scroll is repeated when it opens.
                restoredHidden = !log.clientHeight;
            }
        }
        var restoredHidden = false;
        if (window.ResizeObserver) new ResizeObserver(function () { if (restoredHidden && log.clientHeight) { restoredHidden = false; log.scrollTop = log.scrollHeight; } }).observe(log);
        request('draft').then(function (result) {
            showDraft(result.draft);
            restoreHistory();
            // A prepared review outlives a reload for as long as the server still accepts its token.
            var kept=draft.rowReview;
            if (kept && kept.usable===true && kept.state==='review' && config.editorContext && kept.table_id===config.editorContext.id) { suggestions.hidden=true; renderRowReview(message('assistant',config.labels.rowReviewRestored).body,kept); }
        }).catch(function (error) { progress.textContent = error.message; }).finally(function () { loading = false; editorBusy(false); updateNext(); if(resetAfterLoad){resetAfterLoad=false;resetConversation();} });
        var resetConfirmation=null, resetAfterLoad=false;
        async function resetConversation(confirmed) {
            if (busy || loading || editorEditing) return;
            if (draft.state === 'needs_review' && confirmed !== true) {
                if(resetConfirmation)return;
                var revision=draft.revision,box=document.createElement('div');resetConfirmation=box;box.className='wdt-chat-message';box.setAttribute('role','group');box.setAttribute('aria-label',config.labels.resetReview);
                var warning=document.createElement('p');warning.textContent=config.labels.resetReview;box.appendChild(warning);
                function close(){box.remove();resetConfirmation=null;}
                var yes=document.createElement('button');yes.type='button';yes.textContent=config.labels.resetConfirm;yes.addEventListener('click',function(){close();if(draft.revision!==revision){progress.textContent=config.labels.editorWait;return;}resetConversation(true);});box.appendChild(yes);
                var no=document.createElement('button');no.type='button';no.textContent=config.labels.resetCancel;no.addEventListener('click',close);box.appendChild(no);progress.after(box);yes.focus();return;
            }

            busy = true;
            try {
                await request('reset', {revision:draft.revision || '',context:editorContext()}); showDraft({});
                history = []; premiumShown = false; log.replaceChildren(welcome.cloneNode(true)); suggestions.replaceChildren.apply(suggestions, startingPoints.map(function (child) { return child.cloneNode(true); })); progress.textContent = ''; suggestions.hidden = false; fill('');
            } catch (error) { progress.textContent = error.message; }
            finally { busy = false; }
        }
        panel.querySelector('.wdt-chat-reset').addEventListener('click', resetConversation);
        document.querySelectorAll('[data-wdt-open-tabella]').forEach(function(button){button.addEventListener('click',function(){if(config.editorContext&&!config.editorContext.id){if(loading)resetAfterLoad=true;else resetConversation();}});});
        // Clearing a whole Simple table waits for an explicit confirmation, like deleting rows.
        function clearConfirm(target, data) {
            var box=document.createElement('section'),title=document.createElement('h4'),text=document.createElement('p'),agree=document.createElement('label'),check=document.createElement('input'),actions=document.createElement('div'),apply=document.createElement('button'),cancel=document.createElement('button');
            box.className='wdt-row-review-deletes wdt-simple-clear';actions.className='wdt-row-review-actions';check.type='checkbox';apply.type=cancel.type='button';
            title.textContent=config.labels.liveSimpleClearTitle;
            text.textContent=config.labels.liveSimpleClearText.replace('%1$d',String(data.clear.cells)).replace('%2$d',String(data.clear.formatted)).replace('%3$d',String(data.clear.merged));
            agree.append(check,' '+config.labels.liveSimpleClearConfirm);apply.textContent=config.labels.liveSimpleClearApply;cancel.textContent=config.labels.liveSimpleClearCancel;
            actions.append(apply,cancel);box.append(title,text,agree,actions);target.appendChild(box);
            function gate(){apply.disabled=!check.checked;if(check.checked)delete apply.dataset.wdtLocked;else apply.dataset.wdtLocked='1';}
            gate();check.addEventListener('change',gate);
            cancel.addEventListener('click',function(){box.remove();});
            apply.addEventListener('click',function(){
                if(busy||loading||!contextCurrent()||!check.checked)return;
                try { liveAdapter().apply(data); }
                catch (error) { box.remove(); progress.textContent=liveError(error); return; }
                liveUndo.dataset.available='true';
                var done=document.createElement('ul'),note=document.createElement('p');done.className='wdt-applied-changes';note.textContent=config.labels.liveAppearanceApplied;
                (Array.isArray(data.applied)?data.applied:[]).forEach(function(line){var entry=document.createElement('li');entry.textContent=line;done.appendChild(entry);});
                box.replaceWith(done,note);refreshLiveControls();
            });
        }
        function liveChanges(data) {
            var some=function(v){return Array.isArray(v)?v.length>0:!!v && typeof v==='object' && Object.keys(v).length>0;};
            return data.columns.length>0 || data.merges!=null || !!data.clear || ['updates','new_columns','settings','classes','structure','col_widths','row_heights'].some(function(k){return some(data[k]);});
        }
        async function send(text, continuation, researchToken) {
            if (!contextCurrent()) return;
            if (busy || loading || editorEditing || !ready || !text.trim()) return;
            initLiveControls();
            var live = !continuation ? liveSnapshot() : null;
            if (live) delete live.requires_rebuild;
            if (((liveToggle && liveToggle.checked) || (window.wdtTabellaLiveSimple && window.wdtTabellaLiveSimple.owns())) && !continuation && !live) { progress.textContent=liveUnavailable(); return; }
            if (!document.dispatchEvent(new CustomEvent('wdt-tabella-before-request',{cancelable:true,detail:live ? {mode:'live-appearance',table_id:live.table_id} : null}))) return;
            if (continuation && (draft.continuation !== continuation || continuation.available !== true)) return;
            reveal(); if (!continuation && !researchToken) fill(text);
            if (text.length > 4000 || history.length >= 12 || history.reduce(function (n, m) { return n + m.content.length; }, text.length) > 24000) { progress.textContent = config.labels.chatLimit; return; }
            busy = true; editorBusy(true);
            suggestions.hidden = true;
            panel.querySelectorAll('button').forEach(function (b) { b.disabled = true; }); form.querySelectorAll('button,select').forEach(function (b) { b.disabled = true; }); input.disabled = true;
            var pending = researchToken ? null : message('user', text); if (!continuation && !researchToken) fill('');
            var researchStep = researchToken || ''; progress.textContent = config.labels.thinking; progress.dataset.waiting = 'true';
            log.setAttribute('aria-busy', 'true');
            var stage = 0, stages = config.labels.thinkingStages || [config.labels.thinking];
            var thinkingTimer = setInterval(function () { progress.textContent = stages[stage++ % stages.length]; }, 4500);
            var controller = new AbortController(), timeout = setTimeout(function () { controller.abort(); }, 90000);
            var messages = history.concat([{role:'user',content:text}]);
            try {
                var select = modelPicker || setup.querySelector('.wdt-tabella-model');
                var post = async function (body) {
                    var response = await fetch(config.restUrl + (live ? 'live-appearance' : (continuation ? 'continue' : 'chat')), {
                        method:'POST', credentials:'same-origin', cache:'no-store', signal:controller.signal,
                        headers:{'X-WDT-Context':contextKey,'X-WP-Nonce':config.nonce, 'Content-Type':'application/json'}, body:JSON.stringify(body)
                    });
                    var data; try { data = await response.json(); } catch (parseError) { if (parseError.name === 'AbortError') throw parseError; data = {}; }
                    if (!contextCurrent()) throw new Error(config.labels.editorReload);
                    if (!response.ok) { var failed = new Error(response.status === 401 || (response.status === 403 && !/^tabella_/.test(data.code || '')) ? config.labels.sessionError : (data.message || config.labels.chatError)); failed.unverified = !!(data.data && data.data.unverified); throw failed; }
                    return data;
                };
                var liveBody = live ? Object.assign({}, live, {message:text,messages:messages.slice(-6),model:select ? select.value : ''}) : null;
                var data = await post(live ? (researchStep ? Object.assign({}, liveBody, {research_token:researchStep}) : liveBody) : continuation ? {revision:draft.revision || '',planId:continuation.planId,stepId:continuation.stepId,model:select ? select.value : ''} : {messages:messages,model:select ? select.value : '',revision:draft.revision || '',context:editorContext()});
                if (live) {
                    var liveShape = function (reply) { if (typeof reply.summary !== 'string' || !Array.isArray(reply.columns) || typeof reply.supported !== 'boolean') throw new Error(config.labels.chatError); };
                    liveShape(data);
                    if (!researchToken && data.research_step && data.research_step.stage === 'research' && typeof data.research_step.token === 'string') {
                        // A web search costs noticeably more than a normal reply, so it starts only on an explicit click.
                        var offer = message('assistant', data.summary); offer.item.classList.add('wdt-research-step');
                        researchConfirm(offer.body, text, data.research_step.token);
                        fill(''); progress.textContent = ''; log.scrollTop = log.scrollHeight;
                        return;
                    }
                    // Public research runs as separate steps, each with its own time limit; a failed step can be retried without repeating the earlier ones.
                    for (var hop = 0; hop < 2 && data.research_step && typeof data.research_step.token === 'string'; hop++) {
                        researchStep = data.research_step.token;
                        var stepNote = message('assistant', data.summary); stepNote.item.classList.add('wdt-research-step');
                        if (data.research) researchSources(stepNote.body, data.research);
                        clearInterval(thinkingTimer); progress.textContent = data.research_step.stage === 'research' ? config.labels.researchRunning : config.labels.researchMapping;
                        log.scrollTop = log.scrollHeight;
                        clearTimeout(timeout); controller = new AbortController(); timeout = setTimeout(function () { controller.abort(); }, 90000);
                        data = await post(Object.assign({}, liveBody, {research_token:researchStep}));
                        liveShape(data);
                    }
                    if (data.research_step) throw new Error(config.labels.chatError);
                    var pendingClear = data.supported && data.clear && liveAdapter() === window.wdtTabellaLiveSimple ? data : null;
                    if (data.supported && liveChanges(data) && !pendingClear) {
                        try { liveAdapter().apply(data); }
                        catch (error) { throw new Error(liveError(error)); }
                        liveUndo.dataset.available = 'true';
                    }
                    var liveReply = message('assistant', data.summary), applied = Array.isArray(data.applied) && !pendingClear ? data.applied : null;
                    if (pendingClear) clearConfirm(liveReply.body, pendingClear);
                    if (applied && applied.length) {
                        var appliedList = document.createElement('ul'); appliedList.className = 'wdt-applied-changes';
                        applied.forEach(function (line) { var entry = document.createElement('li'); entry.textContent = line; appliedList.appendChild(entry); });
                        liveReply.body.appendChild(appliedList);
                    }
                    if (Array.isArray(data.shortcodes) && data.shortcodes.length) {
                        var codes = document.createElement('ul'); codes.className = 'wdt-tabella-shortcodes';
                        data.shortcodes.forEach(function (text) {
                            if (typeof text !== 'string' || !/^\[wpdatatable_(sum|avg|min|max) [^\[\]]+\]$/.test(text)) return;
                            var entry = document.createElement('li'), code = document.createElement('code'), copyButton = document.createElement('button');
                            code.textContent = text; copyButton.type = 'button'; copyButton.className = 'button button-small'; copyButton.textContent = config.labels.shortcodeCopy;
                            copyButton.addEventListener('click', function () {
                                var done = function () { copyButton.textContent = config.labels.shortcodeCopied; };
                                // The Clipboard API exists only in secure contexts; plain-http sites fall back to a selection copy.
                                if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, function () {}); return; }
                                var range = document.createRange(), selection = window.getSelection(); range.selectNodeContents(code); selection.removeAllRanges(); selection.addRange(range);
                                try { if (document.execCommand('copy')) done(); } catch (error) {}
                            });
                            entry.append(code, ' ', copyButton); codes.appendChild(entry);
                        });
                        var codesNote = document.createElement('p'); codesNote.textContent = config.labels.shortcodesNote;
                        liveReply.body.append(codes, codesNote);
                    }
                    if (applied && !applied.length && !(data.shortcodes || []).length && !data.row_review && !data.research) {
                        var unchanged = document.createElement('p'); unchanged.textContent = config.labels.liveAppearanceNone; liveReply.body.appendChild(unchanged);
                    }
                    premiumLink(liveReply.body, data.premium);
                    if(data.row_review)renderRowReview(liveReply.body,data.row_review);
                    if(data.research)researchSources(liveReply.body,data.research);
                    if (typeof data.research_retry === 'string') researchRetry(liveReply.body, text, data.research_retry);
                    if (data.supported && liveChanges(data) && !pendingClear) {
                        var note = document.createElement('p'); note.textContent=liveAdapter().state().requires_rebuild?.length ? config.labels.liveConfigurationRebuild : config.labels.liveAppearanceApplied; liveReply.body.appendChild(note);
                    }
                    history = messages.concat([{role:'assistant',content:[data.summary].concat(applied || [], data.premium && typeof data.premium.message === 'string' ? [data.premium.message] : []).join('\n').slice(0,6000)}]);
                    suggestions.replaceChildren(); fill(''); progress.textContent=''; animateReply(liveReply.body); log.scrollTop=log.scrollHeight;
                    return;
                }
                if (typeof data.html !== 'string' || !Array.isArray(data.plan) || !Array.isArray(data.suggestions)) throw new Error(config.labels.chatError);
                var reply = message('assistant'); formatted(reply.body, data.html); premiumLink(reply.body, data.premium); references(reply.body, data);
                // Adopt the exchange before rendering: source review must not replace its first reply.
                history = (data.draft && data.draft.history) || messages.concat([{role:'assistant',content:reply.body.textContent.slice(0,6000)}]);
                if (data.draft) showDraft(data.draft);
                if(data.sourceUrl)openData(data.sourceUrl);
                document.dispatchEvent(new CustomEvent('wdt-tabella-verified'));
                suggestions.textContent = ''; data.suggestions.forEach(function (idea, index) { var b = document.createElement('button'); b.type = 'button'; b.dataset.prompt = idea; var icon = document.createElement('span'); icon.setAttribute('aria-hidden', 'true'); icon.textContent = ['✨', '🧩', '📊'][index % 3]; b.appendChild(icon); b.appendChild(document.createTextNode(' ' + idea)); suggestions.appendChild(b); });
                if (!continuation) fill(''); progress.textContent = ''; animateReply(reply.body); log.scrollTop = log.scrollHeight;
            } catch (error) {
                if (error.unverified) document.dispatchEvent(new CustomEvent('wdt-tabella-verification-failed'));
                var failure = error.name === 'AbortError' ? (researchStep ? config.labels.researchTimeout : config.labels.chatError) : error.message;
                if (researchStep && contextCurrent()) {
                    // Keep the exchange: the finished research steps stay stored on the server for a retry.
                    researchRetry(message('assistant', failure).body, text, researchStep); log.scrollTop = log.scrollHeight; failure = '';
                } else {
                    if (pending) pending.item.remove();
                    if (!continuation && contextCurrent() && !input.value) fill(text);
                }
                if (continuation) {
                    try { showDraft((await request('draft')).draft); restoreHistory(); suggestions.replaceChildren(); }
                    catch (ignored) { loading = true; }
                }
                progress.textContent = failure;
            } finally {
                clearTimeout(timeout); clearInterval(thinkingTimer); delete progress.dataset.waiting; busy = false; editorBusy(false); suggestions.hidden = !suggestions.children.length; input.disabled = false; log.removeAttribute('aria-busy');
                panel.querySelectorAll('button').forEach(function (b) { if (!b.closest('.wdt-table-editor') && !b.dataset.wdtLocked) b.disabled = false; }); form.querySelectorAll('button,select').forEach(function (b) { b.disabled = false; }); if(contextCurrent()) input.focus({preventScroll:true});
                updateNext(); refreshLiveControls();
            }
        }
        function researchConfirm(target, text, token) {
            var start = document.createElement('button'), skip = document.createElement('button'), row = document.createElement('p');
            start.type = skip.type = 'button'; start.className = 'button button-primary button-small wdt-research-confirm'; skip.className = 'button button-small wdt-research-cancel';
            start.textContent = config.labels.researchStart; skip.textContent = config.labels.researchCancel;
            start.addEventListener('click', function () { if (busy || loading || editorEditing) return; row.remove(); send(text, null, token); });
            skip.addEventListener('click', function () { row.textContent = config.labels.researchCancelled; });
            row.className = 'wdt-research-confirm-row'; row.append(start, ' ', skip); target.appendChild(row);
        }
        function researchRetry(target, text, token) {
            var again = document.createElement('button'); again.type = 'button'; again.className = 'button button-small wdt-research-retry'; again.textContent = config.labels.researchRetry;
            again.addEventListener('click', function () { if (busy || loading || editorEditing) return; again.remove(); send(text, null, token); });
            var row = document.createElement('p'); row.appendChild(again); target.appendChild(row);
        }
        function animateReply(body) {
            if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            var walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT), nodes = [], node, index = 0;
            while ((node = walker.nextNode())) nodes.push(node);
            nodes.forEach(function (text) {
                var fragment = document.createDocumentFragment();
                text.textContent.split(/(\s+)/).forEach(function (word) {
                    if (!word.trim()) { fragment.appendChild(document.createTextNode(word)); return; }
                    var span = document.createElement('span'); span.className = 'wdt-reply-word'; span.textContent = word;
                    span.style.animationDelay = Math.min(index++ * 12, 1400) + 'ms'; fragment.appendChild(span);
                });
                text.replaceWith(fragment);
            });
        }
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                if (!busy && ready) form.requestSubmit();
            }
        });
        if (!home) form.addEventListener('submit', function (event) { event.preventDefault(); send(input.value); });
        window.wdtTabellaChat = {send:send};
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
