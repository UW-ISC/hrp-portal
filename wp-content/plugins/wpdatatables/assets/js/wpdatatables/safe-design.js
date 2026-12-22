/* Opt-in native Transform value recipes. Legacy/custom templates remain untouched. */
(function (window, $) {
    'use strict';
    var tones = {violet:['#ede9fe','#5b21b6'],blue:['#dbeafe','#1e40af'],green:['#dcfce7','#166534'],amber:['#fef3c7','#92400e'],red:['#fee2e2','#991b1b'],slate:['#e2e8f0','#334155']};
    var keys = {none:[],badge:['tone'],image:['size'],link:['label','button'],email:[],progress:['max','tone'],join:['columns','separator']};
    var separators = [' ',', ',' · ',' - ',' / ',' | '], sizes = [32,64,128], header = /^[A-Za-z0-9_-]+$/;
    // Labels end up inside the stored template, so they exclude markup, quotes, braces and entities.
    var label = /^[\p{L}\p{N} .,:;!?()+\-]{1,40}$/u;
    function has(object, key) { return Object.prototype.hasOwnProperty.call(object, key); }
    function valid(spec) {
        if (!spec || typeof spec !== 'object' || Array.isArray(spec) || !has(keys, spec.kind)) return false;
        if (!Object.keys(spec).every(function (key) {return key === 'kind' || keys[spec.kind].indexOf(key) !== -1;})) return false;
        if (spec.tone !== undefined && !has(tones, spec.tone)) return false;
        if (spec.kind === 'image' && spec.size !== undefined && sizes.indexOf(spec.size) === -1) return false;
        if (spec.kind === 'link' && ((spec.label !== undefined && (typeof spec.label !== 'string' || !label.test(spec.label) || spec.label.trim() !== spec.label)) || (spec.button !== undefined && typeof spec.button !== 'boolean'))) return false;
        if (spec.kind === 'progress' && (!Number.isInteger(spec.max) || spec.max < 1 || spec.max > 1000000000)) return false;
        if (spec.kind === 'join' && (!Array.isArray(spec.columns) || spec.columns.length < 2 || spec.columns.length > 4 || new Set(spec.columns).size !== spec.columns.length
            || !spec.columns.every(function (column) {return typeof column === 'string' && header.test(column);}) || separators.indexOf(spec.separator) === -1)) return false;
        return true;
    }
    function template(spec, column) {
        if (!valid(spec) || !header.test(column)) throw new Error('invalid_design');
        var token = '{' + column + '.value}';
        if (spec.kind === 'none') return '';
        if (spec.kind === 'badge') return '<span data-wdt-design="badge" data-tone="' + (spec.tone || 'violet') + '">' + token + '</span>';
        if (spec.kind === 'image') { var size = spec.size || 64; return '<img data-wdt-design="image" src="' + token + '" alt="" width="' + size + '" height="' + size + '">'; }
        if (spec.kind === 'email') return '<a data-wdt-design="email" href="mailto:' + token + '">' + token + '</a>';
        if (spec.kind === 'progress') return '<span data-wdt-design="progress" data-max="' + spec.max + '" data-tone="' + (spec.tone || 'blue') + '">' + token + '</span>';
        if (spec.kind === 'join') return '<span data-wdt-design="join" data-separator="' + spec.separator + '">' + spec.columns.map(function (name) {return '{' + name + '.value}';}).join(spec.separator) + '</span>';
        return '<a data-wdt-design="link"' + (spec.button ? ' data-button="1"' : '') + (spec.label ? ' data-label="' + spec.label + '"' : '') + ' href="' + token + '" target="_blank" rel="noopener noreferrer">' + (spec.label || token) + '</a>';
    }
    // A stored template is a recipe only when the recipe reproduces it exactly.
    function read(text, column) {
        if (typeof text !== 'string' || !header.test(column)) return null;
        if (!text) return {kind:'none'};
        var match, spec = null;
        if ((match = /^<span data-wdt-design="badge" data-tone="([a-z]+)">/.exec(text))) spec = {kind:'badge',tone:match[1]};
        else if ((match = /^<img data-wdt-design="image" [^>]* width="(\d+)"/.exec(text))) spec = match[1] === '64' ? {kind:'image'} : {kind:'image',size:Number(match[1])};
        else if (/^<a data-wdt-design="email"/.test(text)) spec = {kind:'email'};
        else if ((match = /^<span data-wdt-design="progress" data-max="(\d+)" data-tone="([a-z]+)">/.exec(text))) spec = {kind:'progress',max:Number(match[1]),tone:match[2]};
        else if ((match = /^<span data-wdt-design="join" data-separator="([^"]*)">(.*)<\/span>$/.exec(text))) spec = {kind:'join',columns:(match[2].match(/\{([A-Za-z0-9_-]+)\.value\}/g) || []).map(function (token) {return token.slice(1,-7);}),separator:match[1]};
        else if ((match = /^<a data-wdt-design="link"( data-button="1")?(?: data-label="([^"]*)")? href=/.exec(text))) { spec = {kind:'link'}; if (match[2] !== undefined) spec.label = match[2]; if (match[1]) spec.button = true; }
        if (spec && spec.kind === 'progress' && spec.tone === 'blue') delete spec.tone;
        try { return spec && template(spec,column) === text ? spec : null; } catch (_) { return null; }
    }
    function safeUrl(destination, protocols) {
        try { var url = new URL(destination); return protocols.test(url.protocol) && !url.username && !url.password ? url : null; } catch (_) { return null; }
    }
    // `lookup(header)` returns another column's raw value in the same row (join only).
    function build(spec, raw, lookup) {
        if (!valid(spec)) return null;
        var text = raw === null || raw === undefined ? '' : String(raw);
        var element = document.createElement('span');
        element.textContent = text;
        if (spec.kind === 'none') {
            if (/^\s*</.test(text)) {
                var original = document.createElement('template'); original.innerHTML = text;
                if (original.content.querySelector('img')) return build({kind:'image'},text);
                if (original.content.querySelector('a')) return build({kind:'link'},text);
            }
            return element;
        }
        if (spec.kind === 'badge') {
            var palette = tones[spec.tone || 'violet'];
            Object.assign(element.style,{display:'inline-flex',alignItems:'center',padding:'0.25em 0.7em',borderRadius:'999px',fontWeight:'600',lineHeight:'1.4',backgroundColor:palette[0],color:palette[1],maxWidth:'100%',whiteSpace:'normal',overflowWrap:'anywhere'});
            return element;
        }
        if (spec.kind === 'join') {
            if (typeof lookup !== 'function') return element;
            element.textContent = spec.columns.map(function (name) {
                var value = lookup(name), holder = document.createElement('template');
                holder.innerHTML = value === null || value === undefined ? '' : String(value);
                return holder.content.textContent.trim();
            }).filter(function (part) {return part !== '';}).join(spec.separator);
            return element;
        }
        if (spec.kind === 'progress') {
            var number = Number(text.replace(/[^0-9.\-]/g,''));
            if (text.trim() === '' || !Number.isFinite(number)) return element;
            var share = Math.max(0, Math.min(1, number / spec.max)), colors = tones[spec.tone || 'blue'];
            var wrap = document.createElement('span'), track = document.createElement('span'), fill = document.createElement('span'), caption = document.createElement('span');
            Object.assign(wrap.style,{display:'inline-flex',alignItems:'center',gap:'0.5em',minWidth:'8em',maxWidth:'100%'});
            Object.assign(track.style,{flex:'1 1 auto',height:'0.5em',borderRadius:'999px',backgroundColor:colors[0],overflow:'hidden',minWidth:'4em'});
            Object.assign(fill.style,{display:'block',height:'100%',width:(share * 100) + '%',backgroundColor:colors[1]});
            caption.textContent = text; track.appendChild(fill); wrap.append(track, caption);
            wrap.setAttribute('role','img'); wrap.setAttribute('aria-label', text);
            return wrap;
        }
        // Native image/link columns can supply rendered markup. Read only the
        // relevant attribute in an inert template; never attach source markup.
        var destination = text, shown = text, tag = spec.kind === 'image' ? 'img' : 'a';
        if (/^\s*</.test(text)) {
            var inert = document.createElement('template');
            inert.innerHTML = text;
            var source = inert.content.querySelector(tag);
            if (source) {
                destination = source.getAttribute(spec.kind === 'image' ? 'src' : 'href') || '';
                shown = source.textContent || destination;
            }
        }
        if (spec.kind === 'email') {
            var address = destination.replace(/^mailto:/i,'').trim();
            if (!/^[^\s@<>"'(),;:]+@[^\s@<>"'(),;:]+\.[^\s@<>"'(),;:]+$/.test(address)) return element;
            element = document.createElement('a'); element.href = 'mailto:' + address; element.textContent = address; element.style.overflowWrap = 'anywhere';
            return element;
        }
        var url = safeUrl(destination, /^https?:$/);
        if (!url) return element;
        if (spec.kind === 'image') {
            var size = spec.size || 64;
            element = document.createElement('img'); element.src = url.href; element.alt = ''; element.width = size; element.height = size;
            element.loading = 'lazy'; element.setAttribute('referrerpolicy','no-referrer');
            Object.assign(element.style,{objectFit:'cover',borderRadius:size > 32 ? '12px' : '6px',maxWidth:'100%'});
        } else {
            element = document.createElement('a'); element.href = url.href; element.textContent = spec.label || shown;
            element.target = '_blank'; element.rel = 'noopener noreferrer'; element.style.overflowWrap = 'anywhere';
            if (spec.button) Object.assign(element.style,{display:'inline-block',padding:'0.35em 0.9em',borderRadius:'6px',backgroundColor:tones.blue[1],color:'#ffffff',textDecoration:'none',fontWeight:'600'});
        }
        return element;
    }
    window.wdtSafeDesignTemplate = template;
    window.wdtReadSafeDesign = read;
    window.wdtBuildSafeDesign = build;
    // Capture exact recipes before the legacy HTML substitution callback can see them.
    $(document).on('preInit.dt.wdtSafeDesign',function (event, settings) {
        if (!settings || !settings.nTable || !settings.nTable.classList.contains('wpDataTable')) return;
        var recipes = [];
        settings.aoColumns.forEach(function (column,index) {
            var spec = read(column.transformValueRules,column.name || column.sName);
            if (!spec || spec.kind === 'none') return;
            recipes.push({index:index,spec:spec});
            column.transformValueRules = '';
        });
        if (!recipes.length) return;
        var api = new $.fn.dataTable.Api(settings), table = settings.nTable;
        var names = settings.aoColumns.map(function (column) {return column.name || column.sName;});
        function lookup(rowIndex) { return function (name) { var index = names.indexOf(name); return index < 0 ? '' : api.cell(rowIndex,index).data(); }; }
        function render() {
            recipes.forEach(function (recipe) {
                api.column(recipe.index).nodes().toArray().forEach(function (cell) {
                    var node = build(recipe.spec,api.cell(cell).data(),lookup(api.cell(cell).index().row));
                    if (node) cell.replaceChildren(node);
                });
            });
            // Native responsive details identify the source row and original column.
            $(table).find('tbody tr.child').each(function () {
                var source = this.previousElementSibling;
                if (!source) return;
                var rowIndex = api.row(source).index();
                if (rowIndex === undefined) return;
                $(this).find('[data-column]').each(function () {
                    var index = Number(this.getAttribute('data-column'));
                    var recipe = recipes.find(function (item) {return item.index === index;});
                    var target = this.querySelector('.columnValue');
                    if (recipe && target) target.replaceChildren(build(recipe.spec,api.cell(rowIndex,index).data(),lookup(rowIndex)));
                });
            });
        }
        $(table).on('draw.dt.wdtSafeDesign responsive-display.dt.wdtSafeDesign',render);
        $(table).on('click.wdtSafeDesign','td',function () {window.setTimeout(render,0);});
        $(table).one('destroy.dt.wdtSafeDesign',function () {$(table).off('.wdtSafeDesign');});
    });
})(window,jQuery);
