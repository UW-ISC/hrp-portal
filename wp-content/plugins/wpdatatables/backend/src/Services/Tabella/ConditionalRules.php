<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/** Conditional formatting rules Tabella may read, add or describe. Mirrored in assets/js/tabella/live-appearance.js. */
final class ConditionalRules
{
    public const COMPARE = ['lt', 'lteq', 'eq', 'gteq', 'gt', 'neq'];
    public const TEXT = ['eq', 'neq', 'contains', 'contains_not'];
    public const RANGES = ['%THIS_WEEK%', '%LAST_WEEK%', '%NEXT_WEEK%', '%LAST_30_DAYS%', '%THIS_MONTH%', '%LAST_MONTH%', '%NEXT_MONTH%'];
    public const COLOR_ACTIONS = ['setCellColor', 'setRowColor'];
    public const CLASS_ACTIONS = ['setCellClass', 'removeCellClass', 'setRowClass', 'addColumnClass'];
    public const NATIVE_ACTIONS = ['setCellColor', 'defaultCellColor', 'setCellContent', 'setCellClass', 'removeCellClass', 'setRowColor', 'defaultRowColor', 'setRowClass', 'removeRowClass', 'setColumnColor', 'addColumnClass'];
    private const RESERVED_CLASS = '/^(?:wdt|wpdt|dt|sorting|paginate|responsive|fixed|select|wp-|screen-reader)|^(?:hidden|odd|even|active|disabled|selected|focus|child|parent|details|collapsed|invisible|sr-only|row|column|group|total|clearfix|pull-left|pull-right|text-left|text-right|text-center)$/';

    public static function valid($rule, string $type): bool
    {
        if (!is_array($rule) || count($rule) !== 4 || array_diff(['ifClause', 'cellVal', 'action', 'setVal'], array_keys($rule))) {
            return false;
        }
        $clause = $rule['ifClause'];
        $value = $rule['cellVal'];
        if (in_array($type, ['int', 'float'], true)) {
            $ok = in_array($clause, self::COMPARE, true) && (is_int($value) || is_float($value)) && is_finite((float) $value) && abs($value) <= 1e15;
        } elseif ($type === 'string') {
            $ok = in_array($clause, self::TEXT, true) && self::text($value);
        } elseif (in_array($type, ['date', 'datetime'], true)) {
            $ok = ($clause === 'eq' && in_array($value, self::RANGES, true))
                || (in_array($clause, self::COMPARE, true) && ($value === '%TODAY%' || DateValues::valid($value, $type)));
        } else {
            $ok = false;
        }
        if (!$ok) {
            return false;
        }
        if (in_array($rule['action'], self::COLOR_ACTIONS, true)) {
            return is_string($rule['setVal']) && (bool) preg_match('/^#[0-9a-f]{6}$/iD', $rule['setVal']);
        }
        return in_array($rule['action'], self::CLASS_ACTIONS, true) && self::className($rule['setVal']);
    }

    /** The model writes absolute dates as ISO; native compares them in the global display format. */
    public static function fromModel($rule, string $type): ?array
    {
        if (is_array($rule) && in_array($type, ['date', 'datetime'], true) && is_string($rule['cellVal'] ?? null) && strpos($rule['cellVal'], '%') !== 0) {
            $shown = DateValues::fromIso($rule['cellVal'], $type);
            if ($shown === null) {
                return null;
            }
            $rule['cellVal'] = $shown;
        }
        return self::valid($rule, $type) ? $rule : null;
    }

    public static function className($value): bool
    {
        return is_string($value) && preg_match('/^[a-z][a-z0-9-]{0,40}$/D', $value) && !preg_match(self::RESERVED_CLASS, $value);
    }

    private static function text($value): bool
    {
        return is_string($value) && $value !== '' && mb_strlen($value) <= 100 && sanitize_text_field($value) === $value
            && !preg_match('/\s{2,}|[<>&"\'`\\\\\x00-\x1f\x7f]/', $value);
    }

    /** Native saves can store numbers as strings and leave ifClause empty for date ranges. */
    private static function normalize($rule, string $type)
    {
        if (!is_array($rule) || array_diff(array_keys($rule), ['ifClause', 'cellVal', 'action', 'setVal'])) {
            return null;
        }
        $rule += ['ifClause' => null, 'cellVal' => null, 'action' => null, 'setVal' => null];
        if (in_array($type, ['int', 'float'], true) && is_string($rule['cellVal']) && preg_match('/^-?\d+(?:\.\d+)?$/D', $rule['cellVal'])) {
            $rule['cellVal'] = (float) $rule['cellVal'];
        }
        if (in_array($type, ['date', 'datetime'], true) && in_array($rule['cellVal'], self::RANGES, true)) {
            $rule['ifClause'] = 'eq';
        }
        return self::valid($rule, $type) ? $rule : null;
    }

    /** Rules outside the supported subset are shown only by position and action, never by content. */
    public static function expose(array $rules, string $type): array
    {
        $exposed = [];
        foreach (array_values($rules) as $index => $rule) {
            $safe = self::normalize($rule, $type);
            if ($safe !== null) {
                if (self::absoluteDate($safe['cellVal'], $type)) {
                    $safe['cellVal'] = DateValues::toIso($safe['cellVal'], $type);
                }
                $exposed[] = ['index' => $index] + $safe;
                continue;
            }
            $action = is_array($rule) && in_array($rule['action'] ?? null, self::NATIVE_ACTIONS, true) ? $rule['action'] : 'other';
            $exposed[] = ['index' => $index, 'action' => $action, 'opaque' => true];
        }
        return $exposed;
    }

    public static function describe($rule, string $type, int $index): string
    {
        $safe = self::normalize($rule, $type);
        if ($safe === null) {
            /* translators: %d: rule number */
            return sprintf(__('rule #%d', 'wpdatatables'), $index + 1);
        }
        $value = $safe['cellVal'];
        if (in_array($value, self::RANGES, true)) {
            $ranges = [
                '%THIS_WEEK%' => __('this week', 'wpdatatables'),
                '%LAST_WEEK%' => __('last week', 'wpdatatables'),
                '%NEXT_WEEK%' => __('next week', 'wpdatatables'),
                '%LAST_30_DAYS%' => __('last 30 days', 'wpdatatables'),
                '%THIS_MONTH%' => __('this month', 'wpdatatables'),
                '%LAST_MONTH%' => __('last month', 'wpdatatables'),
                '%NEXT_MONTH%' => __('next month', 'wpdatatables'),
            ];
            /* translators: %s: relative date range */
            $condition = sprintf(__('date in %s', 'wpdatatables'), $ranges[$value]);
        } else {
            $operators = ['lt' => '<', 'lteq' => '≤', 'eq' => '=', 'gteq' => '≥', 'gt' => '>', 'neq' => '≠',
                'contains' => __('contains', 'wpdatatables'), 'contains_not' => __('does not contain', 'wpdatatables')];
            $shown = $value === '%TODAY%' ? __('today', 'wpdatatables') : (is_string($value) && !self::absoluteDate($value, $type) ? '"' . $value . '"' : (string) $value);
            /* translators: 1: comparison operator, 2: compared value */
            $condition = sprintf(__('value %1$s %2$s', 'wpdatatables'), $operators[$safe['ifClause']], $shown);
        }
        $actions = [
            'setCellColor' => __('cell color %s', 'wpdatatables'),
            'setRowColor' => __('row color %s', 'wpdatatables'),
            'setCellClass' => __('add cell class %s', 'wpdatatables'),
            'removeCellClass' => __('remove cell class %s', 'wpdatatables'),
            'setRowClass' => __('add row class %s', 'wpdatatables'),
            'addColumnClass' => __('add column class %s', 'wpdatatables'),
        ];
        /* translators: 1: condition, 2: action */
        return sprintf(__('if %1$s then %2$s', 'wpdatatables'), $condition, sprintf($actions[$safe['action']], strtolower($safe['setVal'])));
    }

    private static function absoluteDate($value, string $type): bool
    {
        return in_array($type, ['date', 'datetime'], true) && is_string($value) && strpos($value, '%') !== 0;
    }
}
