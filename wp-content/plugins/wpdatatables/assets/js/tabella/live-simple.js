/* Simple editor adapter: native Handsontable changes, no persistence or HTML from the model. */
(function (window, $) {
    'use strict';
    var hot, version=0, last='', history=[], ready=false, blocked=null;
    var MAX_CELLS=1000, MAX_TEXT=100;
    var SETTERS={simpleResponsive:'setSimpleResponsive',scrollable:'setScrollable',fixed_layout:'setLimitLayout',word_wrap:'setWordWrap',verticalScroll:'setVerticalScroll',verticalScrollHeight:'setVerticalScrollHeight',show_title:'setShowTitle',show_table_description:'setShowDescription',simpleHeader:'setSimpleHeader',stripeTable:'setStripeTable',cellPadding:'setCellPadding',removeBorders:'setRemoveBorders',borderCollapse:'setBorderCollapse',borderSpacing:'setBorderSpacing'};
    var BOOLS=['simpleResponsive','scrollable','fixed_layout','word_wrap','verticalScroll','show_title','show_table_description','simpleHeader','stripeTable','removeBorders'];
    var CLASS=/^(wpdt-(bold|italic|underline|align-(left|center|right|justify)|valign-(top|middle|bottom)|wrap-text|overflow-text|clip-text)|wpdt-(tc|bc|sc)-[0-9A-F]{6}|wpdt-(fs|ff)-[0-9]{6})$/;
    function config(){return window.wpdatatable_config;}
    function settings(){
        var c=config(),out={};
        Object.keys(SETTERS).forEach(function(k){var v=k==='show_table_description'?c.show_table_description:c[k];out[k]=k==='borderCollapse'?String(v||'collapse'):BOOLS.indexOf(k)!==-1?(Number(v)?1:0):parseInt(v,10)||0;});
        return out;
    }
    function merges(){return hot.getPlugin('mergeCells').mergedCellsCollection.mergedCells.map(function(m){return {row:m.row,col:m.col,rowspan:m.rowspan,colspan:m.colspan};});}
    function widths(){var w=[];for(var c=0;c<hot.countCols();c++)w.push(hot.getColWidth(c));return w;}
    function heights(){var h=[];for(var r=0;r<hot.countRows();r++){var v=hot.getRowHeight(r);h.push(typeof v==='number'?v:null);}return h;}
    function classNameAt(r,c){var m=hot.getCellMeta(r,c);return typeof m.className==='string'?m.className.trim():'';}
    function capture() {
        blocked=null;
        if(!ready || !hot || hot.isDestroyed)return null;
        var active=hot.getActiveEditor(); if(active && active.isOpened()){blocked={code:'editing'};return null;}
        var raw=hot.getData(); if(!raw.length)return null;
        if(raw.length*raw[0].length>MAX_CELLS){blocked={code:'cells',cells:raw.length*raw[0].length,limit:MAX_CELLS};return null;}
        var data=raw.map(function(row){return row.map(function(v){return v==null?'':String(v);});});
        var meta=[],hash=raw.map(function(row,r){return row.map(function(_,c){var m=hot.getCellMeta(r,c),cls=classNameAt(r,c);if(cls)meta.push({row:r,col:c,className:cls});return [cls,m.type||'',!!m.readOnly];});});
        var snapshot={kind:'simple',table_id:Number(config().id),revision:'',data:data,merges:merges(),meta:meta,col_widths:widths(),row_heights:heights(),settings:settings()};
        var serialized=JSON.stringify([data,snapshot.merges,hash,snapshot.col_widths,snapshot.row_heights,config() && config().getJSON()]);
        if(serialized!==last){last=serialized;version++;}
        snapshot.revision=String(version);
        if(JSON.stringify(snapshot).length>70000){blocked={code:'size'};return null;}
        return snapshot;
    }
    function notify(){document.dispatchEvent(new CustomEvent('wdt-tabella-live-appearance',{detail:state()}));}
    function rebuild(){var keys=[];history.forEach(function(e){(e.rebuild||[]).forEach(function(k){if(keys.indexOf(k)===-1)keys.push(k);});});return keys;}
    function state(){var s=capture(),e=history[history.length-1];return {available:!!s,canUndo:!!s&&!!e&&e.after===s.revision,requires_rebuild:rebuild()};}
    function fonts(){var f=$('#wpdt-font-family').data('wpdt-fonts')||{};return Object.keys(f).map(function(k){return f[k];});}
    // Mirrors the native addStylesheetRules so classes render in the editor before Save.
    function styleRules(className){
        var el=document.getElementById('wpdt-backend-simple-table-style');
        if(!el){el=document.createElement('style');el.setAttribute('type','text/css');el.id='wpdt-backend-simple-table-style';document.head.appendChild(el);}
        className.split(' ').forEach(function(t){
            var m=/^wpdt-(tc|bc|fs|ff|sc)-(.{6})$/.exec(t),sel='.'+t;if(!m)return;
            if(m[1]==='tc'){if($(sel+' > a').length)sel+=' > a';el.sheet.insertRule(sel+'{color:#'+m[2]+' !important;}',el.sheet.cssRules.length);}
            else if(m[1]==='bc')el.sheet.insertRule(sel+'{background-color:#'+m[2]+' !important;}',el.sheet.cssRules.length);
            else if(m[1]==='fs')el.sheet.insertRule(sel+'{font-size:'+parseInt(m[2],10)+'px !important;}',el.sheet.cssRules.length);
            else if(m[1]==='ff'){var i=parseInt(m[2],10);el.sheet.insertRule(sel+'{font-family:'+(i===0?'inherit':fonts()[i-1])+' !important;}',el.sheet.cssRules.length);}
            else{el.sheet.insertRule(sel+'.rating > span.full.rated:after{color:#'+m[2]+' !important;}',el.sheet.cssRules.length);el.sheet.insertRule(sel+'.rating > .half:before{color:#'+m[2]+' !important;}',el.sheet.cssRules.length);}
        });
    }
    function sizeState(){var s=hot.getSettings();return {colWidths:Array.isArray(s.colWidths)?s.colWidths.slice():s.colWidths,rowHeights:Array.isArray(s.rowHeights)?s.rowHeights.slice():s.rowHeights,manualCols:hot.getPlugin('manualColumnResize').manualColumnWidths.slice(),manualRows:hot.getPlugin('manualRowResize').manualRowHeights.slice()};}
    function restoreSizes(z){hot.updateSettings({colWidths:z.colWidths,rowHeights:z.rowHeights});hot.getPlugin('manualColumnResize').manualColumnWidths=z.manualCols.slice();hot.getPlugin('manualRowResize').manualRowHeights=z.manualRows.slice();}
    function setSettings(values){Object.keys(SETTERS).forEach(function(k){if(Object.prototype.hasOwnProperty.call(values,k))config()[SETTERS[k]](values[k]);});}
    function maps(){return {rows:hot.getPlugin('manualRowMove').rowsMapper,cols:hot.getPlugin('manualColumnMove').columnsMapper};}
    function identity(n){var a=[];for(var i=0;i<n;i++)a.push(i);return a;}
    // Source data is in physical order; the move maps turn it into what the user sees, so both are kept.
    function full(){var cls=[];for(var r=0;r<hot.countRows();r++)for(var c=0;c<hot.countCols();c++)cls.push([r,c,classNameAt(r,c)]);return {data:hot.getSourceData().map(function(row){return row.slice();}),classes:cls,merges:merges(),sizes:sizeState(),rowMap:maps().rows._arrayMap.slice(),colMap:maps().cols._arrayMap.slice()};}
    function restoreFull(f){
        hot.updateSettings({mergeCells:true});
        hot.loadData(f.data.map(function(row){return row.slice();}));
        maps().rows._arrayMap=f.rowMap.slice();maps().cols._arrayMap=f.colMap.slice();
        if(f.merges.length)hot.updateSettings({mergeCells:f.merges});
        f.classes.forEach(function(x){hot.setCellMetaObject(x[0],x[1],{className:x[2],type:'text'});});
        restoreSizes(f.sizes);
    }
    // Mirrors SimpleLiveOps::shiftMerges.
    function shiftMerges(list,o,count){
        var row=o.op.indexOf('_row')!==-1,pos=row?'row':'col',span=row?'rowspan':'colspan',i=o.index,n=o.amount,out=[],place={};
        if(o.op.indexOf('move')===0){var order=identity(count),cut=order.splice(i,n);order.splice.apply(order,[o.to,0].concat(cut));order.forEach(function(old,now){place[old]=now;});}
        list.forEach(function(m){
            m={row:m.row,col:m.col,rowspan:m.rowspan,colspan:m.colspan};var a=m[pos],b=a+m[span];
            if(o.op.indexOf('insert')===0){if(a>=i)m[pos]+=n;else if(b>i)m[span]+=n;}
            else if(o.op.indexOf('remove')===0){m[span]-=Math.max(0,Math.min(b,i+n)-Math.max(a,i));m[pos]=a-Math.max(0,Math.min(a,i+n)-i);if(m[span]<1||m.rowspan*m.colspan<2)return;}
            else{for(var k=a+1;k<b;k++)if(place[k]!==place[k-1]+1)throw new Error('invalid');m[pos]=place[a];}
            out.push(m);
        });
        return out;
    }
    function visible(){
        var rows=hot.countRows(),cols=hot.countCols(),cls=[];
        for(var r=0;r<rows;r++){cls.push([]);for(var c=0;c<cols;c++)cls[r].push(classNameAt(r,c));}
        return {data:hot.getData().map(function(row){return row.slice();}),cls:cls,widths:widths(),heights:heights(),merges:merges()};
    }
    function fill(n,v){var a=[];for(var i=0;i<n;i++)a.push(typeof v==='function'?v():v);return a;}
    function reorder(list,o){var cut=list.splice(o.index,o.amount);list.splice.apply(list,[o.to,0].concat(cut));}
    // Applies structure ops to what the user sees, so content, classes, sizes and merges all travel together.
    function restructure(v,o){
        var row=o.op.indexOf('_row')!==-1,count=row?v.data.length:v.data[0].length,cols=v.data[0].length,kind=o.op.split('_')[0];
        if(kind==='insert'?o.index>count:(o.index+o.amount>count||(kind==='remove'&&o.amount>=count)||(kind==='move'&&(o.to+o.amount>count||o.to===o.index))))throw new Error('invalid');
        // The content of a merged block lives in its top-left cell: keep it when that row/col goes but the block stays.
        if(kind==='remove')v.merges.forEach(function(m){
            var start=row?m.row:m.col,end=start+(row?m.rowspan:m.colspan),next=o.index+o.amount;
            if(start<o.index||start>=next||end<=next)return;
            if(row){v.data[next][m.col]=v.data[m.row][m.col];v.cls[next][m.col]=v.cls[m.row][m.col];}
            else{v.data[m.row][next]=v.data[m.row][m.col];v.cls[m.row][next]=v.cls[m.row][m.col];}
        });
        v.merges=shiftMerges(v.merges,o,count);
        var each=function(list,value){if(kind==='insert')list.splice.apply(list,[o.index,0].concat(fill(o.amount,value)));else if(kind==='remove')list.splice(o.index,o.amount);else reorder(list,o);};
        if(row){each(v.data,function(){return fill(cols,null);});each(v.cls,function(){return fill(cols,'');});each(v.heights,null);}
        else{v.data.forEach(function(r){each(r,null);});v.cls.forEach(function(r){each(r,'');});each(v.widths,100);}
    }
    function show(v){
        hot.getPlugin('manualColumnResize').manualColumnWidths=[];hot.getPlugin('manualRowResize').manualRowHeights=[];
        hot.updateSettings({mergeCells:true});
        hot.loadData(v.data);
        maps().rows._arrayMap=identity(v.data.length);maps().cols._arrayMap=identity(v.data[0].length);
        hot.updateSettings({mergeCells:v.merges.length?v.merges:true,colWidths:v.widths,rowHeights:v.heights.map(function(h){return h==null?undefined:h;})});
        v.cls.forEach(function(line,r){line.forEach(function(name,c){hot.setCellMetaObject(r,c,{className:name,type:'text'});});});
    }
    function restore(entry){
        if(entry.full)restoreFull(entry.full);
        else{
            if(entry.cells.length)hot.setDataAtCell(entry.cells,'tabella-undo');
            entry.classes.forEach(function(x){hot.setCellMeta(x[0],x[1],'className',x[2]);});
            if(entry.sizes)restoreSizes(entry.sizes);
        }
        if(entry.settings)setSettings(entry.settings);
        hot.render();
    }
    function int(v,min,max){return Number.isInteger(v)&&v>=min&&v<=max;}
    function validate(patch,s){
        var rows=s.data.length,cols=s.data[0].length,list=function(k,max){var v=patch[k]==null?[]:patch[k];if(!Array.isArray(v)||v.length>max)throw new Error('invalid');return v;};
        var updates=list('updates',MAX_TEXT),classes=list('classes',MAX_CELLS),structure=list('structure',10),seen={};
        updates.forEach(function(u){var r=u.row_index,c=u.col_index,key=r+':'+c;
            if(!int(r,0,rows-1)||!int(c,0,cols-1)||seen[key]||typeof u.data!=='string'||u.data.length>16000||hot.getCellMeta(r,c).readOnly)throw new Error('invalid');
            seen[key]=true;});
        classes.forEach(function(x){if(!int(x.row,0,rows-1)||!int(x.col,0,cols-1)||typeof x.className!=='string'||x.className.length>600)throw new Error('invalid');
            var before=classNameAt(x.row,x.col).split(/\s+/).filter(Boolean);
            x.className.split(' ').filter(Boolean).forEach(function(t){if(before.indexOf(t)===-1&&!CLASS.test(t))throw new Error('invalid');});});
        var finalMerges=patch.merges==null?s.merges:patch.merges;
        if(!Array.isArray(finalMerges)||finalMerges.length>1000)throw new Error('invalid');
        if(!structure.length)finalMerges.forEach(function(m){if(!int(m.row,0,rows-1)||!int(m.col,0,cols-1)||!int(m.rowspan,1,rows-m.row)||!int(m.colspan,1,cols-m.col))throw new Error('invalid');});
        updates.forEach(function(u){if(finalMerges.some(function(m){var r=u.row_index,c=u.col_index;return r>=m.row&&r<m.row+m.rowspan&&c>=m.col&&c<m.col+m.colspan&&(r!==m.row||c!==m.col);}))throw new Error('covered');});
        var cw=patch.col_widths||{},rh=patch.row_heights||{};
        Object.keys(cw).forEach(function(k){if(!int(Number(k),0,cols-1)||!int(cw[k],20,1000))throw new Error('invalid');});
        Object.keys(rh).forEach(function(k){if(!int(Number(k),0,rows-1)||!int(rh[k],15,500))throw new Error('invalid');});
        structure.forEach(function(o){if(['insert_row','insert_col','remove_row','remove_col','move_row','move_col'].indexOf(o.op)===-1||!int(o.index,0,1000)||!int(o.amount,1,20)||(o.op.indexOf('move')===0&&!int(o.to,0,1000)))throw new Error('invalid');});
        if(structure.length&&(updates.length||classes.length||Object.keys(cw).length||Object.keys(rh).length))throw new Error('invalid');
        var st=patch.settings||{};Object.keys(st).forEach(function(k){if(!SETTERS[k])throw new Error('invalid');});
        var clear=patch.clear!=null;
        if(clear&&(typeof patch.clear!=='object'||updates.length||classes.length||structure.length||patch.merges!=null||Object.keys(cw).length||Object.keys(rh).length||Object.keys(st).length))throw new Error('invalid');
        return {updates:updates,classes:classes,structure:structure,cw:cw,rh:rh,settings:st,clear:clear};
    }
    function apply(patch){
        var s=capture();
        if(!s||patch.table_id!==s.table_id||patch.revision!==s.revision)throw new Error('stale');
        var p=validate(patch,s);
        if(!p.clear&&!p.updates.length&&!p.classes.length&&!p.structure.length&&patch.merges==null&&!Object.keys(p.cw).length&&!Object.keys(p.rh).length&&!Object.keys(p.settings).length)throw new Error('invalid');
        var entry={cells:[],classes:[],sizes:null,full:null,settings:null,rebuild:Array.isArray(patch.requires_rebuild)?patch.requires_rebuild.slice():[]};
        if(Object.keys(p.settings).length)entry.settings=s.settings;
        try{
            // Native merges clear covered cell values, so merges restore the full grid like structure changes.
            if(p.structure.length||patch.merges!=null||p.clear)entry.full=full();
            if(p.clear){
                // Same result as the native Clear table button, for every cell rather than the selection.
                var blank=visible();
                blank.data=blank.data.map(function(line){return line.map(function(){return '';});});blank.cls=blank.cls.map(function(line){return line.map(function(){return '';});});
                blank.widths=blank.widths.map(function(){return 100;});blank.heights=blank.heights.map(function(){return null;});blank.merges=[];
                show(blank);
            }
            if(p.structure.length&&patch.merges!=null){
                // The server sends the merges it expects after the ops; both sides must agree before anything is shown.
                var v=visible();p.structure.forEach(function(o){restructure(v,o);});
                if(v.data.length*v.data[0].length>MAX_CELLS||v.data[0].length>100||JSON.stringify(v.merges)!==JSON.stringify(patch.merges.map(function(m){return {row:m.row,col:m.col,rowspan:m.rowspan,colspan:m.colspan};})))throw new Error('invalid');
                show(v);
            }else if(p.structure.length){
                p.structure.forEach(function(o){var n=o.op.indexOf('_row')!==-1?hot.countRows():hot.countCols();if(o.index>(o.op.indexOf('insert')===0?n:n-o.amount))throw new Error('invalid');hot.alter(o.op,o.index,o.amount,'tabella');});
            }
            if(p.updates.length){p.updates.forEach(function(u){entry.cells.push([u.row_index,u.col_index,hot.getDataAtCell(u.row_index,u.col_index)]);});hot.setDataAtCell(p.updates.map(function(u){return [u.row_index,u.col_index,u.data];}),'tabella');}
            p.classes.forEach(function(x){entry.classes.push([x.row,x.col,classNameAt(x.row,x.col)]);hot.setCellMeta(x.row,x.col,'className',x.className);styleRules(x.className);});
            if(patch.merges!=null&&!p.structure.length){hot.updateSettings({mergeCells:patch.merges.length?patch.merges:true});}
            if(Object.keys(p.cw).length||Object.keys(p.rh).length){
                entry.sizes=sizeState();
                var cw=widths(),rh=heights();
                Object.keys(p.cw).forEach(function(k){cw[k]=p.cw[k];hot.getPlugin('manualColumnResize').setManualSize(Number(k),p.cw[k]);});
                Object.keys(p.rh).forEach(function(k){rh[k]=p.rh[k];hot.getPlugin('manualRowResize').setManualSize(Number(k),p.rh[k]);});
                hot.updateSettings({colWidths:cw,rowHeights:rh.map(function(v){return v==null?undefined:v;})});
            }
            if(entry.settings){setSettings(p.settings);var now=settings();Object.keys(p.settings).forEach(function(k){if(now[k]!==p.settings[k])throw new Error('invalid');});if((now.simpleResponsive&&(now.scrollable||now.fixed_layout))||(now.word_wrap&&!now.fixed_layout))throw new Error('invalid');}
            hot.render();
        }catch(error){restore(entry);throw error;}
        var after=capture();
        if(!after){
            restore(entry);
            // The rejected snapshot advanced the revision; point the last accepted edit at the restored state so it stays undoable.
            var restored=capture();
            if(restored&&history.length)history[history.length-1].after=restored.revision;
            throw new Error('stale');
        }
        entry.after=after.revision;history.push(entry);
        p.updates.concat(p.classes.map(function(x){return {row_index:x.row,col_index:x.col};})).slice(0,200).forEach(function(u){var td=hot.getCell(u.row_index,u.col_index);if(td&&td.animate&&!window.matchMedia('(prefers-reduced-motion: reduce)').matches)td.animate([{outline:'2px solid #38bdf8',outlineOffset:'-2px'},{outline:'2px solid transparent',outlineOffset:'-2px'}],{duration:1600});});
        notify();return after;
    }
    function undo(){var s=capture(),e=history[history.length-1];if(!s||!e||s.revision!==e.after)throw new Error('stale');restore(e);history.pop();var after=capture();if(after&&history.length)history[history.length-1].after=after.revision;notify();}
    document.addEventListener('wdt-simple-editor-ready',function(event){
        hot=event.detail;ready=true;capture();
        ['afterChange','afterSetCellMeta','afterCreateRow','afterCreateCol','afterRemoveRow','afterRemoveCol','afterMergeCells','afterUnmergeCells','afterColumnResize','afterRowResize'].forEach(function(name){hot.addHook(name,function(){version++;window.setTimeout(notify,0);});});
        document.dispatchEvent(new CustomEvent('wdt-tabella-live-appearance-ready'));
    });
    // Handsontable keeps listening after a cell was selected and would take keys typed in the panel.
    document.addEventListener('focusin',function(event){if(hot&&!hot.isDestroyed&&event.target.closest&&event.target.closest('#wdt-editor-ai'))hot.unlisten();});
    // A native Save establishes a new boundary, even if a provider response is in flight.
    document.addEventListener('click',function(event){if(event.target.closest('.wdt-save-data,.wdt-apply')&&!event.target.closest('#wdt-editor-ai')){version++;history=[];notify();}},true);
    window.wdtTabellaLiveSimple={owns:function(){return ready;},unavailable:function(){return capture()?null:blocked;},read:capture,apply:apply,undo:undo,state:state};
})(window,jQuery);
