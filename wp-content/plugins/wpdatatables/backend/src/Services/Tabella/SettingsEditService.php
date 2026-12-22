<?php
namespace WPDataTables\Services\Tabella;

use WP_Error;

defined('ABSPATH') or die('Access denied.');

/** Review adapter over the existing MCP settings operation, not another save implementation. */
final class SettingsEditService
{
    private const FLAGS = ['sorting','filtering','responsive','pagination','global_search'];
    /** Column filters are a table flag only where the edition ships them. */
    private static function flags(): array { return Edition::supports('column_filters') ? self::FLAGS : array_values(array_diff(self::FLAGS, ['filtering'])); }
    public static function supported(): bool {
        return Edition::supports('settings_edit');
    }
    private static function allowed(int $id): bool {
        return Access::canUse() && self::supported() && Edition::permissions()->canEditTable($id);
    }
    private static function denied() { return new WP_Error('tabella_edit_access', __('This table is unavailable or you do not have permission to edit it.', 'wpdatatables'), ['status'=>403]); }
    private static function invalid() { return new WP_Error('tabella_edit_invalid', __('Choose a table and supported title or display settings to review.', 'wpdatatables'), ['status'=>400]); }
    private static function row(int $id, bool $lock = false) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wpdatatables WHERE id=%d".($lock?' FOR UPDATE':''), $id), ARRAY_A);
    }
    private static function columns(int $id, bool $lock = false): array {
        global $wpdb;
        return (array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id=%d ORDER BY id LIMIT 201".($lock?' FOR UPDATE':''),$id),ARRAY_A);
    }
    private static function columnPatch(int $id, $input) {
        if (!is_array($input) || !$input || count($input)>20) return self::invalid();
        $rows=self::columns($id); if(count($rows)>200)return self::invalid();
        $byKey=[];foreach($rows as $row)$byKey[$row['orig_header']]=$row;
        $changes=[];$before=[];$seen=[];global $wpdb;
        foreach($input as $item) {
            $key=is_array($item)?($item['orig_header']??null):null;
            if(!is_string($key)||trim($key)!==$key||!isset($byKey[$key])||isset($seen[$key]))return self::invalid();
            // Match the executor's database collation, not just PHP's exact key lookup.
            $matches=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id=%d AND orig_header=%s",$id,$key));
            if($matches!==1)return self::invalid();
            $seen[$key]=true;$row=$byKey[$key];$patch=['orig_header'=>$key];$prior=['orig_header'=>$key];
            foreach($item as $field=>$value) {
                if($field==='orig_header')continue;
                if($field==='visible') {if(!is_bool($value))return self::invalid();$old=(bool)$row[$field];}
                elseif(in_array($field,['display_header','width','text_before','text_after'],true)) {
                    if(!is_string($value)||strlen($value)>200||sanitize_text_field($value)!==$value)return self::invalid();
                    if(in_array($field,['text_before','text_after'],true) && !AffixValue::isValid($value))return self::invalid();
                    if($field==='width') {
                        if($value==='auto')$value='';
                        if(preg_match('/^[1-9][0-9]{0,3}px$/D',$value))$value=substr($value,0,-2);
                        if($value!=='' && !preg_match('/^(?:[1-9][0-9]{0,3}|(?:[1-9][0-9]?|100)%)$/D',$value))return self::invalid();
                    }
                    $old=(string)($row[$field]??'');
                } else return self::invalid();
                if($old!==$value){$patch[$field]=$value;$prior[$field]=$old;}
            }
            if(count($patch)>1){$changes[]=$patch;$before[]=$prior;}
        }
        return ['changes'=>$changes,'before'=>$before,'fingerprint'=>self::fingerprint($rows)];
    }
    private static function fingerprint(array $row): string { return hash('sha256', wp_json_encode($row)); }
    /** Called while the existing draft lease is held. Never mutates a table. */
    public static function prepare($input) {
        if (!is_array($input) || !is_int($input['id'] ?? null) || $input['id'] < 1 || !is_array($input['changes'] ?? null)) return self::invalid();
        $id=$input['id']; if (!self::allowed($id)) return self::denied();
        $row=self::row($id); if (!$row) return self::denied();
        if (($row['table_type'] ?? '') === 'simple') return new WP_Error('tabella_edit_type', __('Simple HTML tables use a different settings model. Open this table in its existing editor.', 'wpdatatables'), ['status'=>400]);
        $advanced=json_decode($row['advanced_settings'] ?? '{}', true);
        if (!is_object(json_decode($row['advanced_settings'] ?? '{}')) || !is_array($advanced)) return self::invalid();
        $changes=[];$before=[];$columnFingerprint=null;
        foreach ($input['changes'] as $key=>$value) {
            if ($key==='columns') {
                $patch=self::columnPatch($id,$value);if(is_wp_error($patch))return $patch;
                if($patch['changes']){$changes['columns']=$patch['changes'];$before['columns']=$patch['before'];$columnFingerprint=$patch['fingerprint'];}
                continue;
            }
            if ($key==='title') {
                if (!is_string($value) || !$value || strlen($value)>200 || sanitize_text_field($value)!==$value) return self::invalid();
                $old=(string)$row['title'];
            } elseif ($key==='display_length') {
                if (!is_int($value) || $value<1 || $value>1000) return self::invalid();
                $old=(int)$row[$key];
            } elseif (in_array($key,self::flags(),true)) {
                if (!is_bool($value)) return self::invalid();
                $old=in_array($key,['pagination','global_search'],true) ? (bool)($advanced[$key] ?? true) : (bool)$row[$key];
            } else return self::invalid();
            if ($old !== $value) { $changes[$key]=$value;$before[$key]=$old; }
        }
        if (!$changes) return new WP_Error('tabella_edit_no_change', __('These settings already match. Nothing needs to be saved.', 'wpdatatables'), ['status'=>400]);
        return ['id'=>$id,'title'=>sanitize_text_field($row['title']),'before'=>$before,'changes'=>$changes,'fingerprint'=>self::fingerprint($row),'columnFingerprint'=>$columnFingerprint, 'editorUrl'=>admin_url('admin.php?page=wpdatatables-constructor&source&table_id='.$id)];
    }
    public static function apply($revision) {
        if (!Access::canUse() || !self::supported()) return self::denied();
        if (!DraftService::lock()) return DraftService::conflict();
        global $wpdb; $transaction=false;
        try {
            $draft=DraftService::get();
            if (!is_string($revision) || ($draft['revision']??'')!==$revision || empty($draft['edit'])) return DraftService::conflict();
            $edit=$draft['edit'];$id=(int)$edit['id'];
            if (!self::allowed($id)) return self::denied();
            if (($draft['state']??'')==='edit_applied') return ['draft'=>PlanService::publicDraft($draft)];
            if (($draft['state']??'')!=='edit_preview') return DraftService::conflict();
            // The shared operation performs several updates. Require transactional storage so
            // another editor cannot modify the row between review checking and application.
            foreach (isset($edit['changes']['columns']) ? ['wpdatatables','wpdatatables_columns'] : ['wpdatatables'] as $storage) {
            $engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$wpdb->prefix.$storage));
            if (strtoupper((string)$engine)!=='INNODB') return new WP_Error('tabella_edit_storage', __('This database cannot safely apply a reviewed settings change. Use the existing editor.', 'wpdatatables'), ['status'=>409]);
            }
            if ($wpdb->query('START TRANSACTION')===false) throw new \RuntimeException('transaction');
            $transaction=true;$row=self::row($id,true);
            if (!$row || !hash_equals($edit['fingerprint'],self::fingerprint($row))) return DraftService::conflict();
            if (isset($edit['changes']['columns']) && (!is_string($edit['columnFingerprint']??null) || !hash_equals($edit['columnFingerprint'],self::fingerprint(self::columns($id,true))))) return DraftService::conflict();
            $validated=self::prepare(['id'=>$id,'changes'=>$edit['changes']]);
            if (is_wp_error($validated)) return $validated;
            require_once Edition::abilityFile('update-table-settings');
            $result=\wdtmcp_execute_update_table_settings(['table_id'=>$id]+$validated['changes']);
            if (is_wp_error($result)) throw new \RuntimeException('operation');
            if (!DraftService::ownsLock()) return DraftService::conflict();
            if ($wpdb->query('COMMIT')===false) throw new \RuntimeException('commit');
            $transaction=false;
            PlanService::complete($draft,'edit_table_settings',['kind'=>'table','id'=>$id],$revision);
            $draft['state']='edit_applied';$draft['updated']=time();PlanService::sync($draft);DraftService::save($draft);
            return ['draft'=>PlanService::publicDraft($draft)];
        } catch (\Throwable $error) {
            return new WP_Error('tabella_edit_failed', __('The settings change could not be confirmed. Reload and check the table before preparing another change.', 'wpdatatables'), ['status'=>500]);
        } finally { if ($transaction) $wpdb->query('ROLLBACK'); DraftService::unlock(); }
    }
}
