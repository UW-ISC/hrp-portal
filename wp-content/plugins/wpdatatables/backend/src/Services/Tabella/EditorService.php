<?php
namespace WPDataTables\Services\Tabella;

use WP_Error;
use WPDataTable;

defined('ABSPATH') or die('Access denied.');

/** Table-editor adapter. Hosts (Dashboard, dialog, future Workspace) never own persistence. */
final class EditorService
{
    public static function change($revision, $table = null, bool $undo = false) {
        if (!Access::canUse() || !DraftService::supported()) return new WP_Error('tabella_access', __('Table preparation is unavailable for this account or edition.', 'wpdatatables'), ['status'=>403]);
        if (!is_string($revision) || !DraftService::lock()) return DraftService::conflict();
        try {
            $draft = DraftService::get();
            if (($draft['revision'] ?? '') !== $revision || ($draft['state'] ?? '') !== 'preview') return DraftService::conflict();
            $previous = array_slice($draft['editorUndo'] ?? [], -5);
            if ($undo) {
                if (!$previous) return DraftService::conflict();
                $table = array_pop($previous);
            } else { $previous[] = $draft['table']; }
            $clean = DraftService::validate($table);
            if (is_wp_error($clean)) return $clean;
            $draft['table'] = $clean;
            if (!empty($draft['research']) && (!Edition::supports('public_research') || !PublicResearchService::matches($draft['research'],$clean))) unset($draft['research']);
            $draft['editorUndo'] = array_slice($previous, -5);
            $draft['revision'] = wp_generate_uuid4(); $draft['updated'] = time();
            if (!DraftService::ownsLock()) return DraftService::conflict();
            PlanService::sync($draft);DraftService::save($draft);
            return ['draft'=>PlanService::publicDraft($draft)];
        } finally { DraftService::unlock(); }
    }

    /** Render only validated local draft data. Never load a table/source or invoke save/CRUD. */
    public static function preview($revision) {
        if (!Access::canUse() || !DraftService::supported()) return new WP_Error('tabella_access', __('Table preview is unavailable for this account or edition.', 'wpdatatables'), ['status'=>403]);
        $draft = DraftService::get();
        if (!is_string($revision) || ($draft['revision'] ?? '') !== $revision || !in_array($draft['state'] ?? '', ['preview','created'], true)) return DraftService::conflict();
        $data = DraftService::validate($draft['table'] ?? null);
        if (is_wp_error($data)) return $data;
        if(($data['kind']??'')==='simple')return ['document'=>SimpleTableService::preview($data),'revision'=>$draft['revision']];
        try {
            $table = new WPDataTable(); $table->setId('tabella-preview');
            $types = []; $titles = []; $rows = [];
            foreach ($data['columns'] as $i=>$column) { $types['column_'.$i] = $column['type']; $titles['column_'.$i] = $column['name']; }
            foreach ($data['rows'] as $row) $rows[] = array_combine(array_keys($types), $row);
            // Numeric draft values are already normalized; avoid file-format conversion.
            $table->arrayBasedConstruct($rows, ['data_types'=>$types,'columnTitles'=>$titles,'tableType'=>'manual']);
            // Saved-table templates invoke extension callbacks that require a persisted ID.
            // Use the same column formatters for this unsaved, read-only table; no saved-table hooks.
            $html = '<table class="wpDataTable"><thead><tr>';
            foreach ($data['columns'] as $column) $html .= '<th scope="col">'.esc_html($column['name']).'</th>';
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($row as $key=>$value) $html .= '<td data-order="'.esc_attr($value).'">'.esc_html(wp_strip_all_tags($table->returnCellValue($value, $key))).'</td>';
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            $title = esc_html($data['title']);
            $skin = ($data['kind']??'')==='wp_posts' ? $data['skin'] : get_option('wdtBaseSkin', 'light');
            if (!in_array($skin, ['light','material','graphite','aqua','purple','dark','raspberry-cream','mojito','dark-mojito','prism','aurora','editorial'], true)) $skin = 'light';
            $skinCss = esc_url(WDT_CSS_PATH . 'wdt-skins/' . $skin . '.css');
            $sharedSkinCss = in_array($skin, ['aurora','editorial'], true) ? '<link rel="stylesheet" href="'.esc_url(WDT_CSS_PATH . 'wdt-skins/prism.css').'">' : '';
            $css = esc_url(WDT_CSS_PATH . 'wpdatatables.min.css');
            $jquery = esc_url(includes_url('js/jquery/jquery.min.js'));
            $dt = esc_url(WDT_JS_PATH . 'jquery-datatables/jquery.dataTables.min.js');
            // The sandboxed frame has no origin, so the icon font is embedded: a font file request from it is refused.
            $iconFont = @file_get_contents(WDT_ROOT_PATH . 'assets/fonts/wpDataTablesIcons.woff');
            $iconFontCss = $iconFont ? '@font-face{font-family:wpDataTablesIcons;font-weight:400;font-style:normal;src:url(data:font/woff;base64,'.base64_encode($iconFont).') format("woff")}' : '';
            $googleFonts = get_option('wdtIncludeGoogleFonts') ? '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&display=swap">' : '';
            // Skins made for a wide page float and indent the controls; in the narrow preview they share one left edge and font.
            $legacy = 'body:not(.wdt-skin-prism):not(.wdt-skin-aurora):not(.wdt-skin-editorial) .wpDataTablesWrapper';
            $legacyCss = $legacy.' :is(.dataTables_length,.dataTables_filter){float:none!important;margin:0 0 10px!important;text-align:left!important}'
                .$legacy.' :is(.dataTables_length,.dataTables_filter) label{font-family:var(--wpdt-inter-google-font,Arial,sans-serif)!important;font-size:14px!important;line-height:1.5!important}'
                .$legacy.' .dataTables_paginate .paginate_button:not(.previous):not(.next){display:inline-flex!important;align-items:center;justify-content:center;vertical-align:middle}';
            $lang = wp_json_encode(['search'=>__('Search:', 'wpdatatables'),'emptyTable'=>__('No sample rows yet. Describe your data to Tabella AI.', 'wpdatatables'),'lengthMenu'=>__('Show _MENU_ entries', 'wpdatatables'),'info'=>__('Showing _START_ to _END_ of _TOTAL_ entries', 'wpdatatables'),'paginate'=>['previous'=>__('Previous','wpdatatables'),'next'=>__('Next','wpdatatables')]], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
            $document = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="'.$css.'">'.$sharedSkinCss.'<link rel="stylesheet" href="'.$skinCss.'">'.$googleFonts.'<style>body{margin:0;padding:24px;background:var(--wdt-prism-surface,#fff);color:var(--wdt-prism-ink,#172337);font:14px/1.5 Arial,sans-serif}h2{font-size:20px;margin:0 0 24px}table.wpDataTable{display:table!important;width:max-content!important;min-width:100%!important;table-layout:auto!important}.dataTables_wrapper{overflow:auto}.dataTables_filter input,.dataTables_length select{border:1px solid var(--wdt-prism-border,#cbd4e0);border-radius:6px;padding:6px;background:var(--wdt-prism-field,white);color:var(--wdt-prism-ink,#172337)}table td,table th{white-space:normal!important;word-break:normal!important;overflow-wrap:normal!important;hyphens:none!important}table.wpDataTable th{white-space:nowrap!important}table.wpDataTable td{min-width:72px;max-width:320px}body.wpdt-c .wpDataTablesWrapper div.dataTables_paginate .paginate_button.previous:before{content:"‹"!important;font-family:Arial!important}body.wpdt-c .wpDataTablesWrapper div.dataTables_paginate .paginate_button.next:before{content:"›"!important;font-family:Arial!important}'.$iconFontCss.$legacyCss.'</style></head><body class="wpdt-c wdt-skin-'.esc_attr($skin).'"><h2>'.$title.'</h2><div class="wpDataTablesWrapper'.(in_array($skin,['prism','aurora','editorial'],true)?' wdt-skin-'.esc_attr($skin):'').'">'.$html.'</div><script src="'.$jquery.'"></script><script src="'.$dt.'"></script><script>jQuery(function($){$("table.wpDataTable").removeClass("wdt-no-display").DataTable({pageLength:10,order:[],language:'.$lang.'});});</script></body></html>';
            return ['document'=>$document, 'revision'=>$draft['revision']];
        } catch (\Throwable $error) {
            return new WP_Error('tabella_preview', __('The table preview could not be rendered. Your draft is safe; please try again.', 'wpdatatables'), ['status'=>500]);
        }
    }
}
