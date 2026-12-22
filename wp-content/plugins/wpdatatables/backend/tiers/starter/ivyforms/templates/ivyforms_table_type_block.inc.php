<?php defined('ABSPATH') or die('Access denied.'); ?>
<div class="row wpdt-flex wdt-fifth-row">
    <div class="wdt-constructor-type-selecter-block col-sm-6">
        <div class="card" data-value="ivyforms">
            <div class="ribbon"><span>NEW</span></div>
            <div class="card-header">
                <?php if (isset($_GET['wdt_ui']) && $_GET['wdt_ui'] === 'preview') { $wdtWizardArtType = 'ivy'; include WDT_TEMPLATE_PATH.'admin/tabella/wizard-art.inc.php'; unset($wdtWizardArtType); } else { ?><img class="img-responsive"
                     src="<?php echo WDT_ASSETS_PATH ?>img/constructor/ivyforms.svg"><?php } ?>
            </div>
            <div class="card-body p-b-20 p-r-20 p-t-20">
                <h4 class="m-t-0 m-b-8 f-14"><?php esc_html_e('Create a data table linked to an IvyForms Form', 'wpdatatables'); ?>.</h4>
                <span><?php esc_html_e('Create a dynamic table from IvyForms submissions with customizable columns for all form fields and entry meta, perfect for managing and displaying form entry data in a clean, sortable layout.', 'wpdatatables'); ?></span>
            </div>
        </div>
    </div>
</div>