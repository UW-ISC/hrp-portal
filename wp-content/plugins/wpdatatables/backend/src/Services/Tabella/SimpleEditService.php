<?php
namespace WPDataTables\Services\Tabella;
use WP_Error;
defined('ABSPATH') or die('Access denied.');

/** Reviewed, coordinate-addressed cell changes through the native Simple Table writer. */
final class SimpleEditService {
    private static function error(){return new WP_Error('tabella_simple_edit',__('This cell change cannot be safely applied. Review the cell coordinates and use the table editor for complex content.','wpdatatables'),['status'=>400]);}
    private static function context(int $id){
        global $wpdb;
        if(!Access::canUse()||!Edition::permissions()->canEditTable($id))return self::error();
        $table=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wpdatatables WHERE id=%d",$id),ARRAY_A);
        if(!$table||$table['table_type']!=='simple')return self::error();
        return SimpleBulkAdapter::context($table);
    }
    private static function covered(array $ctx,int $r,int $c): bool {
        foreach($ctx['content']['mergedCells']??[] as $merge){if(!empty($merge['removed']))continue;
            if($r>=($merge['row']??-1)&&$r<($merge['row']??-1)+($merge['rowspan']??0)&&$c>=($merge['col']??-1)&&$c<($merge['col']??-1)+($merge['colspan']??0))return $r!==$merge['row']||$c!==$merge['col'];
        }return false;
    }
    public static function sample(int $id){
        $ctx=self::context($id);if(is_wp_error($ctx))return ['error'=>$ctx->get_error_message()];$cells=[];
        foreach($ctx['rows'] as $r=>$row){foreach(json_decode($row['data'],true)['cells']??[] as $c=>$cell){if(self::covered($ctx,$r,$c))continue;if(count($cells)>=100)return ['cells'=>$cells,'truncated'=>true];$cells[]=['row'=>$r,'col'=>$c,'text'=>mb_substr(html_entity_decode(wp_strip_all_tags($cell['data']??''),ENT_QUOTES|ENT_HTML5,'UTF-8'),0,200,'UTF-8')];}}
        return ['cells'=>$cells,'truncated'=>false];
    }
    const INLINE=['B','STRONG','I','EM','U','S','SPAN','SMALL','A'];
    /** Replaces every match inside the given text nodes; a match may run over node borders. Returns node index => new text. */
    private static function replaceInRun(array $texts, array $run, string $find, string $with, &$merged): array {
        $chars=[];$owner=[];
        foreach($run as $i)foreach(mb_str_split($texts[$i],1,'UTF-8') as $char){$chars[]=$char;$owner[]=$i;}
        // A non-breaking space is one character, like the space it is matched as.
        $hay=str_replace("\u{00A0}",' ',implode('',$chars));$len=mb_strlen($find,'UTF-8');$hits=[];$offset=0;
        while(($pos=mb_strpos($hay,$find,$offset,'UTF-8'))!==false){$hits[$pos]=true;$offset=$pos+$len;}
        if(!$hits)return [];
        $out=array_fill_keys($run,'');
        for($k=0,$n=count($chars);$k<$n;$k++){
            if(isset($hits[$k])){$out[$owner[$k]].=$with;if($owner[$k]!==$owner[$k+$len-1])$merged=true;$k+=$len-1;continue;}
            $out[$owner[$k]].=$chars[$k];
        }
        return array_filter($out,static function($text,$i)use($texts){return $text!==$texts[$i];},ARRAY_FILTER_USE_BOTH);
    }
    /**
     * Replace literal visible text without rebuilding template markup or touching attributes.
     * A match may span inline formatting tags; the replacement then lands in the text node where the match starts.
     */
    public static function replaceVisibleText(string $html, array $replacement, &$merged=false) {
        if (array_diff(array_keys($replacement), ['find', 'with']) ||
            !is_string($replacement['find'] ?? null) || !is_string($replacement['with'] ?? null) ||
            $replacement['find'] === '' || strlen($replacement['find']) > 200 || strlen($replacement['with']) > 200 ||
            strlen($html) > 10000 || !class_exists('WP_HTML_Tag_Processor') ||
            !method_exists('WP_HTML_Tag_Processor', 'set_modifiable_text')) return self::error();
        foreach ($replacement as $text) {
            if (sanitize_textarea_field($text) !== $text) return self::error();
        }
        $find=str_replace("\u{00A0}",' ',$replacement['find']);
        $processor = new \WP_HTML_Tag_Processor($html);$texts=[];$run=[];$runs=[];
        while ($processor->next_token()) {
            $type=$processor->get_token_type();
            if ($type === '#text') { $texts[]=$processor->get_modifiable_text();$run[]=count($texts)-1;continue; }
            if ($type === '#tag' && in_array($processor->get_tag(), self::INLINE, true)) continue;
            // Line breaks, block elements, media and comments end a run of joinable text.
            if ($run) { $runs[]=$run;$run=[]; }
        }
        if ($run) $runs[]=$run;
        $new=[];
        foreach (array_keys($texts) as $i) $new+=self::replaceInRun($texts,[$i],$find,$replacement['with'],$merged);
        if (!$new) foreach ($runs as $run) if (count($run)>1) $new+=self::replaceInRun($texts,$run,$find,$replacement['with'],$merged);
        if (!$new) return self::error();
        $processor = new \WP_HTML_Tag_Processor($html);$i=-1;
        while ($processor->next_token()) {
            if ($processor->get_token_type() !== '#text') continue;
            $i++;
            if (isset($new[$i]) && !$processor->set_modifiable_text($new[$i])) return self::error();
        }
        return $processor->get_updated_html();
    }
    public static function prepare($input){
        if(!is_array($input)||!is_int($input['id']??null)||!is_array($input['cells']??null)||!$input['cells']||count($input['cells'])>100)return self::error();
        $ctx=self::context($input['id']);if(is_wp_error($ctx))return $ctx;
        return self::prepareContext($input, $ctx);
    }
    public static function prepareLive(array $input, array $snapshot) {
        $ctx=self::context($input['id']);if(is_wp_error($ctx))return $ctx;
        $ctx['rows']=[];
        foreach($snapshot['data'] as $row) $ctx['rows'][]=['data'=>wp_json_encode(['cells'=>array_map(static function($v){return ['data'=>$v];},$row)])];
        $ctx['content']['mergedCells']=$snapshot['merges'];$ctx['live']=true;
        $review=self::prepareContext($input,$ctx);
        if(!is_wp_error($review)&&!current_user_can('unfiltered_html'))foreach($review['updates'] as $update){
            if(isset($update['data'])&&wp_kses_post($update['data'])!==$update['data'])return self::error();
        }
        return $review;
    }
    private static function prepareContext(array $input, array $ctx) {
        if(empty($input['cells']) || count($input['cells'])>100)return self::error();
        $before=[];$changes=[];$updates=[];$seen=[];$mergedCells=[];
        foreach($input['cells'] as $patch){
            if(!is_array($patch)||!is_int($patch['row']??null)||!is_int($patch['col']??null)||array_diff(array_keys($patch),['row','col','text','replace','replacements','background','color']))return self::error();
            $r=$patch['row'];$c=$patch['col'];$key=($r+1).':'.($c+1);
            if($r<0||$c<0||isset($seen[$key])||!isset($ctx['rows'][$r])||self::covered($ctx,$r,$c))return self::error();$seen[$key]=true;
            $row=json_decode($ctx['rows'][$r]['data'],true);$old=$row['cells'][$c]['data']??null;if(!is_string($old)||strlen($old)>10000)return self::error();
            $html=$old;$description=[];
            if (array_key_exists('replace', $patch) || array_key_exists('replacements', $patch)) {
                if (array_key_exists('text', $patch) || (isset($patch['replace']) && isset($patch['replacements']))) return self::error();
                $replacements = array_key_exists('replace', $patch) ? [$patch['replace']] : $patch['replacements'];
                if (!is_array($replacements) || !$replacements || count($replacements)>20 || array_keys($replacements)!==range(0,count($replacements)-1)) return self::error();
                foreach ($replacements as $replacement) {
                    if (!is_array($replacement)) return self::error();
                    $merged=false;
                    $html = self::replaceVisibleText($html, $replacement, $merged);
                    if (is_wp_error($html)) return $html;
                    $description[] = $replacement['find'].' → '.$replacement['with'].($merged?' ('.__('uses the formatting of its first part','wpdatatables').')':'');
                    if ($merged) $mergedCells[$r.':'.$c]=[$r,$c];
                }
            }
            if(array_key_exists('text',$patch)){if(!is_string($patch['text'])||strlen($patch['text'])>1000||sanitize_textarea_field($patch['text'])!==$patch['text'])return self::error();$html=esc_html($patch['text']);$description[]=$patch['text'];}
            $colors=[];foreach(['background','color'] as $field){if(isset($patch[$field])){if(!is_string($patch[$field])||!preg_match('/^#[0-9a-f]{6}$/iD',$patch[$field]))return self::error();$colors[$field]=strtoupper(substr($patch[$field],1));$description[]=$field.' '.$patch[$field];}}
            if(!$description)return self::error();
            $meta=null;
            if($colors){
                // Native toolbar classes on the cell; the live editor sends colours as formats instead.
                $current=$row['cells'][$c]['meta']??[];
                if(!empty($ctx['live'])||!is_array($current))return self::error();
                $legacy=SimpleLiveOps::legacyColors($html);
                if($legacy&&(current_user_can('unfiltered_html')||wp_kses_post($legacy[0])===$legacy[0])){$html=$legacy[0];foreach($legacy[1] as $field=>$hex)if(!isset($colors[$field]))$colors[$field]=$hex;}
                $meta=array_values(array_filter($current,static function($token)use($colors){return is_string($token)&&!(isset($colors['color'])&&strpos($token,'wpdt-tc-')===0)&&!(isset($colors['background'])&&strpos($token,'wpdt-bc-')===0);}));
                if(isset($colors['color']))$meta[]='wpdt-tc-'.$colors['color'];
                if(isset($colors['background']))$meta[]='wpdt-bc-'.$colors['background'];
                if($meta===array_values($current))$meta=null;
            }
            if(strlen($html)>10000)return self::error();
            if($html===$old&&$meta===null)continue;
            $update=['row_index'=>$r,'col_index'=>$c];if($html!==$old)$update['data']=$html;if($meta!==null)$update['meta']=$meta;
            $before[$key]=html_entity_decode(wp_strip_all_tags($old),ENT_QUOTES|ENT_HTML5,'UTF-8');$changes[$key]=implode(' · ',$description);$updates[]=$update;
        }
        if(!$updates)return self::error();
        return ['kind'=>'simple','id'=>$input['id'],'title'=>$ctx['table']['title'],'before'=>$before,'changes'=>$changes,'proposal'=>$input,'updates'=>$updates,'merged'=>array_values($mergedCells),'fingerprint'=>$ctx['fingerprint'],'editorUrl'=>admin_url('admin.php?page=wpdatatables-constructor&source&simple&table_id='.$input['id'].'&wdt_ui=preview')];
    }
    public static function apply($revision){
        if(!DraftService::lock())return DraftService::conflict();global $wpdb;$transaction=false;
        try{$draft=DraftService::get();$edit=$draft['edit']??[];
            if(($draft['revision']??'')!==$revision||($edit['kind']??'')!=='simple')return DraftService::conflict();
            $ctx=self::context((int)$edit['id']);if(is_wp_error($ctx))return $ctx;
            if(($draft['state']??'')==='edit_applied')return ['draft'=>PlanService::publicDraft($draft)];
            if(($draft['state']??'')!=='edit_preview')return DraftService::conflict();
            foreach(['wpdatatables','wpdatatables_rows'] as $suffix){$engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$wpdb->prefix.$suffix));if(strtoupper((string)$engine)!=='INNODB')return self::error();}
            if($wpdb->query('START TRANSACTION')===false)return self::error();$transaction=true;
            $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wpdatatables WHERE id=%d FOR UPDATE",$edit['id']));
            $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wpdatatables_rows WHERE table_id=%d ORDER BY id FOR UPDATE",$edit['id']));
            $checked=self::prepare($edit['proposal']);if(is_wp_error($checked))return $checked;
            if(!hash_equals($edit['fingerprint'],$checked['fingerprint']))return DraftService::conflict();
            require_once Edition::abilityFile('create-simple-table');
            require_once Edition::abilityFile('update-simple-table-styles');
            $updates=$checked['updates'];if(current_user_can('unfiltered_html'))foreach($updates as &$update)if(isset($update['data']))$update['data']=wp_slash($update['data']);unset($update);
            $result=\wdtmcp_execute_update_simple_table_styles(['table_id'=>$edit['id'],'cell_updates'=>$updates]);
            if(is_wp_error($result))return $result;
            foreach($updates as $update)if(!in_array('cell.'.$update['row_index'].'.'.$update['col_index'],$result['updated']??[],true))return self::error();
            if(!DraftService::ownsLock()||$wpdb->query('COMMIT')===false)return self::error();$transaction=false;
            PlanService::complete($draft,'edit_simple_cells',['kind'=>'table','id'=>(int)$edit['id']],$revision);
            $draft['state']='edit_applied';$draft['updated']=time();PlanService::sync($draft);DraftService::save($draft);return ['draft'=>PlanService::publicDraft($draft)];
        }catch(\Throwable $e){return self::error();}finally{if($transaction)$wpdb->query('ROLLBACK');DraftService::unlock();}
    }
}
