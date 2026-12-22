<?php defined('ABSPATH') or die('Access denied.'); ?>
<section class="wdt-wizard-tabella">
    <?php include WDT_TEMPLATE_PATH.'admin/tabella/wizard-art.inc.php'; ?>
    <div>
        <h3><?php esc_html_e('Start with Tabella AI', 'wpdatatables'); ?></h3>
        <?php $wdtWizardFull = \WPDataTables\Services\Tabella\Edition::supports('manual_tables'); ?>
        <p><?php echo esc_html(!empty($wdtWizardChart)
            ? ($wdtWizardFull
                ? __('Describe what you want to show. Tabella AI can help prepare supported charts and source data for your approval, or use the wizard below to configure it yourself.', 'wpdatatables')
                : __('Describe what you want to show. Tabella AI can prepare a Chart.js or Google chart from one of your tables for your approval, or use the wizard below to configure it yourself.', 'wpdatatables'))
            : ($wdtWizardFull
                ? __('Describe your table or bring your data. Work with Tabella AI to review supported sources and create a table when you are ready.', 'wpdatatables')
                : __('Describe a Simple table, or bring a CSV, Excel or JSON file. Tabella AI prepares it for your review and creates the table when you are ready.', 'wpdatatables'))); ?></p>
        <button type="button" class="btn btn-primary" data-wdt-open-tabella><?php esc_html_e('Open Tabella AI', 'wpdatatables'); ?></button>
    </div>
</section>
