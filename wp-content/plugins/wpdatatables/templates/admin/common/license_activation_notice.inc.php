<?php defined('ABSPATH') or die("Cannot access pages directly."); ?>
<?php $activationUrl = admin_url('admin.php?page=wpdatatables-settings&activeTab=activation'); ?>
<div class="notice notice-info is-dismissible wpdt-license-activation-notice"
     data-nonce="<?php echo esc_attr(wp_create_nonce('wdt_license_activation_notice_dismiss')); ?>">
    <p>
        <strong><?php esc_html_e('Upcoming change!', 'wpdatatables'); ?></strong>
        <?php
        echo wp_kses(
            sprintf(
                /* translators: %s: link to the Activation settings tab */
                __('License activation will be required to use the Pro version of wpDataTables. Please activate your license in %s to avoid interruption.', 'wpdatatables'),
                '<a href="' . esc_url($activationUrl) . '">' . esc_html__('Settings → Activation', 'wpdatatables') . '</a>'
            ),
            array('a' => array('href' => array()))
        );
        ?>
    </p>
</div>
