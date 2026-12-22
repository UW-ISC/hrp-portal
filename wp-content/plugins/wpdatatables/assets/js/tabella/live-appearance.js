/* Unsaved standard-table appearance adapter. Native Save remains the persistence boundary. */
(function (window, $) {
    'use strict';
    var owner = null, serialized = null, counter = 0, revision = '', history = [], painted = new Map(), boundTable = null;
    var visual = [], rebuilding = [], painting = false;
    var settingsMethods = {fixed_header:'setFixedHeader',fixed_header_offset:'setFixedHeaderOffset',fixed_columns:'setFixedColumns',fixed_right_columns_number:'setRightFixedColumnNumber',fixed_left_columns_number:'setLeftFixedColumnNumber',tableSkin:'setTableSkin',fixed_layout:'setLimitLayout',scrollable:'setScrollable',sorting:'setSorting',filtering:'setAdvancedFiltering',global_search:'setGlobalSearch',responsive:'setResponsive',pagination:'setPagination',customRowDisplay:'setCustomDisplayLengthPerRow',display_length:'setDisplayLength',word_wrap:'setWordWrap',info_block:'setInfoBlock',showRowsPerPage:'setShowRowsPerPage',clearFilters:'setClearFilters',filtering_form:'setFilteringForm',tools:'setShowTableTools',tabletools_config:'setTableToolsConfig',show_title:'setShowTitle',show_table_description:'setShowDescription',pagination_top:'setPaginationOnTop',paginationAlign:'setPaginationAlign',paginationLayout:'setPaginationLayout',paginationLayoutMobile:'setPaginationLayoutMobile',responsiveAction:'setResponsiveAction',advanced_filter_option:'setAdvancedFilteringOption',hide_before_load:'setHideBeforeLoad',table_wcag:'setWCAG',loader:'setLoaderVisibility',customStringEmptyFiltering:'setCustomStringEmptyFiltering',language:'setLanguage',auto_refresh:'setAutoRefresh',cache_source_data:'setCacheSourceData',auto_update_cache:'setAutoUpdateCache',tableCustomCss:'setTableCustomCss'};
    // Placeholders tab: saved %VAR1%..%VAR9% defaults, plus the user/post ID stand-ins native uses only while this editor generates the table.
    var placeholderInputs = {currentUserIdPlaceholder:'wdt-user-id-placeholder',currentPostIdPlaceholder:'wdt-post-id-placeholder'}, placeholderIds = Object.keys(placeholderInputs);
    settingsMethods.currentUserIdPlaceholder = 'setPlaceholderCurrentUserId'; settingsMethods.currentPostIdPlaceholder = 'setPlaceholderCurrentPostId';
    for (var varIndex = 1; varIndex <= 9; varIndex++) { placeholderInputs['var' + varIndex] = 'wdt-var' + varIndex + '-placeholder'; settingsMethods['var' + varIndex] = 'setPlaceholderVar' + varIndex; }
    // Mirrors SqlHelper::sanitizeSqlPlaceholderValue(), which blanks a value holding any of these words.
    var sqlWords = /\b(or|and|union|select|insert|update|delete|drop|create|alter|truncate|sleep|benchmark|where|from|having|group|order|limit|offset|into|join|exists|information_schema|load_file|outfile|dumpfile|extractvalue|updatexml|substring|ascii|concat|char|mid|hex|unhex|pg_sleep|waitfor|delay|procedure|handler)\b/i;
    // %VARn% is substituted into the table's SQL query, so only text that cannot change the query is written.
    function plainVar(item) { return plainFilterText(item, 100) && !/[;#()=]|--|\/\*|\*\//.test(item) && !sqlWords.test(item); }
    var columnMethods = {type:'setType',formula:'setFormula',visible:'setVisible',display_header:'setDisplayHeader',width:'setWidth',filter_type:'setFilterType',filtering:'setFiltering',text_before:'setTextBefore',text_after:'setTextAfter',decimalPlaces:'setDecimalPlaces',sorting:'setSorting',skip_thousands_separator:'setSkipThousandsSeparator',globalSearchColumn:'setGlobalSearchColumm',defaultSortingColumn:'setDefaultSortingColumn',pos:'setPos',calculateTotal:'setCalculateTotal',calculateAvg:'setCalculateAvg',calculateMin:'setCalculateMin',calculateMax:'setCalculateMax',hide_on_mobiles:'setHideOnMobiles',hide_on_tablets:'setHideOnTablets'};
    var aggregateFields = ['calculateTotal','calculateAvg','calculateMin','calculateMax'];
    var plainTypes = ['string','int','float','date','datetime','time','link','email','image'];
    function fkAvailable() { return !!document.getElementById('wdt-column-foreign-table'); }
    function fkEligible(column) { return fkAvailable() && column.type === 'string' && !/^wdt_/.test(column.orig_header) && !boolValue(column.id_column) && ['read','list','foreignkey',null,undefined,''].indexOf(column.possibleValuesType) !== -1; }
    function fkValue(column) { var rule = column.foreignKeyRule; return column.possibleValuesType === 'foreignkey' && rule && Number(rule.tableId) > 0 ? {table_id:Number(rule.tableId),display_column_id:Number(rule.displayColumnId),store_column_id:Number(rule.storeColumnId)} : null; }
    function fkRule(rule) {
        var name = /^[A-Za-z0-9_ -]{1,100}$/;
        return rule === null || (!!rule && typeof rule === 'object' && Object.keys(rule).sort().join() === 'allowAllPossibleValuesForeignKey,displayColumnId,displayColumnName,storeColumnId,storeColumnName,tableId,tableName'
            && [rule.tableId,rule.displayColumnId,rule.storeColumnId].every(function (id) { return Number.isInteger(id) && id > 0; }) && name.test(rule.displayColumnName) && name.test(rule.storeColumnName)
            && typeof rule.tableName === 'string' && rule.tableName.length <= 400 && !/[<>"']/.test(rule.tableName) && rule.allowAllPossibleValuesForeignKey === 0);
    }
    // Mirrors the native possible-values switch to foreignkey (main.js #wdt-column-values change) and the modal save.
    function setForeignKey(column, rule) {
        if (rule) {
            column.possibleValuesType = 'foreignkey'; column.foreignKeyRule = copy(rule);
            if (['select','checkbox'].indexOf(column.filter_type) !== -1) { column.exactFiltering = 1; column.rangeSlider = 1; }
            column.andLogic = 0;
            if (['selectbox','none'].indexOf(column.editor_type) === -1) column.editor_type = 'none';
        } else { column.possibleValuesType = 'read'; column.foreignKeyRule = null; }
    }
    function filterFits(filter, type) { return ['number','number-range'].indexOf(filter) !== -1 ? ['int','float'].indexOf(type) !== -1 : dateFilters[filter] ? dateFilters[filter] === type : true; }
    var columnFlags = ['sorting','skip_thousands_separator','globalSearchColumn','hide_on_mobiles','hide_on_tablets'].concat(aggregateFields);
    var filterFlags = ['exactFiltering','rangeSlider','searchInSelectBox','andLogic','checkboxesInModal'];
    var choiceFilters = ['select','multiselect','checkbox'], dateFilters = {'date-range':'date','datetime-range':'datetime','time-range':'time'};
    var filterFields = ['filterLabel','filterDefaultValue','rangeMaxValueDisplay','customMaxRangeValue'].concat(filterFlags);
    var maxDisplays = ['default','unlimited_text','unlimited_symbol','custom_text'];
    var linkFlags = ['linkNoFollowAttribute','linkNoreferrerAttribute','linkSponsoredAttribute','linkButtonAttribute'];
    var linkFields = ['linkTargetAttribute','linkButtonLabel','linkButtonClass'].concat(linkFlags);
    var valueFields = ['possibleValuesType','valuesList','possibleValuesAddEmpty','possibleValuesAjax'];
    var editorFields = ['editor_type','editingNonEmpty','searchInSelectBoxEditing'], selectEditors = ['selectbox','multi-selectbox'];
    // Editor inputs offered per column type; HTML editor, attachment and hidden (dynamic) editors stay manual.
    var editorTypes = {string:['none','text','textarea','selectbox','multi-selectbox'],int:['none','text','selectbox'],float:['none','text','selectbox'],date:['none','date'],datetime:['none','datetime'],time:['none','time'],link:['none','link','text'],email:['none','email','text']};
    var panelFlags = linkFlags.concat(['groupColumn','possibleValuesAddEmpty','editingNonEmpty','searchInSelectBoxEditing']);
    var panelFields = ['css_class','column_rotate_header_name','groupColumn','dateInputFormat'].concat(linkFields,valueFields,editorFields);
    var livePanel = ['css_class','column_rotate_header_name'];
    var rotations = ['','180','360'], ajaxSizes = [10,25,50,100,-1];
    var fileTables = ['xls','csv','google_spreadsheet','json','nested_json','xml','serialized'];
    var dateInputFormats = ['d/m/Y','m/d/Y','Y/m/d','d.m.Y','m.d.Y','Y.m.d','d-m-Y','m-d-Y','Y-m-d','d.m.y','m.d.y','d.m','d-m-y','m-d-y','d M Y','M d, Y','M Y','F Y','F j, Y','j. F Y.','j F Y','D, F j, Y','D, M j, Y','m/Y','Y'];
    var extraColumns = Object.keys(columnMethods).concat(['column_align_header','column_align_fields'],filterFields,panelFields);
    var patchKeys = extraColumns;
    var dependentSettings = ['responsiveAction','paginationAlign','paginationLayout','paginationLayoutMobile'];
    var toolKeys = ['print','copy','excel','csv','pdf'];
    var toolFields = ['tools','tabletools_config','showTableToolsIncludeHTML','showTableToolsIncludeTitle','pdfPaperSize','pdfPageOrientation'];
    var toolMethods = ['setShowTableTools','setTableToolsConfig','setTableToolsIncludeHTML','setTableToolsIncludeTitle','setPdfPaperSize','setPdfPageOrientation'];
    var customizeColors = ['wdtTableFontColor','wdtTableHeaderBaseColor','wdtTableHeaderFontColor','wdtTableHeaderBorderColor','wdtTableHeaderActiveColor','wdtTableInnerBorderColor','wdtTableOuterBorderColor','wdtTableEvenRowColor','wdtTableOddRowColor','wdtTableHoverRowColor','wdtTablePaginationBackgroundColor','wdtTablePaginationColor','wdtTablePaginationCurrentBackgroundColor','wdtTablePaginationCurrentColor','wdtTablePaginationHoverBackgroundColor','wdtTablePaginationHoverColor','wdtTableSelectedRowColor','wdtTableActiveOddCellColor','wdtTableActiveEvenCellColor','wdtLoaderColor','wdtLoaderBackgroundColor'];
    var loaderColors = ['wdtLoaderColor','wdtLoaderBackgroundColor'];
    var customizeKeys = customizeColors.concat(['wdtTableFont','wdtTableFontSize']);
    var borderMethods = {tableBorderRemoval:'setTableBorderRemoval',tableBorderRemovalHeader:'setTableBorderRemovalHeader'};
    var borderInputs = {tableBorderRemoval:'wdt-table-remove-borders',tableBorderRemovalHeader:'wdt-table-remove-borders-header'};
    var appearanceKeys = customizeKeys.concat(Object.keys(borderMethods));
    var compareClauses = ['lt','lteq','eq','gteq','gt','neq'], textClauses = ['eq','neq','contains','contains_not'];
    var rangeTokens = ['%THIS_WEEK%','%LAST_WEEK%','%NEXT_WEEK%','%LAST_30_DAYS%','%THIS_MONTH%','%LAST_MONTH%','%NEXT_MONTH%'];
    var colorActions = ['setCellColor','setRowColor'], classActions = ['setCellClass','removeCellClass','setRowClass','addColumnClass'];
    var reservedClass = /^(?:wdt|wpdt|dt|sorting|paginate|responsive|fixed|select|wp-|screen-reader)|^(?:hidden|odd|even|active|disabled|selected|focus|child|parent|details|collapsed|invisible|sr-only|row|column|group|total|clearfix|pull-left|pull-right|text-left|text-right|text-center)$/;
    // Mirrors backend/src/Services/Tabella/DateValues.php: formats whose native moment conversion is reliable.
    var datepickFormats = ['dd/mm/yy','mm/dd/yy','yy/mm/dd','dd.mm.yy','mm.dd.yy','yy.mm.dd','dd-mm-yy','mm-dd-yy','yy-mm-dd','dd.mm.y','mm.dd.y','dd-mm-y','mm-dd-y'], timeFormats = ['h:i A','H:i','H:i:s'];
    function dateFormat(type, description) {
        if (!description || typeof window.moment !== 'function') return null;
        var params = ruleParams(type, description), dateOk = datepickFormats.indexOf(description.datepickFormat) !== -1, timeOk = timeFormats.indexOf(description.timeFormat) !== -1;
        if (type === 'date') return dateOk ? params.momentDateFormat : null;
        if (type === 'datetime') return dateOk && timeOk ? params.momentDateFormat + ' ' + params.momentTimeFormat : null;
        return type === 'time' && timeOk ? params.momentTimeFormat : null;
    }
    function parseDate(text, type, description) {
        var format = dateFormat(type, description);
        if (!format || typeof text !== 'string' || !text || text.length > 40) return null;
        var parsed = window.moment(text, format, true);
        if (!parsed.isValid()) return null;
        var year = parsed.year(), shortYear = /(^|[^Y])YY([^Y]|$)/.test(format);
        return (shortYear ? year >= 1970 && year <= 2068 : year >= 1000) ? parsed : null;
    }
    // Mirrors backend/src/Services/Tabella/ConditionalRules.php::valid().
    function validRule(rule, type, description) {
        if (!rule || typeof rule !== 'object' || Array.isArray(rule) || Object.keys(rule).length !== 4 || ['ifClause','cellVal','action','setVal'].some(function (key) { return !Object.prototype.hasOwnProperty.call(rule, key); })) return false;
        var clause = rule.ifClause, value = rule.cellVal, ok = false;
        if (['int','float'].indexOf(type) !== -1) ok = compareClauses.indexOf(clause) !== -1 && typeof value === 'number' && Number.isFinite(value) && Math.abs(value) <= 1e15;
        else if (type === 'string') ok = textClauses.indexOf(clause) !== -1 && typeof value === 'string' && value.length > 0 && Array.from(value).length <= 100 && value.trim() === value && !/\s{2,}|[<>&"'`\\\u0000-\u001f\u007f]/.test(value);
        else if (['date','datetime'].indexOf(type) !== -1) ok = (clause === 'eq' && rangeTokens.indexOf(value) !== -1) || (compareClauses.indexOf(clause) !== -1 && (value === '%TODAY%' || !!parseDate(value, type, description)));
        if (!ok) return false;
        if (colorActions.indexOf(rule.action) !== -1) return typeof rule.setVal === 'string' && /^#[0-9a-f]{6}$/i.test(rule.setVal);
        return classActions.indexOf(rule.action) !== -1 && typeof rule.setVal === 'string' && /^[a-z][a-z0-9-]{0,40}$/.test(rule.setVal) && !reservedClass.test(rule.setVal);
    }
    function fonts() { return Array.from(document.querySelectorAll('#wdt-table-font option')).map(function (option) { return option.value; }).filter(Boolean); }
    function customizeRaw(value, key) { var all = value.tableFontColorSettings; return all && typeof all === 'object' && all[key] != null ? String(all[key]) : ''; }
    function customizeValue(value, key) {
        if (borderMethods[key]) return boolValue(value[key]);
        var raw = customizeRaw(value, key);
        return key === 'wdtTableFontSize' && raw !== '' ? Number(raw) : raw;
    }
    function customizeAvailable(value, key) {
        if (borderMethods[key]) { var input = document.getElementById(borderInputs[key]); return typeof value[borderMethods[key]] === 'function' && !!input && !input.disabled; }
        var field = document.querySelector('[data-name="' + key + '"]');
        return typeof value.setTableFontColorSettings === 'function' && !!field && !field.disabled && (key !== 'wdtTableFontSize' || /^(\d{1,3})?$/.test(customizeRaw(value, key)));
    }
    function validCustomize(key, item) {
        if (borderMethods[key]) return typeof item === 'boolean';
        if (item === '') return true;
        if (key === 'wdtTableFont') return fonts().indexOf(item) !== -1;
        if (key === 'wdtTableFontSize') return Number.isInteger(item) && item >= 8 && item <= 40;
        return typeof item === 'string' && /^#[0-9a-f]{6}$/i.test(item);
    }
    function savedBorderRule(id, header) {
        var marker = "[data-wpdatatable_id='" + id + "'] > " + (header ? 'thead > tr > th' : 'tbody > tr > td') + '{ border: none';
        return Array.from(document.querySelectorAll('style')).some(function (style) { return style.textContent.indexOf(marker) !== -1; });
    }
    var templateComment = /^\s*(?:\/\*\s*(?:table font color|th background color|th border color|th font color|th active\/hover background color|td inner border color|table outer border color|odd rows background color|even rows background color|odd rows active background color|even rows active background color|rows hover background color|selected rows background color|table font size|pagination current page background color|pagination current page color|pagination other pages hover background color|pagination other pages hover color|pagination background color|pagination color)\s*\*\/|\.wdt-timeline-item\[data-id=)/;
    // Server-rendered Customize block (style_table_block.inc.php) for this table.
    function savedCustomizeStyles(id) {
        return Array.from(document.querySelectorAll('style')).filter(function (style) {
            return templateComment.test(style.textContent) && (style.textContent.indexOf('wpDataTableID-' + id + ' ') !== -1 || style.textContent.indexOf('data-id="' + id + '"') !== -1);
        });
    }
    function safeCss(key, item) {
        if (key === 'wdtTableFont') return /^[A-Za-z0-9 ,'"-]{1,200}$/.test(item);
        if (key === 'wdtTableFontSize') return /^\d{1,3}$/.test(item);
        return /^(?:#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|[a-z]{3,20})$/i.test(item);
    }
    // Mirrors templates/frontend/style_table_block.inc.php for the live preview; native Save renders the real block.
    function customizeCss(id, value) {
        var s = {}, out = [], T = '.wpdt-c .wpDataTablesWrapper table.wpDataTable.wpDataTableID-' + id, W = '.wpDataTablesWrapper.wpDataTableID-' + id;
        customizeKeys.concat(['wdtTableActiveOddCellColor','wdtTableActiveEvenCellColor','wdtTableSelectedRowColor','wdtLoaderColor','wdtLoaderBackgroundColor']).forEach(function (key) { var raw = customizeRaw(value, key).trim(); if (raw && safeCss(key, raw)) s[key] = raw; });
        function rule(selectors, declarations) { out.push(selectors.join(',\n') + ' {' + declarations + '}'); }
        function sel(suffixes, base) { return suffixes.map(function (suffix) { return (base || T) + suffix; }); }
        var headerBorder = !!s.wdtTableHeaderBorderColor;
        if (s.wdtTableFontColor) rule(sel([' thead th',' tbody td',' tfoot td']), 'color:' + s.wdtTableFontColor + ' !important');
        if (s.wdtTableHeaderBaseColor) rule(sel([' > thead > tr > th',' thead th',' thead th.sorting']), 'background-color:' + s.wdtTableHeaderBaseColor + ' !important;background-image:none !important');
        if (headerBorder) rule(sel([' thead th',' thead th.sorting']), 'border:solid ' + s.wdtTableHeaderBorderColor + ' !important;border-width:initial');
        if (s.wdtTableHeaderFontColor) {
            rule(sel([' thead th']), 'color:' + s.wdtTableHeaderFontColor + ' !important');
            rule(sel([' thead th.sorting:after',' thead th.sorting_asc:after']), 'border-bottom-color:' + s.wdtTableHeaderFontColor + ' !important');
            rule(sel([' thead th.sorting_desc:after']), 'border-top-color:' + s.wdtTableHeaderFontColor + ' !important');
        }
        if (s.wdtTableHeaderActiveColor) rule(sel([' thead th.sorting_asc',' thead th.sorting_desc',' thead th.sorting:hover',' thead > tr > th:hover']), 'background-color:' + s.wdtTableHeaderActiveColor + ' !important;background-image:none !important');
        if (s.wdtTableInnerBorderColor) {
            var inner = s.wdtTableInnerBorderColor;
            rule(sel((headerBorder ? [] : [' thead tr:nth-child(2) th']).concat([' td',' tr.odd td',' tr.even td'])), 'border-color:' + inner + ' !important');
            if (!headerBorder) {
                rule(sel([' thead tr:first-child th:not(:first-child):not(:last-child)']), 'border-left-color:' + inner + ' !important;border-right-color:' + inner + ' !important');
                rule(sel([' thead tr th:first-child']), 'border-right-color:' + inner + ' !important;border-bottom-color:' + inner + ' !important');
                rule(sel([' thead tr th:last-child']), 'border-left-color:' + inner + ' !important;border-bottom-color:' + inner + ' !important');
                rule(sel([' thead tr:nth-child(1) th']), 'border-bottom-color:' + inner + ' !important');
            }
        }
        if (s.wdtTableOuterBorderColor) {
            var outer = s.wdtTableOuterBorderColor;
            rule(sel([' tr:last-child td',' tfoot tr td']), 'border-bottom-color:' + outer + ' !important');
            rule(sel((headerBorder ? [] : [' thead tr th:first-child']).concat([' tr td:first-child'])), 'border-left-color:' + outer + ' !important');
            rule(sel((headerBorder ? [] : [' thead tr th:last-child']).concat([' tr td:last-child'])), 'border-right-color:' + outer + ' !important');
            rule(sel([' tr th']), 'border-top-color:' + outer + ' !important');
        }
        if (s.wdtTableOddRowColor) rule(sel([' tr.odd td']), 'background-color:' + s.wdtTableOddRowColor + ' !important');
        if (s.wdtTableEvenRowColor) rule(sel([' tr.even td']).concat(['.wpdt-c .wpDataTablesWrapper table.has-columns-hidden.wpDataTableID-' + id + ' tr.row-detail > td']), 'background-color:' + s.wdtTableEvenRowColor + ' !important');
        if (s.wdtTableActiveOddCellColor) rule(sel([' tr.odd td.sorting_1']), 'background-color:' + s.wdtTableActiveOddCellColor + ' !important');
        if (s.wdtTableActiveEvenCellColor) rule(sel([' tr.even td.sorting_1']), 'background-color:' + s.wdtTableActiveEvenCellColor + ' !important');
        if (s.wdtTableHoverRowColor) rule(sel([' tr.odd:hover > td',' tr.odd:hover > td.sorting_1',' tr.even:hover > td',' tr.even:hover > td.sorting_1']), 'background-color:' + s.wdtTableHoverRowColor + ' !important');
        if (s.wdtTableSelectedRowColor) rule(sel([' tr.odd.selected > td',' tr.odd.selected > td.sorting_1',' tr.even.selected > td',' tr.even.selected > td.sorting_1']), 'background-color:' + s.wdtTableSelectedRowColor + ' !important');
        if (s.wdtTableFont) rule([T], 'font-family:' + s.wdtTableFont + ' !important');
        if (s.wdtTableFontSize) rule([T], 'font-size:' + s.wdtTableFontSize + 'px !important');
        var current = sel([' .dataTables_paginate .paginate_button.current',' .dataTables_paginate .paginate_button.current:hover'], W), hover = sel([' .dataTables_paginate .paginate_button:hover:not(.disabled):not(.current)'], W);
        if (s.wdtTablePaginationCurrentBackgroundColor) rule(current, 'background-color:' + s.wdtTablePaginationCurrentBackgroundColor + ' !important');
        if (s.wdtTablePaginationCurrentColor) rule(current, 'color:' + s.wdtTablePaginationCurrentColor + ' !important');
        if (s.wdtTablePaginationHoverBackgroundColor) rule(hover, 'background-color:' + s.wdtTablePaginationHoverBackgroundColor + ' !important');
        if (s.wdtTablePaginationHoverColor) rule(hover.concat(sel([' .paginate_button.previous:hover:before',' .paginate_button.first:hover:before',' .paginate_button.next:hover:before',' .paginate_button.last:hover:before'], W)), 'color:' + s.wdtTablePaginationHoverColor + ' !important');
        if (s.wdtTablePaginationBackgroundColor) rule([W + ' .dataTables_paginate'], 'background-color:' + s.wdtTablePaginationBackgroundColor + ' !important');
        if (s.wdtTablePaginationColor) rule(sel([' .dataTables_paginate .paginate_button',' .dataTables_paginate .paginate_button.disabled:before',' .dataTables_paginate .paginate_button.disabled:hover:before',' .dataTables_paginate .ellipsis',' .paginate_button.previous:before',' .paginate_button.first:before',' .paginate_button.next:before',' .paginate_button.last:before'], W), 'color:' + s.wdtTablePaginationColor + ' !important');
        if (s.wdtLoaderColor || s.wdtLoaderBackgroundColor) {
            var loader = s.wdtLoaderColor || '#bbbbbb', loaderBackground = s.wdtLoaderBackgroundColor || '#eeeeee';
            rule(['.wdt-timeline-item[data-id="' + id + '"] .wdt-animated-background'], 'background:linear-gradient(to right, ' + loaderBackground + ' 8%, ' + loaderBackground + ' 18%, ' + loader + ' 33%)');
        }
        var B = ".wpDataTablesWrapper table.wpDataTable[data-wpdatatable_id='" + id + "']";
        if (boolValue(value.tableBorderRemoval)) rule([B + ' > tbody > tr > td',B + ' > thead',B + ' > tfoot > tr > td',B + ' > tfoot'], 'border:none !important');
        if (boolValue(value.tableBorderRemovalHeader)) rule([B + ' > thead > tr > th'], 'border:none !important');
        return out.join('\n');
    }
    function paintCustomize(value) {
        var id = Number(value.id), style = document.createElement('style');
        savedCustomizeStyles(id).forEach(function (saved) { if (saved.disabled) return; saved.disabled = true; visual.push(function () { saved.disabled = false; }); });
        style.id = 'wdt-tabella-customize-' + id;
        style.textContent = customizeCss(id, value);
        document.body.appendChild(style);
        visual.push(function () { style.remove(); });
    }
    function toolAvailable(key) { var option = document.querySelector('#wdt-table-tools-config option[value="' + key + '"]'); return !!option && !option.disabled && !option.parentElement.disabled; }
    function toolsReady(value) { return toolMethods.every(function (key) { return typeof value[key] === 'function'; }) && value.tabletools_config && typeof value.tabletools_config === 'object' && !Array.isArray(value.tabletools_config); }
    function copyTools(value) { return $.extend(true, {}, value); }
    function toolsState(value) { var result = {}; toolFields.forEach(function (key) { result[key] = key === 'tabletools_config' ? copyTools(value[key]) : value[key]; }); return result; }
    function setTools(value, state) {
        value.setShowTableTools(state.tools, copyTools(state.tabletools_config));
        value.setTableToolsConfig(copyTools(state.tabletools_config));
        value.setTableToolsIncludeHTML(state.showTableToolsIncludeHTML);
        value.setTableToolsIncludeTitle(state.showTableToolsIncludeTitle);
        value.setPdfPaperSize(state.pdfPaperSize);
        value.setPdfPageOrientation(state.pdfPageOrientation);
        // Keep extension-owned keys and original native types, even when setters reset defaults.
        toolFields.forEach(function (key) { value[key] = key === 'tabletools_config' ? copyTools(state[key]) : state[key]; });
    }
    var toolExtras = {showTableToolsIncludeHTML:'wdt-table-tools-include-html',showTableToolsIncludeTitle:'wdt-table-tools-include-title',pdfPaperSize:'wdt-pdf-paper-size',pdfPageOrientation:'wdt-pdf-page-orientation'};
    var pdfEnums = {pdfPaperSize:['A3','A4','A5','LEGAL','LETTER','TABLOID'],pdfPageOrientation:['portrait','landscape']};
    var extraInputs = {advanced_filter_option:'wdt-advanced-filter-option',hide_before_load:'wdt-hide-until-loaded',table_wcag:'wdt-wcag',loader:'wdt-loader-visibility',customStringEmptyFiltering:'wdt-custom-strings-empty-filtering',customRowDisplay:'wdt-custom-rows-per-page',fixed_header:'wdt-fixed-header',fixed_header_offset:'wdt-fixed-header-offset',fixed_columns:'wdt-fixed-columns',fixed_left_columns_number:'wdt-fixed-columns-left-number',fixed_right_columns_number:'wdt-fixed-columns-right-number',language:'wdt-table-interface-language',auto_refresh:'wdt-auto-refresh',cache_source_data:'wpdt-cache-source-data',auto_update_cache:'wpdt-auto-update-cache',tableCustomCss:'wdt-table-custom-css'};
    Object.assign(extraInputs, placeholderInputs);
    var advancedRanges = {fixed_header_offset:1000,fixed_left_columns_number:10,fixed_right_columns_number:10,auto_refresh:999}, fixedCounts = ['fixed_left_columns_number','fixed_right_columns_number'];
    function languages() { return Array.from(document.querySelectorAll('#wdt-table-interface-language option')).map(function (option) { return option.value; }); }
    // Mirrors backend/src/Services/Tabella/TableCss.php. Native prints tableCustomCss unscoped into the page, so only table-scoped plain declarations are written.
    var cssProperties = ['color','background-color','font-weight','font-style','font-size','text-align','vertical-align','text-transform','text-decoration','letter-spacing','line-height','white-space','padding','padding-top','padding-right','padding-bottom','padding-left','border','border-top','border-right','border-bottom','border-left','border-color','border-width','border-style','border-radius','box-shadow','width','min-width','max-width','height','min-height','max-height','object-fit','margin','opacity'];
    var cssCompound = '(?=[a-z.:])(?:thead|tbody|tfoot|tr|th|td|a|span|strong|em|b|i|img|div|p)?(?:\\.[A-Za-z_][A-Za-z0-9_-]{0,40}){0,3}(?::(?:hover|first-child|last-child|nth-child\\((?:odd|even|[1-9]\\d{0,2}|[1-9]?\\dn(?:\\+[1-9]\\d{0,2})?)\\)))?';
    var cssToken = '(?:-?(?:\\d{1,4}(?:\\.\\d{1,3})?|\\.\\d{1,3})(?:px|em|rem|%)?|#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})|rgba?\\((?:\\d{1,3},){2}\\d{1,3}(?:,(?:0|1|0?\\.\\d{1,3}))?\\)|[a-z][a-z-]{1,23})';
    var cssSelector = new RegExp('^(?:> )?' + cssCompound + '(?:(?: | > )' + cssCompound + '){0,4}$'), cssValue = new RegExp('^' + cssToken + '(?: ' + cssToken + '){0,5}(?: !important)?$');
    function cssScope(id) { return ".wpDataTablesWrapper table.wpDataTable[data-wpdatatable_id='" + id + "']"; }
    function validCss(rules) {
        return Array.isArray(rules) && rules.length <= 20 && rules.every(function (rule) {
            if (!rule || typeof rule !== 'object' || Array.isArray(rule) || Object.keys(rule).length !== 2 || typeof rule.selector !== 'string' || rule.selector.length > 150 || (rule.selector !== '' && !cssSelector.test(rule.selector))) return false;
            var styles = rule.styles, keys = styles && typeof styles === 'object' && !Array.isArray(styles) ? Object.keys(styles) : [];
            return keys.length > 0 && keys.length <= 10 && keys.every(function (key) { return cssProperties.indexOf(key) !== -1 && typeof styles[key] === 'string' && styles[key].length <= 100 && cssValue.test(styles[key]); });
        });
    }
    function cssText(id, rules) { return rules.map(function (rule) { return cssScope(id) + (rule.selector ? ' ' + rule.selector : '') + '{' + Object.keys(rule.styles).map(function (key) { return key + ':' + rule.styles[key]; }).join(';') + '}'; }).join('\n'); }
    // Rules for CSS written by cssText(); null for any other CSS, which stays opaque.
    function parseCss(id, css) {
        if (css === '') return [];
        var scope = cssScope(id), rules = [];
        var ok = css.split('\n').every(function (line) {
            var match = line.indexOf(scope) === 0 ? /^(?: ([^{}]+))?\{([^{}]+)\}$/.exec(line.slice(scope.length)) : null, styles = {};
            if (!match) return false;
            var unique = match[2].split(';').every(function (declaration) { var at = declaration.indexOf(':'), key = declaration.slice(0, at); if (at < 0 || Object.prototype.hasOwnProperty.call(styles, key)) return false; styles[key] = declaration.slice(at + 1); return true; });
            rules.push({selector: match[1] || '', styles: styles});
            return unique;
        });
        return ok && validCss(rules) && cssText(id, rules) === css ? rules : null;
    }
    var savedCss = null;
    function savedCustomCss() {
        if (savedCss !== null) return savedCss;
        try { var saved = JSON.parse((window.wpdatatable_init_config || {}).advanced_settings || '{}'); return saved && saved.tableCustomCss ? String(saved.tableCustomCss) : ''; } catch (error) { return ''; }
    }
    function paintCss(value) {
        var id = Number(value.id), rules = parseCss(id, value.tableCustomCss == null ? '' : String(value.tableCustomCss));
        if (!rules || !rules.length) return;
        var style = document.createElement('style');
        style.id = 'wdt-tabella-css-' + id;
        style.textContent = cssText(id, rules);
        document.body.appendChild(style);
        visual.push(function () { style.remove(); });
    }
    // Where native shows each advanced control: auto-refresh for server-side tables, the source cache for file-based tables.
    function extraAllowed(value, key) {
        if (key === 'auto_refresh') return Number(value.server_side) === 1;
        if (key === 'cache_source_data' || key === 'auto_update_cache') return fileTables.indexOf(value.table_type) !== -1;
        if (key === 'tableCustomCss') return !!window.ace && typeof window.ace.edit === 'function';
        if (placeholderInputs[key]) { var tab = document.querySelector('.placeholders-settings-tab'); return !!tab && !tab.classList.contains('hidden'); }
        return true;
    }
    // Mirrors setFixedHeader/setFixedColumns/setCacheSourceData resets; fixed columns need horizontal scrolling.
    function advancedPatch(value, patch) {
        function has(key) { return patch[key] !== undefined; }
        function count(key) { return has(key) ? patch[key] : extraValue(value, key) || 0; }
        var headerAfter = has('fixed_header') ? patch.fixed_header : boolValue(value.fixed_header);
        if (!headerAfter && boolValue(value.fixed_header) && !has('fixed_header_offset') && extraValue(value,'fixed_header_offset') !== 0) patch.fixed_header_offset = 0;
        if (has('fixed_header_offset') && patch.fixed_header_offset !== 0 && !headerAfter) throw new Error('invalid_patch');
        var columnsBefore = boolValue(value.fixed_columns), columnsAfter = has('fixed_columns') ? patch.fixed_columns : columnsBefore;
        if (columnsAfter) {
            if (patch.fixed_layout === true || patch.scrollable === false || patch.word_wrap === true) throw new Error('invalid_patch');
            if (!columnsBefore) {
                if (!boolValue(value.scrollable) && !has('scrollable')) patch.scrollable = true;
                ['fixed_layout','word_wrap'].forEach(function (key) { if (boolValue(value[key]) && !has(key)) patch[key] = false; });
                if (!has(fixedCounts[0]) && count(fixedCounts[0]) + count(fixedCounts[1]) === 0) patch[fixedCounts[0]] = 1;
            }
            var total = count(fixedCounts[0]) + count(fixedCounts[1]), visible = value.columns.filter(function (column) { return !!column.visible; }).length;
            if ((has(fixedCounts[0]) || has(fixedCounts[1]) || !columnsBefore) && (total < 1 || total >= visible)) throw new Error('invalid_patch');
        } else if (has(fixedCounts[0]) || has(fixedCounts[1])) throw new Error('invalid_patch');
        else if (columnsBefore) [[fixedCounts[0],1],[fixedCounts[1],0]].forEach(function (pair) { if (extraValue(value, pair[0]) !== pair[1]) patch[pair[0]] = pair[1]; });
        var cacheAfter = has('cache_source_data') ? patch.cache_source_data : boolValue(value.cache_source_data);
        if (patch.auto_update_cache === true && !cacheAfter) throw new Error('invalid_patch');
        if (!cacheAfter && boolValue(value.auto_update_cache) && !has('auto_update_cache') && inputAvailable(extraInputs.auto_update_cache)) patch.auto_update_cache = false;
        if (has('tableCustomCss') && extraValue(value,'tableCustomCss') === null && (!Array.isArray(patch.tableCustomCss) || patch.tableCustomCss.length)) throw new Error('invalid_patch');
    }
    function inputAvailable(id) { var node = document.getElementById(id); return !!node && !node.disabled; }
    // Editing tab. These settings decide who can change or see rows, so a patch may only narrow access;
    // the MySQL table name and ID column are never touched. Mirrors LiveAppearanceService::editingEffects().
    var editingInputs = {editable:'wdt-editable',editor_roles:'wdt-editor-roles',editButtonsDisplayed:'wdt-edit-buttons-displayed',edit_only_own_rows:'wdt-edit-only-own-rows',userid_column_id:'wdt-user-id-column',showAllRows:'wdt-show-all-rows',enableDuplicateButton:'wdt-enable-duplicate-button',popover_tools:'wdt-popover-tools',inline_editing:'wdt-inline-editable'};
    var editingKeys = Object.keys(editingInputs), editingMethods = ['setEditable','setEditorRoles','setEditButtonsDisplayed','setEditOwnRows','setUserIdColumn','setShowAllRows','setEnableDuplicateButton','setPopoverTools','setInlineEditing','setMySQLTableName'];
    var editingRaw = editingKeys.concat(['id_editing_column','mysql_table_name']);
    function selectOptions(id) { return Array.from(document.querySelectorAll('#' + id + ' option')).map(function (option) { return option.value; }).filter(Boolean); }
    function editingAvailable(value) {
        var tab = document.querySelector('.editing-settings-tab');
        return boolValue(value.editable) && !!tab && !tab.classList.contains('hidden') && editingMethods.every(function (name) { return typeof value[name] === 'function'; }) && editingKeys.every(function (key) { return inputAvailable(editingInputs[key]); });
    }
    // The buttons front-end users may use; native stores ['all'] or nothing for every button.
    function editButtons(value) {
        var all = selectOptions(editingInputs.editButtonsDisplayed), list = value.editButtonsDisplayed;
        if (!Array.isArray(list) || !list.length || list.indexOf('all') !== -1) return all;
        return list.every(function (name) { return all.indexOf(name) !== -1; }) ? list.slice() : undefined;
    }
    function editorRoles(value) {
        var list = value.editor_roles == null || value.editor_roles === '' ? [] : value.editor_roles, all = selectOptions(editingInputs.editor_roles);
        return Array.isArray(list) && list.every(function (role) { return all.indexOf(role) !== -1; }) ? list.slice() : undefined;
    }
    function editingValue(value, key) {
        if (key === 'editor_roles') return editorRoles(value);
        if (key === 'editButtonsDisplayed') return editButtons(value);
        if (key === 'userid_column_id') { var id = value.userid_column_id == null || value.userid_column_id === '' ? null : Number(value.userid_column_id); return id === null || (Number.isInteger(id) && id > 0) ? id : undefined; }
        return boolValue(value[key]);
    }
    function subset(list, of) { return Array.isArray(list) && list.length > 0 && new Set(list).size === list.length && list.every(function (item) { return typeof item === 'string' && of.indexOf(item) !== -1; }); }
    function editingRawState(value) { var state = {}; editingRaw.forEach(function (key) { state[key] = Array.isArray(value[key]) ? value[key].slice() : value[key]; }); return state; }
    // The native state after a narrowing patch, or an error for anything that widens access.
    function editingAfter(value, patch) {
        var keys = editingKeys.filter(function (key) { return patch[key] !== undefined; });
        if (!keys.length) return null;
        if (!editingAvailable(value) || keys.some(function (key) { return editingValue(value, key) === undefined; })) throw new Error('invalid_patch');
        var state = editingRawState(value), own = boolValue(value.edit_only_own_rows), buttons = editButtons(value), roles = editorRoles(value);
        if (patch.editable !== undefined) {
            // Switching editing off also drops "own rows", which would show every row to everyone.
            // The server lists the native resets next to it; nothing else may ride along.
            if (patch.editable !== false || own || keys.some(function (key) { return key !== 'editable' && (['popover_tools','inline_editing','showAllRows'].indexOf(key) === -1 || patch[key] !== false); })) throw new Error('invalid_patch');
            return Object.assign(state, {editable:0,popover_tools:0,inline_editing:0,id_editing_column:false,editor_roles:['Administrator'],editButtonsDisplayed:['all'],edit_only_own_rows:0,showAllRows:false,userid_column_id:null,mysql_table_name:value.table_type === 'manual' ? value.mysql_table_name : ''});
        }
        ['popover_tools','inline_editing'].forEach(function (key) { if (patch[key] !== undefined) { if (typeof patch[key] !== 'boolean') throw new Error('invalid_patch'); state[key] = Number(patch[key]); } });
        if (patch.editor_roles !== undefined) {
            var list = patch.editor_roles;
            if (!subset(list, roles.length ? roles : selectOptions(editingInputs.editor_roles)) || (roles.length && list.length >= roles.length)) throw new Error('invalid_patch');
            state.editor_roles = list.slice();
        }
        if (patch.enableDuplicateButton !== undefined) {
            if (patch.enableDuplicateButton !== false || !boolValue(value.enableDuplicateButton)) throw new Error('invalid_patch');
            state.enableDuplicateButton = 0; buttons = buttons.filter(function (name) { return name !== 'duplicate'; });
            if (!buttons.length) throw new Error('invalid_patch');
            if (Array.isArray(state.editButtonsDisplayed) && state.editButtonsDisplayed.indexOf('duplicate') !== -1) state.editButtonsDisplayed = buttons.slice();
        }
        if (patch.editButtonsDisplayed !== undefined) {
            if (!subset(patch.editButtonsDisplayed, buttons) || patch.editButtonsDisplayed.length >= buttons.length) throw new Error('invalid_patch');
            state.editButtonsDisplayed = patch.editButtonsDisplayed.slice();
        }
        if ((patch.edit_only_own_rows !== undefined) !== (patch.userid_column_id !== undefined)) throw new Error('invalid_patch');
        if (patch.edit_only_own_rows !== undefined) {
            var column = value.columns.filter(function (item) { return Number(item.id) === patch.userid_column_id; })[0];
            if (patch.edit_only_own_rows !== true || own || !Number.isInteger(patch.userid_column_id) || !column || column.type !== 'int') throw new Error('invalid_patch');
            state.edit_only_own_rows = 1; state.userid_column_id = patch.userid_column_id;
        }
        if (patch.showAllRows !== undefined) {
            if (patch.showAllRows !== false || !boolValue(value.showAllRows)) throw new Error('invalid_patch');
            state.showAllRows = 0;
        }
        return state;
    }
    // Drives the native setters to a recorded state, then puts back the exact raw values.
    function setEditing(value, state) {
        var on = boolValue(state.editable);
        if (on !== boolValue(value.editable)) value.setEditable(Number(on));
        if (on) {
            value.setMySQLTableName(state.mysql_table_name);
            value.setEditorRoles(Array.isArray(state.editor_roles) ? state.editor_roles.slice() : state.editor_roles);
            value.setPopoverTools(state.popover_tools); value.setInlineEditing(state.inline_editing);
            value.setEnableDuplicateButton(state.enableDuplicateButton);
            var select = $('#' + editingInputs.editButtonsDisplayed), option = select.find('option[value="duplicate"]');
            if (!boolValue(state.enableDuplicateButton)) option.remove(); else if (!option.length) select.append($('<option>').val('duplicate').text('Duplicate'));
            value.setEditButtonsDisplayed(Array.isArray(state.editButtonsDisplayed) ? state.editButtonsDisplayed.slice() : state.editButtonsDisplayed);
            value.userid_column_id = state.userid_column_id;
            value.setEditOwnRows(state.edit_only_own_rows, false);
            value.setShowAllRows(state.showAllRows);
        }
        editingRaw.forEach(function (key) { value[key] = Array.isArray(state[key]) ? state[key].slice() : state[key]; });
    }
    function toolExtraValue(value, key) { return pdfEnums[key] ? (pdfEnums[key].indexOf(value[key]) !== -1 ? value[key] : undefined) : boolValue(value[key]); }
    // The saved list is concatenated into JSON on the server, so only plain integers pass.
    function rowList(item) { return Array.isArray(item) && item.length <= 10 && new Set(item).size === item.length && item.every(function (n) { return Number.isInteger(n) && (n === -1 || (n >= 1 && n <= 1000)); }); }
    function savedRows(value) {
        var raw = value.customRowDisplay == null ? '' : String(value.customRowDisplay);
        if (raw === '') return [];
        var list = raw.split(',').map(function (part) { return /^(?:-1|[1-9]\d{0,3})$/.test(part) ? Number(part) : NaN; });
        return rowList(list) ? list : null;
    }
    // undefined marks a value the adapter cannot represent; a null tableCustomCss is opaque saved CSS.
    function extraValue(value, key) {
        if (key === 'customRowDisplay') { var rows = savedRows(value); return rows === null ? undefined : rows; }
        if (key === 'customStringEmptyFiltering') { var text = value[key] == null ? '' : String(value[key]); return text === '' || plainFilterText(text, 100) ? text : undefined; }
        if (advancedRanges[key] !== undefined) { var number = value[key] == null || value[key] === '' ? 0 : Number(value[key]); return Number.isInteger(number) && number >= 0 && number <= advancedRanges[key] ? number : undefined; }
        if (key === 'language') { var language = value[key] == null ? '' : String(value[key]); return languages().indexOf(language) !== -1 ? language : undefined; }
        if (key === 'tableCustomCss') return parseCss(Number(value.id), value[key] == null ? '' : String(value[key]));
        if (placeholderIds.indexOf(key) !== -1) { var held = String(value[key] == null ? document.getElementById(placeholderInputs[key]).value : value[key]).trim(); return held === '' ? '' : /^\d{1,9}$/.test(held) ? Number(held) : undefined; }
        if (placeholderInputs[key]) { var saved = value[key] == null ? '' : String(value[key]); return saved === '' || plainVar(saved) ? saved : undefined; }
        return boolValue(value[key]);
    }
    // Mirrors setShowTableTools and the tools/PDF selects: toggling tools resets the export extras, dropping PDF resets its page.
    function toolsAfter(value, patch) {
        var state = toolsState(value), before = boolValue(state.tools), after = patch.tools === undefined ? before : !!patch.tools;
        var config = state.tabletools_config, pdfBefore = before && boolValue(config.pdf);
        if (before !== after) {
            state.showTableToolsIncludeHTML = 0; state.showTableToolsIncludeTitle = 0;
            if (!after) { config = {}; state.pdfPaperSize = 'A4'; state.pdfPageOrientation = 'portrait'; }
            else if (!Object.keys(config).some(function (key) { return boolValue(config[key]); })) config = {print:1,copy:1,excel:1,csv:1,pdf:0};
            state.tools = Number(after);
        }
        if (after) Object.keys(patch.tabletools_config || {}).forEach(function (key) { config[key] = Number(patch.tabletools_config[key]); });
        if (pdfBefore && !(after && boolValue(config.pdf))) { state.pdfPaperSize = 'A4'; state.pdfPageOrientation = 'portrait'; }
        state.tabletools_config = config;
        Object.keys(toolExtras).forEach(function (key) { if (patch[key] !== undefined) state[key] = pdfEnums[key] ? patch[key] : Number(patch[key]); });
        return state;
    }
    // Native change handlers: a new rows-per-page list selects its first entry; turning the loader off clears its colors.
    function nativeEffects(value, patch) {
        if (rowList(patch.customRowDisplay) && patch.display_length === undefined && patch.customRowDisplay.join(',') !== String(value.customRowDisplay == null ? '' : value.customRowDisplay)) patch.display_length = patch.customRowDisplay.length ? patch.customRowDisplay[0] : 10;
        advancedPatch(value, patch);
        if (patch.loader === false && boolValue(value.loader)) loaderColors.forEach(function (key) { if (patch[key] === undefined && customizeRaw(value, key) !== '' && customizeAvailable(value, key)) patch[key] = ''; });
    }
    var settingEnums = {paginationAlign:['right','center','left'],paginationLayout:['full_numbers','simple','simple_numbers','full','numbers','first_last_numbers'],paginationLayoutMobile:['full_numbers','simple','simple_numbers','full','numbers','first_last_numbers'],responsiveAction:['icon','cell','row']};
    var displaySelectors = {show_title:'#wdt-show-title',show_table_description:'#wdt-show-description',pagination_top:'#wdt-pagination-top',paginationAlign:'#wdt-pagination-align',paginationLayout:'#wdt-pagination-layout',paginationLayoutMobile:'#wdt-pagination-layout-mobile',responsiveAction:'#wdt-responsive-action'};
    var settingGroups = {pagination:['paginationAlign','paginationLayout','paginationLayoutMobile'],responsive:['responsiveAction']};
    var groupedKeys = Object.keys(settingGroups).concat(dependentSettings);
    function boolValue(value) { return value === true || value === 1 || value === '1'; }
    function displayAvailable(key, item) {
        var select = document.querySelector(displaySelectors[key]);
        if (!select || select.disabled) return false;
        if (settingEnums[key]) return settingEnums[key].indexOf(item) !== -1 && Array.from(select.options || []).some(function (option) { return option.value === item && !option.disabled; });
        return [true,false,0,1,'0','1'].indexOf(item) !== -1;
    }
    // Native masters reset preferences. Always apply masters first, then explicit or preserved preferences.
    function applySettingGroups(value, patch, restoring) {
        Object.keys(settingGroups).forEach(function (master) {
            var preferences = settingGroups[master];
            if (![master].concat(preferences).some(function (key) { return patch[key] !== undefined; })) return;
            var preserved = {}; preferences.forEach(function (key) { preserved[key] = patch[key] === undefined ? value[key] : patch[key]; });
            if (patch[master] !== undefined && typeof value[settingsMethods[master]] === 'function') value[settingsMethods[master]](restoring ? patch[master] : Number(patch[master]));
            preferences.forEach(function (key) {
                if (preserved[key] !== undefined && typeof value[settingsMethods[key]] === 'function') value[settingsMethods[key]](preserved[key]);
                value[key] = preserved[key];
            });
        });
    }
    function safeAffix(value) {
        if (typeof value !== 'string' || value.indexOf("'") !== -1 || value.indexOf('\\') !== -1 || /[<>\[\]{}\x00-\x1f\x7f]/.test(value)) return false;
        try { return encodeURIComponent(value).replace(/%[0-9A-F]{2}|./g,'x').length <= 100; } catch (error) { return false; }
    }
    function validFormula(formula, columns) {
        if (typeof formula !== 'string' || formula.length>1000) return false;
        var tokens=formula.match(/[A-Za-z_][A-Za-z0-9_]*|(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)|[()+*\/\-]|\s+/g) || [];
        if (tokens.join('')!==formula) return false;
        var names=columns.filter(function (c) { return ['int','float'].includes(c.type); }).map(function (c) { return c.orig_header; }), operand=true, depth=0, refs=0;
        for (var token of tokens) {
            if (!token.trim()) continue;
            if (operand) {
                if (token==='(') { if (++depth>20) return false; continue; }
                if (token==='-' || token==='+') continue;
                if (names.includes(token)) refs++;
                else if (!/^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/.test(token) || !Number.isFinite(Number(token)) || Math.abs(Number(token))>1e15) return false;
                operand=false;
            } else if (token===')') { if (--depth<0) return false; }
            else if (['+','-','*','/'].includes(token)) operand=true;
            else return false;
        }
        return !operand && depth===0 && refs>0;
    }
    // Native column Apply clears widths unless Limit table layout is on.
    function widthAvailable(value) { return Number(value.fixed_layout) === 1; }
    var layoutInputs = {fixed_layout:'wdt-limit-layout',scrollable:'wdt-scrollable'};
    function layoutAvailable(value, key) { var input = document.getElementById(layoutInputs[key]); return !!input && !input.disabled && !boolValue(value.simpleResponsive); }
    function numericFormatting(column) { return ['float','formula'].indexOf(column.type) !== -1; }
    // Native hides filter settings for these types; foreign keys force exact matching and the slider.
    function filterDetails(column) { return ['formula','select','cart','index'].indexOf(column.type) < 0 && column.possibleValuesType !== 'foreignkey'; }
    // Labels reach unescaped frontend sinks (checkbox button, slider tooltip) and default values are split on |.
    function plainFilterText(value, limit) { return typeof value === 'string' && value.length <= limit && value.trim() === value && !/\s{2,}|[<>&"'`\\|%\u0000-\u001f\u007f]/.test(value); }
    function filterValue(column, key) {
        if (!filterDetails(column)) return undefined;
        var item = column[key];
        if (filterFlags.indexOf(key) !== -1) return boolValue(item);
        if (key === 'rangeMaxValueDisplay') return maxDisplays.indexOf(item) !== -1 ? item : 'default';
        if (Array.isArray(item)) item = item.join('|');
        item = item == null ? '' : item;
        if (key === 'filterDefaultValue') return typeof item === 'string' && item.length <= 200 && item.split('|').every(function (part) { return part === '' || plainFilterText(part, 200); }) ? item : undefined;
        return plainFilterText(item, key === 'filterLabel' ? 100 : 50) ? item : undefined;
    }
    function filterTypeAfter(column, patch) {
        if (patch.filter_type !== undefined) return patch.filter_type;
        if (patch.filtering !== undefined) return patch.filtering ? (column.filter_type === 'none' ? 'text' : column.filter_type) : 'none';
        return column.filter_type || 'none';
    }
    function validFilterDetails(column, patch, form, description) {
        var keys = filterFields.filter(function (key) { return patch[key] !== undefined; });
        if (!keys.length) return true;
        var type = filterTypeAfter(column, patch), number = /^-?\d+(?:\.\d+)?$/;
        if (type === 'none' || keys.some(function (key) { return filterValue(column, key) === undefined; })) return false;
        var slider = patch.rangeSlider !== undefined ? patch.rangeSlider : boolValue(column.rangeSlider);
        var display = patch.rangeMaxValueDisplay !== undefined ? patch.rangeMaxValueDisplay : filterValue(column, 'rangeMaxValueDisplay');
        return keys.every(function (key) {
            var item = patch[key];
            if (filterFlags.indexOf(key) !== -1 && typeof item !== 'boolean') return false;
            if (key === 'exactFiltering') return ['text','number','select','multiselect','checkbox'].indexOf(type) !== -1;
            if (key === 'rangeSlider') return type === 'number-range' && ['int','float'].indexOf(column.type) !== -1;
            if (key === 'searchInSelectBox') return ['select','multiselect'].indexOf(type) !== -1;
            if (key === 'andLogic') return ['checkbox','multiselect'].indexOf(type) !== -1 && column.type === 'string';
            if (key === 'checkboxesInModal') return type === 'checkbox' && (!item || form);
            if (key === 'filterLabel') return plainFilterText(item, 100);
            if (key === 'rangeMaxValueDisplay') return maxDisplays.indexOf(item) !== -1 && (item === 'default' || (slider && type === 'number-range'));
            if (key === 'customMaxRangeValue') return plainFilterText(item, 50) && (item === '' || display === 'custom_text');
            if (typeof item !== 'string') return false;
            if (item === '') return true;
            if (type === 'text') return plainFilterText(item, 200);
            if (type === 'number') return number.test(item);
            var range = item.split('|');
            if (choiceFilters.indexOf(type) !== -1) {
                var list = listAfter(column, patch);
                return range.length <= (type === 'select' ? 1 : 20) && new Set(range).size === range.length && range.every(function (part) { return part !== '' && plainFilterText(part, 200) && (listTypeAfter(column, patch) !== 'list' || list.indexOf(part) !== -1); });
            }
            if (dateFilters[type]) {
                var dates = range.map(function (part) { return part === '' ? '' : parseDate(part, dateFilters[type], description); });
                return range.length === 2 && item !== '|' && dates.indexOf(null) === -1 && (!dates[0] || !dates[1] || dates[0].valueOf() <= dates[1].valueOf());
            }
            if (type !== 'number-range') return false;
            return range.length === 2 && range.every(function (part) { return part === '' || number.test(part); }) && (range[0] === '' || range[1] === '' || Number(range[0]) <= Number(range[1]));
        });
    }
    // Mirrors the panel: a filter type change clears incompatible defaults and AND logic; slider off resets its max display.
    function filterSideEffects(column, patch, filteringForm) {
        var before = column.filter_type || 'none', type = filterTypeAfter(column, patch), choices = ['select','multiselect','checkbox'];
        if (type !== before) {
            if (patch.filterDefaultValue === undefined && !(['text','number'].indexOf(before) !== -1 && ['text','number'].indexOf(type) !== -1)) patch.filterDefaultValue = type === 'none' ? null : '';
            if (choices.indexOf(type) !== -1) {
                if (patch.andLogic === undefined && boolValue(column.andLogic)) patch.andLogic = false;
                if (Number(filteringForm) === 1 && boolValue(column.checkboxesInModal)) patch.checkboxesInModal = 0;
            }
        }
        // Native filter type switch: search in select box follows the possible-values page size.
        if (type !== before && ['select','multiselect'].indexOf(type) !== -1 && patch.searchInSelectBox === undefined && filterDetails(column)) patch.searchInSelectBox = Number(patch.possibleValuesAjax !== undefined ? patch.possibleValuesAjax : column.possibleValuesAjax) !== -1;
        if ((patch.valuesList !== undefined || patch.possibleValuesType !== undefined) && patch.filterDefaultValue === undefined && listTypeAfter(column, patch) === 'list' && choices.indexOf(type) !== -1) {
            var current = Array.isArray(column.filterDefaultValue) ? column.filterDefaultValue.join('|') : column.filterDefaultValue == null ? '' : String(column.filterDefaultValue), list = listAfter(column, patch);
            if (current !== '' && current.split('|').some(function (part) { return list.indexOf(part) === -1; })) patch.filterDefaultValue = '';
        }
        if (patch.editor_type !== undefined && patch.editor_type !== column.editor_type && selectEditors.indexOf(patch.editor_type) !== -1 && patch.searchInSelectBoxEditing === undefined) patch.searchInSelectBoxEditing = Number(patch.possibleValuesAjax !== undefined ? patch.possibleValuesAjax : column.possibleValuesAjax) !== -1;
        if (patch.rangeSlider === false && patch.rangeMaxValueDisplay === undefined && column.rangeMaxValueDisplay !== 'default') patch.rangeMaxValueDisplay = 'default';
        var display = patch.rangeMaxValueDisplay !== undefined ? patch.rangeMaxValueDisplay : column.rangeMaxValueDisplay;
        if ((patch.rangeSlider !== undefined || patch.rangeMaxValueDisplay !== undefined) && display !== 'custom_text' && patch.customMaxRangeValue === undefined && column.customMaxRangeValue) patch.customMaxRangeValue = '';
        return patch;
    }
    // Column panel controls. Classes reach rendered cells; list values reach the unescaped checkbox filter label.
    function classList(item) {
        if (typeof item !== 'string' || item.length > 130) return false;
        if (item === '') return true;
        var tokens = item.split(' ');
        return tokens.length <= 3 && new Set(tokens).size === tokens.length && tokens.every(function (name) { return /^[a-z][a-z0-9-]{0,40}$/.test(name) && !reservedClass.test(name) && !/^column-/.test(name); });
    }
    function plainLabel(item, limit) { return typeof item === 'string' && item.length <= limit && item.trim() === item && !/\s{2,}|[<>&"'`\\\u0000-\u001f\u007f]/.test(item); }
    function splitList(item) { return Array.isArray(item) ? item.slice() : typeof item === 'string' && item !== '' ? item.split('|') : []; }
    // Native Apply splits the tags input on commas.
    function validList(list) { return Array.isArray(list) && list.length <= 100 && list.join('|').length <= 2000 && new Set(list).size === list.length && list.every(function (item) { return item !== '' && plainFilterText(item, 100) && item.indexOf(',') === -1; }); }
    function listAfter(column, patch) { return patch.valuesList !== undefined ? patch.valuesList : splitList(column.valuesList); }
    function listTypeAfter(column, patch) { return patch.possibleValuesType !== undefined ? patch.possibleValuesType : column.possibleValuesType; }
    // The panel warns that grouping does not work with server-side or manual tables.
    function groupAvailable(table) { return Number(table.server_side) !== 1 && table.table_type !== 'manual'; }
    function valuesAvailable(column) { return column.type === 'string' && ['read','list',null,undefined,''].indexOf(column.possibleValuesType) !== -1; }
    function panelValue(column, key, table) {
        var item = column[key];
        if (key === 'css_class') return item == null || item === '' ? '' : plainLabel(String(item), 200) ? String(item) : undefined;
        if (key === 'column_rotate_header_name') { item = item == null ? '' : String(item); return rotations.indexOf(item) !== -1 ? item : undefined; }
        if (key === 'groupColumn') return groupAvailable(table) && typeof column.setGroupColumn === 'function' ? boolValue(item) : undefined;
        if (key === 'dateInputFormat') return ['date','datetime'].indexOf(column.type) !== -1 && fileTables.indexOf(table.table_type) !== -1 && (!item || dateInputFormats.indexOf(item) !== -1) ? item || '' : undefined;
        if (linkFields.indexOf(key) !== -1) {
            if (column.type !== 'link') return undefined;
            if (key === 'linkTargetAttribute') return !item || item === '_self' ? '_self' : '_blank';
            if (linkFlags.indexOf(key) !== -1) return boolValue(item);
            return item == null || item === '' ? '' : plainLabel(String(item), key === 'linkButtonLabel' ? 100 : 200) ? String(item) : undefined;
        }
        if (editorFields.indexOf(key) !== -1) {
            var editors = editorTypes[column.type];
            if (!(boolValue(table.editable) || table.table_type === 'manual') || !editors || editors.indexOf(column.editor_type) === -1 || column.possibleValuesType === 'foreignkey' || boolValue(column.id_column) || !document.getElementById('wdt-column-editor-input-type')) return undefined;
            // A saved default value belongs to the current editor, so the editor type is offered only without one.
            if (key === 'editor_type') return column.editingDefaultValue == null || column.editingDefaultValue === '' ? column.editor_type : undefined;
            return boolValue(item);
        }
        if (!valuesAvailable(column)) return undefined;
        if (key === 'possibleValuesType') return column.possibleValuesType === 'list' ? 'list' : 'read';
        if (key === 'valuesList') { var list = splitList(item); return validList(list) ? list : undefined; }
        if (key === 'possibleValuesAddEmpty') return boolValue(item);
        return Number(table.cascadeFiltering) !== 1 && ajaxSizes.indexOf(Number(item)) !== -1 ? Number(item) : undefined;
    }
    function validPanel(column, key, item, patch) {
        if (key === 'searchInSelectBoxEditing') return typeof item === 'boolean' && selectEditors.indexOf(patch.editor_type !== undefined ? patch.editor_type : column.editor_type) !== -1;
        if (panelFlags.indexOf(key) !== -1) return typeof item === 'boolean';
        if (key === 'editor_type') return (editorTypes[column.type] || []).indexOf(item) !== -1;
        if (key === 'css_class') return classList(item);
        if (key === 'column_rotate_header_name') return rotations.indexOf(item) !== -1;
        if (key === 'dateInputFormat') return ((window.wdtTabellaSetup.edition || {}).dateInputFormats || dateInputFormats).indexOf(item) !== -1;
        if (key === 'linkTargetAttribute') return item === '_self' || item === '_blank';
        if (key === 'linkButtonLabel' || key === 'linkButtonClass') {
            var button = patch.linkButtonAttribute !== undefined ? patch.linkButtonAttribute : boolValue(column.linkButtonAttribute);
            return (item === '' || button) && (key === 'linkButtonLabel' ? item === '' || plainLabel(item, 100) : classList(item));
        }
        if (key === 'possibleValuesType') return item === 'read' || item === 'list';
        if (key === 'valuesList') return validList(item);
        return ajaxSizes.indexOf(item) !== -1;
    }
    function nativeValue(key, item) {
        if (filterFlags.indexOf(key) !== -1 || panelFlags.indexOf(key) !== -1) return Number(item);
        return key === 'valuesList' ? item.join('|') : item;
    }
    function designReady() { return ['wdtReadSafeDesign','wdtBuildSafeDesign','wdtSafeDesignTemplate'].every(function (key) { return typeof window[key] === 'function'; }); }
    function setDesign(cell, spec, raw, lookup) {
        var content = window.wdtBuildSafeDesign(spec, raw, lookup);
        if (!content) return;
        var previous = Array.from(cell.childNodes);
        cell.replaceChildren(content);
        visual.push(function () { if (cell.childNodes.length === 1 && cell.firstChild === content) cell.replaceChildren.apply(cell, previous); });
    }
    function restoreVisual() { var previous = painting; painting = true; try { visual.reverse().forEach(function (restore) { restore(); }); visual = []; } finally { painting = previous; } }
    function css(node, key, value) {
        var old = node.style.getPropertyValue(key), priority = node.style.getPropertyPriority(key);
        node.style.setProperty(key, value); var applied = node.style.getPropertyValue(key);
        visual.push(function () { if (node.style.getPropertyValue(key) === applied) node.style.setProperty(key, old, priority); });
    }
    function profile(nodes) {
        var texts = nodes.slice(0,50).map(function (node) { return node.textContent.trim(); });
        var numbers = texts.filter(function (text) { return /^-?\d+(?:\.\d+)?$/.test(text); }).map(Number).filter(Number.isFinite);
        var result = {sample_count:texts.length,missing_count:texts.filter(function (text) { return !text; }).length,unique_count:new Set(texts).size,image_count:nodes.slice(0,50).filter(function (node) { return !!node.querySelector('img'); }).length,url_count:nodes.slice(0,50).filter(function (node) { return !!node.querySelector('a[href]'); }).length};
        if (numbers.length) { result.numeric_min = Math.min.apply(null,numbers); result.numeric_max = Math.max.apply(null,numbers); }
        return result;
    }
    var session = Date.now().toString(36) + Math.random().toString(36).slice(2);
    function copy(value) { return JSON.parse(JSON.stringify(value)); }
    // The native column panel copies every field into its form on open and back on Apply.
    // A panel the user has not edited is refreshed after AI changes; an edited one is left alone,
    // and changes that its Apply would overwrite are refused.
    var touchedColumn = null, panelBaseline = null;
    function openColumn(value) { var column = value && value.currentOpenColumn; return column && column.is_config_open ? column : null; }
    function panelFingerprint() {
        return JSON.stringify($('.column-settings-panel').find('input,select,textarea').toArray().filter(function (node) { return ['button','submit','file'].indexOf(node.type) < 0; }).map(function (node) {
            return [node.id || node.name || '', node.type === 'checkbox' || node.type === 'radio' ? node.checked : $(node).val()];
        }));
    }
    function panelDirty(value) { var column = openColumn(value); return !!column && touchedColumn === column && panelFingerprint() !== panelBaseline; }
    function panelError(column, fields) { var error = new Error('column_panel_dirty'); error.column = column.display_header || column.orig_header; error.fields = fields || []; return error; }
    // What native Apply (WDTColumn.applyChanges) rewrites from the form of an edited panel: `fields` on the open column,
    // `shared` on every column (a moved position shifts the others; a checked default sort or grouping clears the others).
    function panelLocks(value) {
        var open = openColumn(value);
        if (!open || !panelDirty(value)) return null;
        var filter = $('#wdt-column-enable-filter').is(':checked') ? $('#wdt-column-filter-type').val() : 'none', choice = choiceFilters.indexOf(filter) !== -1, free = [], shared = [];
        if ($('#wdt-column-values').val() !== 'list') free.push('valuesList');
        if (!choice) free.push('andLogic');
        if (!choice || Number(value.filtering_form) !== 1) free.push('checkboxesInModal');
        if (['date','datetime'].indexOf($('#wdt-column-type').val()) === -1) free.push('dateInputFormat');
        // The formula editor writes the column directly; Apply never rewrites it.
        free.push('formula');
        var raw = $('#wdt-column-position').val(), position = raw > value.columns.length - 1 ? value.columns.length - 1 : Math.max(parseInt(raw, 10), 0);
        if (position !== Number(open.pos)) shared.push('pos');
        if ($('#wdt-column-default-sort').is(':checked')) shared.push('defaultSortingColumn');
        if ($('#wdt-group-column').is(':checked')) shared.push('groupColumn');
        return {column: open, shared: shared, fields: ['color','add_rules','remove_rules','design','foreign_key'].concat(extraColumns).filter(function (key) { return free.indexOf(key) === -1; })};
    }
    // Patched (or, for Undo, restored) fields that Apply of the edited panel would overwrite.
    function panelConflicts(value, changes, undoing) {
        var locks = panelLocks(value), found = [];
        if (!locks) return found;
        changes.forEach(function (change) {
            var own = change.column === locks.column;
            // Ungrouping the open column as a side effect matches what its unchecked box applies.
            if (own && change.implied && !undoing) return;
            Object.keys(change.patch).forEach(function (key) {
                if (key === 'id' || key === 'orig_header' || found.indexOf(key) !== -1) return;
                if (own && key === 'pos' && Number(undoing ? change.extras.pos : change.patch.pos) === Number(change.column.pos)) return;
                if ((own ? locks.fields : locks.shared).indexOf(key) !== -1) found.push(key);
            });
        });
        return found;
    }
    ['mousedown','keydown','paste','drop'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            var column = openColumn(window.wpdatatable_config);
            if (!column) { touchedColumn = null; return; }
            if (!event.isTrusted || touchedColumn === column || (event.target.closest && event.target.closest('#wdt-editor-ai'))) return;
            panelBaseline = panelFingerprint(); touchedColumn = column;
        }, true);
    });
    function refreshNative(value, columnsChanged) {
        var open = openColumn(value), dirty = panelDirty(value);
        if (columnsChanged && typeof value.fillColumnsBlock === 'function') value.fillColumnsBlock();
        if (!open) return;
        if (value.columns.indexOf(open) < 0) { if (!dirty) open.hide(); return; }
        if (dirty || typeof open.fillInputs !== 'function') return;
        open.fillInputs();
        $('.column-sorting-settings-tab').toggle(!(Number(value.sorting) === 0 || ['formula','select','cart','index'].indexOf(open.type) !== -1));
        touchedColumn = null; panelBaseline = null;
    }
    function config() {
        var value = window.wpdatatable_config;
        return document.querySelector('.wdt-editor-refresh') && value && value.table_type !== 'simple' &&
            Number(value.id) > 0 && Array.isArray(value.columns) && value.columns.length <= 100 && value.dataTable &&
            typeof value.getJSON === 'function' ? value : null;
    }
    function sync() {
        var value = config();
        if (!value) return null;
        if (owner !== value) {
            restorePaint(); restoreVisual(); rebuilding = []; owner = value; serialized = null; history = [];
        }
        // getJSON() also copies currentOpenColumn, a live object graph that is not part of the saved config.
        var json = value.getJSON(); delete json.currentOpenColumn;
        var next = JSON.stringify(json);
        if (next !== serialized) { serialized = next; revision = session + ':' + (++counter); }
        return value;
    }
    function restorePaint() {
        painted.forEach(function (previous, cell) {
            // Do not remove another component's later changes to the same property.
            if (cell.style.getPropertyValue('background-color') === previous.applied &&
                cell.style.getPropertyPriority('background-color') === previous.appliedPriority) {
                cell.style.setProperty('background-color', previous.value, previous.priority);
            }
        });
        painted.clear();
    }
    function remember(cell) {
        if (!painted.has(cell)) painted.set(cell, {value: cell.style.getPropertyValue('background-color'), priority: cell.style.getPropertyPriority('background-color')});
    }
    function columnIndex(settings, column) {
        var matches = [];
        settings.aoColumns.forEach(function (item, index) { if (item.sName === column.orig_header) matches.push(index); });
        return matches.length === 1 ? matches[0] : -1;
    }
    function paint() {
        if (painting) return;
        painting = true;
        try {
        restorePaint(); restoreVisual();
        var value = config();
        if (!value || value !== owner || !history.length) return;
        var node = value.dataTable.table().node(), scope = node.closest('.wpdt-c');
        if (scope && history.some(function (entry) { return entry.settings && entry.settings.tableSkin !== undefined; })) {
            var oldClass = scope.className;
            scope.className = scope.className.replace(/\bwdt-skin-[\w-]+\b/g,'').trim() + ' wdt-skin-' + value.tableSkin;
            var appliedClass = scope.className;
            visual.push(function () { if (scope.className === appliedClass) scope.className = oldClass; });
        }
        if (history.some(function (entry) { return entry.customize; })) paintCustomize(value);
        if (history.some(function (entry) { return entry.settings && entry.settings.tableCustomCss !== undefined; })) paintCss(value);
        var settings = value.dataTable.settings()[0], description = tableDescription(value);
        var touched = new Set(), rulePaint = history.some(function (entry) { return entry.before.some(function (item) { return item.patch.add_rules || item.patch.remove_rules; }); });
        history.forEach(function (entry) { entry.before.forEach(function (item) { touched.add(item.column); }); });
        touched.forEach(function (column) {
            var index = columnIndex(settings, column);
            if (index < 0) return;
            var apiColumn = value.dataTable.column(index), header = typeof apiColumn.header === 'function' ? apiColumn.header() : null;
            var changed = new Set(); history.forEach(function (entry) { entry.before.forEach(function (item) { if (item.column === column) Object.keys(item.patch).forEach(function (key) { changed.add(key); }); }); });
            if (header && changed.has('display_header')) {
                var text = Array.from(header.childNodes).find(function (child) { return child.nodeType === 3 && child.textContent.trim(); });
                if (text) { var oldText = text.textContent, appliedText = column.display_header; text.textContent = appliedText; visual.push(function () { if (text.textContent === appliedText) text.textContent = oldText; }); }
            }
            if (changed.has('visible') && typeof apiColumn.visible === 'function') {
                var previousVisible = apiColumn.visible(), appliedVisible = !!column.visible;
                if (previousVisible !== appliedVisible) {
                    apiColumn.visible(appliedVisible,false);
                    visual.push(function () { if (apiColumn.visible() === appliedVisible) apiColumn.visible(previousVisible,false); });
                }
            }
            var nodes = apiColumn.nodes().toArray();
            if (changed.has('design') && designReady() && typeof value.dataTable.cell === 'function') {
                var spec = window.wdtReadSafeDesign(column.transformValueText, column.orig_header);
                history.forEach(function (entry) { entry.before.forEach(function (item) { if (item.column === column && item.patch.design !== undefined) spec = item.patch.design; }); });
                var names = value.dataTable.settings()[0].aoColumns.map(function (item) { return item.name || item.sName; });
                if (spec) nodes.forEach(function (cell) { var row = value.dataTable.cell(cell).index().row; setDesign(cell,spec,value.dataTable.cell(cell).data(),function (name) { var at = names.indexOf(name); return at < 0 ? '' : value.dataTable.cell(row,at).data(); }); });
            }
            nodes.concat(header ? [header] : []).forEach(function (cell) {
                if (changed.has('visible') && typeof apiColumn.visible !== 'function') css(cell,'display',column.visible ? '' : 'none');
                if (changed.has('width')) css(cell,'width', /^\d+$/.test(column.width) ? column.width + 'px' : column.width);
                var alignKey = cell === header ? 'column_align_header' : 'column_align_fields';
                if (changed.has(alignKey)) css(cell,'text-align',column[alignKey]);
            });
            if (changed.has('css_class')) {
                var tokens = function (text) { return String(text || '').split(/\s+/).filter(Boolean); }, rendered = null;
                history.some(function (entry) { return entry.before.some(function (item) { if (item.column === column && item.patch.css_class !== undefined) { rendered = item.extras.css_class; return true; } return false; }); });
                var added = tokens(column.css_class), removed = tokens(rendered).filter(function (name) { return added.indexOf(name) === -1 && !reservedClass.test(name) && !/^column-/.test(name); });
                var footer = typeof apiColumn.footer === 'function' ? apiColumn.footer() : null;
                nodes.concat([header, footer].filter(Boolean)).forEach(function (cell) {
                    removed.forEach(function (name) { toggleClass(cell, name, false); });
                    added.forEach(function (name) { toggleClass(cell, name, true); });
                });
            }
            // Mirrors ColumnCssBuilder: '180' is the panel's 90°, '360' its -90°.
            if (header && changed.has('column_rotate_header_name')) {
                var rotation = String(column.column_rotate_header_name || '');
                css(header, 'rotate', rotation === '180' ? '180deg' : '0deg');
                css(header, 'writing-mode', rotation ? 'vertical-rl' : 'horizontal-tb');
                if (rotation === '180') css(header, 'width', 'auto');
            }
            var params = {columnType: column.type, thousandsSeparator: String(description.number_format) === '1' ? '.' : ',', decimalSeparator: String(description.number_format) === '1' ? ',' : '.'};
            (rulePaint ? [] : value.dataTable.column(index).nodes().toArray()).concat(header ? [header] : []).forEach(function (cell) {
                remember(cell);
                // Saved native column colors may also be !important. Replace the base first,
                // then evaluate the current native rules so conditional colors retain priority.
                if (column.color) cell.style.setProperty('background-color', column.color, 'important');
                (cell === header ? [] : column.conditional_formatting || []).forEach(function (rule) {
                    if (rule.action !== 'setCellColor' || !/^#[0-9a-f]{6}$/i.test(rule.setVal || '') || typeof window.wdtCheckConditionalFormatting !== 'function') return;
                    if (['int', 'float', 'string'].indexOf(column.type) === -1) return;
                    var css = cell.style.cssText;
                    window.wdtCheckConditionalFormatting(copy(rule), params, $(cell));
                    var color = cell.style.getPropertyValue('background-color'), priority = cell.style.getPropertyPriority('background-color');
                    cell.style.cssText = css;
                    cell.style.setProperty('background-color', color, priority);
                });
                var saved = painted.get(cell);
                saved.applied = cell.style.getPropertyValue('background-color');
                saved.appliedPriority = cell.style.getPropertyPriority('background-color');
            });
        });
        if (rulePaint) paintRules(value, settings, description);
        } finally { painting = false; }
    }
    // Initial editor loads attach the native description to the rendered table;
    // datatable_config is populated only after a later native save/rebuild.
    function tableDescription(value) {
        if (value.datatable_config) return value.datatable_config;
        var descriptionNode = document.getElementById(value.dataTable.table().node().getAttribute('data-described-by'));
        try { return descriptionNode ? JSON.parse(descriptionNode.value || descriptionNode.textContent) : {}; }
        catch (error) { return {}; }
    }
    function toggleClass(node, name, on) {
        if (!node || !/^-?[_a-zA-Z][\w-]*$/.test(name) || node.classList.contains(name) === on) return;
        node.classList.toggle(name, on);
        visual.push(function () { if (node.classList.contains(name) === on) node.classList.toggle(name, !on); });
    }
    function background(cell, color) {
        if (!cell) return;
        remember(cell);
        if (color) cell.style.setProperty('background-color', color, 'important'); else cell.style.removeProperty('background-color');
    }
    function ruleParams(type, description) {
        var date = String(description.datepickFormat || 'dd/mm/yy'), time = String(description.timeFormat || 'H:i');
        return {columnType: type, thousandsSeparator: String(description.number_format) === '1' ? '.' : ',', decimalSeparator: String(description.number_format) === '1' ? ',' : '.', dateFormat: date,
            momentDateFormat: date.replace('dd', 'DD').replace('M', 'MMM').replace('mm', 'MM').replace('yy', 'YYYY').replace('y', 'YY'), momentTimeFormat: time.replace('H', 'H').replace('i', 'mm')};
    }
    // Repaints every body cell in native order: column base color, then each column's rules.
    // Native matching is reused; its whole-style overwrite is replaced by targeted, restorable changes.
    function paintRules(value, settings, description) {
        if (typeof window.wdtCheckConditionalFormatting !== 'function' || typeof window.wdtApplyCellAction !== 'function') return;
        var api = value.dataTable, columns = settings.aoColumns.map(function (item, index) {
            var column = value.columns.filter(function (candidate) { return candidate.orig_header === item.sName; })[0];
            var apiColumn = api.column(index);
            return {config: column, type: item.wdtType || (column && column.type), saved: item.conditionalFormattingRules || [], cells: apiColumn.nodes().toArray(), edges: [apiColumn.header(), typeof apiColumn.footer === 'function' ? apiColumn.footer() : null].filter(Boolean)};
        });
        function classes(setVal) { return String(setVal || '').split(/\s+/).filter(Boolean); }
        columns.forEach(function (column) {
            column.saved.forEach(function (rule) {
                classes(rule.setVal).forEach(function (name) {
                    if (rule.action === 'setCellClass') column.cells.forEach(function (cell) { toggleClass(cell, name, false); });
                    if (rule.action === 'addColumnClass') column.cells.concat(column.edges).forEach(function (cell) { toggleClass(cell, name, false); });
                    if (rule.action === 'setRowClass') column.cells.forEach(function (cell) { toggleClass(cell.parentNode, name, false); });
                });
            });
            column.cells.forEach(function (cell) { background(cell, column.config && column.config.color); });
        });
        var nativeAction = window.wdtApplyCellAction, matched = false;
        window.wdtApplyCellAction = function () { matched = true; };
        try {
            columns.forEach(function (column) {
                if (!column.config) return;
                var params = ruleParams(column.type, description);
                (column.config.conditional_formatting || []).forEach(function (rule) {
                    column.cells.forEach(function (cell) {
                        matched = false;
                        try { window.wdtCheckConditionalFormatting(copy(rule), params, $(cell)); } catch (error) { matched = false; }
                        if (!matched) return;
                        var row = cell.parentNode ? Array.from(cell.parentNode.children) : [cell];
                        switch (rule.action) {
                            case 'setCellColor': background(cell, rule.setVal); break;
                            case 'defaultCellColor': background(cell, ''); break;
                            case 'setRowColor': row.forEach(function (item) { background(item, rule.setVal); }); break;
                            case 'defaultRowColor': row.forEach(function (item) { background(item, ''); }); break;
                            case 'setColumnColor': column.cells.concat(column.edges).forEach(function (item) { background(item, rule.setVal); }); break;
                            case 'setCellClass': classes(rule.setVal).forEach(function (name) { toggleClass(cell, name, true); }); break;
                            case 'removeCellClass': classes(rule.setVal).forEach(function (name) { toggleClass(cell, name, false); }); break;
                            case 'setRowClass': classes(rule.setVal).forEach(function (name) { toggleClass(cell.parentNode, name, true); }); break;                            case 'addColumnClass': classes(rule.setVal).forEach(function (name) { column.cells.concat(column.edges).forEach(function (item) { toggleClass(item, name, true); }); }); break;
                        }
                    });
                });
            });
        } finally { window.wdtApplyCellAction = nativeAction; }
        painted.forEach(function (saved, cell) { saved.applied = cell.style.getPropertyValue('background-color'); saved.appliedPriority = cell.style.getPropertyPriority('background-color'); });
    }
    function bind(value) {
        var table = value.dataTable.table().node();
        if (boundTable !== table) {
            if (boundTable) $(boundTable).off('.wdtTabellaAppearance');
            boundTable = table;
            $(table).on('draw.dt.wdtTabellaAppearance column-visibility.dt.wdtTabellaAppearance', paint);
        }
    }
    function restoreSettings(value, before) {
        var methods = Object.assign({},settingsMethods,{responsiveAction:'setResponsiveAction',paginationAlign:'setPaginationAlign',paginationLayout:'setPaginationLayout',paginationLayoutMobile:'setPaginationLayoutMobile'});
        applySettingGroups(value,before,true);
        Object.keys(before).forEach(function (key) { if (groupedKeys.indexOf(key) !== -1) return; if (key === 'tools' || key === 'tabletools_config') return; if (value[key] !== before[key] && typeof value[methods[key]] === 'function') value[methods[key]](before[key]); });
        Object.keys(before).forEach(function (key) { value[key] = before[key]; });
    }
    function notify() { document.dispatchEvent(new CustomEvent('wdt-tabella-live-appearance', {detail: {saved: false, canUndo: history.length > 0}})); }
    function read() {
        var value = sync();
        if (!value) return null;
        var ruleCount = 0;
        if (value.columns.some(function (column) {
            var count = (column.conditional_formatting || []).length; ruleCount += count; return count > 50;
        }) || ruleCount > 200) return null;
        var availableSettings = Object.keys(settingsMethods).filter(function (key) { return typeof value[settingsMethods[key]] === 'function' && (['tools','tabletools_config'].indexOf(key) < 0 || toolsReady(value)) && (!displaySelectors[key] || displayAvailable(key,value[key])) && (!layoutInputs[key] || layoutAvailable(value,key)) && (!extraInputs[key] || (inputAvailable(extraInputs[key]) && extraAllowed(value,key) && extraValue(value,key) !== undefined)); });
        var availableCustomize = appearanceKeys.filter(function (key) { return customizeAvailable(value,key); });
        var nativeSettings = {}; availableCustomize.forEach(function (key) { nativeSettings[key] = customizeValue(value,key); });
        availableSettings.forEach(function (key) { if (key === 'tabletools_config') { nativeSettings[key] = {}; toolKeys.filter(toolAvailable).forEach(function (name) { nativeSettings[key][name] = value[key][name] === true || value[key][name] === 1 || value[key][name] === '1'; }); return; } nativeSettings[key] = extraInputs[key] ? extraValue(value,key) : key === 'tableSkin' || settingEnums[key] ? value[key] : key === 'display_length' ? Number(value[key]) : boolValue(value[key]); });
        if (toolsReady(value)) Object.keys(toolExtras).forEach(function (key) { if (!inputAvailable(toolExtras[key]) || toolExtraValue(value,key) === undefined) return; nativeSettings[key] = toolExtraValue(value,key); availableSettings.push(key); });
        if (editingAvailable(value) && editingKeys.every(function (key) { return editingValue(value,key) !== undefined; })) editingKeys.forEach(function (key) { nativeSettings[key] = editingValue(value,key); availableSettings.push(key); });
        availableSettings = availableSettings.concat(availableCustomize);
        var snapshot = {settings:nativeSettings,capabilities:{fonts:availableCustomize.indexOf('wdtTableFont') !== -1 ? fonts() : [],formula:typeof window.WDTColumn === 'function' && typeof value.addColumn === 'function' && typeof value.generateFormulaName === 'function' && !value.columns.some(function (column) { return !Number(column.id); }),settings:availableSettings,columns:['color','add_rules','remove_rules'].concat(fkAvailable() ? ['foreign_key'] : [],extraColumns.filter(function (key) { return key !== 'width' || widthAvailable(value) || availableSettings.indexOf('fixed_layout') !== -1; }),designReady() ? ['design'] : []),skins:['prism','aurora','editorial']},requires_rebuild:rebuilding.slice(),table_id: Number(value.id), revision: revision, columns: value.columns.filter(function (column) { return Number(column.id)>0; }).map(function (column) {
            var index = columnIndex(value.dataTable.settings()[0],column);
            var extra = {}; extraColumns.forEach(function (key) {
                if (key === 'text_before' || key === 'text_after') {
                    var affix = column[key] == null ? '' : column[key];
                    if (typeof column[columnMethods[key]] === 'function' && safeAffix(affix)) extra[key] = affix;
                } else if (key === 'defaultSortingColumn') {
                    var defaultSort = Number(column[key]);
                    if (typeof column.setDefaultSortingColumn === 'function' && column[key] != null && [0,1,2].indexOf(defaultSort) !== -1) extra[key] = defaultSort;
                } else if (key === 'decimalPlaces') {
                    var decimals = Number(column[key]);
                    if (typeof column.setDecimalPlaces === 'function' && numericFormatting(column) && column[key] != null && Number.isInteger(decimals) && decimals >= -1 && decimals <= 10) extra[key] = decimals;
                } else if (columnFlags.indexOf(key) !== -1) {
                    if (typeof column[columnMethods[key]] === 'function' && (key !== 'skip_thousands_separator' || column.type === 'int') && (aggregateFields.indexOf(key) < 0 || ['int','float','formula'].indexOf(column.type) !== -1)) extra[key] = column[key] === true || column[key] === 1 || column[key] === '1';
                } else if (filterFields.indexOf(key) !== -1) {
                    var detail = filterValue(column, key);
                    if (detail !== undefined) extra[key] = detail;
                } else if (panelFields.indexOf(key) !== -1) {
                    var setting = panelValue(column, key, value);
                    if (setting !== undefined) extra[key] = setting;
                } else if (key === 'formula') {
                    if (column.type === 'formula' && typeof column.formula === 'string' && column.formula.length <= 1000) extra[key] = column.formula;
                } else extra[key] = key === 'filtering' ? column.filter_type !== 'none' : key === 'width' ? (column[key] ? String(column[key]) : '') : key.indexOf('column_align_') === 0 ? (column[key] || '') : column[key];
            });
            if (fkEligible(column)) extra.foreign_key = fkValue(column);
            var design = designReady() ? window.wdtReadSafeDesign(column.transformValueText,column.orig_header) : null;
            return Object.assign(extra, {design:design,has_custom_transform:!!column.transformValueText && !design,profile:profile(index < 0 ? [] : value.dataTable.column(index).nodes().toArray()),id: Number(column.id), orig_header: column.orig_header, display_header: column.display_header,
                pos: Number(column.pos), type: column.type, color: column.color || '',
                conditional_formatting: copy(column.conditional_formatting || []), visible: !!column.visible});
        }).sort(function (a, b) { return a.pos - b.pos; })};
        var locks = panelLocks(value);
        if (locks && Number(locks.column.id) > 0) { snapshot.locked_column = Number(locks.column.id); snapshot.locked_fields = locks.fields; snapshot.locked_shared = locks.shared; }
        narrow(snapshot);
        return JSON.stringify(snapshot).length <= 65536 ? snapshot : null;
    }
    // The edition allowlists decide what leaves the editor; the server checks the same lists again.
    function narrow(snapshot) {
        var edition = window.wdtTabellaSetup && window.wdtTabellaSetup.edition;
        if (!edition) return;
        var settings = edition.liveSettings || [], fields = edition.liveColumnFields || [], context = ['id','orig_header','display_header','pos','type','color','conditional_formatting','visible','profile','has_custom_transform'];
        Object.keys(snapshot.settings).forEach(function (key) { if (settings.indexOf(key) < 0) delete snapshot.settings[key]; });
        snapshot.capabilities.settings = snapshot.capabilities.settings.filter(function (key) { return settings.indexOf(key) !== -1; });
        snapshot.capabilities.columns = snapshot.capabilities.columns.filter(function (key) { return fields.indexOf(key) !== -1; });
        snapshot.capabilities.skins = snapshot.capabilities.skins.filter(function (key) { return (edition.skins || []).indexOf(key) !== -1; });
        if ((edition.features || []).indexOf('formulas') < 0) snapshot.capabilities.formula = false;
        if (settings.indexOf('wdtTableFont') < 0) snapshot.capabilities.fonts = [];
        snapshot.columns.forEach(function (column) { Object.keys(column).forEach(function (key) { if (context.indexOf(key) < 0 && fields.indexOf(key) < 0) delete column[key]; }); });
    }
    function apply(response) {
        var value = sync();
        if (!value || !response || Number(response.table_id) !== Number(value.id) || response.revision !== revision) throw new Error('stale_editor');
        if (response.supported === false) return false;
        response.columns = response.columns || [];
        var tablePatch = response.settings || {}, newColumns = response.new_columns || [];
        if (!Array.isArray(newColumns) || newColumns.length > 1) throw new Error('invalid_formula');
        newColumns.forEach(function (column) {
            if (!read().capabilities.formula || !column || Object.keys(column).some(function (key) { return ['display_header','formula'].indexOf(key)<0; }) || typeof column.display_header !== 'string' || !column.display_header.trim() || column.display_header.length>200 || /[<>]/.test(column.display_header) || !validFormula(column.formula,value.columns)) throw new Error('invalid_formula');
        });
        if (!Array.isArray(response.columns) || (!response.columns.length && !Object.keys(tablePatch).length && !newColumns.length) || response.columns.length > 100) throw new Error('invalid_patch');
        nativeEffects(value,tablePatch);
        var nextEditing = editingAfter(value,tablePatch);
        var toolPatch = toolFields.some(function (key) { return tablePatch[key] !== undefined; });
        var nextTools = toolPatch && toolsReady(value) ? toolsAfter(value,tablePatch) : null;
        var loaderAfter = tablePatch.loader !== undefined ? tablePatch.loader : boolValue(value.loader);
        var filteringAfter = tablePatch.filtering !== undefined ? tablePatch.filtering : boolValue(value.filtering);
        var rowsAfter = tablePatch.customRowDisplay !== undefined ? tablePatch.customRowDisplay : savedRows(value);
        Object.keys(tablePatch).forEach(function (key) {
            if (editingKeys.indexOf(key) !== -1) return;
            if (appearanceKeys.indexOf(key) !== -1) { if (!customizeAvailable(value,key) || !validCustomize(key,tablePatch[key]) || (loaderColors.indexOf(key) !== -1 && tablePatch[key] !== '' && !loaderAfter)) throw new Error('invalid_patch'); return; }
            if (toolExtras[key]) {
                var extra = tablePatch[key], pdfOn = nextTools && boolValue(nextTools.tools) && boolValue(nextTools.tabletools_config.pdf);
                if (!nextTools || !inputAvailable(toolExtras[key]) || toolExtraValue(value,key) === undefined) throw new Error('invalid_patch');
                if (pdfEnums[key] ? pdfEnums[key].indexOf(extra) < 0 || (extra !== pdfEnums[key][key === 'pdfPaperSize' ? 1 : 0] && !pdfOn) : typeof extra !== 'boolean' || (extra && !boolValue(nextTools.tools))) throw new Error('invalid_patch');
                return;
            }
            if (extraInputs[key] && (!inputAvailable(extraInputs[key]) || !extraAllowed(value,key) || extraValue(value,key) === undefined)) throw new Error('invalid_patch');
            if (placeholderInputs[key]) {
                var held = tablePatch[key];
                if (typeof value[settingsMethods[key]] !== 'function' || (placeholderIds.indexOf(key) !== -1 ? !Number.isInteger(held) || held < 0 || held > 999999999 : typeof held !== 'string' || (held !== '' && !plainVar(held)))) throw new Error('invalid_patch');
                return;
            }
            if (advancedRanges[key] !== undefined) { if (!Number.isInteger(tablePatch[key]) || tablePatch[key] < 0 || tablePatch[key] > advancedRanges[key] || typeof value[settingsMethods[key]] !== 'function') throw new Error('invalid_patch'); return; }
            if (key === 'language') { if (typeof tablePatch[key] !== 'string' || languages().indexOf(tablePatch[key]) < 0 || typeof value.setLanguage !== 'function') throw new Error('invalid_patch'); return; }
            if (key === 'tableCustomCss') { if (!validCss(tablePatch[key]) || typeof value.setTableCustomCss !== 'function') throw new Error('invalid_patch'); return; }
            if (key === 'customRowDisplay') { if (!rowList(tablePatch[key])) throw new Error('invalid_patch'); return; }
            if (key === 'customStringEmptyFiltering') { if (tablePatch[key] !== '' && !plainFilterText(tablePatch[key],100)) throw new Error('invalid_patch'); return; }
            if (key === 'advanced_filter_option' && tablePatch[key] && !filteringAfter) throw new Error('invalid_patch');
            if (!settingsMethods[key] || typeof value[settingsMethods[key]] !== 'function') throw new Error('invalid_patch');
            var item = tablePatch[key];
            if (displaySelectors[key] && ((!settingEnums[key] && typeof item !== 'boolean') || !displayAvailable(key,value[key]) || !displayAvailable(key,item))) throw new Error('invalid_patch');
            if (key === 'tools') { if (!toolsReady(value) || typeof item !== 'boolean') throw new Error('invalid_patch'); }
            else if (key === 'tabletools_config') { if (!toolsReady(value) || !item || typeof item !== 'object' || Array.isArray(item) || !Object.keys(item).length || Object.keys(item).some(function (name) { return toolKeys.indexOf(name) < 0 || !toolAvailable(name) || typeof item[name] !== 'boolean'; })) throw new Error('invalid_patch'); }
            else if (key === 'tableSkin') { if (['prism','aurora','editorial'].indexOf(item) < 0 || !value.dataTable.table().node().closest('.wpdt-c')) throw new Error('invalid_patch'); }
            else if (settingEnums[key]) { if (settingEnums[key].indexOf(item) < 0) throw new Error('invalid_patch'); }
            else if (key === 'display_length') { if (!rowsAfter || (rowsAfter.length ? rowsAfter : [1,5,10,25,50,100,-1]).indexOf(item) < 0) throw new Error('invalid_patch'); }
            else if (typeof item !== 'boolean' && item !== 0 && item !== 1) throw new Error('invalid_patch');
        });
        if (Object.keys(tablePatch.tabletools_config || {}).some(function (key) { return tablePatch.tabletools_config[key] === true; }) && ![true,1,'1'].includes(tablePatch.tools === undefined ? value.tools : tablePatch.tools)) throw new Error('invalid_patch');
        if (Object.keys(layoutInputs).some(function (key) { return tablePatch[key] !== undefined && !layoutAvailable(value,key); })) throw new Error('invalid_patch');
        // Limit layout and scrolling are exclusive; word wrap and widths need Limit layout.
        if (tablePatch.fixed_layout === true && tablePatch.scrollable === true) throw new Error('invalid_patch');
        var fixedAfter = tablePatch.fixed_layout !== undefined ? tablePatch.fixed_layout : (tablePatch.scrollable === true ? false : boolValue(value.fixed_layout));
        if ([true,1].indexOf(tablePatch.word_wrap) !== -1 && !fixedAfter) throw new Error('invalid_patch');
        var description = tableDescription(value), formAfter = boolValue(tablePatch.filtering_form !== undefined ? Number(tablePatch.filtering_form) : value.filtering_form);
        var addedRules = 0, totalRules = value.columns.reduce(function (sum, column) { return sum + (column.conditional_formatting || []).length; }, 0);
        var seen = new Set(), changes = response.columns.map(function (patch) {
            if (!patch || Object.keys(patch).some(function (key) { return ['id', 'orig_header', 'color', 'add_rules', 'remove_rules','design','foreign_key'].concat(extraColumns).indexOf(key) === -1; })) throw new Error('invalid_patch');
            var matches = value.columns.filter(function (column) { return Number(column.id) === patch.id && column.orig_header === patch.orig_header; });
            if (matches.length !== 1 || seen.has(patch.id)) throw new Error('invalid_column');
            var real = matches[0], column = real; seen.add(patch.id);
            if (patch.foreign_key !== undefined && (Object.keys(patch).some(function (key) { return ['id','orig_header','foreign_key'].indexOf(key) === -1; }) || !fkEligible(real) || !fkRule(patch.foreign_key) || (patch.foreign_key === null && fkValue(real) === null))) throw new Error('invalid_patch');
            // A type switch is validated against the new type; setters still run on the real column.
            if (patch.type !== undefined && patch.type !== real.type) {
                if (Object.keys(patch).some(function (key) { return ['id','orig_header','type','filter_type','filtering','editor_type'].concat(aggregateFields).indexOf(key) === -1; })
                    || plainTypes.indexOf(patch.type) === -1 || plainTypes.indexOf(real.type) === -1 || typeof real.setType !== 'function' || real.foreignKeyRule || (real.conditional_formatting || []).length || /^wdt_/.test(real.orig_header)) throw new Error('invalid_patch');
                column = Object.create(real); column.type = patch.type;
                var filterAfter = patch.filter_type !== undefined ? patch.filter_type : patch.filtering === false ? 'none' : real.filter_type || 'none';
                var editorAfter = patch.editor_type !== undefined ? patch.editor_type : panelValue(real, 'editor_type', value);
                if (!filterFits(filterAfter, patch.type) || (editorAfter !== undefined && editorAfter !== 'none' && (editorTypes[patch.type] || []).indexOf(editorAfter) === -1)
                    || (['int','float','formula'].indexOf(patch.type) === -1 && aggregateFields.some(function (key) { return patch[key] !== undefined ? patch[key] : boolValue(real[key]); }))) throw new Error('invalid_patch');
            }
            if (typeof column.setColor !== 'function' || typeof column.setConditionalFormatting !== 'function') throw new Error('unsupported_column');
            if (patch.color !== undefined && !/^#[0-9a-f]{6}$/i.test(patch.color)) throw new Error('invalid_color');
            var existing = (column.conditional_formatting || []).length, remove = patch.remove_rules || [], add = patch.add_rules || [];
            if ((patch.add_rules !== undefined || patch.remove_rules !== undefined) && typeof window.wdtCheckConditionalFormatting !== 'function') throw new Error('invalid_rules');
            if ((patch.add_rules !== undefined && (!Array.isArray(patch.add_rules) || !add.length)) || (patch.remove_rules !== undefined && (!Array.isArray(patch.remove_rules) || !remove.length))) throw new Error('invalid_rules');
            if (new Set(remove).size !== remove.length || remove.some(function (index) { return !Number.isInteger(index) || index < 0 || index >= existing; })) throw new Error('invalid_rules');
            addedRules += add.length;
            if (addedRules > 20 || totalRules + addedRules > 200 || existing - remove.length + add.length > 50) throw new Error('invalid_rules');
            add.forEach(function (rule) { if (!validRule(rule, column.type, description)) throw new Error('invalid_rule'); });
            if (patch.design !== undefined) {
                var spec = patch.design;
                if (!designReady() || typeof column.setTransformValueText !== 'function' || typeof value.dataTable.cell !== 'function' || !/^[A-Za-z0-9_-]+$/.test(column.orig_header) || !spec || (spec.kind === 'join' && Array.isArray(spec.columns) && spec.columns.some(function (name) { return !value.columns.some(function (other) { return other.orig_header === name; }); })) || (column.transformValueText && !window.wdtReadSafeDesign(column.transformValueText,column.orig_header))) throw new Error('invalid_patch');
                try { if (typeof window.wdtSafeDesignTemplate(spec,column.orig_header) !== 'string') throw new Error('invalid_patch'); } catch (error) { throw new Error('invalid_patch'); }
            }
            extraColumns.forEach(function (key) {
                if (patch[key] === undefined) return;
                var item = patch[key];
                if (panelFields.indexOf(key) !== -1) { if (panelValue(real, key, value) === undefined || !validPanel(column, key, item, patch)) throw new Error('invalid_patch'); return; }
                if (columnMethods[key] && typeof column[columnMethods[key]] !== 'function') throw new Error('unsupported_column');
                if (key === 'visible' || key === 'filtering' || columnFlags.indexOf(key) !== -1) { if (typeof item !== 'boolean' || (key === 'skip_thousands_separator' && column.type !== 'int') || (aggregateFields.indexOf(key) !== -1 && item !== false && ['int','float','formula'].indexOf(column.type) === -1)) throw new Error('invalid_patch'); }
                else if (key === 'text_before' || key === 'text_after') {
                    if (!safeAffix(item) || !safeAffix(column[key] == null ? '' : column[key])) throw new Error('invalid_patch');
                }
                else if (key === 'formula') { if (column.type !== 'formula' || typeof column.formula !== 'string' || !validFormula(item, value.columns)) throw new Error('invalid_patch'); }
                else if (key === 'pos') { if (!Number.isInteger(item) || item < 0 || item >= value.columns.length) throw new Error('invalid_patch'); }
                else if (key === 'defaultSortingColumn') { if (!Number.isInteger(item) || [0,1,2].indexOf(item) === -1) throw new Error('invalid_patch'); }
                else if (key === 'decimalPlaces') {
                    var beforeDecimals = Number(column[key]);
                    if (!numericFormatting(column) || !Number.isInteger(item) || item < -1 || item > 10 || column[key] == null || !Number.isInteger(beforeDecimals) || beforeDecimals < -1 || beforeDecimals > 10) throw new Error('invalid_patch');
                }
                else if (key === 'display_header') { if (typeof item !== 'string' || !item.trim() || item.length > 200 || /[<>]/.test(item)) throw new Error('invalid_patch'); }
                else if (key === 'width') { if (!fixedAfter || typeof item !== 'string' || (item !== '' && (!/^\d+(?:px|%)?$/.test(item) || parseInt(item,10) < 1 || parseInt(item,10) > (/%$/.test(item) ? 100 : 2000)))) throw new Error('invalid_patch'); }
                else if (key.indexOf('column_align_') === 0) { if (['','left','center','right'].indexOf(item) < 0) throw new Error('invalid_patch'); }
                else if (key === 'filter_type' && ['none','text','number','number-range','date-range','datetime-range','time-range','select','multiselect','checkbox'].indexOf(item) < 0) throw new Error('invalid_patch');
            });
            if (patch.design === undefined && patch.color === undefined && patch.foreign_key === undefined && !(patch.add_rules || []).length && !(patch.remove_rules || []).length && !extraColumns.some(function (key) { return patch[key] !== undefined; })) throw new Error('empty_patch');
            if ((patch.possibleValuesType !== undefined || patch.valuesList !== undefined) && listTypeAfter(column, patch) === 'list' && !listAfter(column, patch).length) throw new Error('invalid_patch');
            if (!validFilterDetails(column, patch, formAfter, description)) throw new Error('invalid_patch');
            // Native Save and the renderer use filter_type; setFiltering alone is only a legacy flag.
            // Normalize a private patch so Undo also restores the actual persisted setting.
            patch = Object.assign({}, patch);
            if (patch.filtering !== undefined) {
                if (patch.filter_type !== undefined && patch.filtering !== (patch.filter_type !== 'none')) throw new Error('invalid_patch');
                if (patch.filter_type === undefined) patch.filter_type = patch.filtering ? (column.filter_type === 'none' ? 'text' : column.filter_type) : 'none';
            }
            filterSideEffects(column, patch, value.filtering_form);
            var extras = {}; patchKeys.forEach(function (key) { extras[key] = real[key]; });
            var fk = {type:real.possibleValuesType,rule:real.foreignKeyRule ? copy(real.foreignKeyRule) : real.foreignKeyRule,editor:real.editor_type,exact:real.exactFiltering,slider:real.rangeSlider,and:real.andLogic};
            return {fk:fk,transform:real.transformValueText,extras:extras,column: real, color: real.color, rules: copy(real.conditional_formatting || []), patch: patch};
        });
        if (changes.some(function (change) { return change.patch.pos !== undefined; })) {
            var positions = value.columns.map(function (column) { var change = changes.find(function (item) { return item.column === column; }); return change && change.patch.pos !== undefined ? change.patch.pos : Number(column.pos); });
            if (new Set(positions).size !== value.columns.length || positions.some(function (pos) { return !Number.isInteger(pos) || pos < 0 || pos >= value.columns.length; })) throw new Error('invalid_order');
        }
        var grouped = changes.filter(function (change) { return change.patch.groupColumn === true; });
        if (grouped.length > 1) throw new Error('invalid_patch');
        // Native Apply of a grouped column ungroups every other column.
        if (grouped.length) value.columns.forEach(function (column) {
            if (column === grouped[0].column || !boolValue(column.groupColumn)) return;
            var change = changes.find(function (item) { return item.column === column; });
            if (change) { if (change.patch.groupColumn === undefined) change.patch.groupColumn = false; return; }
            var extras = {}; patchKeys.forEach(function (key) { extras[key] = column[key]; });
            changes.push({transform:column.transformValueText,extras:extras,column:column,color:column.color,rules:copy(column.conditional_formatting || []),patch:{groupColumn:false},implied:true});
        });
        var defaultChanges = changes.filter(function (change) { return change.patch.defaultSortingColumn !== undefined; });
        var selectedDefaults = defaultChanges.filter(function (change) { return change.patch.defaultSortingColumn !== 0; });
        if (defaultChanges.length && value.columns.some(function (column) { return typeof column.setDefaultSortingColumn !== 'function' || ![0,1,2].includes(Number(column.defaultSortingColumn)) || column.defaultSortingColumn == null; })) throw new Error('invalid_patch');
        if (selectedDefaults.length > 1) throw new Error('invalid_patch');
        if (selectedDefaults.length) {
            var selected = selectedDefaults[0], tableSort = tablePatch.sorting === undefined ? value.sorting : tablePatch.sorting;
            var columnSort = selected.patch.sorting === undefined ? selected.column.sorting : selected.patch.sorting;
            if (![true,1,'1'].includes(tableSort) || ![true,1,'1'].includes(columnSort) || value.columns.some(function (column) { return typeof column.setDefaultSortingColumn !== 'function'; })) throw new Error('invalid_patch');
        }
        var conflicts = panelConflicts(value, changes, false);
        if (conflicts.length) throw panelError(openColumn(value), conflicts);
        var sortBefore = defaultChanges.length ? value.columns.map(function (column) { return {column:column,value:column.defaultSortingColumn}; }) : null;
        var toolsBefore = nextTools ? toolsState(value) : null;
        var settingsBefore = {}; Object.keys(settingsMethods).concat(dependentSettings).forEach(function (key) { settingsBefore[key] = value[key]; });
        var inputsBefore = {}; Object.keys(placeholderInputs).forEach(function (key) { if (tablePatch[key] !== undefined) inputsBefore[key] = document.getElementById(placeholderInputs[key]).value; });
        var entry = {inputsBefore:inputsBefore,created:[],sortBefore:sortBefore,toolsBefore:toolsBefore,before: changes, after: null,settings:copy(tablePatch),settingsBefore:settingsBefore,rebuilding:rebuilding.slice()};
        var customizePatch = appearanceKeys.filter(function (key) { return tablePatch[key] !== undefined; });
        if (customizePatch.length || tablePatch.loader !== undefined) {
            var original = value.tableFontColorSettings;
            entry.customize = {keys:tablePatch.loader !== undefined ? Array.from(new Set(customizePatch.concat(loaderColors))) : customizePatch,had:Object.prototype.hasOwnProperty.call(value,'tableFontColorSettings'),original:original,copy:original && typeof original === 'object' ? Object.assign({}, original) : original,borders:{}};
            Object.keys(borderMethods).forEach(function (key) { entry.customize.borders[key] = value[key]; });
            // Saved configs can hold an empty array; named keys on it would be lost by JSON serialization.
            if (Array.isArray(original)) value.tableFontColorSettings = Object.assign({}, original);
            customizePatch.forEach(function (key) {
                var item = tablePatch[key];
                if (borderMethods[key]) {
                    // A saved removal rule shares its style block with Custom CSS, so turning it off needs Save.
                    if (!item && savedBorderRule(value.id, key === 'tableBorderRemovalHeader')) rebuilding.push(key);
                    value[borderMethods[key]](Number(item));
                } else value.setTableFontColorSettings(key, key === 'wdtTableFontSize' && item !== '' ? String(item) : item);
            });
        }
        applySettingGroups(value,tablePatch,false);
        Object.keys(settingsMethods).filter(function (key) { return tablePatch[key] !== undefined; }).forEach(function (key) { if (groupedKeys.indexOf(key) !== -1) { rebuilding.push(key); return; } if (key === 'tools' || key === 'tabletools_config') { rebuilding.push(key); return; } value[settingsMethods[key]](placeholderIds.indexOf(key) !== -1 ? String(tablePatch[key]) : key === 'customRowDisplay' ? tablePatch[key].join(',') : key === 'tableCustomCss' ? cssText(Number(value.id), tablePatch[key]) : typeof tablePatch[key] === 'boolean' ? Number(tablePatch[key]) : tablePatch[key]); if (key !== 'tableSkin' && (key !== 'tableCustomCss' || savedCustomCss() !== '')) rebuilding.push(key); });
        if (toolsBefore) {
            Object.keys(toolExtras).forEach(function (key) { if (tablePatch[key] !== undefined) rebuilding.push(key); });
            setTools(value,nextTools);
        }
        if (nextEditing) { entry.editingBefore = editingRawState(value); setEditing(value,nextEditing); editingKeys.forEach(function (key) { if (tablePatch[key] !== undefined) rebuilding.push(key); }); }
        if (selectedDefaults.length) value.columns.forEach(function (column) { column.setDefaultSortingColumn(0); });
        changes.forEach(function (change) {
            if (change.patch.design !== undefined) change.column.setTransformValueText(window.wdtSafeDesignTemplate(change.patch.design,change.column.orig_header));
            if (change.patch.foreign_key !== undefined) { setForeignKey(change.column, change.patch.foreign_key); rebuilding.push('column.foreign_key'); }
            patchKeys.forEach(function (key) {
                if (change.patch[key] === undefined) return;
                if (columnMethods[key]) change.column[columnMethods[key]](columnFlags.indexOf(key) !== -1 ? Number(change.patch[key]) : change.patch[key]); else change.column[key] = nativeValue(key, change.patch[key]);
                if (filterFields.indexOf(key) !== -1 || (panelFields.indexOf(key) !== -1 && livePanel.indexOf(key) === -1)) rebuilding.push('column.' + key);
                if (['type','formula','pos','hide_on_mobiles','hide_on_tablets'].concat(aggregateFields).indexOf(key) !== -1) rebuilding.push('column.' + key);
                if (['filter_type','filtering','text_before','text_after','decimalPlaces','sorting','skip_thousands_separator','globalSearchColumn','defaultSortingColumn'].indexOf(key) !== -1 || (key === 'visible' && typeof value.dataTable.column(columnIndex(value.dataTable.settings()[0],change.column)).visible !== 'function')) rebuilding.push('column.' + key);
            });
            if (change.patch.color !== undefined) change.column.setColor(change.patch.color);
            if (change.patch.add_rules || change.patch.remove_rules) change.column.setConditionalFormatting(change.rules.filter(function (rule, index) { return (change.patch.remove_rules || []).indexOf(index) === -1; }).concat(copy(change.patch.add_rules || [])));
        });
        newColumns.forEach(function (spec) { var column = new window.WDTColumn({type:'formula',orig_header:value.generateFormulaName(),display_header:spec.display_header,pos:value.columns.length,formula:spec.formula,parent_table:value}); value.addColumn(column); entry.created.push(column); rebuilding.push('formula'); });
        rebuilding = Array.from(new Set(rebuilding));
        history.push(entry);
        refreshNative(value, changes.length > 0 || entry.created.length > 0);
        sync(); entry.after = serialized;
        bind(value); paint(); notify();
        return read();
    }
    function undo() {
        var value = sync(), entry = history[history.length - 1];
        if (!value || !entry || entry.after !== serialized) throw new Error('stale_undo');
        var open = openColumn(value);
        if (open && panelDirty(value)) {
            var conflicts = panelConflicts(value, entry.before, true);
            if (conflicts.indexOf('defaultSortingColumn') === -1 && (entry.sortBefore || []).some(function (item) { return item.column === open && item.value !== open.defaultSortingColumn; })) conflicts.push('defaultSortingColumn');
            if (conflicts.length || (entry.created || []).indexOf(open) !== -1) throw panelError(open, conflicts);
        }
        restorePaint(); restoreVisual();
        restoreSettings(value,entry.settingsBefore);
        Object.keys(entry.inputsBefore || {}).forEach(function (key) { var input = document.getElementById(placeholderInputs[key]); if (input) input.value = entry.inputsBefore[key]; });
        if (entry.toolsBefore) setTools(value,entry.toolsBefore);
        if (entry.editingBefore) setEditing(value,entry.editingBefore);
        if (entry.customize) {
            var saved = entry.customize;
            saved.keys.forEach(function (key) {
                if (borderMethods[key]) value[borderMethods[key]](saved.borders[key]);
                else value.setTableFontColorSettings(key, saved.copy && saved.copy[key] != null ? saved.copy[key] : '');
            });
            if (Array.isArray(saved.original)) value.tableFontColorSettings = saved.original;
            else if (saved.had) value.tableFontColorSettings = saved.copy;
            else delete value.tableFontColorSettings;
            Object.keys(borderMethods).forEach(function (key) { value[key] = saved.borders[key]; });
        }
        rebuilding = entry.rebuilding;
        entry.before.forEach(function (change) { if (change.patch.design !== undefined) change.column.setTransformValueText(change.transform); if (change.patch.foreign_key !== undefined) { change.column.possibleValuesType = change.fk.type; change.column.foreignKeyRule = change.fk.rule; change.column.editor_type = change.fk.editor; change.column.exactFiltering = change.fk.exact; change.column.rangeSlider = change.fk.slider; change.column.andLogic = change.fk.and; } patchKeys.forEach(function (key) { if (change.patch[key] !== undefined) { if (columnMethods[key]) change.column[columnMethods[key]](change.extras[key]); else change.column[key] = change.extras[key]; } }); change.column.setColor(change.color); change.column.setConditionalFormatting(copy(change.rules)); });
        if (entry.sortBefore) entry.sortBefore.forEach(function (item) { if (typeof item.column.setDefaultSortingColumn === 'function') item.column.setDefaultSortingColumn(item.value); else item.column.defaultSortingColumn = item.value; });
        (entry.created || []).forEach(function (column) { value.columns = value.columns.filter(function (item) { return item !== column; }); if (value.columns_by_headers && value.columns_by_headers[column.orig_header] === column) delete value.columns_by_headers[column.orig_header]; });
        history.pop(); refreshNative(value, entry.before.length > 0 || (entry.created || []).length > 0); sync(); paint(); notify(); return read();
    }
    document.addEventListener('click', function (event) {
        if (event.target.closest && event.target.closest('.wdt-apply, .wdt-column-apply')) {
            var value = window.wpdatatable_config;
            if (value && event.target.closest('.wdt-apply') && typeof value.tableCustomCss === 'string') savedCss = value.tableCustomCss;
            restorePaint(); restoreVisual(); rebuilding = []; history = []; serialized = null; counter++;
        }
    }, true);
    window.wdtTabellaLiveAppearance = {read: read, apply: apply, undo: undo, state: function () {
        var value = sync(), entry = history[history.length - 1];
        return {requires_rebuild:rebuilding.slice(),available: !!value && !!read(), canUndo: !!entry && entry.after === serialized};
    }};
})(window, jQuery);
