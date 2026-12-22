/* Reusable editor island: hosts supply the draft and actions; no page/workspace assumptions. */
(function () {
    'use strict';
    if (!window.wp || !window.wp.element || !window.wp.element.useState) return;
    var E = window.wp.element, h = E.createElement;
    function Editor(props) {
        var draft = props.draft, table = draft.table, L = props.labels;
        var editing = E.useState(null), local = editing[0], setLocal = editing[1];
        var localRef = E.useRef(null);
        var pending = E.useState(''), busy = !!pending[0] || props.blocked, setPending = pending[1];
        var retryState = E.useState(0), retry = retryState[0], setRetry = retryState[1];
        var previewErrorState = E.useState(''), previewError = previewErrorState[0], setPreviewError = previewErrorState[1];
        var errorState = E.useState(''), error = errorState[0], setError = errorState[1];
        var documentState = E.useState(''), preview = documentState[0], setPreview = documentState[1];
        E.useEffect(function () {
            var active = true; setPreview(''); setPreviewError(''); setError(''); setLocal(null); localRef.current=null; props.onEditing(false);
            if (!table) return;
            props.request('editor-preview', {revision:draft.revision}).then(function (result) { if(active) setPreview(result.document); }).catch(function (e) { if(active) setPreviewError(e.message); });
            return function () { active = false; };
        }, [draft.revision, retry]);
        function edit(value) { localRef.current=value; setLocal(value); props.onEditing(!!value); }
        async function action(name, data) {
            if(busy) return; setPending(name); props.onEditing(true); setError('');
            var success=false;
            try { await props.action(name, data); setLocal(null); localRef.current=null; success=true; }
            catch(e) { setError(e.message); }
            finally { setPending(''); props.onEditing(!success && !!localRef.current); }
        }
        function field(label, value, change) {
            return h('label', null, h('span',{className:'screen-reader-text'},label),h('input',{value:value,onChange:function(e){change(e.target.value);},disabled:busy}));
        }
        function cell(row, col, value) { var next=JSON.parse(JSON.stringify(local)); next.rows[row][col]=value; setLocal(next); }
        var editable=draft.state==='preview';
        return h('section',{className:'wdt-table-editor','aria-label':L.editorTitle},
            h('header',null,h('div',null,h('small',null,draft.state==='created'?L.editorSaved:L.editorUnsaved),h('h2',null,table.title)),
                h('div',{className:'wdt-editor-actions'},
                    editable && h('button',{type:'button',disabled:busy||!!local||!(draft.editorUndo||[]).length,onClick:function(){action('editor-undo');}},L.editorUndo),
                    editable && table.kind!=='wp_posts' && !local && h('button',{type:'button',disabled:busy,onClick:function(){edit(JSON.parse(JSON.stringify(table)));}},L.editorEdit),
                    editable && h('button',{type:'button',className:'wdt-editor-primary',disabled:busy||!!local||!preview,onClick:function(){action('apply');}},pending[0]==='apply'?L.creating:L.createReviewed),
                    draft.state==='created' && h('a',{href:props.editorUrl},L.openCreated))),
            h('p',{className:'wdt-editor-caption'},table.kind==='wp_posts'?L.editorPostsCaption:L.editorCaption),
            table.kind==='wp_posts' && table.total && h('p',{className:'wdt-editor-caption wdt-editor-posts-total'},L.editorPostsTotal.replace('%1$s',table.total).replace('%2$s',table.typeLabel||table.postType)),
            table.kind==='wp_posts' && (table.filter||[]).length>0 && h('p',{className:'wdt-editor-caption wdt-editor-posts-filter'},L.editorPostsFilter.replace('%s',table.filter.map(function(f){return f.label;}).join('; '))),
            error && h('p',{role:'alert',className:'wdt-editor-error'},error),
            local ? h('div',{role:'group','aria-label':L.editorEdit},
                h('label',{className:'wdt-editor-title-input'},L.editorTableTitle,h('input',{value:local.title,maxLength:200,onChange:function(e){setLocal(Object.assign({},local,{title:e.target.value}));},disabled:busy})),
                h('div',{className:'wdt-editor-grid'},h('table',null,
                    h('thead',null,h('tr',null,local.columns.map(function(c,i){return h('th',{key:i},field(L.editorColumn+' '+(i+1),c.name,function(value){var next=JSON.parse(JSON.stringify(local));next.columns[i].name=value;setLocal(next);}),h('small',null,c.type));}))),
                    h('tbody',null,local.rows.map(function(row,r){return h('tr',{key:r},row.map(function(value,c){return h('td',{key:c},field(local.columns[c].name+' '+(r+1),value,function(v){cell(r,c,v);}));}));})))),
                h('div',{className:'wdt-editor-actions'},h('button',{type:'button',disabled:busy,onClick:function(){edit(null);setError('');}},L.editorCancel),h('button',{type:'button',disabled:busy,className:'wdt-editor-primary',onClick:function(){action('editor-change',{table:local});}},L.editorUpdate)))
            : previewError ? h('div',{role:'alert',className:'wdt-editor-error'},h('p',null,previewError),h('button',{type:'button',disabled:busy,onClick:function(){setRetry(retry+1);}},L.editorRetry)) : preview ? h('iframe',{title:L.editorPreview,srcDoc:preview,sandbox:'allow-scripts',referrerPolicy:'no-referrer',className:'wdt-editor-render'}) : h('p',{role:'status',className:'wdt-editor-loading'},L.editorRendering),
            h('footer',null,draft.state==='created'?L.created:(table.kind==='wp_posts'?L.editorPostsFooter:L.editorFooter)));
    }
    function SettingsReview(props) {
        var draft=props.draft, edit=draft.edit, L=props.labels;
        var pending=E.useState(false), error=E.useState('');
        var busy=pending[0]||props.blocked, applied=draft.state==='edit_applied';
        var simple=edit.kind==='simple', reviewLabel=simple?L.cellsReview:L.settingsReview, savedLabel=simple?L.cellsSaved:L.settingsSaved;
        E.useEffect(function(){error[1]('');},[draft.revision]);
        function value(v) { return typeof v==='boolean' ? (v?L.settingEnabled:L.settingDisabled) : (v===''?L.settingEmpty:String(v)); }
        async function apply() {
            if(busy||applied)return;pending[1](true);props.onEditing(true);error[1]('');
            try { await props.action('edit-apply'); } catch(e) {error[1](e.message);}
            finally {pending[1](false);props.onEditing(false);}
        }
        var rows=[];
        Object.keys(edit.changes).forEach(function(key){
            if(key==='columns') {edit.changes.columns.forEach(function(column,i){Object.keys(column).forEach(function(field){if(field!=='orig_header')rows.push({key:'column-'+i+'-'+field,label:column.orig_header+' · '+((L.settingFields||{})[field]||field),before:edit.before.columns[i][field],after:column[field]});});});}
            else rows.push({key:key,label:(L.settingFields||{})[key]||key,before:edit.before[key],after:edit.changes[key]});
        });
        return h('section',{className:'wdt-table-editor','aria-label':reviewLabel},
            h('header',null,h('div',null,h('small',null,applied?savedLabel:reviewLabel),h('h2',null,(applied && edit.changes.title ? edit.changes.title : edit.title)+' · #'+edit.id))),
            h('p',null,simple?(applied?L.cellsScopeSaved:L.cellsScope):(applied?L.settingsScopeSaved:L.settingsScope)),
            h('dl',{className:'wdt-settings-diff'},rows.map(function(row){return h('div',{key:row.key},h('dt',null,row.label),h('dd',null,h('span',null,value(row.before)),h('span',{'aria-hidden':true},' → '),h('strong',null,value(row.after))));})),
            error[0] && h('p',{role:'alert',className:'wdt-editor-error'},error[0]),
            h('div',{className:'wdt-editor-actions'},!applied && h('button',{type:'button',className:'wdt-editor-primary',disabled:busy,onClick:apply},pending[0]?L.settingsApplying:L.settingsApply),
                !applied && h('button',{type:'button',disabled:busy,onClick:function(){props.action('reset').catch(function(e){error[1](e.message);});}},L.settingsDiscard),
                h('a',{href:props.editorUrl},L.settingsOpen)),
            applied && h('p',{role:'status'},savedLabel));
    }
    function DataReview(props) {
        var d=props.draft,L=props.labels,source=d.source,bulk=d.bulk;
        var pending=E.useState(''),error=E.useState(''),copied=E.useState(false),busy=!!pending[0]||props.blocked;
        var saved=['source_created','bulk_applied'].includes(d.state);
        var mappedView=source&&source.mappingReviewed&&source.mode!=='link',sampleColumns=source?source.columns.map(function(c,i){return {label:c,index:i};}):[];
        if(mappedView)sampleColumns=source.mapping.map(function(c,i){return {label:c.label,index:i,include:c.include};}).filter(function(c){return c.include;});
        var mapping=E.useState(source&&source.mapping||[]),dirty=E.useState(false);
        E.useEffect(function(){mapping[1](source&&source.mapping||[]);dirty[1](false);props.onEditing(false);},[d.revision]);
        function mapChange(i,key,value){var next=mapping[0].map(function(c,j){return j===i?Object.assign({},c,{[key]:value}):c;});mapping[1](next);dirty[1](true);props.onEditing(true);}
        E.useEffect(function(){error[1]('');},[d.revision]);
        async function action(path,data){if(busy)return;var completed=false;pending[1](path);props.onEditing(true);error[1]('');try{await props.action(path,data);completed=true;}catch(e){error[1](e.message);}finally{pending[1]('');props.onEditing(!completed&&dirty[0]);}}
        return h('section',{className:'wdt-table-editor'+(source?' wdt-source-review':''),'aria-label':source?L.sourceReview:L.bulkReview},
            h('header',null,h('h2',null,source?source.title:(saved?L.bulkSaved:L.bulkReview))),
            source ? h(E.Fragment,null,
                h('p',null,mappedView?L.mappingSample:L.sourceSample),h('div',{className:'wdt-editor-grid'},h('table',null,
                    h('thead',null,h('tr',null,sampleColumns.map(function(c){return h('th',{key:c.index},c.label);}))),
                    h('tbody',null,source.rows.map(function(row,i){return h('tr',{key:i},sampleColumns.map(function(c){return h('td',{key:c.index},row[c.index]);}));})))),
                !saved && source.mappingWarning && h('p',{role:'status'},source.mappingWarning),
                !saved && source.canImport && mapping[0].length>0 && h('details',{className:'wdt-source-mapping'},h('summary',null,L.mappingTitle),h('p',null,L.mappingHelp),
                    mapping[0].map(function(c,i){return h('div',{key:i,className:'wdt-source-mapping-row'},
                        h('label',null,h('input',{type:'checkbox',checked:c.include,disabled:busy,onChange:function(e){mapChange(i,'include',e.target.checked);}}),c.source),
                        h('input',{'aria-label':L.mappingLabel+' '+c.source,value:c.label,maxLength:100,disabled:busy,onChange:function(e){mapChange(i,'label',e.target.value);}}),
                        h('select',{'aria-label':L.mappingType+' '+c.source,value:c.type,disabled:busy,onChange:function(e){mapChange(i,'type',e.target.value);}},['auto','string','int','float'].map(function(t){return h('option',{key:t,value:t},L.mappingTypes[t]);})));}),
                    h('button',{type:'button',disabled:busy||!dirty[0],onClick:function(){action('source-map',{mapping:mapping[0]});}},L.mappingSave),
                    dirty[0]&&h('p',{role:'status'},L.mappingPending),!dirty[0]&&source.mappingReviewed&&h('p',{role:'status'},L.mappingChecked)),
                !saved && h('div',null,h('p',null,source.form?L.formNote:L.sourceLinkNote),!source.form&&h('p',null,source.canImport?L.sourceImportNote:L.sourceImportUnavailable),
                    h('div',{className:'wdt-editor-actions'},h('button',{type:'button',disabled:busy||dirty[0],onClick:function(){action('source-apply',{mode:'link'});}},L.sourceLink),source.canImport&&h('button',{type:'button',className:'wdt-editor-primary',disabled:busy||dirty[0],onClick:function(){action('source-apply',{mode:'import'});}},L.sourceImport))),
                saved && h('section',null,h('h3',null,L.embedTitle),h('p',null,L.embedHelp),h('code',null,'[wpdatatable id='+d.tableId+']'),h('button',{type:'button',onClick:function(){if(!navigator.clipboard){error[1](L.embedHelp);return;}navigator.clipboard.writeText('[wpdatatable id='+d.tableId+']').then(function(){copied[1](true);}).catch(function(){error[1](L.embedHelp);});}},copied[0]?L.copied:L.copyShortcode),h('a',{href:props.editorUrl},L.openCreated)))
            : h(E.Fragment,null,h('p',null,L.bulkScope),h('p',null,L.bulkMatch+': '+bulk.match+' · '+L.bulkSearched+': '+bulk.scanned),h('p',null,L.bulkCount+': '+bulk.items.length),
                !bulk.items.length&&h('p',null,L.bulkEmpty),
                h('dl',{className:'wdt-settings-diff'},bulk.items.map(function(item,i){return h('div',{key:i},h('dt',null,item.title+' · #'+item.tableId+' / '+item.rowId+' · '+item.field+' ('+(item.matchedColumns||[]).join(', ')+': '+bulk.match+')'),h('dd',null,String(item.before)+' → '+item.after));})),
                bulk.skipped.length>0&&h('details',null,h('summary',null,L.bulkSkipped+' ('+bulk.skipped.length+')'),h('ul',null,bulk.skipped.map(function(item,i){return h('li',{key:i},item.title+': '+item.reason);}))),
                !saved&&bulk.items.length>0&&h('button',{type:'button',className:'wdt-editor-primary',disabled:busy,onClick:function(){action('bulk-apply');}},L.settingsApply)),
            pending[0]&&h('p',{role:'status'},L.settingsApplying),error[0]&&h('p',{role:'alert'},error[0]),
            source&&!saved&&h('button',{type:'button',disabled:busy,onClick:function(){action('source-prepare',{source:{attachmentId:source.attachmentId,url:source.url,type:source.type,title:source.title,formId:source.formId,fieldIds:source.fieldIds}});}},L.sourceRefresh),
            !saved&&h('button',{type:'button',disabled:busy,onClick:function(){action('reset');}},L.settingsDiscard));
    }
    window.wdtTableEditor = {
        mount:function(node,options) {
            var root=E.createRoot ? E.createRoot(node) : {render:function(view){E.render(view,node);},unmount:function(){E.unmountComponentAtNode(node);}}, current=null, blocked=false;
            function render() {
                if(!current)return;
                var url='';try {var candidate=new URL(current.edit ? current.edit.editorUrl : current.editorUrl,location.href); if(candidate.origin===location.origin && /^https?:$/.test(candidate.protocol)){candidate.searchParams.set('wdt_ui','preview');url=candidate.href;}}catch(e){}
                root.render(h(current.source || current.bulk ? DataReview : current.edit ? SettingsReview : Editor,Object.assign({},options,{draft:current,editorUrl:url,blocked:blocked})));
            }
            return {update:function(draft){current=draft;render();},setBusy:function(value){blocked=value;render();},destroy:function(){root.unmount();}};
        }
    };
})();
