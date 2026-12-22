<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');

/** Foreign key rules limited to tables on the same connection that the current user may edit (stricter than the native modal). */
final class ForeignKeys {
    const KEY_TYPES = ['string','int','float','date','datetime','time','link','email','image'];

    /** @return array<int,array{id:int,title:string,columns:array<int,array>}> */
    public static function candidates(array $table): array {
        global $wpdb;
        $permissions=Edition::permissions();$out=[];
        $rows=$wpdb->get_results($wpdb->prepare("SELECT id,title FROM {$wpdb->prefix}wpdatatables WHERE table_type<>'simple' AND connection=%s ORDER BY id LIMIT 500",(string)($table['connection']??'')),ARRAY_A);
        foreach($rows?:[] as $row){
            $id=(int)$row['id'];
            if(!$permissions->canEditTable($id))continue;
            $columns=$wpdb->get_results($wpdb->prepare("SELECT id,orig_header,display_header,column_type FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id=%d ORDER BY pos LIMIT 100",$id),ARRAY_A);
            $usable=[];
            // Names reach the native panel through .html(); skip any that would need escaping.
            foreach($columns?:[] as $c)if(in_array($c['column_type'],self::KEY_TYPES,true)&&preg_match('/^[A-Za-z0-9_ -]{1,100}$/D',$c['orig_header']))$usable[(int)$c['id']]=['id'=>(int)$c['id'],'orig_header'=>$c['orig_header'],'display_header'=>$c['display_header'],'type'=>$c['column_type']];
            if($usable)$out[$id]=['id'=>$id,'title'=>(string)$row['title'],'columns'=>$usable];
        }
        return $out;
    }

    public static function shape($value): bool {
        if($value===null)return true;
        if(!is_array($value)||array_keys($value)!==['table_id','display_column_id','store_column_id'])return false;
        foreach($value as $v)if(!is_int($v)||$v<1)return false;
        return true;
    }

    /** Native rule object for the column, or null when the reference is not allowed. */
    public static function resolve(array $value, array $candidates): ?array {
        $table=$candidates[$value['table_id']]??null;
        if(!$table)return null;
        $display=$table['columns'][$value['display_column_id']]??null;$store=$table['columns'][$value['store_column_id']]??null;
        if(!$display||!$store)return null;
        return ['tableId'=>$table['id'],'tableName'=>esc_html($table['title']).' (id: '.$table['id'].')','displayColumnId'=>$display['id'],'displayColumnName'=>$display['orig_header'],'storeColumnId'=>$store['id'],'storeColumnName'=>$store['orig_header'],'allowAllPossibleValuesForeignKey'=>0];
    }

    public static function prompt(array $candidates): array {
        $out=[];
        foreach(array_slice($candidates,0,20,true) as $t)$out[]=['table_id'=>$t['id'],'title'=>mb_substr(wp_strip_all_tags($t['title']),0,100),'columns'=>array_map(static function($c){return ['id'=>$c['id'],'header'=>mb_substr(wp_strip_all_tags($c['display_header']?:$c['orig_header']),0,80),'type'=>$c['type']];},array_slice(array_values($t['columns']),0,40))];
        return $out;
    }

    public static function label(?array $rule, array $candidates): string {
        if($rule===null)return __('removed (values are read from the table)','wpdatatables');
        $t=$candidates[$rule['tableId']];
        /* translators: 1: table title, 2: column shown to visitors, 3: column whose values are stored */
        return sprintf(__('%1$s, shows “%2$s”, stores “%3$s”','wpdatatables'),$t['title'],$t['columns'][$rule['displayColumnId']]['display_header']?:$rule['displayColumnName'],$t['columns'][$rule['storeColumnId']]['display_header']?:$rule['storeColumnName']);
    }
}
