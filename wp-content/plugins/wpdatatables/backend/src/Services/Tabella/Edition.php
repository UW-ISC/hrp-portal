<?php
namespace WPDataTables\Services\Tabella;

use WPDataTables\Plugin\Plugin;
use WPDataTables\Services\Permissions\PermissionsService;
use WPDataTables\Services\Rest\TableReadService;

defined('ABSPATH') or die('Access denied.');

/**
 * The only Tabella file that differs between editions. Lite ships its own copy with shorter lists;
 * every other Tabella service asks this class instead of probing for classes or files.
 */
final class Edition
{
    const NAME = 'premium';

    private const FEATURES = [
        'manual_tables', 'simple_tables', 'simple_edit', 'live_simple', 'settings_edit', 'column_filters',
        'chart_create', 'chart_edit', 'sources', 'source_import', 'google_sheets', 'forms',
        'bulk_numeric', 'row_edit', 'posts_tables', 'public_research',
        'live_appearance', 'per_table_skin', 'safe_design', 'conditional_formatting', 'formulas', 'foreign_keys', 'table_css',
    ];

    public static function supports(string $feature): bool { return in_array($feature, self::FEATURES, true); }

    public static function permissions(): PermissionsService { return Plugin::container()->get(PermissionsService::class); }

    /** Container services exist only here; callers must check supports() for the feature first. */
    public static function service(string $class) { return Plugin::container()->get($class); }

    public static function mcpFile(string $relative): string { return WDT_ROOT_PATH . 'backend/src/Infrastructure/WP/MCP/' . $relative; }

    public static function abilityFile(string $name): string { return self::mcpFile('Abilities/' . $name . '.php'); }

    public static function loadUrlValidator(): void { require_once self::abilityFile('create-table-from-source'); }

    public static function loadSourceHelpers(): void {
        require_once self::mcpFile('Helpers/McpHelpers/WdtmcpAbilitiesHelper.php');
        require_once self::abilityFile('create-table-from-source');
        require_once self::abilityFile('import-table-from-source');
        \wdtmcp_bootstrap_file_abilities();
    }

    /** Native reader over a local snapshot SourceService has already validated. */
    public static function readSourceFile(string $type, string $path) { return \WDTConfigController::tryCreateTable($type, $path, null, 'wp_media_lib'); }

    /** @return array{table_id:int}|\WP_Error */
    public static function createLinkedTable(array $args, $parsed) { return \wdtmcp_execute_create_table_from_source($args, $parsed); }

    public static function defaultSourceTableConfig() { return \wdtmcp_default_source_table_config(); }

    /** Appended to the system instruction; states what this edition cannot do. */
    public static function promptNote(): string {
        if (in_array('highcharts', self::chartEngines(), true)) return '';
        return ' Highcharts charts are not included in the wpDataTables plan of this site; they need the Standard plan or higher. When the user asks for a Highcharts chart, say that in one sentence and offer a Chart.js or Google Charts chart instead. Never return a chart with engine "highcharts".';
    }

    /** Lite names the Premium features it lacks; nothing is out of reach here. */
    public static function premiumFeatures(): array { return []; }

    public static function premiumNotice(string $feature): ?array { return null; }

    public static function premiumFeatureOf(string $field): string { return ''; }

    /** @return array{table: array, columns: array} */
    public static function tableWithColumns(int $id): array {
        $data = Plugin::container()->get(TableReadService::class)->getTableWithColumns($id);
        return ['table' => (array) $data['table'], 'columns' => (array) $data['columns']];
    }

    public static function planOperations(): array {
        return ['guidance', 'inspect_table', 'inspect_chart', 'research_public_data', 'create_table', 'create_chart', 'edit_table_settings', 'edit_simple_cells', 'edit_chart', 'bulk_numeric', 'create_source'];
    }

    public static function readTools(): array {
        return ['list_tables', 'list_charts', 'find_tables', 'find_charts', 'inspect_table', 'inspect_chart', 'list_forms'];
    }

    /** Highcharts ships with the Standard tier; the Starter zip has no such folder. */
    public static function chartEngines(): array { return defined('WDT_HC_ROOT_PATH') ? ['chartjs', 'google', 'highcharts'] : ['chartjs', 'google']; }

    public static function sourceTypes(): array { return ['csv', 'xls', 'json', 'ivyforms', 'forminator']; }

    public static function skins(): array { return ['prism', 'aurora', 'editorial']; }

    public static function liveSettings(): array { return LiveAppearanceService::settingFields(); }

    public static function liveColumnFields(): array { return LiveAppearanceService::columnFields(); }

    public static function dateInputFormats(): array { return LiveAppearanceService::DATE_INPUT_FORMATS; }

    /** Published as wdtTabellaSetup.edition so the editor adapters can narrow their maps; the server still decides. */
    public static function client(): array {
        return ['name' => self::NAME, 'features' => self::FEATURES, 'chartEngines' => self::chartEngines(), 'sourceTypes' => self::sourceTypes(),
            'skins' => self::skins(), 'liveSettings' => self::supports('live_appearance') ? self::liveSettings() : [], 'liveColumnFields' => self::supports('live_appearance') ? self::liveColumnFields() : [],
            'dateInputFormats' => self::dateInputFormats()];
    }
}
