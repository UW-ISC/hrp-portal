<?php
/** Shared scripted setup; no LLM conversation or site scan in this slice. */
defined('ABSPATH') or die('Access denied.');
$wdtTabellaStatus = $wdtTabellaStatus ?? (new \WPDataTables\Services\Tabella\ConnectionService())->status();
?>
<?php if (empty($wdtTabellaDashboard)) : ?>
<div class="wdt-browse-chat-settings"><button type="button" class="wdt-browse-setup-toggle" aria-expanded="<?php echo $wdtTabellaStatus['available'] ? 'false' : 'true'; ?>" <?php echo $wdtTabellaStatus['available'] ? '' : 'hidden'; ?>><?php esc_html_e('Connection settings', 'wpdatatables'); ?></button></div>
<?php endif; ?>
<section <?php echo empty($wdtTabellaDashboard) && $wdtTabellaStatus['available'] ? 'hidden' : ''; ?> class="wdt-tabella-setup" data-wdt-tabella-setup data-status="<?php echo esc_attr(wp_json_encode($wdtTabellaStatus)); ?>" aria-label="<?php esc_attr_e('Tabella AI setup guide', 'wpdatatables'); ?>">
    <div class="wdt-tabella-guide-heading"><span class="wdt-tabella-character" aria-hidden="true"></span><div><span class="wdt-tabella-guide-eyebrow"><?php esc_html_e('LET’S GET ACQUAINTED', 'wpdatatables'); ?></span><h2><?php esc_html_e('Your data guide, ready when you are.', 'wpdatatables'); ?></h2></div></div>
    <p class="wdt-tabella-introduction"><?php echo esc_html(\WPDataTables\Services\Tabella\Identity::introduction()); ?></p>
    <div class="wdt-tabella-questions" aria-label="<?php esc_attr_e('Questions about Tabella AI', 'wpdatatables'); ?>">
        <button type="button" data-tabella-question="help"><?php esc_html_e('What can we do together?', 'wpdatatables'); ?></button>
        <button type="button" data-tabella-question="privacy"><?php esc_html_e('What will you share?', 'wpdatatables'); ?></button>
        <button type="button" data-tabella-question="cost"><?php esc_html_e('Do I need a subscription?', 'wpdatatables'); ?></button>
    </div>
    <div class="wdt-tabella-answer" role="status" aria-live="polite" hidden></div>
    <template data-tabella-answer="help"><?php echo esc_html(\WPDataTables\Services\Tabella\Edition::supports('manual_tables')
        ? __('I can walk you through setup now. Once your provider is ready, we can open the existing table or chart builder and use the AI features available in your edition. You can discuss your idea here. Supported editions can prepare a small manual-table draft, review its data and explicitly create it. Manual creation always remains available.', 'wpdatatables')
        : __('I can walk you through setup now. Once your provider is ready, we can create Simple tables, link CSV, Excel or JSON files and form entries, build Chart.js and Google charts, and adjust table settings together. I prepare a draft, you review it, and nothing is created or saved until you approve. The table and chart wizards always remain available.', 'wpdatatables')); ?></template>
    <template data-tabella-answer="privacy"><?php esc_html_e('Opening this guide does not scan your website or send your idea to a model. WordPress manages provider credentials. The optional test sends only a fixed greeting. When you send a chat message, your configured provider receives the recent conversation and its saved draft, the names, stored descriptions and columns of tables and charts the assistant looks up, a sample of a source you add, and, in the editor, the open table’s settings or a Simple table’s cell text. No site scan is included.', 'wpdatatables'); ?></template>
    <template data-tabella-answer="cost"><?php esc_html_e('Use an AI provider supported by your WordPress connector. Provider API usage is billed under that account; a consumer chat subscription may not include API credits. This setup guide is free to use. The test greeting uses a small amount of provider credit.', 'wpdatatables'); ?></template>
    <ol class="wdt-tabella-steps"><li><b>1</b><?php esc_html_e('Connect in WordPress', 'wpdatatables'); ?></li><li><b>2</b><?php esc_html_e('Check & test', 'wpdatatables'); ?></li><li><b>3</b><?php esc_html_e('Continue your idea', 'wpdatatables'); ?></li></ol>
    <div class="wdt-tabella-connection" data-state="<?php echo esc_attr($wdtTabellaStatus['state']); ?>">
        <p class="wdt-tabella-status" role="status" aria-live="polite"><?php echo esc_html($wdtTabellaStatus['message']); ?></p>
        <?php if (current_user_can('manage_options')) : ?>
        <div class="wdt-tabella-connection-actions"><a class="wdt-tabella-settings btn btn-primary" target="_blank" rel="noopener" href="<?php echo esc_url($wdtTabellaStatus['settingsUrl'] ?: admin_url('options-connectors.php')); ?>"><?php echo esc_html($wdtTabellaStatus['settingsLabel'] ?: __('Open WordPress settings', 'wpdatatables')); ?> ↗</a>
        <button type="button" class="wdt-tabella-refresh"><?php esc_html_e('I’ve connected it — check again', 'wpdatatables'); ?></button>
        </div>
        <div class="wdt-tabella-test" <?php echo $wdtTabellaStatus['available'] ? '' : 'hidden'; ?>>
            <label><?php esc_html_e('Preferred text model', 'wpdatatables'); ?><select class="wdt-tabella-model"></select></label>
            <p><?php esc_html_e('This sends one fixed greeting, not your idea or site data. It may use provider credit. Your existing AI service may fall back to another configured model.', 'wpdatatables'); ?></p>
            <button type="button" class="wdt-tabella-test-button"><?php esc_html_e('Send test greeting', 'wpdatatables'); ?></button>
        </div>
        <?php endif; ?>
    </div>
    <p class="wdt-tabella-scope-note" id="wdt-tabella-setup-note"><?php esc_html_e('Connection doesn’t create any tables or perform any actions on your website.', 'wpdatatables'); ?></p>
</section>

<?php if (empty($wdtTabellaDashboard)) include __DIR__ . '/conversation.inc.php'; ?>
