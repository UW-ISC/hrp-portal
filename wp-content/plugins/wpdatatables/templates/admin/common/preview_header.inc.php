<?php defined('ABSPATH') or die('Access denied.'); ?>
<header class="wdt-browse-heading">
    <div class="wdt-browse-brand"><img src="<?php echo esc_url(WDT_ROOT_URL . 'assets/img/logo.svg'); ?>" alt="wpDataTables"></div>
    <div class="wdt-header-tools">
        <?php if (!empty($wdtEditorPreview)) : ?><button type="button" class="wdt-editor-ai-toggle" aria-controls="wdt-editor-ai" aria-expanded="false"><span class="wdt-tabella-character" aria-hidden="true"></span><?php esc_html_e('Ask Tabella AI', 'wpdatatables'); ?></button><?php endif; ?>
        <button type="button" class="wdt-theme-toggle" data-light-label="<?php esc_attr_e('Light mode', 'wpdatatables'); ?>" data-dark-label="<?php esc_attr_e('Dark mode', 'wpdatatables'); ?>"><span aria-hidden="true">◐</span> <span class="wdt-theme-label"><?php esc_html_e('Dark mode', 'wpdatatables'); ?></span></button>
        <a class="wdt-classic-link" href="<?php echo esc_url(add_query_arg('wdt_ui', 'classic')); ?>"><?php esc_html_e('Switch to classic', 'wpdatatables'); ?> ↗</a>
    </div>
</header>

<div class="wp-header-end"></div>
<?php if (!empty($wdtEditorPreview)) include WDT_TEMPLATE_PATH.'admin/tabella/editor-host.inc.php'; ?>
