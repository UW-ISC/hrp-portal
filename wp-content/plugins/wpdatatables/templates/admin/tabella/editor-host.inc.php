<?php defined('ABSPATH') or die('Access denied.'); ?>
<aside id="wdt-editor-ai" class="wdt-editor-ai" aria-label="<?php esc_attr_e('Tabella AI editor assistant', 'wpdatatables'); ?>" hidden>
    <header class="wdt-editor-ai-heading"><h2><?php esc_html_e('Tabella AI', 'wpdatatables'); ?></h2><button type="button" class="wdt-editor-ai-close" aria-label="<?php esc_attr_e('Close Tabella AI', 'wpdatatables'); ?>">×</button></header>
    <p class="wdt-editor-ai-context"><?php if (!empty($_GET['table_id']) || !empty($_GET['chart_id'])) esc_html_e('Save your manual changes before asking for an AI adjustment to this view.', 'wpdatatables'); else esc_html_e('Create a new table or chart with Tabella AI.', 'wpdatatables'); ?></p>
    <p class="wdt-editor-ai-dirty" role="status" hidden><?php esc_html_e('You have changed editor controls. Save or reload them before sending an AI request, so both views use the same version.', 'wpdatatables'); ?></p>
    <p class="wdt-editor-ai-reload" hidden role="status"><?php esc_html_e('The editor and saved version may differ. Save any manual changes first, then reload before continuing with AI. After AI saves, reload before saving from this editor.', 'wpdatatables'); ?> <a href="<?php echo esc_url(add_query_arg('wdt_ui','preview')); ?>"><?php esc_html_e('Reload editor', 'wpdatatables'); ?></a></p>
    <?php include WDT_TEMPLATE_PATH.'admin/tabella/setup.inc.php'; ?>
</aside>
