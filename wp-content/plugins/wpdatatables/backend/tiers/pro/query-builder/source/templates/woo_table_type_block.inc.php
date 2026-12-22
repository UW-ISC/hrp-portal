<?php defined('ABSPATH') or die('Access denied.'); ?>

<div class="wdt-constructor-type-selecter-block col-sm-6">
    <div class="card" data-value="woo_commerce">
        <div class="ribbon"><span>NEW</span></div>
        <div class="card-header">
            <?php if (isset($_GET['wdt_ui']) && $_GET['wdt_ui'] === 'preview') { $wdtWizardArtType = 'woo'; include WDT_TEMPLATE_PATH.'admin/tabella/wizard-art.inc.php'; unset($wdtWizardArtType); } else { ?><img class="img-responsive"
                 src="<?php echo WDT_ASSETS_PATH ?>img/constructor/woo-commerce-table.png"><?php } ?>
        </div>
        <div class="card-body p-b-20 p-r-20 p-t-20">
            <h4 class="m-t-0 m-b-8 f-14"><?php esc_html_e('Build a WooCommerce Table', 'wpdatatables'); ?>.</h4>
            <span><?php esc_html_e('Create a detailed WooCommerce product table with selectable columns for all product details, and optional \'Add to Cart\' buttons for a seamless shopping integration.', 'wpdatatables'); ?></span>
        </div>
    </div>
</div>