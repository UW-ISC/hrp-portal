<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/**
 * What the assistant does when a Premium feature is asked for in an edition that lacks it: it says so once,
 * names the closest option of the edition and shows the plugin's own comparison link. Does nothing while
 * Edition::premiumFeatures() is empty.
 */
final class PremiumBoundary
{
    public static function active(): bool { return (bool) Edition::premiumFeatures(); }

    /** Feature the model flagged with premium:"key", or named in its text without the key. */
    public static function flagged($answer, string $text = ''): ?string {
        if (!self::active()) return null;
        $key = is_array($answer) ? ($answer['premium'] ?? null) : null;
        if (is_string($key) && isset(Edition::premiumFeatures()[$key])) return $key;
        return stripos($text, 'wpDataTables Premium') !== false ? 'other' : null;
    }

    /** Feature a chat proposal would need although the edition does not ship it. */
    public static function proposal(array $result): ?string {
        if (!self::active()) return null;
        $table = $result['table'] ?? null;
        if (is_array($table)) {
            $kind = $table['kind'] ?? '';
            if (in_array($kind, ['wp_posts', 'wp_posts_count'], true)) { if (!Edition::supports('posts_tables')) return 'database_sources'; }
            elseif ($kind !== 'simple' && !Edition::supports('manual_tables')) return 'manual_tables';
        }
        if (!empty($result['bulk']) && !Edition::supports('bulk_numeric')) return 'row_editing';
        $edit = $result['edit'] ?? null;
        if (is_array($edit) && !isset($edit['kind']) && is_array($edit['changes'] ?? null) && array_key_exists('filtering', $edit['changes']) && !Edition::supports('column_filters')) return 'column_filters';
        $chart = $result['chart'] ?? null;
        if (is_array($chart) && in_array($chart['engine'] ?? null, array_diff(['highcharts', 'apexcharts'], Edition::chartEngines()), true)) return 'chart_engines';
        if (is_string($result['sourceUrl'] ?? null) && !Edition::supports('google_sheets') && preg_match('~^https?://docs\.google\.com/spreadsheets/~i', $result['sourceUrl'])) return 'google_sheets';
        foreach (is_array($result['plan'] ?? null) ? $result['plan'] : [] as $step) {
            $operation = is_array($step) ? ($step['operation'] ?? null) : null;
            if (in_array($operation, array_diff(['bulk_numeric', 'research_public_data'], Edition::planOperations()), true)) return $operation === 'bulk_numeric' ? 'row_editing' : 'public_research';
        }
        return null;
    }

    /** Feature a live standard editor answer would need: a setting, column field or operation outside the edition lists. */
    public static function liveAnswer(array $answer): ?string {
        if (!self::active()) return null;
        foreach (array_keys(is_array($answer['settings'] ?? null) ? $answer['settings'] : []) as $field) {
            if (!in_array($field, Edition::liveSettings(), true) && in_array($field, LiveAppearanceService::settingFields(), true)) return Edition::premiumFeatureOf($field);
        }
        foreach (is_array($answer['columns'] ?? null) ? $answer['columns'] : [] as $patch) {
            foreach (array_keys(is_array($patch) ? $patch : []) as $field) {
                if (!in_array($field, Edition::liveColumnFields(), true) && in_array($field, LiveAppearanceService::columnFields(), true)) return Edition::premiumFeatureOf($field);
            }
        }
        if ((!empty($answer['new_columns']) || !empty($answer['shortcodes'])) && !Edition::supports('formulas')) return 'formulas';
        if ((!empty($answer['row_changes']) || !empty($answer['inspect_rows']) || !empty($answer['research_mapping'])) && !Edition::supports('row_edit')) return 'row_editing';
        if ((!empty($answer['research_public_data']) || !empty($answer['reuse_research'])) && !Edition::supports('public_research')) return 'public_research';
        return null;
    }

    /** The edition's sentence for a refused proposal. */
    public static function message(string $feature): string { return (string) (Edition::premiumNotice($feature)['message'] ?? ''); }

    /** Link for the reply; $withMessage adds the edition's sentence when the model's own text is not shown. */
    public static function link(string $feature, bool $withMessage = false): array {
        $notice = (array) Edition::premiumNotice($feature);
        return array_intersect_key($notice, array_flip($withMessage ? ['feature', 'message', 'url', 'label'] : ['feature', 'url', 'label']));
    }

    /** Drops web addresses the model wrote that are in nothing it was given; the only upgrade link is the application's own. */
    public static function cleanUrls(string $text, string $known): string {
        if (!self::active() || stripos($text, 'http') === false && stripos($text, 'www.') === false) return $text;
        $known = str_replace('\/', '/', $known);
        return (string) preg_replace_callback('~(?:https?://|www\.)[^\s<>"\']+~i', static function ($match) use ($known) {
            return strpos($known, rtrim($match[0], '.,;:!?)')) !== false ? $match[0] : '';
        }, $text);
    }
}
