<?php
namespace WPDataTables\Routes\Tabella;

use WPDataTables\Services\Tabella\ConnectionService;
use WPDataTables\Services\Tabella\Edition;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') or die('Access denied.');

final class Setup
{
    /** Routes of operations the edition does not ship are never registered. */
    public static function register(): void
    {
        $creates = Edition::supports('manual_tables') || Edition::supports('simple_tables');
        $permission = static function (WP_REST_Request $request) {
            return \WPDataTables\Services\Tabella\Access::canUse()
                && wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')
                && \WPDataTables\Services\Tabella\DraftService::setContext((string)$request->get_header('X-WDT-Context'));
        };
        register_rest_route('wpdatatables/v1', '/tabella/connection', [
            'methods' => 'GET', 'permission_callback' => $permission,
            'callback' => static function () {
                return new WP_REST_Response((new ConnectionService())->status(), 200, ['Cache-Control' => 'no-store']);
            },
        ]);
        if (Edition::supports('forms')) register_rest_route('wpdatatables/v1', '/tabella/forms', [
            'methods'=>'GET', 'permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) {
                if (!current_user_can('manage_options')) return new \WP_Error('tabella_forbidden', __('You cannot access these forms.', 'wpdatatables'), ['status'=>403]);
                $type=$request->get_param('type');$id=$request->get_param('id');
                $result=$type===null?\WPDataTables\Services\Tabella\FormSourceService::catalog():\WPDataTables\Services\Tabella\FormSourceService::fields(is_string($type)?$type:'',absint($id));
                return is_wp_error($result)?$result:new WP_REST_Response($result,200,['Cache-Control'=>'no-store']);
            },
        ]);
        if (Edition::supports('live_appearance') || Edition::supports('live_simple')) register_rest_route('wpdatatables/v1', '/tabella/live-appearance', [
            'methods' => 'POST', 'permission_callback' => $permission,
            'callback' => static function (WP_REST_Request $request) {
                if (strlen($request->get_body()) > 100000) return new \WP_Error('tabella_size', __('That editor snapshot is too large.', 'wpdatatables'), ['status'=>413]);
                $input=$request->get_json_params();
                $simple=is_array($input) && ($input['kind']??'')==='simple';
                if (!Edition::supports($simple ? 'live_simple' : 'live_appearance')) return new \WP_Error('tabella_edition', __('That change is not available with Tabella AI in this edition. Nothing was changed.', 'wpdatatables'), ['status'=>400]);
                $service=$simple ? new \WPDataTables\Services\Tabella\LiveSimpleService() : new \WPDataTables\Services\Tabella\LiveAppearanceService();
                $result = $service->prepare($input);
                return is_wp_error($result) ? $result : new WP_REST_Response($result, 200, ['Cache-Control'=>'no-store']);
            },
        ]);
        if (Edition::supports('row_edit')) register_rest_route('wpdatatables/v1', '/tabella/rows-apply', [
            'methods'=>'POST','permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) {
                $input=$request->get_json_params();
                if (!is_array($input) || !is_int($input['table_id']??null) || $input['table_id']<1 || !is_string($input['token']??null) || (isset($input['confirm_deletes']) && !is_int($input['confirm_deletes'])) || strlen($request->get_body())>1000) return new \WP_Error('tabella_rows',__('Invalid row review.','wpdatatables'),['status'=>400]);
                $result=\WPDataTables\Services\Tabella\RowEditService::apply($input['token'],$input['table_id'],$input['confirm_deletes']??0);
                return is_wp_error($result)?$result:new WP_REST_Response($result,200,['Cache-Control'=>'no-store']);
            },
        ]);
        if (Edition::supports('row_edit')) register_rest_route('wpdatatables/v1', '/tabella/rows-discard', [
            'methods'=>'POST','permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) {
                $input=$request->get_json_params();
                if (!is_array($input) || !is_int($input['table_id']??null) || $input['table_id']<1 || !is_string($input['token']??null) || strlen($request->get_body())>1000) return new \WP_Error('tabella_rows',__('Invalid row review.','wpdatatables'),['status'=>400]);
                $result=\WPDataTables\Services\Tabella\RowEditService::discard($input['token'],$input['table_id']);
                return is_wp_error($result)?$result:new WP_REST_Response($result,200,['Cache-Control'=>'no-store']);
            },
        ]);
        register_rest_route('wpdatatables/v1', '/tabella/chat', [
            'methods' => 'POST', 'permission_callback' => $permission,
            'callback' => static function (WP_REST_Request $request) {
                $revision = $request->get_param('revision');
                if ($revision !== null && !is_string($revision)) return new \WP_Error('tabella_revision', __('Invalid draft revision.', 'wpdatatables'), ['status'=>400]);
                $model = $request->get_param('model');
                if ($model !== null && !is_string($model)) return new \WP_Error('tabella_model', __('Invalid model selection.', 'wpdatatables'), ['status'=>400]);
                $result = (new \WPDataTables\Services\Tabella\ConversationService())->reply($request->get_param('messages'), (string) $model, (string) $request->get_param('revision'), $request->get_param('context'));
                if (is_wp_error($result)) return $result;
                (new \WPDataTables\Services\Ai\AiUsageService())->record(\WPDataTables\Services\Ai\AiUsageService::TABELLA_CHAT);
                return new WP_REST_Response($result, 200, ['Cache-Control'=>'no-store']);
            },
        ]);
        register_rest_route('wpdatatables/v1', '/tabella/continue', [
            'methods'=>'POST', 'permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) {
                $input=$request->get_json_params();
                if(!is_array($input)||array_diff(array_keys($input),['revision','planId','stepId','model']))return \WPDataTables\Services\Tabella\ContinuationService::invalid();
                foreach(['revision','planId','stepId'] as $key)if(!is_string($input[$key]??null)||strlen($input[$key])>100)return \WPDataTables\Services\Tabella\ContinuationService::invalid();
                if(isset($input['model'])&&(!is_string($input['model'])||strlen($input['model'])>200))return \WPDataTables\Services\Tabella\ContinuationService::invalid();
                $result=(new \WPDataTables\Services\Tabella\ConversationService())->continuePlan($input['revision'],$input['planId'],$input['stepId'],$input['model']??'');
                return is_wp_error($result)?$result:new WP_REST_Response($result,200,['Cache-Control'=>'no-store']);
            },
        ]);
        register_rest_route('wpdatatables/v1', '/tabella/draft', [
            'methods'=>'GET', 'permission_callback'=>$permission,
            'callback'=>static function () { return new WP_REST_Response(['draft'=>\WPDataTables\Services\Tabella\PlanService::publicDraft(\WPDataTables\Services\Tabella\DraftService::get())], 200, ['Cache-Control'=>'no-store']); },
        ]);
        if (Edition::supports('chart_create')) register_rest_route('wpdatatables/v1', '/tabella/chart-preview', [
            'methods'=>'POST', 'permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) {
                $result=\WPDataTables\Services\Tabella\ChartCreationService::preview($request->get_param('revision'));
                return is_wp_error($result)?$result:new WP_REST_Response($result,200,['Cache-Control'=>'no-store']);
            },
        ]);
        if (Edition::supports('chart_create')) register_rest_route('wpdatatables/v1', '/tabella/chart-apply', [
            'methods'=>'POST', 'permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) {
                $result=\WPDataTables\Services\Tabella\ChartCreationService::apply($request->get_param('revision'));
                return is_wp_error($result) ? $result : new WP_REST_Response($result,200,['Cache-Control'=>'no-store']);
            },
        ]);
        foreach ($creates ? ['apply','reset'] : ['reset'] as $operation) register_rest_route('wpdatatables/v1', '/tabella/' . $operation, [
            'methods'=>'POST', 'permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) use ($operation) {
                $revision = $request->get_param('revision');
                if (!is_string($revision)) return new \WP_Error('tabella_revision', __('Invalid draft revision.', 'wpdatatables'), ['status'=>400]);
                $result = \WPDataTables\Services\Tabella\DraftService::$operation($revision);
                return is_wp_error($result) ? $result : new WP_REST_Response($result, 200, ['Cache-Control'=>'no-store']);
            },
        ]);
        if ($creates) foreach (['editor-change','editor-undo','editor-preview'] as $operation) register_rest_route('wpdatatables/v1', '/tabella/' . $operation, [
            'methods'=>'POST', 'permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) use ($operation) {
                if (strlen($request->get_body()) > 80000) return new \WP_Error('tabella_size', __('That draft is too large.', 'wpdatatables'), ['status'=>413]);
                $revision = $request->get_param('revision');
                if (!is_string($revision)) return \WPDataTables\Services\Tabella\DraftService::conflict();
                $service = \WPDataTables\Services\Tabella\EditorService::class;
                $result = $operation === 'editor-preview' ? $service::preview($revision) : $service::change($revision, $request->get_param('table'), $operation === 'editor-undo');
                return is_wp_error($result) ? $result : new WP_REST_Response($result, 200, ['Cache-Control'=>'no-store']);
            },
        ]);
        if (Edition::supports('settings_edit') || Edition::supports('simple_edit') || Edition::supports('chart_edit')) register_rest_route('wpdatatables/v1', '/tabella/edit-apply', [
            'methods'=>'POST', 'permission_callback'=>$permission,
            'callback'=>static function (WP_REST_Request $request) {
                $kind=\WPDataTables\Services\Tabella\DraftService::get()['edit']['kind'] ?? 'settings';
                if (!Edition::supports(['simple'=>'simple_edit','chart'=>'chart_edit'][$kind] ?? 'settings_edit')) return new \WP_Error('tabella_edition', __('That change is not available with Tabella AI in this edition. Nothing was changed.', 'wpdatatables'), ['status'=>400]);
                $service=['simple'=>\WPDataTables\Services\Tabella\SimpleEditService::class,'chart'=>\WPDataTables\Services\Tabella\ChartEditService::class][$kind] ?? \WPDataTables\Services\Tabella\SettingsEditService::class;
                $result=$service::apply($request->get_param('revision'));
                return is_wp_error($result) ? $result : new WP_REST_Response($result, 200, ['Cache-Control'=>'no-store']);
            },
        ]);
        $operations = array_merge(Edition::supports('sources') ? ['source-prepare','source-apply'] : [], Edition::supports('source_import') ? ['source-map'] : [], Edition::supports('bulk_numeric') ? ['bulk-apply'] : []);
        foreach ($operations as $operation) register_rest_route('wpdatatables/v1','/tabella/'.$operation,[
            'methods'=>'POST','permission_callback'=>$permission,
            'callback'=>static function(WP_REST_Request $request) use($operation) {
                if(strlen($request->get_body())>($operation==='source-map'?64000:12000))return new \WP_Error('tabella_size',__('That request is too large.','wpdatatables'),['status'=>413]);
                $revision=$request->get_param('revision');
                if(!is_string($revision))return \WPDataTables\Services\Tabella\DraftService::conflict();
                if($operation==='source-prepare')$result=\WPDataTables\Services\Tabella\SourceService::prepare($request->get_param('source'),$revision);
                elseif($operation==='source-map')$result=\WPDataTables\Services\Tabella\SourceService::map($revision,$request->get_param('mapping'));
                elseif($operation==='source-apply')$result=\WPDataTables\Services\Tabella\SourceService::apply($revision,$request->get_param('mode'));
                else $result=\WPDataTables\Services\Tabella\BulkEditService::apply($revision);
                return is_wp_error($result)?$result:new WP_REST_Response($result,200,['Cache-Control'=>'no-store']);
            }
        ]);
        register_rest_route('wpdatatables/v1', '/tabella/test', [
            'methods' => 'POST', 'permission_callback' => $permission,
            'args' => ['model' => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field']],
            'callback' => static function (WP_REST_Request $request) {
                $result = (new ConnectionService())->test((string) $request->get_param('model'));
                return is_wp_error($result) ? $result : new WP_REST_Response($result, 200, ['Cache-Control' => 'no-store']);
            },
        ]);
    }
}
