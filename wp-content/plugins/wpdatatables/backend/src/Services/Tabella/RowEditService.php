<?php
namespace WPDataTables\Services\Tabella;

use WPDataTables\Services\Rest\TableDataWriteService;
use WP_Error;

defined('ABSPATH') or die('Access denied.');

/** Reviewed local manual-row changes. Storage and write hooks remain native. */
final class RowEditService
{
    private static function error() { return new WP_Error('tabella_rows', __('This row change is unavailable or stale. Save and reload the editor, then review the data again.', 'wpdatatables'), ['status'=>409]); }
    private static function context(int $id) {
        $ctx=BulkEditService::context($id, true);
        if (is_wp_error($ctx) || !empty($ctx['simple']) || ($ctx['table']['table_type']??'')!=='manual') return self::error();
        return $ctx;
    }
    private static function quote(string $name): string { return '`'.str_replace('`','``',$name).'`'; }
    private static function fields(array $ctx): array {
        $fields=[];
        foreach ($ctx['columns'] as $column) if (strpos($column['orig_header'], 'wdt_') !== 0 && empty($column['id_column']) && $column['input_type']!=='none' && in_array($column['column_type'],['string','int','float','date','datetime','time','email'],true)) $fields[$column['orig_header']]=$column;
        return $fields;
    }
    /** A model-chosen row filter, reduced to a WHERE clause over writable fields or row IDs; null when unusable. */
    private static function where($filter, array $fields, string $key): ?array {
        global $wpdb;
        if (!is_array($filter)) return null;
        if (array_keys($filter)===['ids']) {
            $ids=$filter['ids'];
            if (!is_array($ids) || !$ids || count($ids)>20) return null;
            foreach ($ids as &$rowId) { if (is_int($rowId)) $rowId=(string)$rowId; if (!is_string($rowId) || !preg_match('/^[1-9][0-9]{0,15}$/D',$rowId)) return null; } unset($rowId);
            $ids=array_values(array_unique($ids));
            return ['sql'=>$wpdb->prepare(self::quote($key).' IN ('.implode(',',array_fill(0,count($ids),'%s')).')',$ids),'filter'=>['ids'=>$ids]];
        }
        $field=$filter['field']??null; $op=$filter['op']??null; $value=$filter['value']??null;
        if (array_diff(array_keys($filter),['field','op','value']) || !is_string($field) || !isset($fields[$field]) || !in_array($op,['equals','contains'],true) || !is_string($value) || $value==='' || strlen($value)>200) return null;
        $sql=$op==='equals' ? $wpdb->prepare(self::quote($field).'=%s',$value) : $wpdb->prepare(self::quote($field).' LIKE %s','%'.$wpdb->esc_like($value).'%');
        return ['sql'=>$sql,'filter'=>['field'=>$field,'op'=>$op,'value'=>$value]];
    }
    /** Only schema and the row count are supplied by default. A model may request a bounded row inspection, optionally filtered. */
    public static function describe(int $id, bool $sample=false, $filter=null): array {
        $ctx=self::context($id); if (is_wp_error($ctx)) return ['available'=>false];
        $fields=self::fields($ctx); if (!$fields || count($fields)>100) return ['available'=>false];
        $out=['available'=>true,'key'=>$ctx['key'],'fields'=>[]];
        foreach ($fields as $name=>$column) $out['fields'][]=['key'=>$name,'label'=>$column['display_header'],'type'=>$column['column_type']];
        global $wpdb;
        $out['total_rows']=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.self::quote($ctx['name']));
        if ($wpdb->last_error) return ['available'=>false];
        if ($sample) {
            $where=self::where($filter,$fields,$ctx['key']);
            $names=array_merge([$ctx['key']],array_keys($fields));
            $rows=$wpdb->get_results('SELECT '.implode(',',array_map([self::class,'quote'],$names)).' FROM '.self::quote($ctx['name']).($where?' WHERE '.$where['sql']:'').' ORDER BY '.self::quote($ctx['key']).' DESC LIMIT 20', ARRAY_A);
            if ($wpdb->last_error || strlen(wp_json_encode($rows))>20000) return ['available'=>false];
            $out['rows']=$rows; $out['sample_limit']=20;
            if ($where) {
                $out['filter']=$where['filter'];
                $out['matching_rows']=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.self::quote($ctx['name']).' WHERE '.$where['sql']);
                if ($wpdb->last_error) return ['available'=>false];
            }
        }
        return $out;
    }
    /** Row count of a writable manual table, or -1 when unavailable. */
    public static function count(int $id): int {
        $ctx=self::context($id); if (is_wp_error($ctx)) return -1;
        global $wpdb; $count=$wpdb->get_var('SELECT COUNT(*) FROM '.self::quote($ctx['name']));
        return $wpdb->last_error || $count===null ? -1 : (int)$count;
    }
    public static function sizeMessage(int $rows): string {
        /* translators: %d: number of rows in the table */
        if ($rows>20) return sprintf(__('This table has %d rows. A researched replacement currently works for tables with up to 20 rows. Nothing has changed.', 'wpdatatables'),$rows);
        return __('The table rows could not be read for a replacement. Nothing has changed.', 'wpdatatables');
    }
    private static function fits($value, array $column): bool {
        if (!is_string($value) || strlen($value)>2000 || sanitize_text_field($value)!==$value || preg_match('/[\[\]{}]/',$value)) return false;
        $type=$column['column_type'];
        if ($type==='int' && (!preg_match('/^-?[0-9]{1,10}$/D',$value) || abs((int)$value)>2147483647)) return false;
        if ($type==='float' && !preg_match('/^-?[0-9]{1,12}(?:\.[0-9]{1,8})?$/D',$value)) return false;
        if ($type==='email' && !is_email($value)) return false;
        $formats=['date'=>'Y-m-d','datetime'=>'Y-m-d H:i:s','time'=>'H:i:s'];
        if (isset($formats[$type])) {
            $date=\DateTimeImmutable::createFromFormat('!'.$formats[$type],$value);
            if (!$date || $date->format($formats[$type])!==$value) return false;
        }
        return true;
    }
    /** A request the model shaped correctly but that cannot be reviewed; the message goes to the chat. */
    private static function refuse(string $message) { return new WP_Error('tabella_rows_refused', $message.' '.__('Nothing has changed.', 'wpdatatables'), ['status'=>400]); }
    private static function clip($value): string {
        $text=is_scalar($value) ? sanitize_text_field((string)$value) : '';
        return function_exists('mb_substr') ? mb_substr($text,0,60) : substr($text,0,60);
    }
    private static function values($values, array $fields) {
        if (!is_array($values) || !$values) return self::error();
        foreach ($values as $name=>$value) {
            /* translators: %s: column key */
            if (!isset($fields[$name])) return self::refuse(sprintf(__('The column “%s” cannot be written from here.', 'wpdatatables'),self::clip($name)));
            /* translators: 1: cell value, 2: table column, 3: expected kind of value */
            if (!self::fits($value,$fields[$name])) return self::refuse(sprintf(__('The value “%1$s” does not fit the column “%2$s”, which needs %3$s.', 'wpdatatables'),self::clip($value),self::label($fields[$name]),self::expects($fields[$name]['column_type'])));
        }
        return $values;
    }
    private static function label(array $column): string { return sanitize_text_field($column['display_header']?:$column['orig_header']); }
    private static function researchError(string $code, string $message) { return new WP_Error('tabella_research_'.$code,$message,['status'=>400]); }
    private static function expects(string $type): string {
        $kinds=['int'=>__('a whole number', 'wpdatatables'),'float'=>__('a plain number with a decimal dot', 'wpdatatables'),'date'=>__('a date as YYYY-MM-DD', 'wpdatatables'),'datetime'=>__('a date and time as YYYY-MM-DD HH:MM:SS', 'wpdatatables'),'time'=>__('a time as HH:MM:SS', 'wpdatatables'),'email'=>__('an email address', 'wpdatatables')];
        return $kinds[$type]??__('plain text without brackets', 'wpdatatables');
    }
    /** Copy exact researched cells; the model chooses only a validated field mapping. */
    public static function prepareResearchReplacement(int $id, array $research, $mapping, array $inspected) {
        $ctx=self::context($id); if (is_wp_error($ctx)) return $ctx;
        $fields=self::fields($ctx); $table=$research['table']??null;
        if (!is_array($table) || empty($research['sources'])) return self::error();
        $validated=DraftService::validate($table); if (is_wp_error($validated) || isset($validated['kind'])) return self::error();
        $reply=self::researchError('reply', __('The column matching reply was not usable. Nothing has changed. Try this step again.', 'wpdatatables'));
        if (!is_array($mapping) || !$mapping || array_diff(array_keys($mapping),array_keys($fields))) return $reply;
        foreach ($mapping as $key=>$index) {
            if (is_string($index) && ctype_digit($index) && strlen($index)<3) $index=$mapping[$key]=(int)$index;
            if (!is_int($index) || $index<0 || $index>=count($validated['columns'])) return $reply;
        }
        $missing=array_diff(array_keys($fields),array_keys($mapping));
        if ($missing) {
            $labels=array_map(static function($key)use($fields){return '“'.self::label($fields[$key]).'”';},$missing);
            /* translators: 1: list of table columns, 2: list of source columns */
            return self::researchError('incomplete', sprintf(__('The researched source has no matching column for %1$s. A replacement must fill every editable column, and the source only offers: %2$s. Nothing has changed. Ask for data that also covers the missing columns, or edit those rows by hand.', 'wpdatatables'),implode(', ',$labels),implode(', ',array_column($validated['columns'],'name'))));
        }
        $rows=$inspected['rows']??null; $total=(int)($inspected['total_rows']??-1);
        if (!is_array($rows) || ($inspected['key']??'')!==$ctx['key'] || $total<0) return self::researchError('size', self::sizeMessage(-1));
        if ($total>20 || count($rows)!==$total) return self::researchError('size', self::sizeMessage($total));
        if (!$validated['rows']) return self::error();
        // Natural chronological source order follows ascending native IDs, not the recent-row sample order.
        usort($rows,static function($a,$b)use($ctx){return (int)$a[$ctx['key']] <=> (int)$b[$ctx['key']];});
        $changes=[];
        // Pair by position: existing rows keep their IDs, extra source rows are added, surplus table rows are deleted.
        foreach ($validated['rows'] as $n=>$cells) {
            $values=[];
            foreach ($mapping as $key=>$index) {
                $value=(string)$cells[$index];
                /* translators: 1: source value, 2: source column, 3: row number, 4: table column, 5: expected kind of value */
                if (!self::fits($value,$fields[$key])) return self::researchError('value', sprintf(__('The source value “%1$s” (column “%2$s”, row %3$d) does not fit the table column “%4$s”, which needs %5$s. Nothing has changed. Ask for the data in that form, or match a different source column.', 'wpdatatables'),function_exists('mb_substr')?mb_substr($value,0,60):substr($value,0,60),$validated['columns'][$index]['name'],$n+1,self::label($fields[$key]),self::expects($fields[$key]['column_type'])));
                $values[$key]=$value;
            }
            // Bind the review to the inspected values, not a newer unnoticed version.
            $changes[]=isset($rows[$n]) ? ['action'=>'update','row_id'=>(string)$rows[$n][$ctx['key']],'values'=>$values] : ['action'=>'insert','values'=>$values];
        }
        foreach (array_slice($rows,count($validated['rows'])) as $row) $changes[]=['action'=>'delete','row_id'=>(string)$row[$ctx['key']]];
        $shown=[];
        foreach ($mapping as $key=>$index) $shown[]=['field'=>self::label($fields[$key]),'source'=>$validated['columns'][$index]['name']];
        return self::prepare($id,$changes,['research'=>PublicResearchService::citation($research),'replacement_rows'=>$rows,'mapping'=>$shown]);
    }
    /** Stores only the review in the existing user/context draft. Never writes table rows. */
    public static function prepare(int $id, $changes, array $replacement = []) {
        $ctx=self::context($id); if (is_wp_error($ctx)) return $ctx;
        if (!is_array($changes) || !$changes) return self::error();
        /* translators: %d: number of requested row changes */
        if (count($changes)>20) return self::refuse(sprintf(__('That is %d row changes; one request can change at most 20 rows. Ask for a smaller batch.', 'wpdatatables'),count($changes)));
        $fields=self::fields($ctx); $items=[]; $seen=[]; $deletes=0; global $wpdb;
        foreach ($changes as $change) {
            if (!is_array($change) || array_diff(array_keys($change),['action','row_id','values']) || !in_array($change['action']??null,['insert','update','delete'],true)) return self::error();
            $action=$change['action']; $values=[]; $before=null; $rowId=null; $hash=null;
            if ($action==='delete') { if (!empty($change['values'])) return self::error(); }
            else { $values=self::values($change['values']??null,$fields); if (is_wp_error($values)) return $values; }
            if ($action==='insert') {
                if (isset($change['row_id'])) return self::error();
                $missing=array_diff(array_keys($fields),array_keys($values));
                /* translators: %s: list of table columns */
                if ($missing) return self::refuse(sprintf(__('A new row needs a value for every editable column; missing: %s.', 'wpdatatables'),implode(', ',array_map(static function($key)use($fields){return '“'.self::label($fields[$key]).'”';},$missing))));
            } else {
                $rowId=$change['row_id']??null;
                if (!is_string($rowId) || !preg_match('/^[1-9][0-9]{0,15}$/D',$rowId)) return self::error();
                /* translators: %s: row ID */
                if (isset($seen[$rowId])) return self::refuse(sprintf(__('Row #%s appears more than once in this request.', 'wpdatatables'),$rowId));
                $seen[$rowId]=true;
                $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::quote($ctx['name']).' WHERE '.self::quote($ctx['key']).'=%s',$rowId),ARRAY_A);
                if ($wpdb->last_error) return self::error();
                /* translators: %s: row ID */
                if (!$row) return self::refuse(sprintf(__('Row #%s no longer exists.', 'wpdatatables'),$rowId));
                $before=array_intersect_key($row,$action==='delete'?$fields:$values);
                // A deletion is bound to the whole stored row, including columns the review does not show.
                if ($action==='delete') { $hash=hash('sha256',wp_json_encode($row)); $deletes++; }
                if ($replacement) {
                    $matches=array_values(array_filter($replacement['replacement_rows'],static function($sample)use($ctx,$rowId){return (string)$sample[$ctx['key']]===$rowId;}));
                    // Physical column order can differ from the configured order (native "insert after").
                    $sample=$matches ? array_intersect_key($matches[0],$before) : []; $current=$before; ksort($sample); ksort($current);
                    if (count($matches)!==1 || $sample!==$current) return self::error();
                }
            }
            $item=['action'=>$action,'row_id'=>$rowId,'values'=>$values,'before'=>$before];
            if ($hash!==null) $item['hash']=$hash;
            $items[]=$item;
        }
        if (strlen(wp_json_encode($items))>30000) return self::refuse(__('These row changes are too large to review in one step. Ask for fewer rows at a time.', 'wpdatatables'));
        if (!DraftService::lock()) return self::error();
        try {
            $draft=DraftService::get();
            if (in_array($draft['state']??'', ['applying','needs_review'],true) || in_array($draft['rowReview']['state']??'', ['applying','needs_review'],true)) return self::outcome(($draft['rowReview']['state']??'')==='applying' ? 'busy' : 'unconfirmed');
            $review=['token'=>wp_generate_uuid4(),'table_id'=>$id,'fingerprint'=>$ctx['fingerprint'],'items'=>$items,'state'=>'review','created'=>time(),'deletes'=>$deletes,'labels'=>array_map([self::class,'label'],$fields)];
            if ($replacement) { $review['research']=$replacement['research']; $review['mapping']=$replacement['mapping']??[]; $review['replacement_ids']=array_map('strval',array_column($replacement['replacement_rows'],$ctx['key'])); }
            $draft['rowReview']=$review; $draft['updated']=time(); $draft['accessScope']=Access::scopeHash(); DraftService::save($draft);
            return self::publicReview($review);
        } finally { DraftService::unlock(); }
    }
    /** What the browser may see of a stored review. `usable` tells a reloaded editor whether Apply may still be offered. */
    public static function publicReview(array $review): array {
        $public=array_intersect_key($review,array_flip(['token','table_id','items','state','research','mapping','deletes','labels','created']));
        $public['items']=array_map(static function($item){return array_diff_key((array)$item,['hash'=>true]);},(array)($public['items']??[]));
        $public['usable']=($review['state']??'')==='review' && ($review['created']??0)>=time()-1800;
        return $public;
    }
    /** Forget a dismissed review so it is not offered again after a reload. Never touches table rows. */
    public static function discard($token, int $id) {
        if (!is_string($token) || !Access::canUse()) return self::error();
        if (!DraftService::lock()) return self::outcome('busy');
        try {
            $draft=DraftService::get(); $review=$draft['rowReview']??[];
            if (($review['token']??'')!==$token || ($review['table_id']??0)!==$id) return ['discarded'=>false];
            if (($review['state']??'')==='applying') return self::outcome('busy');
            if (($review['state']??'')==='needs_review') return self::outcome('unconfirmed');
            unset($draft['rowReview']); $draft['updated']=time(); DraftService::save($draft);
            return ['discarded'=>true];
        } finally { DraftService::unlock(); }
    }
    private static function outcome(string $code, int $status = 409) {
        $messages=[
            'stale'=>__('The table or its rows changed after this review was prepared, so it was not applied. Nothing has changed. Ask for a new review.', 'wpdatatables'),
            'expired'=>__('This review is older than 30 minutes and was not applied. Nothing has changed. Ask for a new review.', 'wpdatatables'),
            'busy'=>__('Another Tabella request is still running. Wait a moment and press Apply again; rows are never written twice.', 'wpdatatables'),
            'failed'=>__('The rows could not be saved, so every change in this review was rolled back. Nothing has changed in the table, although extension callbacks for the attempted rows may have run. Ask for a new review to try again.', 'wpdatatables'),
            'unconfirmed'=>__('The data change could not be confirmed. Reload the editor and check the table rows before anything else, then start a new conversation.', 'wpdatatables'),
        ];
        return new WP_Error('tabella_rows_'.$code,$messages[$code],['status'=>$status]);
    }
    public static function apply($token, int $id, int $confirmedDeletes = 0) {
        if (!is_string($token) || !Access::canUse()) return self::error();
        if (!DraftService::lock()) return self::outcome('busy');
        global $wpdb; $transaction=false; $fenced=false; $wrote=false; $committing=false; $previousState='empty';
        try {
            $draft=DraftService::get();$review=$draft['rowReview']??[];
            if (($review['token']??'')!==$token || ($review['table_id']??0)!==$id) return self::error();
            $ctx=self::context($id);if(is_wp_error($ctx))return $ctx;
            if (($review['state']??'')==='applied') return ['applied'=>true,'count'=>count($review['items'])];
            if (in_array($review['state']??'',['stale','failed'],true)) return self::outcome($review['state']);
            if (($review['state']??'')==='needs_review') return self::outcome('unconfirmed');
            if (($review['state']??'')==='applying') return self::outcome('busy');
            if (($review['state']??'')!=='review') return self::error();
            if (($review['created']??0)<time()-1800) return self::outcome('expired');
            $deletes=count(array_filter($review['items'],static function($item){return $item['action']==='delete';}));
            // Deleting needs its own explicit confirmation of the exact number of rows.
            if ($deletes && $confirmedDeletes!==$deletes) return new WP_Error('tabella_rows_confirm', __('Confirm the row deletion in the review before applying. Nothing has changed.', 'wpdatatables'), ['status'=>400]);
            if (!hash_equals($review['fingerprint'],$ctx['fingerprint'])) return self::outcome('stale');
            foreach ([$ctx['name'],$wpdb->prefix.'wpdatatables',$wpdb->prefix.'wpdatatables_columns'] as $name) if (strtoupper((string)$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$name)))!=='INNODB') return self::error();
            // Fence retries before any native writer/hook; uncertain completion never repeats inserts.
            $previousState=$draft['state']??'empty';$draft['state']='applying';$draft['updated']=time();$draft['rowReview']['state']='applying';DraftService::save($draft);$fenced=true;
            if ($wpdb->query('START TRANSACTION')===false) throw new \RuntimeException('transaction');$transaction=true;
            $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wpdatatables WHERE id=%d FOR UPDATE",$id));
            $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id=%d FOR UPDATE",$id));
            $locked=self::context($id);if(is_wp_error($locked)||!hash_equals($review['fingerprint'],$locked['fingerprint']))throw new \RuntimeException('stale');
            if (isset($review['replacement_ids'])) {
                $ids=array_map('strval',$wpdb->get_col('SELECT '.self::quote($ctx['key']).' FROM '.self::quote($ctx['name']).' ORDER BY '.self::quote($ctx['key']).' ASC FOR UPDATE'));
                if ($wpdb->last_error || $ids!==$review['replacement_ids']) throw new \RuntimeException('stale replacement');
            }
            foreach ($review['items'] as $item) if ($item['action']!=='insert') {
                $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::quote($ctx['name']).' WHERE '.self::quote($ctx['key']).'=%s FOR UPDATE',$item['row_id']),ARRAY_A);
                if (!$row || array_intersect_key($row,$item['before'])!==$item['before']) throw new \RuntimeException('stale');
                if ($item['action']==='delete' && !hash_equals((string)($item['hash']??''),hash('sha256',wp_json_encode($row)))) throw new \RuntimeException('stale');
            }
            $fields=self::fields($ctx);$writer=Edition::service(TableDataWriteService::class);
            foreach ($review['items'] as $item) {
                if ($item['action']==='delete') {
                    $wrote=true; $writer->deleteAdminRow($id,$item['row_id']);
                    if ($wpdb->last_error || !DraftService::ownsLock()) throw new \RuntimeException('write');
                    continue;
                }
                $values=self::values($item['values'],$fields);if(is_wp_error($values))throw new \RuntimeException('stale');
                foreach ($values as $name=>&$value) {
                    $type=$fields[$name]['column_type'];
                    if ($type==='float' && (get_option('wdtNumberFormat')?:1)==1) $value=str_replace('.',',',$value);
                    if (in_array($type,['date','datetime','time'],true)) {
                        $inputFormat=['date'=>'Y-m-d','datetime'=>'Y-m-d H:i:s','time'=>'H:i:s'][$type];
                        $outputFormat=$type==='date'?get_option('wdtDateFormat'):($type==='time'?get_option('wdtTimeFormat'):get_option('wdtDateFormat').' '.get_option('wdtTimeFormat'));
                        $value=\DateTimeImmutable::createFromFormat('!'.$inputFormat,$value)->format($outputFormat);
                    }
                } unset($value);
                $wrote=true;
                if ($item['action']==='insert') $writer->createAdminRow($id,$values);else $writer->updateAdminRow($id,$item['row_id'],$values);
                if ($wpdb->last_error || !DraftService::ownsLock()) throw new \RuntimeException('write');
            }
            $committing=true;
            if ($wpdb->query('COMMIT')===false) throw new \RuntimeException('commit');$transaction=false;
            $draft['state']=$previousState;$draft['rowReview']['state']='applied';DraftService::save($draft);
            return ['applied'=>true,'count'=>count($review['items'])];
        } catch (\Throwable $error) {
            $rolledBack=!$transaction || $wpdb->query('ROLLBACK')!==false; $transaction=false;
            if (!$fenced || !isset($draft['rowReview'])) return self::error();
            try {
                if ($rolledBack && !$committing) {
                    // Nothing was committed: release the fence so the user can ask for a fresh review.
                    $draft['state']=$previousState;$draft['rowReview']['state']=$wrote?'failed':'stale';DraftService::save($draft);
                    return $wrote ? self::outcome('failed',500) : self::outcome('stale');
                }
                $draft['state']='needs_review';$draft['rowReview']['state']='needs_review';DraftService::save($draft);
            } catch (\Throwable $ignored) {}
            return self::outcome('unconfirmed',500);
        } finally {if($transaction)$wpdb->query('ROLLBACK');DraftService::unlock();}
    }
}
