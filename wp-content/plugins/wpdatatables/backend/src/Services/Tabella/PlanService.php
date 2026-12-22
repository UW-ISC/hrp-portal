<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');

/** Progress over existing foreground adapters, never an operation executor. */
final class PlanService
{
    public static function normalize($input) {
        if (!is_array($input) || array_keys($input) !== ($input ? range(0,count($input)-1) : []) || count($input)>6) return self::invalid();
        $steps=[];
        foreach ($input as $index=>$item) {
            if (is_string($item)) $item=['label'=>$item,'operation'=>'guidance'];
            if (!is_array($item) || array_diff(array_keys($item),['label','operation','resourceId','dependsOn']) || !is_string($item['label']??null) || strlen($item['label'])>1000 || !in_array($item['operation']??null,Edition::planOperations(),true)) return self::invalid();
            $label=sanitize_text_field($item['label']); if ($label==='') return self::invalid();
            $step=['label'=>$label,'operation'=>$item['operation'],'dependsOn'=>[]];
            if (isset($item['resourceId'])) {
                if (!is_int($item['resourceId']) || $item['resourceId']<1) return self::invalid();
                $step['resourceId']=$item['resourceId'];
            }
            if (in_array($item['operation'],['inspect_table','inspect_chart'],true) && !isset($step['resourceId']) && empty($item['dependsOn'])) return self::invalid();
            $dependencies=$item['dependsOn']??[];
            if (!is_array($dependencies) || count($dependencies)>$index) return self::invalid();
            foreach ($dependencies as $dependency) {
                // Earlier indices only: no unknown references, forward dependencies or cycles.
                if (!is_int($dependency) || $dependency<0 || $dependency >= $index || in_array($dependency,$step['dependsOn'],true)) return self::invalid();
                $step['dependsOn'][]=$dependency;
            }
            $steps[]=$step;
        }
        return $steps;
    }
    private static function invalid() { return new \WP_Error('tabella_plan', __('The proposed checklist is invalid. Your current draft is still available.', 'wpdatatables'), ['status'=>502]); }
    private static function context(): string {
        return get_current_blog_id().':'.get_current_user_id().':'.DraftService::context();
    }
    /** Explicit replacement starts a generation; omission preserves server IDs and outcomes. */
    public static function replace(array &$draft, array $steps): void {
        $draft['plan']=array_column($steps,'label');
        unset($draft['executionPlan'],$draft['_executionBinding']);
        if (!$steps) return;
        $ids=[];foreach ($steps as $unused) $ids[]=wp_generate_uuid4();
        foreach ($steps as $index=>&$step) {
            $step['id']=$ids[$index];$step['status']='pending';
            $step['dependsOn']=array_map(static function($i)use($ids){return $ids[$i];},$step['dependsOn']);
        }unset($step);
        $draft['executionPlan']=['version'=>1,'id'=>wp_generate_uuid4(),'context'=>self::context(),'revision'=>$draft['revision']??'','steps'=>$steps];
    }
    private static function ready(array $plan, array $step): bool {
        foreach ($step['dependsOn'] as $id) {
            $found=false;foreach ($plan['steps'] as $other) if ($other['id']===$id && $other['status']==='completed') $found=true;
            if (!$found) return false;
        }
        return true;
    }
    /** Current validated proposal identity; never infer completion from a draft state alone. */
    private static function proposal(array $draft): ?array {
        switch ($draft['state']??'') {
            case 'preview': $operation='create_table';$data=$draft['table']??null;$id=null;break;
            case 'chart_preview': $operation='create_chart';$data=$draft['chart']??null;$id=$data['tableId']??null;break;
            case 'source_preview': $operation='create_source';$data=$draft['source']??null;$id=null;break;
            case 'bulk_preview': $operation='bulk_numeric';$data=$draft['bulk']??null;$ids=array_values(array_unique(array_column($data['items']??[],'tableId')));$id=count($ids)===1?$ids[0]:null;break;
            case 'edit_preview':
                $data=$draft['edit']??null;$id=$data['id']??null;
                $operation=($data['kind']??'')==='simple'?'edit_simple_cells':(($data['kind']??'')==='chart'?'edit_chart':'edit_table_settings');break;
            default: return null;
        }
        if (!is_array($data)) return null;
        return ['operation'=>$operation,'resourceId'=>$id,'proposalHash'=>hash('sha256',wp_json_encode($data))];
    }
    /** Rebind the same pending review after a validated direct edit or mapping revision. */
    public static function sync(array &$draft): void {
        if (empty($draft['executionPlan'])) return;
        $plan=&$draft['executionPlan'];
        if (($plan['context']??'')!==self::context()) { unset($draft['executionPlan'],$draft['_executionBinding']); return; }
        $plan['revision']=$draft['revision']??'';
        if (($draft['state']??'')==='needs_review') {
            foreach ($plan['steps'] as &$step) if ($step['status']==='awaiting_review') { $step['status']='blocked';$step['reason']='needs_review'; }unset($step);
            unset($draft['_executionBinding']);return;
        }
        if (($draft['state']??'')==='applying') return;
        $proposal=self::proposal($draft);
        unset($draft['_executionBinding']);
        foreach ($plan['steps'] as &$step) if ($step['status']==='awaiting_review') $step['status']='pending';unset($step);
        if (!$proposal) return;
        foreach ($plan['steps'] as &$step) {
            if ($step['status']!=='pending' || $step['operation']!==$proposal['operation'] || (isset($step['resourceId']) && $step['resourceId']!==$proposal['resourceId']) || !self::ready($plan,$step)) continue;
            $step['status']='awaiting_review';
            $draft['_executionBinding']=$proposal+['stepId'=>$step['id'],'planId'=>$plan['id'],'revision'=>$plan['revision'],'context'=>$plan['context']];
            break;
        }unset($step);
    }
    /** Read outcomes are observed by this request; labels/model claims are never evidence. */
    public static function reads(array &$draft, array $results): void {
        if (empty($draft['executionPlan'])) return;
        $plan=&$draft['executionPlan'];
        foreach ($results as $result) {
            if (empty($result['success'])) continue;
            foreach ($plan['steps'] as &$step) {
                if ($step['status']!=='pending' || $step['operation']!==$result['operation'] || !self::ready($plan,$step)) continue;
                $target=$step['resourceId']??null;
                if($target===null&&in_array($step['operation'],['inspect_table','inspect_chart'],true))$target=ContinuationService::dependencyTarget($plan,$step,$step['operation']==='inspect_chart'?'chart':'table');
                if(in_array($step['operation'],['inspect_table','inspect_chart'],true)&&($target===null||$target!==($result['resourceId']??null)))continue;
                if ($target!==null && $target!==($result['resourceId']??null)) continue;
                $step['status']='completed';
                if (isset($result['resourceId'])) $step['result']=['kind'=>$result['operation']==='inspect_chart'?'chart':'table','id'=>$result['resourceId']];
                break;
            }unset($step);
        }
    }
    /** Called only after the existing adapter reports a confirmed successful native result. */
    public static function complete(array &$draft, string $operation, array $result, $revision): void {
        $binding=$draft['_executionBinding']??[];$plan=$draft['executionPlan']??[];
        if (!$binding || ($binding['revision']??null)!==$revision || ($draft['revision']??null)!==$revision || ($binding['context']??'')!==self::context() || ($binding['planId']??null)!==($plan['id']??null) || ($plan['revision']??null)!==$revision || ($binding['operation']??null)!==$operation) return;
        // Applying states keep the original reviewed payload, so compare its exact bytes again.
        $check=$draft;$check['state']=['create_table'=>'preview','create_chart'=>'chart_preview','create_source'=>'source_preview','bulk_numeric'=>'bulk_preview'][$operation]??'edit_preview';
        $proposal=self::proposal($check);
        if (!$proposal || !hash_equals($binding['proposalHash'],$proposal['proposalHash'])) return;
        if ($operation==='bulk_numeric') { if (($result['kind']??'')!=='bulk' || !is_int($result['count']??null) || $result['count']<1) return; }
        else {
            $kind=in_array($operation,['create_chart','edit_chart'],true)?'chart':'table';
            if (($result['kind']??'')!==$kind || !is_int($result['id']??null) || $result['id']<1 || (in_array($operation,['edit_table_settings','edit_simple_cells','edit_chart'],true) && $proposal['resourceId']!==$result['id'])) return;
        }
        foreach ($draft['executionPlan']['steps'] as &$step) {
            if ($step['id']!==$binding['stepId'] || $step['status']!=='awaiting_review') continue;
            $step['status']='completed';$step['result']=$result;break;
        }unset($step);
        unset($draft['_executionBinding']);
    }
    /** Private review fingerprints never enter a response or provider payload. */
    public static function publicDraft(array $draft): array {
        unset($draft['_executionBinding'],$draft['continuation'],$draft['researchFlow']);
        if (isset($draft['rowReview'])) { if (is_array($draft['rowReview']) && Edition::supports('row_edit')) $draft['rowReview']=RowEditService::publicReview($draft['rowReview']); else unset($draft['rowReview']); }
        $next=ContinuationService::candidate($draft);
        if($next)$draft['continuation']=array_intersect_key($next,array_flip(['available','planId','stepId','operation','label']));
        return $draft;
    }
}
