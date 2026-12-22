<?php
namespace WPDataTables\Services\Tabella;

use WPDataTables\Services\Rest\TableDataWriteService;
use WP_Error;

defined('ABSPATH') or die('Access denied.');

/** Bounded cross-table numeric updates, reusing the existing row writer after explicit review. */
final class BulkEditService
{
    private static function error($message){return new WP_Error('tabella_bulk',$message,['status'=>400]);}
    private static function quote(string $name): string {return '`'.str_replace('`','``',$name).'`';}
    public static function context(int $id, bool $adminManual = false) {
        global $wpdb;
        if(!Access::canUse()||!Edition::supports('bulk_numeric')||!Edition::permissions()->canEditTable($id))return self::error(__('No permission to edit this table.', 'wpdatatables'));
        $table=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wpdatatables WHERE id=%d",$id),ARRAY_A);
        if($table && $table['table_type']==='simple')return SimpleBulkAdapter::context($table);
        if(!\WPDataTables\PublicApi\Services\PublicApiTableAccess::canAccess($id))return self::error(__('The shared row writer does not allow this table.','wpdatatables'));
        if(!$table||!in_array($table['table_type'],['manual','mysql'],true)||(!$adminManual && empty($table['editable']))||!empty($table['edit_only_own_rows'])||\Connection::isSeparate($table['connection']))return self::error(__('Requires an editable local SQL/manual table without own-row restrictions.', 'wpdatatables'));
        if ($adminManual && $table['table_type'] !== 'manual') return self::error(__('Only local manual tables support admin row changes.', 'wpdatatables'));
        $name=$table['mysql_table_name'];
        if(!preg_match('/^[A-Za-z0-9_]+$/D',$name))return self::error(__('The storage mapping is not supported for bulk changes.', 'wpdatatables'));
        // Arbitrary SQL views/joins/filters cannot authorize writes to every underlying row.
        if(!preg_match('/^\s*SELECT\s+\*\s+FROM\s+`?'.preg_quote($name,'/').'`?\s*;?\s*$/iD',$table['content']))return self::error(__('Filtered queries, joins and generated sources must be edited through their existing editor.', 'wpdatatables'));
        $cols=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id=%d ORDER BY id",$id),ARRAY_A);
        $ids=array_values(array_filter($cols,static function($c){return !empty($c['id_column']);}));
        if(count($ids)!==1)return self::error(__('A unique row ID is required.', 'wpdatatables'));
        $key=$ids[0]['orig_header'];
        $indexes=$wpdb->get_results('SHOW INDEX FROM '.self::quote($name).' WHERE Non_unique=0',ARRAY_A);
        $groups=[];foreach($indexes as $index)$groups[$index['Key_name']][]=$index['Column_name'];
        if(!in_array([$key],array_values($groups),true))return self::error(__('A single-column unique row key is required for safe bulk updates.', 'wpdatatables'));
        return ['table'=>$table,'columns'=>$cols,'name'=>$name,'key'=>$key,'fingerprint'=>hash('sha256',wp_json_encode([$table,$cols]))];
    }
    /** No writes. Matching values stay on this server except the small review summary. */
    public static function prepare($input) {
        if(!is_array($input)||!is_string($input['match']??null)||!is_string($input['field']??null)||!is_string($input['value']??null)||strlen($input['match'])>200||!trim($input['match'])||!preg_match('/^-?\d{1,8}(\.\d{1,2})?$/D',$input['value']))return self::error(__('Specify an item name, one numeric field and a plain number (without a currency symbol).', 'wpdatatables'));
        if(!Access::canUse()||!Edition::supports('bulk_numeric'))return self::error(__('Bulk data editing is unavailable in this edition.', 'wpdatatables'));
        $only=$input['tableIds']??null;if($only!==null&&(!is_array($only)||!$only||count($only)>100||count(array_filter($only,static function($id){return is_int($id)&&$id>0;}))!==count($only)))return self::error(__('Choose up to 100 table IDs to search.','wpdatatables'));
        $field=sanitize_text_field($input['field']);if(!$field||strlen($field)>100)return self::error(__('Specify a column name.', 'wpdatatables'));
        $permissions=Edition::permissions();$items=[];$skipped=[];$scanned=0;$seen=[];global $wpdb;
        foreach((array)\WPDataTable::getAllTables() as $table) {
            $table=(array)$table;$id=(int)$table['id'];if($only!==null&&!in_array($id,$only,true))continue;if(!$permissions->canEditTable($id))continue;
            if(++$scanned>100)return self::error(__('More than 100 editable tables were found. Narrow the request before reviewing any changes.', 'wpdatatables'));
            $ctx=self::context($id);
            if(is_wp_error($ctx)){$skipped[]=['id'=>$id,'title'=>sanitize_text_field($table['title']),'reason'=>$ctx->get_error_message()];continue;}
            if(!empty($ctx['simple'])){
                $result=SimpleBulkAdapter::prepare($ctx,$input);
                if(is_wp_error($result)){$skipped[]=['id'=>$id,'title'=>sanitize_text_field($table['title']),'reason'=>$result->get_error_message()];continue;}
                $items=array_merge($items,$result['items']);$skipped=array_merge($skipped,$result['skipped']);
                if(count($items)>100)return self::error(__('More than 100 changes matched. Narrow the request; no partial selection was saved.','wpdatatables'));
                continue;
            }
            $targets=array_values(array_filter($ctx['columns'],static function($c)use($field){return !empty($c['id_column'])?false:in_array($c['column_type'],['int','float'],true)&&$c['input_type']!=='none'&&(strcasecmp($c['orig_header'],$field)===0||strcasecmp($c['display_header'],$field)===0);}));
            if(count($targets)!==1){$skipped[]=['id'=>$id,'title'=>sanitize_text_field($table['title']),'reason'=>__('No unambiguous editable numeric column matches that name.', 'wpdatatables')];continue;}
            $target=$targets[0];if($target['column_type']==='int'&&strpos($input['value'],'.')!==false)return self::error(__('An integer column matched. Use a whole number or narrow the field name.', 'wpdatatables'));
            $matches=array_filter($ctx['columns'],static function($c){return empty($c['id_column'])&&in_array($c['column_type'],['string','int'],true);});
            if(!$matches)continue;
            $conditions=[];$params=[];$matchSelect=[];foreach(array_values($matches) as $i=>$c){$matchSelect[]=self::quote($c['orig_header']).' AS match_'.$i;$conditions[]='BINARY CAST('.self::quote($c['orig_header']).' AS CHAR)=BINARY %s';$params[]=$input['match'];}
            $query='SELECT '.self::quote($ctx['key']).' AS row_id,'.self::quote($target['orig_header']).' AS old_value,'.implode(',',$matchSelect).' FROM '.self::quote($ctx['name']).' WHERE ('.implode(' OR ',$conditions).') LIMIT 101';
            $rows=$wpdb->get_results($wpdb->prepare($query,$params),ARRAY_A);
            if($wpdb->last_error)return self::error(__('A table could not be searched. Nothing was changed.', 'wpdatatables'));
            if(count($rows)>100)return self::error(__('Too many matching rows. Narrow the item name; nothing was changed.', 'wpdatatables'));
            foreach($rows as $row){
                $identity=$ctx['name'].'|'.$row['row_id'].'|'.$target['orig_header'];if(isset($seen[$identity]))continue;$seen[$identity]=true;
                if(!preg_match('/^[1-9][0-9]*$/D',(string)$row['row_id'])||(string)(int)$row['row_id']!==(string)$row['row_id'])return self::error(__('This first bulk adapter requires positive numeric row IDs.', 'wpdatatables'));
                if((string)$row['old_value']===$input['value'])continue;
                $matched=[];foreach(array_values($matches) as $i=>$c)if((string)$row['match_'.$i]===$input['match'])$matched[]=sanitize_text_field($c['display_header']?:$c['orig_header']);
                $items[]=['matchedColumns'=>$matched,'tableId'=>$id,'title'=>sanitize_text_field($table['title']),'rowId'=>(string)$row['row_id'],'field'=>$target['orig_header'],'before'=>$row['old_value'],'after'=>$input['value'],'type'=>$target['column_type'],'fingerprint'=>$ctx['fingerprint']];
                if(count($items)>100)return self::error(__('More than 100 changes matched. Narrow the request; no partial selection was saved.', 'wpdatatables'));
            }
        }
        return ['match'=>sanitize_text_field($input['match']),'field'=>$field,'value'=>$input['value'],'items'=>$items,'skipped'=>$skipped,'scanned'=>$scanned];
    }
    public static function apply($revision) {
        if(!Access::canUse()||!is_string($revision)||!DraftService::lock())return DraftService::conflict();
        global $wpdb;$transaction=false;
        try {
            $draft=DraftService::get();if(($draft['revision']??'')!==$revision)return DraftService::conflict();
            if(($draft['state']??'')==='bulk_applied')return ['draft'=>PlanService::publicDraft($draft)];
            if(($draft['state']??'')!=='bulk_preview'||empty($draft['bulk']['items']))return DraftService::conflict();
            $bulk=$draft['bulk'];$contexts=[];
            // Lock configuration and all reviewed rows before any native write; stale sets abort entirely.
            $names=[$wpdb->prefix.'wpdatatables',$wpdb->prefix.'wpdatatables_columns'];
            foreach($bulk['items'] as $item){$id=$item['tableId'];$ctx=self::context($id);if(is_wp_error($ctx))return $ctx;$contexts[$id]=$ctx;$names[]=$ctx['name'];}
            foreach(array_unique($names) as $name){$engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$name));if(strtoupper((string)$engine)!=='INNODB')return self::error(__('All affected tables must support transactions. Nothing was changed.', 'wpdatatables'));}
            if($wpdb->query('START TRANSACTION')===false)throw new \RuntimeException('transaction');$transaction=true;
            ksort($contexts);
            foreach($contexts as $id=>$ctx){
                $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wpdatatables WHERE id=%d FOR UPDATE",$id));
                $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id=%d FOR UPDATE",$id));
                if(!empty($ctx['simple']))$wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wpdatatables_rows WHERE table_id=%d ORDER BY id FOR UPDATE",$id));
                $contexts[$id]=self::context($id);if(is_wp_error($contexts[$id]))return $contexts[$id];
            }
            foreach($bulk['items'] as $item){$ctx=$contexts[$item['tableId']];if(!hash_equals($item['fingerprint'],$ctx['fingerprint']))return DraftService::conflict();
                if(!empty($ctx['simple']))continue;
                $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::quote($ctx['name']).' WHERE '.self::quote($ctx['key']).'=%s FOR UPDATE',$item['rowId']),ARRAY_A);
                if(!$row||!array_key_exists($item['field'],$row)||$row[$item['field']]!==$item['before'])return DraftService::conflict();
                $found=false;foreach($ctx['columns'] as $c)if(empty($c['id_column'])&&isset($row[$c['orig_header']])&&(string)$row[$c['orig_header']]===$bulk['match'])$found=true;
                if(!$found)return DraftService::conflict();
            }
            $writer=Edition::service(TableDataWriteService::class);
            foreach($bulk['items'] as $item){if(($item['kind']??'')==='simple'){SimpleBulkAdapter::apply($item);continue;}$value=$item['after'];if($item['type']==='float'&&(get_option('wdtNumberFormat')?:1)==1)$value=str_replace('.',',',$value);$writer->updateRow($item['tableId'],$item['rowId'],[$item['field']=>$value]);}
            if(!DraftService::ownsLock())return DraftService::conflict();
            if($wpdb->query('COMMIT')===false)throw new \RuntimeException('commit');$transaction=false;
            PlanService::complete($draft,'bulk_numeric',['kind'=>'bulk','count'=>count($bulk['items'])],$revision);
            $draft['state']='bulk_applied';$draft['updated']=time();PlanService::sync($draft);DraftService::save($draft);return ['draft'=>PlanService::publicDraft($draft)];
        }catch(\Throwable $e){return self::error(__('The bulk change could not be confirmed. Reload and inspect the affected tables before retrying. Extension callbacks may have run.', 'wpdatatables'));}
        finally{if($transaction)$wpdb->query('ROLLBACK');DraftService::unlock();}
    }
}
