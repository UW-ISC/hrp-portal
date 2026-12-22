<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/** Native form metadata/reader adapter. Never edits integration-owned submissions. */
final class FormSourceService
{
    public static function supported(string $type): bool {
        if (!current_user_can('manage_options') || !SourceService::supported()) return false;
        if ($type === 'ivyforms') return class_exists('IvyForms\\Services\\API\\IvyFormsAPI')
            && has_action('wpdatatables_generate_ivyforms')
            && \IvyForms\Services\API\IvyFormsAPI::isPluginActive()
            && \IvyForms\Services\API\IvyFormsAPI::isIntegrationEnabled('wpdatatables');
        return $type === 'forminator' && class_exists('Forminator_API') && has_action('wpdatatables_generate_forminator');
    }
    public static function catalog(): array {
        $items=[];
        foreach (['ivyforms','forminator'] as $type) {
            if (!self::supported($type)) continue;
            $forms=$type==='ivyforms'?\IvyForms\Services\API\IvyFormsAPI::getFormsWithIntegrationEnabled('wpdatatables'):\Forminator_API::get_forms(null,1,101,'publish');
            if (is_wp_error($forms)) continue;
            foreach (array_slice((array)$forms,0,100) as $form) {
                $id=(int)($type==='ivyforms'?$form->getId():$form->id);
                if($type==='forminator' && get_post_status($id)!=='publish')continue;
                $title=$type==='ivyforms'?$form->getName():($form->settings['formName']??get_the_title($id));
                $items[]=['type'=>$type,'formId'=>$id,'title'=>sanitize_text_field($title)];
            }
        }
        return ['forms'=>$items,'limitPerProvider'=>100];
    }
    public static function fields(string $type,int $id) {
        if (!self::supported($type)) return self::error();
        // Match the native constructor's admin access and enabled-form restrictions.
        if ($type==='ivyforms') {
            $ok=\IvyForms\Services\API\IvyFormsAPI::isIntegrationEnabledForForm($id,'wpdatatables');
            if (is_wp_error($ok)||!$ok) return self::error();
            $fields=\IvyForms\Services\API\IvyFormsAPI::getFields($id);
        } else {
            if (get_post_type($id)!=='forminator_forms'||get_post_status($id)!=='publish') return self::error();
            $fields=\Forminator_API::get_form_fields($id);
        }
        if(is_wp_error($fields))return self::error();
        $result=[];
        foreach((array)$fields as $field) {
            $data=$type==='ivyforms'?$field->toArray():$field->to_array();
            $key=$type==='ivyforms'?(string)$field->getId():(string)$field->slug;
            $fieldType=$type==='ivyforms'?$field->getType():($data['type']??'');
            // Compound, upload, payment and secret fields stay in the native constructor.
            if(!in_array($fieldType,['text','textarea','number','email','url','phone'],true))continue;
            $result[]=['id'=>$key,'label'=>sanitize_text_field($data['label']??$data['field_label']??$key),'type'=>$fieldType];
        }
        return ['fields'=>array_slice($result,0,100)];
    }
    public static function open(array $source) {
        $type=$source['type']??'';$id=$source['formId']??0;$selected=$source['fieldIds']??[];
        if(!is_string($type)||!is_int($id)||$id<1||!is_array($selected)||!count($selected)||count($selected)>20)return self::error();
        $fields=self::fields($type,$id);if(is_wp_error($fields))return $fields;
        $allowed=array_column($fields['fields'],'id');
        foreach($selected as $key)if(!is_string($key)||!in_array($key,$allowed,true))return self::error();
        if(count(array_unique($selected))!==count($selected))return self::error();
        $config=$type==='ivyforms'?['formId'=>$id,'fieldIds'=>$selected,'selectedFieldIds'=>$selected]
            :['formId'=>$id,'formType'=>'forminator_forms','formHasLeads'=>false,'formChartType'=>'','fieldIds'=>$selected];
        $parsed=\WDTConfigController::tryCreateTable($type,wp_json_encode($config),'');
        if(!empty($parsed->error)||empty($parsed->table))return new \WP_Error('tabella_form_empty',__('This form has no readable submissions for these fields. Submit a test entry or use the native constructor.','wpdatatables'),['status'=>400]);
        $rows=$parsed->table->getDataRows();
        if(count($rows)>2000)return new \WP_Error('tabella_form_size',__('Use the native constructor for forms with more than 2,000 submissions.','wpdatatables'),['status'=>400]);
        return ['form'=>true,'temporary'=>false,'url'=>'','type'=>$type,'bytes'=>0,'config'=>$config,'parsed'=>$parsed,
            'hash'=>hash('sha256',wp_json_encode([$config,$fields,$rows]))];
    }
    public static function create(array $source,array $file) {
        if(!self::supported($source['type']))return self::error();
        // Same config/column persistence used by each integration's native save controller.
        $table=Edition::defaultSourceTableConfig();$table->title=$source['title'];$table->table_type=$source['type'];
        $table->content=wp_json_encode($file['config']);$table->columns=[];
        $table=\WDTConfigController::sanitizeTableConfig($table);
        // The Forminator add-on reads its optional entry filters from $_POST while a table is saved; this table has none.
        $noFilters=$source['type']==='forminator'&&!isset($_POST['forminator']);
        if($noFilters)$_POST['forminator']='{}';
        \WDTConfigController::saveTableToDB($table);
        if($noFilters)unset($_POST['forminator']);
        global $wpdb;$id=(int)($table->id??$wpdb->insert_id);
        if(!$id||$wpdb->last_error)return self::error();
        \WDTConfigController::saveColumns([],$file['parsed']->table,$id);
        if($wpdb->last_error)return self::error();
        return ['table_id'=>$id];
    }
    private static function error() {
        return new \WP_Error('tabella_form',__('This form or selection is unavailable. Check the active integration, permissions and supported fields in the native constructor.','wpdatatables'),['status'=>400]);
    }
}
