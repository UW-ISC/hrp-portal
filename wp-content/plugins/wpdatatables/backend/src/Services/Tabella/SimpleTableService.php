<?php
namespace WPDataTables\Services\Tabella;
use WP_Error;
defined('ABSPATH') or die('Access denied.');

/** Bounded Simple HTML drafts; persistence stays in the native Simple Table ability. */
final class SimpleTableService {
    /** A minimum only: the padded cell content is taller, so rows show no empty band around it. */
    private const ROW_HEIGHT=40;
    public static function colors(array $input): array {
        $colors=['accent'=>'#6d28d9','background'=>'#f8fafc','text'=>'#172338'];
        foreach($colors as $key=>$default)if(isset($input[$key])&&is_string($input[$key])&&preg_match('/^#[0-9a-f]{6}$/iD',$input[$key]))$colors[$key]=$input[$key];
        return $colors;
    }
    public static function rows(array $table): array {
        $colors=self::colors($table['colors']??[]);$rows=[];
        foreach(array_merge([array_column($table['columns'],'name')],$table['rows']) as $r=>$values){$row=[];
            foreach($values as $value)$row[]='<div style="padding:16px;background-color:'.($r===0?$colors['accent']:$colors['background']).';color:'.($r===0?'#ffffff':$colors['text']).';font-weight:'.($r===0?'700':'400').'">'.esc_html($value).'</div>';
            $rows[]=$row;
        }return $rows;
    }
    public static function create(array $table): int {
        if(!Access::canUse()||!DraftService::supported()||!DraftService::ownsLock())throw new \RuntimeException('Creation unavailable');
        require_once Edition::abilityFile('create-simple-table');
        // Native Simple cells follow WordPress request slashing for unfiltered HTML users.
        $rows=self::rows($table);
        if(current_user_can('unfiltered_html'))$rows=wp_slash($rows);
        $result=\wdtmcp_execute_create_simple_table(['title'=>$table['title'],'columns'=>array_column($table['columns'],'name'),'rows'=>$rows,'table_settings'=>['simple_header'=>true,'responsive'=>true,'remove_borders'=>true,'cell_padding'=>0,'row_height'=>self::ROW_HEIGHT]]);
        if(is_wp_error($result)||empty($result['table_id']))throw new \RuntimeException('Simple creation failed');
        return (int)$result['table_id'];
    }
    public static function preview(array $table): string {
        $html='<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;padding:20px;font:15px/1.6 system-ui,sans-serif;color:#172338;background:#fff}h2{font-size:24px;letter-spacing:-.5px}table{width:100%;border-collapse:collapse;border-radius:14px;overflow:hidden}td,th{padding:0;text-align:left;vertical-align:top}div{overflow-wrap:anywhere}</style></head><body><h2>'.esc_html($table['title']).'</h2><table>';
        foreach(self::rows($table) as $r=>$row){$html.='<tr>';foreach($row as $cell){$tag=$r===0?'th':'td';$html.='<'.$tag.'>'.$cell.'</'.$tag.'>';}$html.='</tr>';}
        return $html.'</table></body></html>';
    }
}
