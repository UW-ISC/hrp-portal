<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/** Read/review adapter only; approved writes use the existing Simple-table operation. */
final class SimpleBulkAdapter
{
    private static function error($message) { return new \WP_Error('tabella_simple_bulk', $message, ['status'=>400]); }
    private static function text($html): string { return trim(html_entity_decode(wp_strip_all_tags((string)$html), ENT_QUOTES | ENT_HTML5, 'UTF-8')); }
    public static function context(array $table) {
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT id,data FROM {$wpdb->prefix}wpdatatables_rows WHERE table_id=%d ORDER BY id LIMIT 1001",$table['id']),ARRAY_A);
        if(count($rows)>1000 || strlen(wp_json_encode($rows))>2097152)return self::error(__('This Simple Table exceeds the current 1,000-row/2MB review budget. Use its existing editor.','wpdatatables'));
        $content=json_decode($table['content'],true);$settings=json_decode($table['advanced_settings'],true);
        if(!is_array($content)||!is_array($settings))return self::error(__('The Simple Table configuration could not be read.','wpdatatables'));
        return ['simple'=>true,'table'=>$table,'rows'=>$rows,'content'=>$content,'settings'=>$settings,'name'=>$wpdb->prefix.'wpdatatables_rows','fingerprint'=>hash('sha256',wp_json_encode([$table,$rows]))];
    }
    private static function merged(array $ctx,int $r,int $c): bool {
        foreach(($ctx['content']['mergedCells']??[]) as $m){
            if(!empty($m['removed']))continue;
            if(!isset($m['row'],$m['col'],$m['rowspan'],$m['colspan']))return true;
            if($r>=$m['row']&&$r<$m['row']+$m['rowspan']&&$c>=$m['col']&&$c<$m['col']+$m['colspan'])return true;
        }
        return false;
    }
    /** Preserve every HTML byte except one plain numeric text token, including currency and spacing. */
    public static function replaceNumber(string $html,string $value) {
        if(strlen($html)>10000 || (!current_user_can('unfiltered_html')&&wp_kses_post($html)!==$html))return null;
        // Only inert inline formatting; no attributes/links/scripts/shortcodes with potentially different visible values.
        if(preg_match('/\[|<!--|<(?!\/?(?:b|strong|i|em|span|small|u|s)\b)/i',$html))return null;
        $parts=preg_split('/(<[^>]*>)/s',$html,-1,PREG_SPLIT_DELIM_CAPTURE);$found=null;
        foreach($parts as $i=>$part){
            if($part===''||$part[0]==='<')continue;
            if(trim($part)==='')continue;
            if($found!==null||!preg_match('/^(\s*[$€£]?\s*)-?\d{1,8}(?:\.\d{1,2})?(\s*)$/uD',$part,$m))return null;
            $found=$i;$replacement=$m[1].$value.$m[2];
        }
        if($found===null)return null;$parts[$found]=$replacement;return implode('',$parts);
    }
    public static function prepare(array $ctx,array $input) {
        $rows=[];foreach($ctx['rows'] as $row){$data=json_decode($row['data'],true);if(!is_array($data)||!isset($data['cells'])||!is_array($data['cells']))return self::error(__('Simple Table cells could not be read.','wpdatatables'));$rows[]=$data['cells'];}
        $headers=$ctx['content']['colHeaders']??[];$start=0;
        if(!empty($ctx['settings']['simpleHeader'])){$headers=array_map(static function($c){return self::text($c['data']??'');},$rows[0]??[]);$start=1;}
        $targets=[];foreach($headers as $i=>$label)if(strcasecmp(self::text($label),$input['field'])===0)$targets[]=$i;
        if(count($targets)!==1)return self::error(__('No unambiguous Simple Table column matches that name. Give the column header or use the existing editor.','wpdatatables'));
        $col=$targets[0];if($start&&self::merged($ctx,0,$col))return self::error(__('The matching header is merged. Review it in the existing Simple Table editor.','wpdatatables'));
        $items=[];$skipped=[];
        foreach($rows as $r=>$cells){
            if($r<$start)continue;$matched=[];
            foreach($cells as $c=>$cell)if(!self::merged($ctx,$r,$c)&&self::text($cell['data']??'')===$input['match'])$matched[]=self::text($headers[$c]??(string)($c+1));
            if(!$matched)continue;
            $old=$cells[$col]['data']??null;$new=is_string($old)&&!self::merged($ctx,$r,$col)?self::replaceNumber($old,$input['value']):null;
            if($new===null){$skipped[]=['id'=>(int)$ctx['table']['id'],'title'=>sanitize_text_field($ctx['table']['title']),'reason'=>sprintf(__('Row %d has a merged or complex price cell; use the existing editor.','wpdatatables'),$r+1)];continue;}
            if($new===$old)continue;
            $items[]=['kind'=>'simple','tableId'=>(int)$ctx['table']['id'],'title'=>sanitize_text_field($ctx['table']['title']),'rowId'=>(string)($r+1),'rowIndex'=>$r,'colIndex'=>$col,'field'=>self::text($headers[$col]),'before'=>self::text($old),'after'=>self::text($new),'htmlBefore'=>$old,'htmlAfter'=>$new,'matchedColumns'=>$matched,'fingerprint'=>$ctx['fingerprint']];
        }
        return ['items'=>$items,'skipped'=>$skipped];
    }
    public static function apply(array $item) {
        require_once Edition::abilityFile('update-simple-table-styles');
        // Native executor unslashes privileged HTML; balance it without altering stored backslashes.
        $html=current_user_can('unfiltered_html')?wp_slash($item['htmlAfter']):$item['htmlAfter'];
        $result=\wdtmcp_execute_update_simple_table_styles(['table_id'=>$item['tableId'],'cell_updates'=>[['row_index'=>$item['rowIndex'],'col_index'=>$item['colIndex'],'data'=>$html]]]);
        if(is_wp_error($result)||!in_array('cell.'.$item['rowIndex'].'.'.$item['colIndex'],$result['updated']??[],true))throw new \RuntimeException('simple cell update failed');
    }
}
