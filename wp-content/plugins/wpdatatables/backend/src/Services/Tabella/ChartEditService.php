<?php
namespace WPDataTables\Services\Tabella;
use WP_Error;
defined('ABSPATH') or die('Access denied.');
/** Narrow review adapter over native chart editing; rejects lossy render-config round trips. */
final class ChartEditService {
    private static function row($id,$lock=false){global$wpdb;return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wpdatacharts WHERE id=%d".($lock?' FOR UPDATE':''),$id),ARRAY_A);}
    private static function allowed($id){return Access::canUse()&&Edition::supports('chart_edit')&&Edition::permissions()->canEditChart($id);}
    private static function error(){return new WP_Error('tabella_chart_edit',__('This chart change is unavailable. Use the chart editor for unsupported settings.', 'wpdatatables'),['status'=>400]);}
    public static function prepare($input){
        if(!is_array($input)||!is_int($input['id']??null)||$input['id']<1||!is_array($input['changes']??null)||!self::allowed($input['id']))return self::error();
        $row=self::row($input['id']);if(!$row)return self::error();
        $read=(new ReadTools())->run(['name'=>'inspect_table','input'=>['id'=>(int)$row['wpdatatable_id']]]);if(isset($read['error']))return self::error();
        $json=json_decode($row['json_render_data'],true);$options=$json['render_data']['options']??[];$before=[];$changes=[];
        foreach($input['changes'] as$key=>$value){
            if($key==='title'){if(!is_string($value)||!$value||strlen($value)>200||sanitize_text_field($value)!==$value)return self::error();$old=$row['title'];}
            elseif(in_array($key,['width','height'],true)){if(!is_int($value)||$value<200||$value>2000||!isset($options[$key]))return self::error();$old=(int)$options[$key];}
            else return self::error();
            if($old!==$value){$before[$key]=$old;$changes[$key]=$value;}
        }
        if(!$changes)return self::error();
        return ['kind'=>'chart','id'=>$input['id'],'title'=>$row['title'],'before'=>$before,'changes'=>$changes,'fingerprint'=>hash('sha256',wp_json_encode($row)),'editorUrl'=>admin_url('admin.php?page=wpdatatables-chart-wizard&chart_id='.$input['id'].'&wdt_ui=preview')];
    }
    private static function preserved($a,$b,$before,$changes,$key=''){
        if($a===$b)return true;
        if(is_object($a)&&is_object($b)){return self::preserved(get_object_vars($a),get_object_vars($b),$before,$changes,$key);}
        if(is_array($a)&&is_array($b)){if(array_keys($a)!==array_keys($b))return false;foreach($a as$k=>$v)if(!self::preserved($v,$b[$k],$before,$changes,(string)$k))return false;return true;}
        foreach($changes as$field=>$value){if(($key===$field||($field==='title'&&$key==='text'))&&$a===$before[$field]&&$b===$value)return true;}
        return false;
    }
    public static function apply($revision){
        if(!DraftService::lock())return DraftService::conflict();global$wpdb;$transaction=false;
        try{
            $draft=DraftService::get();$edit=$draft['edit']??[];$id=$edit['id']??0;
            if(($draft['revision']??'')!==$revision||($edit['kind']??'')!=='chart'||!self::allowed($id))return DraftService::conflict();
            if(($draft['state']??'')==='edit_applied')return ['draft'=>PlanService::publicDraft($draft)];
            if(($draft['state']??'')!=='edit_preview')return DraftService::conflict();
            $engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$wpdb->prefix.'wpdatacharts'));if(strtoupper((string)$engine)!=='INNODB')return self::error();
            if($wpdb->query('START TRANSACTION')===false)return self::error();$transaction=true;$row=self::row($id,true);
            if(!$row||!hash_equals($edit['fingerprint'],hash('sha256',wp_json_encode($row))))return DraftService::conflict();
            $checked=self::prepare(['id'=>$id,'changes'=>$edit['changes']]);if(is_wp_error($checked))return $checked;
            // The save helper keeps every source row; without it the edit would store a truncated data set.
            require_once Edition::abilityFile('chart-save-mcp');require_once Edition::abilityFile('create-chart');require_once Edition::abilityFile('edit-chart');
            $result=\wdtmcp_execute_edit_chart(['chart_id'=>$id]+$checked['changes']);if(is_wp_error($result))return $result;
            $after=self::row($id);$oldJson=json_decode($row['json_render_data']);$newJson=json_decode($after['json_render_data']);
            if(!is_object($oldJson)||!is_object($newJson)||!self::preserved($oldJson,$newJson,$checked['before'],$checked['changes']))return self::error();
            unset($row['json_render_data'],$after['json_render_data']);if(isset($checked['changes']['title']))$row['title']=$checked['changes']['title'];if($row!==$after)return self::error();
            if(!DraftService::ownsLock()||$wpdb->query('COMMIT')===false)return self::error();$transaction=false;
            PlanService::complete($draft,'edit_chart',['kind'=>'chart','id'=>(int)$edit['id']],$revision);
            $draft['state']='edit_applied';$draft['updated']=time();PlanService::sync($draft);DraftService::save($draft);return ['draft'=>PlanService::publicDraft($draft)];
        }catch(\Throwable $e){return self::error();}finally{if($transaction)$wpdb->query('ROLLBACK');DraftService::unlock();}
    }
}
