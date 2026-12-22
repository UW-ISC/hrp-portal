<?php
namespace WPDataTables\Plugin;

use WPDataTables\Routes\Tabella\Setup;

defined('ABSPATH') or die('Access denied.');

/** Shared standalone bootstrap: Free does not need the paid DI container. */
final class TabellaHooks
{
    public static function register(): void
    {
        add_action('wdt_tabella_draft_cleanup_batch', [\WPDataTables\Services\Tabella\DraftService::class, 'cleanup']);
        add_action('wdt_tabella_draft_cleanup', [\WPDataTables\Services\Tabella\DraftService::class, 'cleanup']);
        if (!wp_next_scheduled('wdt_tabella_draft_cleanup')) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'wdt_tabella_draft_cleanup');
        add_action('rest_api_init', [Setup::class, 'register']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue'], 30);
    }

    /** Cron events are stored per site, so a network-wide deactivation clears them on every site. */
    public static function deactivate($networkWide = false): void
    {
        if ($networkWide && is_multisite()) {
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blogId) {
                switch_to_blog($blogId);
                self::clearCron();
                restore_current_blog();
            }
            return;
        }
        self::clearCron();
    }

    private static function clearCron(): void
    {
        wp_clear_scheduled_hook('wdt_tabella_draft_cleanup');
        wp_clear_scheduled_hook('wdt_tabella_draft_cleanup_batch');
    }

    /** Removes this site's drafts, leases, cursors, rate-limit and verification transients. */
    public static function uninstall(): void
    {
        global $wpdb;
        self::deactivate();
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like('wdt_tabella_draft_' . get_current_blog_id()) . '%'));
        foreach (['wdt_tabella_', '_transient_wdt_tabella_', '_transient_timeout_wdt_tabella_'] as $prefix) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like($prefix) . '%'));
        }
    }

    public static function enqueue($hook): void
    {
        if (!isset($_GET['wdt_ui']) || $_GET['wdt_ui'] !== 'preview' || !in_array($hook, [
            'toplevel_page_wpdatatables-dashboard', 'wpdatatables_page_wpdatatables-administration', 'wpdatatables_page_wpdatatables-charts', 'wpdatatables_page_wpdatatables-constructor', 'wpdatatables_page_wpdatatables-chart-wizard',
        ], true)) return;
        if ($hook === 'toplevel_page_wpdatatables-dashboard' && DashboardChat::hidden()) return;
        $edition = \WPDataTables\Services\Tabella\Edition::class;
        $sources = $edition::supports('sources') && \WPDataTables\Services\Tabella\SourceService::supported();
        if(current_user_can('upload_files') && $sources)wp_enqueue_media();
        wp_enqueue_style('wdt-tabella-setup', WDT_ROOT_URL . 'assets/css/admin/tabella.css', ['wdt-browse-css'], (string) filemtime(WDT_ROOT_PATH . 'assets/css/admin/tabella.css'));
        wp_enqueue_script('wdt-tabella-setup', WDT_ROOT_URL . 'assets/js/tabella/setup.js', ['wdt-browse-js'], (string) filemtime(WDT_ROOT_PATH . 'assets/js/tabella/setup.js'), true);
        wp_enqueue_style('wdt-tabella-editor', WDT_ROOT_URL . 'assets/css/admin/table-editor.css', ['wdt-tabella-setup'], (string) filemtime(WDT_ROOT_PATH . 'assets/css/admin/table-editor.css'));
        $editorDependency = wp_script_is('wp-element', 'registered') ? 'wdt-tabella-editor' : 'wdt-tabella-setup';
        if ($editorDependency === 'wdt-tabella-editor') wp_enqueue_script('wdt-tabella-editor', WDT_ROOT_URL . 'assets/js/tabella/table-editor.js', ['wp-element','wdt-tabella-setup'], (string) filemtime(WDT_ROOT_PATH . 'assets/js/tabella/table-editor.js'), true);
        if ($hook === 'wpdatatables_page_wpdatatables-constructor' && !empty($_GET['table_id'])) {
            if ($edition::supports('live_appearance')) wp_enqueue_script('wdt-tabella-live-appearance', WDT_ROOT_URL . 'assets/js/tabella/live-appearance.js', ['jquery', 'wdt-tabella-setup'], (string) filemtime(WDT_ROOT_PATH . 'assets/js/tabella/live-appearance.js'), true);
            if ($edition::supports('live_simple')) wp_enqueue_script('wdt-tabella-live-simple', WDT_ROOT_URL . 'assets/js/tabella/live-simple.js', ['jquery','wdt-tabella-setup'], (string) filemtime(WDT_ROOT_PATH . 'assets/js/tabella/live-simple.js'), true);
        }
        wp_enqueue_script('wdt-tabella-conversation', WDT_ROOT_URL . 'assets/js/tabella/conversation.js', [$editorDependency], (string) filemtime(WDT_ROOT_PATH . 'assets/js/tabella/conversation.js'), true);
        if (in_array($hook, ['wpdatatables_page_wpdatatables-constructor','wpdatatables_page_wpdatatables-chart-wizard'], true)) wp_enqueue_script('wdt-tabella-editor-host', WDT_ROOT_URL.'assets/js/tabella/editor-host.js', ['wdt-tabella-conversation'], (string)filemtime(WDT_ROOT_PATH.'assets/js/tabella/editor-host.js'), true);
        wp_localize_script('wdt-tabella-setup', 'wdtTabellaSetup', [
            'editorContext'=>in_array($hook, ['wpdatatables_page_wpdatatables-constructor','wpdatatables_page_wpdatatables-chart-wizard'], true) ? ['kind'=>$hook === 'wpdatatables_page_wpdatatables-chart-wizard' ? 'chart' : 'table', 'id'=>absint($_GET[$hook === 'wpdatatables_page_wpdatatables-chart-wizard' ? 'chart_id' : 'table_id'] ?? 0)] : null,
            'chartLibraryUrl'=>WDT_JS_PATH . 'wdtcharts/chartjs/Chart.js',
            'sourceSupported'=>$sources,
            'edition'=>$edition::client(),
            'constructorUrl'=>admin_url('admin.php?page=wpdatatables-constructor&wdt_ui=preview'),
            'restUrl' => rest_url('wpdatatables/v1/tabella/'), 'nonce' => wp_create_nonce('wp_rest'),
            'labels' => [
                'liveSimple' => __('Edit cells with Tabella AI', 'wpdatatables'),
                'liveSimpleSave' => __('Save Changes', 'wpdatatables'),
                'liveSimpleUndone' => __('Cell changes undone in this editor.', 'wpdatatables'),
                'liveSimpleHelp' => __('Changes appear directly in this table. Undo is available; Save Changes publishes your edits.', 'wpdatatables'),
                /* translators: 1: number of cells in the table, 2: largest supported number of cells */
                'liveSimpleTooLarge' => __('This table has %1$d cells. Tabella AI can edit Simple tables with up to %2$d cells, so this one has to be edited in the table editor. Nothing was changed.', 'wpdatatables'),
                'liveSimpleTooHeavy' => __('The content and formatting of this table are too large for Tabella AI to read in one request, so it has to be edited in the table editor. Nothing was changed.', 'wpdatatables'),
                'liveSimpleClearTitle' => __('Clear the whole table?', 'wpdatatables'),
                /* translators: 1: number of filled cells, 2: number of formatted cells, 3: number of merged blocks */
                'liveSimpleClearText' => __('This empties every filled cell (%1$d) and removes all cell formatting (%2$d cells), custom column widths and row heights, and merged blocks (%3$d). Rows and columns stay. Undo brings everything back until you save.', 'wpdatatables'),
                'liveSimpleClearConfirm' => __('I understand that the whole table will be cleared.', 'wpdatatables'),
                'liveSimpleClearApply' => __('Clear table', 'wpdatatables'),
                'liveSimpleClearCancel' => __('Not now', 'wpdatatables'),
                'liveSimpleEditing' => __('A cell is still being edited. Finish or cancel that edit, then send the request again.', 'wpdatatables'),
                'liveAppearanceStale' => __('The editor changed while this request was running. Your edits were kept. Please send the request again.', 'wpdatatables'),
                'rowReview' => __('Review data changes', 'wpdatatables'),
                'rowInsert' => __('New row', 'wpdatatables'),
                'rowUpdate' => __('Update row', 'wpdatatables'),
                'rowDelete' => __('Delete row', 'wpdatatables'),
                /* translators: %d: number of rows */
                'rowDeleteTitle' => __('Rows to delete permanently: %d', 'wpdatatables'),
                /* translators: %d: number of rows */
                'rowDeleteConfirm' => __('I understand that %d row(s) will be permanently deleted and cannot be restored from here.', 'wpdatatables'),
                'rowReviewRestored' => __('This data review was prepared before the editor was reloaded and can still be applied. Nothing has been applied yet.', 'wpdatatables'),
                'rowApply' => __('Apply row changes', 'wpdatatables'),
                'rowDiscard' => __('Dismiss review', 'wpdatatables'),
                'rowApplied' => __('Data changes saved. Reload the editor to see the updated table.', 'wpdatatables'),
                'rowReload' => __('Reload table', 'wpdatatables'),
                'rowApplyTimeout' => __('No confirmation arrived. Press Apply again to check; rows are never written twice.', 'wpdatatables'),
                'liveAppearance' => __('Design and configure this table', 'wpdatatables'),
                'liveAppearanceHelp' => $edition::supports('per_table_skin')
                    ? __('Choose a skin, refine columns, add badges or images, and configure table features. Review the draft here; Save Changes publishes it.', 'wpdatatables')
                    : __('Refine columns and configure table features. Review the draft here; Save Changes publishes it.', 'wpdatatables'),
                'liveConfigurationRebuild' => $edition::supports('formulas')
                    ? __('Applied to your unsaved editor. Appearance changes are previewed here; formulas, totals, column order, filtering and other table features take effect after Save Changes and reload.', 'wpdatatables')
                    : __('Applied to your unsaved editor. Appearance changes are previewed here; other table settings take effect after Save Changes and reload.', 'wpdatatables'),
                'liveAppearanceApplied' => __('Applied to your unsaved editor. Use Save Changes when ready.', 'wpdatatables'),
                'liveAppearanceNone' => __('Nothing was changed in the editor.', 'wpdatatables'),
                'shortcodesNote' => __('Paste a shortcode into any page or post. It shows the value from the saved table, so save your changes first.', 'wpdatatables'),
                'shortcodeCopy' => __('Copy', 'wpdatatables'),
                'shortcodeCopied' => __('Copied', 'wpdatatables'),
                'liveAppearanceUndo' => __('Undo table changes', 'wpdatatables'),
                'liveAppearanceUndone' => __('Appearance change undone in this editor.', 'wpdatatables'),
                'liveAppearanceUnavailable' => __('Live configuration is not available for this table in the current editor. Reload the editor and try again.', 'wpdatatables'),
                /* translators: %s: column display name */
                'liveAppearanceColumnPanel' => __('The “%s” column settings panel has edits that are not applied yet. Apply or cancel them first. Nothing was changed.', 'wpdatatables'),
                /* translators: 1: column display name, 2: list of settings */
                'liveAppearanceColumnPanelFields' => __('The “%1$s” column settings panel has edits that are not applied yet, and applying it would overwrite: %2$s. Apply or cancel the panel first. Nothing was changed.', 'wpdatatables'),
                'columnFieldLabels' => $edition::supports('live_appearance') ? \WPDataTables\Services\Tabella\LiveAppearanceService::lockLabels() : [],

                'researchSources' => __('Provider-researched snapshot · Review sources and usage terms', 'wpdatatables'),
                /* translators: 1: rows updated, 2: rows added, 3: rows deleted */
                'rowReplaceCount' => __('Sourced values: %1$d rows updated, %2$d added, %3$d deleted. Kept rows keep their IDs.', 'wpdatatables'),
                /* translators: %s: date and time */
                'researchRetrieved' => __('Retrieved %s.', 'wpdatatables'),
                'researchMappingTitle' => __('Column matching (source → table)', 'wpdatatables'),
                'researchRunning' => __('Searching public sources with web search. This can take up to a minute…', 'wpdatatables'),
                'researchMapping' => __('Matching the sourced data to your columns…', 'wpdatatables'),
                'researchRetry' => __('Try this step again', 'wpdatatables'),
                'researchStart' => __('Start web search', 'wpdatatables'),
                'researchCancel' => __('Not now', 'wpdatatables'),
                'researchCancelled' => __('The web search was not started. Nothing has changed.', 'wpdatatables'),
                'researchTimeout' => __('This step took too long and was stopped here. Nothing has changed. It may still finish in the background; wait a moment, then try the step again.', 'wpdatatables'),
                'chartReview' => __('Review chart creation', 'wpdatatables'),
                'chartCreate' => __('Create reviewed chart and data source', 'wpdatatables'),
                'chartCreateExisting' => __('Create reviewed chart', 'wpdatatables'),
                'openCreatedChart' => __('Open chart in editor →', 'wpdatatables'),
                'useTable' => __('Use table #%d', 'wpdatatables'),
                'useChart' => __('Use chart #%d', 'wpdatatables'),
                'openEditor' => __('Open editor ↗', 'wpdatatables'),
                'chartSample' => __('Data preview · first 100 rows · rendered with Chart.js', 'wpdatatables'),
                'chartLiveSample' => __('Preview from the newest sample rows · the saved chart reads every matching item of the live table · rendered with Chart.js', 'wpdatatables'),
                /* translators: 1: number of matching items, 2: content type label */
                'chartLiveSource' => __('Live WordPress content · %1$s matching published items · %2$s. The table and the chart are created together; the chart follows the live table.', 'wpdatatables'),
                /* translators: 1: number of counted items, 2: content type label, 3: grouping label, 4: groups shown, 5: groups found */
                'chartSnapshot' => __('Snapshot · %1$s published %2$s counted by %3$s just now · %4$s of %5$s groups. The table and chart keep these numbers and do not update when the content changes.', 'wpdatatables'),
                'chartSnapshotRepeats' => __('An item with several terms is counted once in each of them.', 'wpdatatables'),
                'chartVisual' => __('Data preview · rendered with Chart.js', 'wpdatatables'),
                'chartPreviewLoading' => __('Loading chart preview…', 'wpdatatables'),
                'chartCreated' => __('Your chart is ready. Open the editor to preview, style and copy its shortcode.', 'wpdatatables'),
                'chartReviewNote' => __('Review the chart type, source and columns below. Nothing is created until you approve.', 'wpdatatables'),

                'editorReload'=>__('Save your manual changes and reload the editor before continuing. After AI saves, reload before making another edit.','wpdatatables'),
                'formSelect'=>__('Choose a connected form','wpdatatables'),
                'formFields'=>__('Fields to display (select one or more)','wpdatatables'),
                'formLoading'=>__('Loading available forms…','wpdatatables'),
                'formEmpty'=>__('No eligible forms found. Check the integration in the native constructor.','wpdatatables'),
                'formNote'=>__('Linked to form submissions. New entries appear through the native integration; submission changes stay in the form plugin.','wpdatatables'),
                'sourceRefresh'=>__('Refresh source preview','wpdatatables'),
                'sourceReady'=>$edition::supports('source_import')
                    ? __('Your data is ready to review. Choose a linked table to keep reading the same URL, or import a separate editable copy into the database.','wpdatatables')
                    : __('Your data is ready to review. A linked table keeps reading the same file or URL.','wpdatatables'),
                'sourceCsv'=>$edition::supports('google_sheets') ? __('CSV / Google Sheets','wpdatatables') : __('CSV','wpdatatables'),
                'sourceExcel'=>__('Excel','wpdatatables'),
                'sourceJson'=>__('JSON API','wpdatatables'),
                'addData' => __('Add data', 'wpdatatables'),
                'chooseMedia' => __('Media Library', 'wpdatatables'),
                'editorChatTitle' => __('Let’s refine this view', 'wpdatatables'),
                'newChatTitle' => __('Let’s create something new', 'wpdatatables'),
                'editorGreeting' => __('I’m focused on the table or chart open in this editor. What would you like to change?', 'wpdatatables'),
                'newGreeting' => __('Describe what you want to create, or bring a file or link. I’ll prepare a draft for you to review.', 'wpdatatables'),
                'sourceAuto' => __('Detect automatically', 'wpdatatables'),
                'sourceOptions' => __('Title, forms and format options', 'wpdatatables'),
                'sourceUrl' => __('Public data URL', 'wpdatatables'),
                'sourceType' => __('Data format', 'wpdatatables'),
                'sourceTitle' => __('Table title', 'wpdatatables'),
                'sourcePreview' => __('Preview this source', 'wpdatatables'),
                'sourcePreparing' => __('Reading your data…', 'wpdatatables'),
                'sourceIntro' => __('Choose a WordPress media file, a public data URL, or an enabled IvyForms/Forminator form. Preview reads the selected source without creating a table. Standard WordPress upload limits and permissions apply. Tabella previews files up to 5 MB; larger files can use the existing importer.', 'wpdatatables'),
                'mappingSample' => __('Database import preview: selected columns and labels, up to 20 source rows. Linking uses the original source columns.','wpdatatables'),
                'mappingTitle' => __('Choose columns for database import', 'wpdatatables'),
                'mappingHelp' => __('Include columns, set their labels and choose types. These choices apply only to a database import; linking keeps the original source. Numeric types follow your wpDataTables number format. Automatic detection uses the existing importer.', 'wpdatatables'),
                'mappingLabel' => __('Column label', 'wpdatatables'),
                'mappingType' => __('Column type', 'wpdatatables'),
                'mappingTypes' => ['auto'=>__('Automatic','wpdatatables'),'string'=>__('Text','wpdatatables'),'int'=>__('Whole number','wpdatatables'),'float'=>__('Decimal','wpdatatables')],
                'mappingSave' => __('Check column choices', 'wpdatatables'),
                'mappingPending' => __('Check these choices before creating the table.', 'wpdatatables'),
                'mappingChecked' => __('Column choices checked against the full file. Ready to import.', 'wpdatatables'),
                'sourceReview' => __('Review your source', 'wpdatatables'),
                'sourceUntitled' => __('My data table', 'wpdatatables'),
                'sourceSample' => __('Sample of up to 20 rows. Creation uses the full accepted file, not just this sample. First draft: up to 5 MB and 100 columns.', 'wpdatatables'),
                'sourceLink' => __('Create linked table', 'wpdatatables'),
                'sourceImport' => __('Import to database', 'wpdatatables'),
                'sourceLinkNote' => __('Linked: reads the same URL. Replacing a media file must keep its URL; a new upload has a new URL.', 'wpdatatables'),
                'sourceImportNote' => __('Import: creates a separate editable database copy. It does not automatically sync with the original file.', 'wpdatatables'),
                'sourceImportUnavailable' => __('Database import is unavailable for this source or edition. You can still create a linked table.', 'wpdatatables'),
                'sourceFallback' => __('Open existing source editor', 'wpdatatables'),
                'bulkMatch'=>__('Item match','wpdatatables'),
                'bulkSearched'=>__('Accessible tables checked','wpdatatables'),
                'bulkReview' => __('Review data changes', 'wpdatatables'),
                'bulkReady' => __('Your data-change review is ready. Check the matching rows and skipped cells before applying.', 'wpdatatables'),
                'bulkScope' => __('Exact item matches in accessible Simple Tables and editable local SQL/manual tables. No changes are saved until you approve. Unsupported tables and cells are listed below.', 'wpdatatables'),
                'bulkEmpty' => __('No changed rows matched. Refine the item name or numeric column name in chat.', 'wpdatatables'),
                'bulkSkipped' => __('Tables or cells skipped', 'wpdatatables'),
                'bulkSaved' => __('Reviewed data changes saved', 'wpdatatables'),
                'bulkCount' => __('Matching changes', 'wpdatatables'),
                'embedTitle' => __('Add to your website', 'wpdatatables'),
                'embedHelp' => __('Copy this shortcode into a WordPress Shortcode block, or select the table in the wpDataTables block.', 'wpdatatables'),
                'copyShortcode' => __('Copy shortcode', 'wpdatatables'),
                'copied' => __('Copied', 'wpdatatables'),
                'sourceClose' => __('Close data panel', 'wpdatatables'),
                'cellsReview' => __('Review cell changes', 'wpdatatables'),
                'cellsSaved' => __('Cell changes saved', 'wpdatatables'),
                'cellsScope' => __('Review the cell content and formatting changes before saving. Other cells and table settings stay unchanged.', 'wpdatatables'),
                'cellsScopeSaved' => __('The reviewed cell changes were saved. Reload the editor to see the saved version before making further edits.', 'wpdatatables'),
                'settingsReview' => __('Review table settings', 'wpdatatables'),
                'settingsSaved' => __('Settings saved', 'wpdatatables'),
                'settingsScopeSaved' => __('Only the reviewed settings were changed. Your table keeps its ID, data and source.', 'wpdatatables'),
                'settingsScope' => __('Review these changes before saving. Table data, source and other settings stay unchanged.', 'wpdatatables'),
                'settingsApply' => __('Apply reviewed changes', 'wpdatatables'),
                'settingsApplying' => __('Saving reviewed changes…', 'wpdatatables'),
                'settingsDiscard' => __('Discard review', 'wpdatatables'),
                'settingsOpen' => __('Open editor →', 'wpdatatables'),
                'settingEmpty' => __('Not set', 'wpdatatables'),
                'settingEnabled' => __('Enabled', 'wpdatatables'),
                'settingDisabled' => __('Disabled', 'wpdatatables'),
                'settingFields' => ['height'=>__('Height (px)','wpdatatables'),'display_header'=>__('Column label','wpdatatables'),'visible'=>__('Visible','wpdatatables'),'width'=>__('Width (px or %)','wpdatatables'),'text_before'=>__('Prefix','wpdatatables'),'text_after'=>__('Suffix','wpdatatables'),'title'=>__('Title','wpdatatables'),'sorting'=>__('Sorting','wpdatatables'),'filtering'=>__('Column filters','wpdatatables'),'responsive'=>__('Responsive layout','wpdatatables'),'pagination'=>__('Pagination','wpdatatables'),'global_search'=>__('Search','wpdatatables'),'display_length'=>__('Rows per page','wpdatatables')],
                'editorWait' => __('Please wait for the current reply or operation to finish.', 'wpdatatables'),
                'editorTitle' => __('Table editor', 'wpdatatables'),
                'editorSaved' => __('Table created', 'wpdatatables'),
                'editorUnsaved' => __('Unsaved table draft', 'wpdatatables'),
                'editorUndo' => __('Undo', 'wpdatatables'),
                'editorEdit' => __('Edit data & columns', 'wpdatatables'),
                'editorPostsFooter' => __('Refine the live source columns and skin with Tabella AI. Creating a table requires your approval.', 'wpdatatables'),
                'editorPostsCaption' => __('Live WordPress content · Up to 20 sample rows. Saving links all matching published, non-password-protected items. Refine the content type, columns and skin in chat; the content itself stays managed in WordPress.', 'wpdatatables'),
                /* translators: 1: number of matching items, 2: content type label */
                /* translators: %s: active taxonomy filters */
                'editorPostsFilter' => __('Filter · %s', 'wpdatatables'),
                'editorPostsTotal' => __('%1$s matching published items · %2$s', 'wpdatatables'),
                'editorCaption' => __('Native table preview · Your website theme may affect the published appearance.', 'wpdatatables'),
                'editorTableTitle' => __('Table title', 'wpdatatables'),
                'editorColumn' => __('Column', 'wpdatatables'),
                'editorCancel' => __('Cancel edits', 'wpdatatables'),
                'editorUpdate' => __('Update draft', 'wpdatatables'),
                'editorPreview' => __('Table preview', 'wpdatatables'),
                'editorRetry' => __('Retry preview', 'wpdatatables'),
                'editorRendering' => __('Preparing your table preview…', 'wpdatatables'),
                'editorFooter' => __('Refine this draft with Tabella AI or edit the sample directly. Creating a table requires your approval.', 'wpdatatables'),
                'thinking' => __('Tabella AI is thinking', 'wpdatatables'),
                'thinkingStages' => [__('Tabella AI is brewing ideas', 'wpdatatables'), __('Tabella AI is exploring the possibilities', 'wpdatatables'), __('Tabella AI is shaping your next step', 'wpdatatables')],
                'chatError' => __('I couldn’t get a reply. Please try again; your message is still here.', 'wpdatatables'),
                'openItems' => __('Open in wpDataTables', 'wpdatatables'),
                'plan' => __('Your plan', 'wpdatatables'),
                'planNote' => __('Refine this plan in chat. Review each proposed change before applying it; remaining steps do not run automatically.', 'wpdatatables'),
                'continuePlan' => __('Prepare next step', 'wpdatatables'),
                'planPending' => __('Planned', 'wpdatatables'),
                'planReview' => __('Awaiting review', 'wpdatatables'),
                'planCompleted' => __('Completed', 'wpdatatables'),
                'planBlocked' => __('Needs attention', 'wpdatatables'),
                'planInput' => __('Needs your input', 'wpdatatables'),
                'stagesPreview' => __('✓ Draft prepared · ✓ Data validated · Awaiting your approval', 'wpdatatables'),
                'stagesCreated' => __('✓ Draft prepared · ✓ Data validated · ✓ Table created', 'wpdatatables'),
                'previewNote' => __('Unsaved data preview · Review all columns and rows. Ask for changes in chat. Create saves this table; styling continues in the editor.', 'wpdatatables'),
                'createReviewed' => __('Create this reviewed table', 'wpdatatables'),
                'openCreated' => __('Open created table in editor →', 'wpdatatables'),
                'creating' => __('Creating your reviewed table…', 'wpdatatables'),
                'created' => __('Your table is ready. Open the editor to continue.', 'wpdatatables'),
                'stagesRecovery' => __('Creation interrupted · Review before starting over', 'wpdatatables'),
                'discardDraft' => __('Discard draft and start over', 'wpdatatables'),
                'resetConfirm' => __('Discard draft and start a new conversation', 'wpdatatables'),
                'resetCancel' => __('Keep this draft', 'wpdatatables'),
                'resetReview' => __('Check Browse Tables for a partial or completed table first. Start a new draft? This will not delete any tables.', 'wpdatatables'),
                'reviewCreation' => __('Check Browse Tables before retrying: creation may have been interrupted.', 'wpdatatables'),
                'you' => __('You', 'wpdatatables'),
                'assistant' => __('Tabella AI', 'wpdatatables'),
                'chatLimit' => __('Start a new conversation to continue; this preview keeps up to six exchanges.', 'wpdatatables'),
                'checking' => __('I’m checking WordPress’s connector status…', 'wpdatatables'),
                'testing' => __('I’m sending the test greeting. No site data is included…', 'wpdatatables'),
                'networkError' => __('I couldn’t complete that request. Check your connection and try again. Your idea is still here.', 'wpdatatables'),
                'sessionError' => __('Your session expired or access changed. Reload this page to sign in again; copy your idea first if browser storage is unavailable.', 'wpdatatables'),
                'setup' => __('Set up Tabella AI', 'wpdatatables'), 'continue' => __('Send message', 'wpdatatables'),
                'connectionError' => __('Connection needs attention · Check setup', 'wpdatatables'),
                'configured' => __('Provider connected', 'wpdatatables'), 'verified' => __('Provider verified', 'wpdatatables'),
                'offline' => __('Provider not enabled', 'wpdatatables'),
                'defaultModel' => __('WordPress / plugin default', 'wpdatatables'),
            ],
        ]);
    }
}
