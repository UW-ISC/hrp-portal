<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/**
 * Describes a validated live-editor patch against the editor snapshot it was built for.
 * The text shown as "applied" comes from here, never from the model's own summary.
 */
final class AppliedChangeSummary
{
    /**
     * @param array $current     Column snapshots keyed by column id.
     * @param array $settings    Table settings snapshot.
     * @param array $patches     Validated column patches.
     * @param array $newSettings Validated table settings patch.
     * @param array $newColumns  Validated new formula columns.
     * @return string[] One line per effective change; values equal to the snapshot are left out.
     */
    public static function describe(array $current, array $settings, array $patches, array $newSettings, array $newColumns): array
    {
        $lines = [];
        foreach ($newSettings as $key => $value) {
            if ($key === 'tabletools_config') {
                foreach ($value as $button => $enabled) {
                    if (($settings[$key][$button] ?? null) === $enabled) {
                        continue;
                    }
                    /* translators: 1: export button name, 2: enabled or disabled */
                    $lines[] = sprintf(__('%1$s export button: %2$s', 'wpdatatables'), self::toolLabel($button), self::flag($enabled));
                }
                continue;
            }
            $before = $settings[$key] ?? null;
            if ($before === $value) {
                continue;
            }
            if (preg_match('/^wdt(?:Table|Loader)/', $key)) {
                if (is_string($before) && is_string($value) && strtolower($before) === strtolower($value)) {
                    continue;
                }
                $lines[] = $value === ''
                    ? self::settingLabel($key) . ': ' . __('skin default', 'wpdatatables')
                    : self::transition(self::settingLabel($key), self::settingValue($key, $before), self::settingValue($key, $value));
                continue;
            }
            if ($key === 'userid_column_id') {
                $lines[] = self::settingLabel($key) . ': ' . ($current[$value]['display_header'] ?? $value);
                continue;
            }
            if ($key === 'tableCustomCss') {
                $lines[] = self::settingLabel($key) . ': ' . ($value ? implode('; ', array_map(function ($rule) {
                    $styles = [];
                    foreach ($rule['styles'] as $property => $style) {
                        $styles[] = $property . ': ' . $style;
                    }
                    return ($rule['selector'] === '' ? __('table', 'wpdatatables') : $rule['selector']) . ' {' . implode('; ', $styles) . '}';
                }, $value)) : __('removed', 'wpdatatables'));
                continue;
            }
            $lines[] = is_bool($value)
                ? self::settingLabel($key) . ': ' . self::flag($value)
                : self::transition(self::settingLabel($key), self::settingValue($key, $before), self::settingValue($key, $value));
        }
        foreach ($patches as $patch) {
            $column = $current[$patch['id']] ?? null;
            if ($column === null) {
                continue;
            }
            $changes = self::columnChanges($column, $patch);
            if ($changes) {
                /* translators: 1: column label, 2: list of changes */
                $lines[] = sprintf(__('Column "%1$s": %2$s', 'wpdatatables'), $column['display_header'], implode('; ', $changes));
            }
        }
        foreach ($newColumns as $new) {
            /* translators: 1: column label, 2: formula */
            $lines[] = sprintf(__('New formula column "%1$s": %2$s', 'wpdatatables'), $new['display_header'], $new['formula']);
        }
        return $lines;
    }

    private static function columnChanges(array $column, array $patch): array
    {
        $changes = [];
        foreach ($patch as $field => $value) {
            if (in_array($field, ['id', 'orig_header', 'filtering', 'filter_type', 'add_rules', 'remove_rules', 'foreign_key'], true)) {
                continue;
            }
            $before = $column[$field] ?? null;
            if ($field === 'color') {
                if (strtolower((string) $before) !== strtolower($value)) {
                    $changes[] = self::columnLabel($field) . ': ' . strtolower($value);
                }
                continue;
            }
            if ($before == $value && gettype($before) === gettype($value)) {
                continue;
            }
            if ($field === 'visible') {
                $changes[] = $value ? __('shown', 'wpdatatables') : __('hidden', 'wpdatatables');
            } elseif (is_bool($value)) {
                $changes[] = self::columnLabel($field) . ': ' . self::flag($value);
            } elseif ($field === 'filterDefaultValue' && in_array($patch['filter_type'] ?? $column['filter_type'] ?? '', ['select', 'multiselect', 'checkbox'], true)) {
                $changes[] = self::transition(self::columnLabel($field), self::choices($before), self::choices($value));
            } else {
                $changes[] = self::transition(self::columnLabel($field), self::columnValue($field, $before), self::columnValue($field, $value));
            }
        }
        $filter = self::filterChange($column, $patch);
        if ($filter !== null) {
            $changes[] = $filter;
        }
        $rules = array_values($column['conditional_formatting'] ?? []);
        foreach ($patch['remove_rules'] ?? [] as $index) {
            /* translators: %s: conditional formatting rule */
            $changes[] = sprintf(__('removed rule: %s', 'wpdatatables'), ConditionalRules::describe($rules[$index] ?? null, $column['type'], $index));
        }
        foreach ($patch['add_rules'] ?? [] as $index => $rule) {
            /* translators: %s: conditional formatting rule */
            $changes[] = sprintf(__('added rule: %s', 'wpdatatables'), ConditionalRules::describe($rule, $column['type'], count($rules) + $index));
        }
        return $changes;
    }

    /** The editor adapter persists filter_type; a bare filtering flag keeps the current type or falls back to text. */
    private static function filterChange(array $column, array $patch): ?string
    {
        if (!array_key_exists('filter_type', $patch) && !array_key_exists('filtering', $patch)) {
            return null;
        }
        $before = $column['filter_type'] ?? null;
        if (array_key_exists('filter_type', $patch)) {
            $after = $patch['filter_type'];
        } elseif ($before === null) {
            return ($column['filtering'] ?? null) === $patch['filtering'] ? null : self::columnLabel('filtering') . ': ' . self::flag($patch['filtering']);
        } else {
            $after = $patch['filtering'] ? ($before === 'none' ? 'text' : $before) : 'none';
        }
        if ($before === $after) {
            return null;
        }
        return self::transition(self::columnLabel('filter_type'), self::columnValue('filter_type', $before), self::columnValue('filter_type', $after));
    }

    private static function transition(string $label, string $before, string $after): string
    {
        if ($after === '') {
            return $label . ': ' . __('removed', 'wpdatatables');
        }
        return $before === '' ? $label . ': ' . $after : $label . ': ' . $before . ' → ' . $after;
    }

    private static function flag(bool $value): string
    {
        return $value ? __('enabled', 'wpdatatables') : __('disabled', 'wpdatatables');
    }

    private static function choices($value): string
    {
        return $value === null || $value === '' ? '' : implode(', ', array_map([self::class, 'quoted'], explode('|', (string) $value)));
    }

    private static function quoted($value): string
    {
        return '"' . $value . '"';
    }

    private static function settingValue(string $key, $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($key === 'tableSkin') {
            return ucwords(str_replace('-', ' ', (string) $value));
        }
        if (preg_match('/^var[1-9]$/', $key)) {
            return $value === '' ? '' : self::quoted($value);
        }
        if ($key === 'editor_roles') {
            return $value ? implode(', ', $value) : __('everyone', 'wpdatatables');
        }
        if ($key === 'editButtonsDisplayed') {
            return implode(', ', array_map(function ($button) {
                return str_replace('_', ' ', $button);
            }, $value));
        }
        if (in_array($key, ['currentUserIdPlaceholder', 'currentPostIdPlaceholder'], true)) {
            return (string) $value;
        }
        if ($key === 'wdtTableFontSize') {
            return $value === '' ? '' : $value . 'px';
        }
        if ($key === 'customRowDisplay') {
            return implode(', ', array_map(function ($rows) {
                return $rows === -1 ? __('all', 'wpdatatables') : (string) $rows;
            }, (array) $value)) ?: __('default', 'wpdatatables');
        }
        if (in_array($key, ['pdfPaperSize', 'pdfPageOrientation', 'customStringEmptyFiltering'], true)) {
            return (string) $value;
        }
        if (preg_match('/^wdt(?:Table|Loader)/', $key)) {
            return is_string($value) && strpos($value, '#') === 0 ? strtolower($value) : (string) $value;
        }
        if ($key === 'language') {
            return $value === '' ? __('site default', 'wpdatatables') : ucwords(str_replace('_', ' ', str_replace('.inc.php', '', (string) $value)));
        }
        if ($key === 'fixed_header_offset') {
            return $value . 'px';
        }
        if ($key === 'auto_refresh') {
            /* translators: %d: seconds */
            return $value === 0 ? __('off', 'wpdatatables') : sprintf(__('%d s', 'wpdatatables'), $value);
        }
        if ($key === 'display_length') {
            return $value === -1 ? __('all', 'wpdatatables') : (string) $value;
        }
        return str_replace('_', ' ', (string) $value);
    }

    private static function columnValue(string $field, $value): string
    {
        if ($value === null) {
            return '';
        }
        switch ($field) {
            case 'pos':
                return (string) ($value + 1);
            case 'width':
                return $value === '' ? __('automatic', 'wpdatatables') : (string) $value;
            case 'column_align_header':
            case 'column_align_fields':
                return $value === '' ? __('default', 'wpdatatables') : (string) $value;
            case 'decimalPlaces':
                return $value === -1 ? __('inherited', 'wpdatatables') : (string) $value;
            case 'defaultSortingColumn':
                return [0 => __('none', 'wpdatatables'), 1 => __('ascending', 'wpdatatables'), 2 => __('descending', 'wpdatatables')][$value] ?? (string) $value;
            case 'design':
                if (!is_array($value) || ($value['kind'] ?? 'none') === 'none') {
                    return __('none', 'wpdatatables');
                }
                $details = [];
                foreach (['tone', 'size', 'label', 'max'] as $key) {
                    if (isset($value[$key])) $details[] = (string) $value[$key];
                }
                if (!empty($value['button'])) $details[] = __('button', 'wpdatatables');
                if (isset($value['columns'])) $details[] = implode(' + ', $value['columns']);
                return $details ? $value['kind'] . ' (' . implode(', ', $details) . ')' : $value['kind'];
            case 'rangeMaxValueDisplay':
                return [
                    'default' => __('max value', 'wpdatatables'),
                    'unlimited_text' => __('"Unlimited" text', 'wpdatatables'),
                    'unlimited_symbol' => __('unlimited symbol', 'wpdatatables'),
                    'custom_text' => __('custom text', 'wpdatatables'),
                ][$value] ?? (string) $value;
            case 'filterDefaultValue':
                if ($value === '' || $value === '|') {
                    return '';
                }
                $range = explode('|', $value);
                if (count($range) !== 2) {
                    return self::quoted($value);
                }
                if ($range[0] === '') {
                    /* translators: %s: upper bound */
                    return sprintf(__('up to %s', 'wpdatatables'), $range[1]);
                }
                /* translators: 1: lower bound, 2: upper bound */
                return $range[1] === '' ? sprintf(__('from %s', 'wpdatatables'), $range[0]) : sprintf(__('%1$s – %2$s', 'wpdatatables'), $range[0], $range[1]);
            case 'column_rotate_header_name':
                return ['' => __('horizontal', 'wpdatatables'), '180' => '90°', '360' => '-90°'][$value] ?? (string) $value;
            case 'linkTargetAttribute':
                return $value === '_blank' ? __('new tab', 'wpdatatables') : __('same tab', 'wpdatatables');
            case 'possibleValuesType':
                return $value === 'list' ? __('defined list', 'wpdatatables') : __('read from table', 'wpdatatables');
            case 'possibleValuesAjax':
                return $value === -1 ? __('all', 'wpdatatables') : (string) $value;
            case 'valuesList':
                return self::choices(implode('|', (array) $value));
            case 'linkButtonLabel':
            case 'filterLabel':
            case 'customMaxRangeValue':
            case 'display_header':
            case 'text_before':
            case 'text_after':
                return $value === '' ? '' : self::quoted($value);
            case 'editor_type':
                return $value === 'none' ? __('not editable', 'wpdatatables') : (string) $value;
            case 'filter_type':
                return $value === 'none' ? __('none', 'wpdatatables') : str_replace('-', ' ', (string) $value);
        }
        return is_bool($value) ? self::flag($value) : (string) $value;
    }

    private static function toolLabel(string $button): string
    {
        $labels = ['print' => __('Print', 'wpdatatables'), 'copy' => __('Copy', 'wpdatatables'), 'excel' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'];
        return $labels[$button] ?? $button;
    }

    private static function settingLabel(string $key): string
    {
        if (preg_match('/^var([1-9])$/', $key, $match)) {
            /* translators: %s: placeholder name */
            return sprintf(__('%s placeholder default', 'wpdatatables'), '%VAR' . $match[1] . '%');
        }
        if ($key === 'currentUserIdPlaceholder' || $key === 'currentPostIdPlaceholder') {
            /* translators: %s: placeholder name */
            return sprintf(__('%s while generating the table in this editor (not saved)', 'wpdatatables'), $key === 'currentUserIdPlaceholder' ? '%CURRENT_USER_ID%' : '%CURRENT_POST_ID%');
        }
        $labels = [
            'tableSkin' => __('Table skin', 'wpdatatables'),
            'sorting' => __('Sorting', 'wpdatatables'),
            'filtering' => __('Column filters', 'wpdatatables'),
            'global_search' => __('Search', 'wpdatatables'),
            'responsive' => __('Responsive layout', 'wpdatatables'),
            'pagination' => __('Pagination', 'wpdatatables'),
            'display_length' => __('Rows per page', 'wpdatatables'),
            'fixed_layout' => __('Limit table layout', 'wpdatatables'),
            'scrollable' => __('Horizontal scrolling', 'wpdatatables'),
            'word_wrap' => __('Word wrap', 'wpdatatables'),
            'info_block' => __('Info block', 'wpdatatables'),
            'showRowsPerPage' => __('Rows per page selector', 'wpdatatables'),
            'clearFilters' => __('Clear filters button', 'wpdatatables'),
            'filtering_form' => __('Filters in a form', 'wpdatatables'),
            'tools' => __('Table tools', 'wpdatatables'),
            'show_title' => __('Table title', 'wpdatatables'),
            'show_table_description' => __('Table description', 'wpdatatables'),
            'pagination_top' => __('Scroll to table top on page change', 'wpdatatables'),
            'paginationAlign' => __('Pagination alignment', 'wpdatatables'),
            'paginationLayout' => __('Pagination layout', 'wpdatatables'),
            'paginationLayoutMobile' => __('Pagination layout on mobile', 'wpdatatables'),
            'responsiveAction' => __('Responsive details trigger', 'wpdatatables'),
            'wdtTableFont' => __('Table font', 'wpdatatables'),
            'wdtTableFontSize' => __('Font size', 'wpdatatables'),
            'wdtTableFontColor' => __('Font color', 'wpdatatables'),
            'wdtTableHeaderBaseColor' => __('Header background', 'wpdatatables'),
            'wdtTableHeaderFontColor' => __('Header font color', 'wpdatatables'),
            'wdtTableHeaderBorderColor' => __('Header border color', 'wpdatatables'),
            'wdtTableHeaderActiveColor' => __('Header active and hover background', 'wpdatatables'),
            'wdtTableInnerBorderColor' => __('Inner border color', 'wpdatatables'),
            'wdtTableOuterBorderColor' => __('Outer border color', 'wpdatatables'),
            'wdtTableEvenRowColor' => __('Even row background', 'wpdatatables'),
            'wdtTableOddRowColor' => __('Odd row background', 'wpdatatables'),
            'wdtTableHoverRowColor' => __('Row hover background', 'wpdatatables'),
            'wdtTablePaginationBackgroundColor' => __('Pagination background', 'wpdatatables'),
            'wdtTablePaginationColor' => __('Pagination text color', 'wpdatatables'),
            'wdtTablePaginationCurrentBackgroundColor' => __('Current page background', 'wpdatatables'),
            'wdtTablePaginationCurrentColor' => __('Current page text color', 'wpdatatables'),
            'wdtTablePaginationHoverBackgroundColor' => __('Pagination hover background', 'wpdatatables'),
            'wdtTablePaginationHoverColor' => __('Pagination hover text color', 'wpdatatables'),
            'wdtTableSelectedRowColor' => __('Selected row background', 'wpdatatables'),
            'wdtTableActiveOddCellColor' => __('Sorted column background in odd rows', 'wpdatatables'),
            'wdtTableActiveEvenCellColor' => __('Sorted column background in even rows', 'wpdatatables'),
            'wdtLoaderColor' => __('Loader color', 'wpdatatables'),
            'wdtLoaderBackgroundColor' => __('Loader background', 'wpdatatables'),
            'customRowDisplay' => __('Rows per page options', 'wpdatatables'),
            'customStringEmptyFiltering' => __('No matching records message', 'wpdatatables'),
            'advanced_filter_option' => __('Special character filtering', 'wpdatatables'),
            'loader' => __('Table loader', 'wpdatatables'),
            'hide_before_load' => __('Hide table until loaded', 'wpdatatables'),
            'table_wcag' => __('WCAG compatible skin', 'wpdatatables'),
            'showTableToolsIncludeHTML' => __('Keep HTML in exports', 'wpdatatables'),
            'showTableToolsIncludeTitle' => __('Table title in exports', 'wpdatatables'),
            'pdfPaperSize' => __('PDF paper size', 'wpdatatables'),
            'pdfPageOrientation' => __('PDF page orientation', 'wpdatatables'),
            'tableBorderRemoval' => __('Remove table borders', 'wpdatatables'),
            'fixed_header' => __('Fixed header', 'wpdatatables'),
            'fixed_header_offset' => __('Fixed header offset', 'wpdatatables'),
            'fixed_columns' => __('Fixed columns', 'wpdatatables'),
            'fixed_left_columns_number' => __('Fixed columns on the left', 'wpdatatables'),
            'fixed_right_columns_number' => __('Fixed columns on the right', 'wpdatatables'),
            'language' => __('Interface language', 'wpdatatables'),
            'auto_refresh' => __('Auto-refresh', 'wpdatatables'),
            'cache_source_data' => __('Cache source data', 'wpdatatables'),
            'auto_update_cache' => __('Auto update cache', 'wpdatatables'),
            'tableCustomCss' => __('Custom table CSS', 'wpdatatables'),
            'tableBorderRemovalHeader' => __('Remove header borders', 'wpdatatables'),
            'editable' => __('Front-end editing', 'wpdatatables'),
            'editor_roles' => __('Editor roles', 'wpdatatables'),
            'editButtonsDisplayed' => __('Edit buttons on the front-end', 'wpdatatables'),
            'edit_only_own_rows' => __('Users see and edit only own data', 'wpdatatables'),
            'userid_column_id' => __('User ID column', 'wpdatatables'),
            'showAllRows' => __('Show all rows in back-end', 'wpdatatables'),
            'enableDuplicateButton' => __('Duplicate button', 'wpdatatables'),
            'popover_tools' => __('Editing buttons in a popover', 'wpdatatables'),
            'inline_editing' => __('In-line editing', 'wpdatatables'),
        ];
        return $labels[$key] ?? $key;
    }

    /** Label of a column patch field, for messages that name fields outside an applied-change line. */
    public static function fieldLabel(string $field): string
    {
        if ($field === 'add_rules' || $field === 'remove_rules') {
            return __('conditional formatting', 'wpdatatables');
        }
        return $field === 'visible' ? __('visibility', 'wpdatatables') : self::columnLabel($field);
    }

    private static function columnLabel(string $field): string
    {
        $labels = [
            'type' => __('type', 'wpdatatables'),
            'foreign_key' => __('foreign key', 'wpdatatables'),
            'formula' => __('formula', 'wpdatatables'),
            'pos' => __('position', 'wpdatatables'),
            'color' => __('background color', 'wpdatatables'),
            'display_header' => __('label', 'wpdatatables'),
            'width' => __('width', 'wpdatatables'),
            'column_align_header' => __('header alignment', 'wpdatatables'),
            'column_align_fields' => __('cell alignment', 'wpdatatables'),
            'filter_type' => __('filter', 'wpdatatables'),
            'filtering' => __('filter', 'wpdatatables'),
            'design' => __('value design', 'wpdatatables'),
            'text_before' => __('prefix', 'wpdatatables'),
            'text_after' => __('suffix', 'wpdatatables'),
            'decimalPlaces' => __('decimal places', 'wpdatatables'),
            'sorting' => __('sorting', 'wpdatatables'),
            'globalSearchColumn' => __('included in search', 'wpdatatables'),
            'skip_thousands_separator' => __('skip thousands separator', 'wpdatatables'),
            'defaultSortingColumn' => __('default sort', 'wpdatatables'),
            'calculateTotal' => __('total', 'wpdatatables'),
            'calculateAvg' => __('average', 'wpdatatables'),
            'calculateMin' => __('minimum', 'wpdatatables'),
            'calculateMax' => __('maximum', 'wpdatatables'),
            'hide_on_mobiles' => __('hidden on mobiles', 'wpdatatables'),
            'hide_on_tablets' => __('hidden on tablets', 'wpdatatables'),
            'filterLabel' => __('filter label', 'wpdatatables'),
            'filterDefaultValue' => __('default filter value', 'wpdatatables'),
            'exactFiltering' => __('exact filtering', 'wpdatatables'),
            'searchInSelectBox' => __('search in filter list', 'wpdatatables'),
            'andLogic' => __('AND logic', 'wpdatatables'),
            'checkboxesInModal' => __('checkboxes in a modal', 'wpdatatables'),
            'rangeSlider' => __('range slider', 'wpdatatables'),
            'rangeMaxValueDisplay' => __('range slider maximum', 'wpdatatables'),
            'customMaxRangeValue' => __('range slider maximum text', 'wpdatatables'),
            'css_class' => __('CSS class', 'wpdatatables'),
            'column_rotate_header_name' => __('header rotation', 'wpdatatables'),
            'groupColumn' => __('group rows by this column', 'wpdatatables'),
            'dateInputFormat' => __('source date format', 'wpdatatables'),
            'linkTargetAttribute' => __('open links in', 'wpdatatables'),
            'linkNoFollowAttribute' => __('nofollow links', 'wpdatatables'),
            'linkNoreferrerAttribute' => __('noreferrer links', 'wpdatatables'),
            'linkSponsoredAttribute' => __('sponsored links', 'wpdatatables'),
            'linkButtonAttribute' => __('links as buttons', 'wpdatatables'),
            'linkButtonLabel' => __('button label', 'wpdatatables'),
            'linkButtonClass' => __('button CSS class', 'wpdatatables'),
            'possibleValuesType' => __('possible values', 'wpdatatables'),
            'valuesList' => __('values list', 'wpdatatables'),
            'possibleValuesAddEmpty' => __('empty choice', 'wpdatatables'),
            'possibleValuesAjax' => __('choices loaded per page', 'wpdatatables'),
            'editor_type' => __('editor input', 'wpdatatables'),
            'editingNonEmpty' => __('required when editing', 'wpdatatables'),
            'searchInSelectBoxEditing' => __('search in editor list', 'wpdatatables'),
        ];
        return $labels[$field] ?? $field;
    }
}
