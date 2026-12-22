<?php
defined('ABSPATH') or die('Access denied.');

use WPDataTables\Plugin\DashboardChat;
use WPDataTables\Plugin\DesignMode;
use WPDataTables\Plugin\WhatsNew;
use WPDataTables\Services\Tabella\Access;
use WPDataTables\Services\Tabella\Edition;

$wdtNewTabella = Access::canUse();
$wdtNewClassic = (bool) get_user_meta(get_current_user_id(), DesignMode::META, true);
$wdtNewDashboard = admin_url('admin.php?page=wpdatatables-dashboard');
$wdtNewChanges = WhatsNew::changes();
$wdtNewChangelog = Edition::NAME === 'lite' ? 'https://wordpress.org/plugins/wpdatatables/#developers' : 'https://wpdatatables.com/help/whats-new-changelog/';
?>
<div id="wdt-whats-new" class="wdt-wn" hidden data-action="<?php echo esc_attr(WhatsNew::ACTION); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(WhatsNew::ACTION)); ?>">
    <div class="wdt-wn-backdrop" data-wn-close></div>
    <div class="wdt-wn-dialog" role="dialog" aria-modal="true" aria-labelledby="wdt-wn-title" tabindex="-1">
        <button type="button" class="wdt-wn-close" data-wn-close aria-label="<?php esc_attr_e('Close', 'wpdatatables'); ?>">×</button>

        <section class="wdt-wn-hero">
            <div class="wdt-wn-hero-copy">
                <p class="wdt-wn-eyebrow"><?php echo esc_html(sprintf(__('New in wpDataTables %s', 'wpdatatables'), WDT_CURRENT_VERSION)); ?></p>
                <h2 id="wdt-wn-title"><?php esc_html_e('Meet Tabella AI, your data guide', 'wpdatatables'); ?></h2>
                <p class="wdt-wn-lead"><?php esc_html_e('Describe the table or chart you need and Tabella AI prepares it with you, right from the Dashboard.', 'wpdatatables'); ?></p>
                <ul class="wdt-wn-points">
                    <li><?php esc_html_e('Create tables and charts by chatting.', 'wpdatatables'); ?></li>
                    <li><?php esc_html_e('Start from an idea, a file or your form entries.', 'wpdatatables'); ?></li>
                    <li><?php esc_html_e('You review every draft. Nothing is saved until you approve it.', 'wpdatatables'); ?></li>
                </ul>
                <?php if ($wdtNewTabella) : ?>
                    <a class="wdt-wn-button" data-wn-go href="<?php echo esc_url(add_query_arg('wdt_ui', 'preview', DashboardChat::hidden() ? DashboardChat::url(true) : $wdtNewDashboard)); ?>"><?php esc_html_e('Try Tabella AI', 'wpdatatables'); ?> →</a>
                <?php endif; ?>
                <p class="wdt-wn-note"><?php esc_html_e('Tabella AI uses the WordPress AI integration with your own provider connector. Not using AI? Hide the chat from the Dashboard at any time.', 'wpdatatables'); ?></p>
            </div>
            <div class="wdt-wn-chat" aria-hidden="true">
                <span class="wdt-wn-bubble wdt-wn-bubble--user"><?php esc_html_e('Make a table of our 2026 sales by region.', 'wpdatatables'); ?></span>
                <span class="wdt-wn-bubble wdt-wn-bubble--ai"><svg viewBox="0 0 24 22" shape-rendering="crispEdges" focusable="false"><path fill="#8059ef" d="M6 3h10v2h2v11h-2v3H6v-3H4V5h2zM5 19h4v2H5zM13 19h4v2h-4z"/><path fill="#ec7ccc" d="M6 3h7v3H6zM4 6h7v4H4z"/><path fill="#52d9e2" d="M14 6h4v8h-4zM11 14h7v2h-7z"/><path fill="#bba5ff" d="M6 10h8v6H6z"/><path fill="#fff" d="M7 8h3v4H7zM13 8h3v4h-3z"/><path fill="#152133" d="M9 9h1v3H9zM13 9h1v3h-1zM9 14h5v1H9zM10 15h3v1h-3z"/><path fill="#52d9e2" d="M18 11h3V7h2v7h-5z"/><path fill="#283b65" d="M5 7V5h12v2H5zM3 7h3v6H3zM16 7h3v6h-3zM17 13v3h-5v-2h4v-1z"/><path fill="#edbd70" d="M20 1h1v2h2v1h-2v2h-1V4h-2V3h2zM1 3h1v2h2v1H2v2H1V6H0V5h1z"/></svg><?php esc_html_e('Here is a draft with 4 regions. Review it and I’ll create it.', 'wpdatatables'); ?></span>
                <span class="wdt-wn-grid"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
            </div>
        </section>

        <section class="wdt-wn-design">
            <div class="wdt-wn-themes" aria-hidden="true"><span class="wdt-wn-screen"><i></i><i></i><i></i></span><span class="wdt-wn-screen wdt-wn-screen--dark"><i></i><i></i><i></i></span></div>
            <div>
                <h3><?php esc_html_e('A redesigned wpDataTables', 'wpdatatables'); ?></h3>
                <p><?php esc_html_e('The Dashboard, table and chart lists, editors and settings have a cleaner look, with light and dark mode. Prefer the previous one? “Switch to classic” stays in the page header.', 'wpdatatables'); ?></p>
                <?php if ($wdtNewClassic) : ?>
                    <a class="wdt-wn-link" data-wn-go href="<?php echo esc_url(add_query_arg('wdt_ui', 'preview', $wdtNewDashboard)); ?>"><?php esc_html_e('Try the new design', 'wpdatatables'); ?> →</a>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($wdtNewChanges) : ?>
        <details class="wdt-wn-more">
            <summary><?php esc_html_e('Also in this update', 'wpdatatables'); ?></summary>
            <?php foreach ($wdtNewChanges as $wdtNewLabel => $wdtNewItems) : ?>
                <h4><?php echo esc_html($wdtNewLabel); ?></h4>
                <ul>
                    <?php foreach ($wdtNewItems as $wdtNewItem) : ?>
                        <li><?php echo esc_html($wdtNewItem['text'] ?? ''); ?><?php if (!empty($wdtNewItem['link'])) : ?> <a href="<?php echo esc_url($wdtNewItem['link']); ?>" target="_blank" rel="noopener"><?php esc_html_e('More in docs.', 'wpdatatables'); ?></a><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </details>
        <?php endif; ?>

        <footer class="wdt-wn-footer">
            <a href="<?php echo esc_url($wdtNewChangelog); ?>" target="_blank" rel="noopener"><?php esc_html_e('Full changelog', 'wpdatatables'); ?> ↗</a>
            <button type="button" class="wdt-wn-button wdt-wn-button--quiet" data-wn-close><?php esc_html_e('Got it', 'wpdatatables'); ?></button>
        </footer>
    </div>
</div>
