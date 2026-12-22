<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');

/** Column type changes. Manual tables are ALTERed on native Save (TableConfigService), so only lossless conversions are allowed there. */
final class ColumnType {
    const TYPES = ['string','int','float','date','datetime','time','link','email','image'];
    const NUMERIC = ['int','float','formula'];
    const MAX_ROWS = 200000;

    public static function filterFits(string $filter, string $type): bool {
        if (in_array($filter,['number','number-range'],true)) return in_array($type,['int','float'],true);
        if (in_array($filter,['date-range','datetime-range','time-range'],true)) return $filter===$type.'-range';
        return true;
    }

    /** Rows of the manual table, or null when a Save-time ALTER from $saved to $new could change or drop a stored value. */
    public static function losslessRows(array $table, string $header, string $saved, string $new): ?int {
        global $wpdb;
        if (($table['table_type']??'')!=='manual')return 0;
        $name=(string)($table['mysql_table_name']??'');
        if ((string)($table['connection']??'')!=='' || !preg_match('/^[A-Za-z0-9_]+$/D',$name) || !preg_match('/^[A-Za-z0-9_]+$/D',$header)) return null;
        $info=$wpdb->get_row($wpdb->prepare('SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND COLUMN_NAME=%s',$name,$header),ARRAY_A);
        if (!$info) return null;
        $rows=(int)$wpdb->get_var("SELECT COUNT(*) FROM `$name`");
        if ($rows>self::MAX_ROWS) return null;
        if ($saved===$new) return $rows;
        $c="`$header`";$source=strtolower($info['DATA_TYPE']);$dated=in_array($saved,['date','datetime'],true);
        switch ($new) {
            case 'int': $bad="$c IS NOT NULL AND NOT (CAST($c AS CHAR) REGEXP '^-?[0-9]{1,10}(\\\\.0+)?$' AND CAST($c AS DECIMAL(30,4)) BETWEEN -2147483648 AND 2147483647)"; break;
            case 'float': $bad="$c IS NOT NULL AND NOT (CAST($c AS CHAR) REGEXP '^-?[0-9]{1,12}(\\\\.[0-9]{0,4}0*)?$')"; break;
            // Native nulls the whole column unless the saved type was already a date type.
            case 'date': $bad=$dated ? "$c IS NOT NULL AND TIME($c)<>'00:00:00'" : "$c IS NOT NULL"; break;
            case 'datetime': $bad=$dated ? '0' : "$c IS NOT NULL"; break;
            case 'time': $bad="$c IS NOT NULL"; break;
            default:
                if (in_array($source,['decimal','float','double'],true)) return null;
                $bad="$c IS NOT NULL AND CHAR_LENGTH(CAST($c AS CHAR))>255";
        }
        $count=$wpdb->get_var("SELECT COUNT(*) FROM `$name` WHERE $bad");
        return $count===null || (int)$count>0 ? null : $rows;
    }

    /** Null when allowed; otherwise the refusal reason shown to the user. */
    public static function refusal(array $column, array $saved, array $settings): ?string {
        if (!in_array($saved['column_type'],self::TYPES,true) || !in_array($column['type'],self::TYPES,true)
            || strpos($column['orig_header'],'wdt_')===0 || !empty($saved['id_column'])) return __('This column\'s type is fixed (ID, system or special column).','wpdatatables');
        if (($column['possibleValuesType']??'')==='foreignkey' || !empty($column['foreign_key'])) return __('Remove the foreign key from this column before changing its type.','wpdatatables');
        if (!empty($column['conditional_formatting'])) return __('Remove this column\'s conditional formatting rules before changing its type.','wpdatatables');
        if (!empty($settings['edit_only_own_rows']) && (int)($settings['userid_column_id']??0)===(int)$column['id']) return __('This column identifies row owners for editing; its type stays as is.','wpdatatables');
        return null;
    }
}
