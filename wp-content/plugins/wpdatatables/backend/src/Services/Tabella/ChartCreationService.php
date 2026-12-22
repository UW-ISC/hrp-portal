<?php
namespace WPDataTables\Services\Tabella;
use WP_Error;
defined('ABSPATH') or die('Access denied.');

/** Reviewed chart creation using the established table constructor and chart ability. */
final class ChartCreationService {
    public static function supported(): bool {
        return Access::canUse() && Edition::supports('chart_create') && Edition::permissions()->canCreateCharts();
    }
    /** $stored: the input is this user's saved draft, not a model proposal. */
    public static function prepare($input, $table = null, bool $stored = false) {
        if (!self::supported()) return new WP_Error('tabella_chart_access', __('You cannot create charts with this account.', 'wpdatatables'), ['status'=>403]);
        if (!is_array($input) || !is_string($input['title'] ?? null) || !trim($input['title']) || strlen($input['title']) > 200 || !in_array($input['type'] ?? '', ['line','column','bar','pie'], true)) return self::invalid();
        $engine=$input['engine']??'chartjs';
        if(!in_array($engine,Edition::chartEngines(),true))return self::invalid();
        $chart = ['title'=>sanitize_text_field($input['title']), 'type'=>$input['type'], 'engine'=>$engine];
        if ($table !== null) {
            if (!DraftService::supported()) return self::invalid();
            if (is_array($table) && ($table['kind'] ?? '') === 'wp_posts_count' && !Edition::supports('posts_tables')) return self::invalid();
            if (is_array($table) && ($table['kind'] ?? '') === 'wp_posts_count') {
                // Counted here, never taken from the model; the draft then holds an ordinary table.
                $counted = $stored ? self::invalid() : PostsTableService::counts($table);
                if (is_wp_error($counted)) return $counted;
                $table = $counted['table']; $chart['snapshot'] = $counted['snapshot'];
                $input['columns'] = array_column($table['columns'], 'name');
            } elseif ($stored && is_array($input['snapshot'] ?? null)) $chart['snapshot'] = $input['snapshot'];
            $table = DraftService::validate($table);
            if (is_wp_error($table)) return $table;
            if (($table['kind'] ?? '') === 'simple') return self::invalid();
            $chart['table'] = $table;
            if (($table['kind'] ?? '') === 'wp_posts') {
                // A live posts source is charted by its field keys; labels are for the review only.
                $available = $table['fields'];
                $types = array_combine($table['fields'], array_column($table['columns'], 'type'));
                $labels = array_combine($table['fields'], array_column($table['columns'], 'name'));
                $numeric = array_keys(array_filter($types, static function ($type) { return $type !== 'string'; }));
                $picked = is_array($input['columns'] ?? null) ? array_filter($input['columns'], 'is_string') : [];
                if (!$numeric || array_diff(array_slice(array_values($picked), 1), $numeric) || count($picked) < 2) {
                    $offer = array_values(array_filter(array_keys(PostsTableService::fields($table['postType'])), static function ($field) use ($table) { return PostsTableService::numeric($table['postType'], $field); }));
                    /* translators: %s: list of numeric column keys */
                    return new WP_Error('tabella_chart_invalid', sprintf(__('A chart over a live posts table needs a label column first and then numeric columns that are part of the table. Numeric columns for this content type: %s.', 'wpdatatables'), $offer ? implode(', ', $offer) : __('none', 'wpdatatables')), ['status'=>400]);
                }
            } else {
                $available = array_column($table['columns'], 'name');
                $types = array_column($table['columns'], 'type', 'name');
            }
        } else {
            if (!is_int($input['tableId'] ?? null) || $input['tableId'] < 1) return self::invalid();
            $source = (new ReadTools())->run(['name'=>'inspect_table','input'=>['id'=>$input['tableId']]]);
            if (isset($source['error']) || ($source['type'] ?? '') === 'simple') return self::invalid();
            $chart['tableId'] = $input['tableId']; $chart['sourceTitle'] = $source['title'];
            $chart['sourceHash'] = hash('sha256', wp_json_encode($source));
            $available = array_column($source['columns'], 'key');
            $types = array_column($source['columns'], 'type', 'key');
        }
        $columns = $input['columns'] ?? null;
        if (!is_array($columns) || count($columns)<2 || count($columns)>12 || count(array_unique($columns, SORT_REGULAR))!==count($columns)) return self::invalid();
        foreach ($columns as $column) if (!is_string($column) || !in_array($column, $available, true)) return self::invalid();
        if ($chart['type']==='pie' && count($columns)!==2) return self::invalid();
        foreach (array_slice(array_values($columns),1) as $column) if (!in_array($types[$column] ?? '', ['int','float'], true)) return self::invalid();
        $chart['columns'] = array_values($columns);
        if (isset($labels)) $chart['columnLabels'] = array_map(static function ($key) use ($labels) { return $labels[$key]; }, $chart['columns']);
        return $chart;
    }
    private static function nativeType(array $chart): string {
        return $chart['engine'].'_'.($chart['engine']==='highcharts' && in_array($chart['type'],['bar','column'],true)?'basic_'.$chart['type']:$chart['type']).'_chart';
    }
    /** Read-only native source rendering. The sample goes to the browser, never to the model. */
    public static function preview($revision) {
        if(!self::supported())return self::invalid();
        $draft=DraftService::get();
        if(!is_string($revision)||($draft['revision']??'')!==$revision||!in_array($draft['state']??'',['chart_preview','chart_created'],true))return DraftService::conflict();
        $chart=self::prepare($draft['chart']??null,$draft['chart']['table']??null,true);
        if(is_wp_error($chart))return $chart;
        if(($chart['table']['kind']??'')==='wp_posts')return ['table'=>['columns'=>array_map(static function($key){return ['name'=>$key];},$chart['table']['fields']),'rows'=>$chart['table']['rows']],'sampled'=>$chart['table']['total']>count($chart['table']['rows']),'live'=>true];
        if(isset($chart['table']))return ['table'=>$chart['table'],'sampled'=>false];
        $permissions=Edition::permissions();
        if(!$permissions->canViewTable($chart['tableId'])&&!$permissions->canEditTable($chart['tableId']))return self::invalid();
        if(!hash_equals($chart['sourceHash'],$draft['chart']['sourceHash']??''))return DraftService::conflict();
        try {
            $runtime=\WPDataChart::build(['title'=>$chart['title'],'engine'=>'chartjs','type'=>'chartjs_'.$chart['type'].'_chart','wpdatatable_id'=>$chart['tableId'],'selected_columns'=>$chart['columns'],'range_type'=>'all_rows','follow_filtering'=>false]);
            $runtime->prepareSeriesData(); $runtime->prepareData();
            $data=$runtime->getRenderData(); $rows=$data['rows']??[];
            $sample=[];
            foreach(array_slice($rows,0,100) as $row){$safe=[];foreach($row as $cell)$safe[]=$cell===null?null:(is_scalar($cell)?wp_strip_all_tags((string)$cell):'');$sample[]=$safe;}
            return ['table'=>['columns'=>array_map(static function($key){return ['name'=>$key];},$chart['columns']),'rows'=>$sample],'sampled'=>count($rows)>100];
        }catch(\Throwable $error){return new WP_Error('tabella_chart_preview',__('The chart preview could not load. Your draft is safe; try again or open the native editor.', 'wpdatatables'),['status'=>400]);}
    }
    private static function invalid() { return new WP_Error('tabella_chart_invalid', __('Choose a chart title, a supported chart type and at least two valid source columns.', 'wpdatatables'), ['status'=>400]); }
    public static function apply($revision) {
        if (!self::supported()) return self::invalid();
        if (!DraftService::lock()) return DraftService::conflict();
        try {
            $draft = DraftService::get();
            if (!is_string($revision) || ($draft['revision'] ?? '') !== $revision) return DraftService::conflict();
            if (($draft['state'] ?? '') === 'chart_created') return ['draft'=>PlanService::publicDraft($draft)];
            if (($draft['state'] ?? '') !== 'chart_preview') return DraftService::conflict();
            $chart = self::prepare($draft['chart'] ?? null, $draft['chart']['table'] ?? null, true);
            if (is_wp_error($chart)) return $chart;
            if (!empty($chart['sourceHash']) && !hash_equals($chart['sourceHash'], $draft['chart']['sourceHash'] ?? '')) return DraftService::conflict();
            if (!DraftService::ownsLock()) return DraftService::conflict();
            $draft['state']='applying'; $draft['updated']=time(); PlanService::sync($draft);DraftService::save($draft);
            if (!empty($chart['table'])) {
                $chart['tableId']=DraftService::createReviewedTable($chart['table'], isset($chart['snapshot']) ? PostsTableService::snapshotDescription($chart['snapshot']) : (Edition::supports('public_research') ? PublicResearchService::description($draft['research']??[]) : ''));
                if (!DraftService::ownsLock()) return DraftService::conflict();
                $draft['tableId']=$chart['tableId']; PlanService::sync($draft);DraftService::save($draft);
                if (($chart['table']['kind']??'')==='wp_posts') $chart['columns']=array_map([PostsTableService::class,'header'],$chart['columns']);
                else {
                    $source=(new ReadTools())->run(['name'=>'inspect_table','input'=>['id'=>$chart['tableId']]]);
                    $keys=[];
                    foreach ($chart['columns'] as $label) {
                        $matches=array_values(array_filter($source['columns'] ?? [], static function($column) use ($label) {return $column['label']===$label;}));
                        if(count($matches)!==1)throw new \RuntimeException('Column mapping unavailable');
                        $keys[]=$matches[0]['key'];
                    }
                    $chart['columns']=$keys;
                }
            }
            if (!DraftService::ownsLock()) return DraftService::conflict();
            require_once Edition::abilityFile('chart-save-mcp');
            require_once Edition::abilityFile('create-chart');
            $result=wdtmcp_execute_create_chart(['title'=>$chart['title'],'engine'=>$chart['engine'],'type'=>self::nativeType($chart),'wpdatatable_id'=>$chart['tableId'],'selected_columns'=>$chart['columns']]);
            if (is_wp_error($result)) throw new \RuntimeException('Chart creation failed');
            PlanService::complete($draft,'create_chart',['kind'=>'chart','id'=>(int)$result['chart_id']],$revision);
            $draft['chartId']=(int)$result['chart_id']; $draft['state']='chart_created';
            $draft['editorUrl']=admin_url('admin.php?page=wpdatatables-chart-wizard&chart_id='.$draft['chartId'].'&engine='.rawurlencode($chart['engine']).'&wdt_ui=preview');
            if(!DraftService::ownsLock())return DraftService::conflict();
            PlanService::sync($draft);DraftService::save($draft); return ['draft'=>PlanService::publicDraft($draft)];
        } catch (\Throwable $error) {
            if(isset($draft) && DraftService::ownsLock()) { $draft['state']='needs_review'; try { PlanService::sync($draft);DraftService::save($draft); } catch (\Throwable $ignored) {} }
            return new WP_Error('tabella_chart_failed', __('Creation did not finish cleanly. Check Browse Tables and Browse Charts before trying again; a source table or chart may already exist.', 'wpdatatables'), ['status'=>500]);
        } finally { DraftService::unlock(); }
    }
}
