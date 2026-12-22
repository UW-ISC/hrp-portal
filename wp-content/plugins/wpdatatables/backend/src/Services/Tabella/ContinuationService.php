<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');

/** Explicit foreground preparation. This service never calls an apply operation. */
final class ContinuationService
{
    private const NATIVE = ['create_table','create_chart','create_source','edit_table_settings','edit_simple_cells','edit_chart','bulk_numeric'];
    /** Return a server-resolved next step; absent/ambiguous targets require ordinary conversation. */
    public static function candidate(array $draft): ?array {
        $plan=$draft['executionPlan']??[];
        $context=get_current_blog_id().':'.get_current_user_id().':'.DraftService::context();
        if (($plan['version']??null)!==1 || ($plan['context']??null)!==$context || empty($draft['revision']) || ($plan['revision']??null)!==$draft['revision'] || !in_array($draft['state']??'', ['created','chart_created','source_created','edit_applied','bulk_applied'],true)) return null;
        $completed=[];$proof=null;$next=null;
        foreach ($plan['steps'] as $step) {
            if (in_array($step['status'],['awaiting_review','blocked'],true)) return null;
            if ($step['status']==='completed') {
                $completed[$step['id']]=$step;
                if ($next===null && in_array($step['operation'],self::NATIVE,true)) $proof=$step;
            } elseif ($next===null && $step['status']==='pending') $next=$step;
        }
        if (!$next || !$proof) return null;
        foreach ($next['dependsOn'] as $id) if (!isset($completed[$id])) return null;
        $operation=$next['operation'];
        if (!in_array($operation,['inspect_table','inspect_chart','create_table','create_chart','edit_table_settings','edit_simple_cells','edit_chart','bulk_numeric'],true)) return null;
        if (!in_array($operation,Edition::planOperations(),true)) return null;
        if (($operation==='create_table'&&!DraftService::supported()) || ($operation==='create_chart'&&!(Edition::supports('chart_create')&&ChartCreationService::supported())) || ($operation==='edit_table_settings'&&!(Edition::supports('settings_edit')&&SettingsEditService::supported())) || ($operation==='edit_simple_cells'&&!Edition::supports('simple_edit')) || ($operation==='edit_chart'&&!Edition::supports('chart_edit')) || ($operation==='bulk_numeric'&&!Edition::supports('bulk_numeric'))) return null;
        // Only completed dependencies may supply an implicit target. Never infer it from a label.
        $kind=in_array($operation,['inspect_chart','edit_chart'],true)?'chart':'table';$target=$next['resourceId']??null;
        if ($operation!=='create_table' && $target===null) {
            if ($operation==='bulk_numeric') return null;
            $target=self::dependencyTarget($plan,$next,$kind);if($target===null)return null;
        }
        if ($operation==='create_table' && $target!==null) return null;
        if ($target!==null && (!is_int($target)||$target<1)) return null;
        $resources=[];$result=$proof['result']??[];
        if (in_array($result['kind']??'', ['table','chart'],true) && is_int($result['id']??null) && $result['id']>0) $resources[]=['kind'=>$result['kind'],'id'=>$result['id']];
        elseif (($result['kind']??'')==='bulk' && !empty($draft['bulk']['items'])) {
            $ids=array_values(array_unique(array_column($draft['bulk']['items'],'tableId')));if(count($ids)>2)return null;
            foreach($ids as $id){if(!is_int($id)||$id<1)return null;$resources[]=['kind'=>'table','id'=>$id];}
        } else return null;
        return ['available'=>true,'planId'=>$plan['id'],'stepId'=>$next['id'],'operation'=>$operation,'label'=>$next['label'],'target'=>$target===null?null:['kind'=>$kind,'id'=>$target],'proofResources'=>$resources];
    }
    public static function dependencyTarget(array $plan,array $step,string $kind): ?int {
        $completed=[];foreach($plan['steps'] as $item)if($item['status']==='completed')$completed[$item['id']]=$item;
        $ids=[];$walk=$step['dependsOn'];$seen=[];
        while($walk){$id=array_pop($walk);if(isset($seen[$id]))continue;$seen[$id]=true;$dependency=$completed[$id]??null;if(!$dependency)return null;
            if(($dependency['result']['kind']??null)===$kind&&is_int($dependency['result']['id']??null))$ids[$dependency['result']['id']]=true;
            $walk=array_merge($walk,$dependency['dependsOn']);
        }
        return count($ids)===1?(int)array_key_first($ids):null;
    }
    public static function invalid() { return new \WP_Error('tabella_continue', __('This plan step cannot continue yet. Review the latest draft or describe the next change in chat.', 'wpdatatables'), ['status'=>409]); }
    /** Reject unrelated model proposals before any preparation adapter can run. */
    public static function validate(array $result, array $next) {
        foreach (['plan','executionPlan','status','stepId','planId','result','operation','resourceId'] as $key) if(array_key_exists($key,$result))return self::invalid();
        $field=['create_table'=>'table','create_chart'=>'chart','edit_table_settings'=>'edit','edit_simple_cells'=>'edit','edit_chart'=>'edit','bulk_numeric'=>'bulk'][$next['operation']]??null;
        foreach(['table','chart','edit','bulk','sourceUrl','sourceTitle'] as $key)if($key!==$field&&!empty($result[$key]))return self::invalid();
        if (!$field || empty($result[$field])) return false; // A clarification retains the saved terminal result.
        $proposal=$result[$field];if(!is_array($proposal))return self::invalid();$target=$next['target']['id']??null;
        if ($field==='edit') {
            $kind=$proposal['kind']??'settings';$expected=['edit_table_settings'=>'settings','edit_simple_cells'=>'simple','edit_chart'=>'chart'][$next['operation']];
            if(($proposal['id']??null)!==$target||$kind!==$expected)return self::invalid();
        }
        if ($field==='chart'&&($proposal['tableId']??null)!==$target)return self::invalid();
        if ($field==='bulk'&&($proposal['tableIds']??null)!==[$target])return self::invalid();
        return true;
    }
    public static function workingDraft(array $draft): array {
        foreach(['table','tableId','editorUrl','editorUndo','chart','chartId','source','bulk','edit','research','_executionBinding'] as $key)unset($draft[$key]);
        $draft['state']='';return $draft;
    }
}
