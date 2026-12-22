<?php
namespace WPDataTables\Plugin;

defined('ABSPATH') or die('Access denied.');

/**
 * "What's new" popup on the plugin's admin pages, shown to each user once per release.
 * Change RELEASE (and the highlights in the template) when a new release should be announced.
 */
final class WhatsNew
{
    const RELEASE = 'tabella-ai';
    const META = 'wdt_whats_new_seen';
    const ACTION = 'wdtDismissWhatsNew';

    public static function register(): void
    {
        if (!is_admin()) return;
        add_action('admin_enqueue_scripts', [self::class, 'enqueue'], 40);
        add_action('wp_ajax_' . self::ACTION, [self::class, 'dismiss']);
    }

    private static function due(): bool
    {
        $page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';
        if (strpos($page, 'wpdatatables') !== 0 || in_array($page, ['wpdatatables-welcome-page', 'wpdatatables-getting-started'], true)) return false;
        $user = get_current_user_id();
        return $user && get_user_meta($user, self::META, true) !== self::RELEASE;
    }

    public static function enqueue(): void
    {
        if (!self::due()) return;
        wp_enqueue_style('wdt-whats-new', WDT_ROOT_URL . 'assets/css/admin/whats-new.css', [], (string) filemtime(WDT_ROOT_PATH . 'assets/css/admin/whats-new.css'));
        wp_enqueue_script('wdt-whats-new', WDT_ROOT_URL . 'assets/js/update/whats-new.js', [], (string) filemtime(WDT_ROOT_PATH . 'assets/js/update/whats-new.js'), true);
        add_action('admin_footer', [self::class, 'render']);
    }

    public static function render(): void
    {
        include WDT_ROOT_PATH . 'templates/admin/common/whats_new.inc.php';
    }

    /** Other changes of the release; the Premium edition keeps them in WDTTools::getUpdateInfo(). */
    public static function changes(): array
    {
        $info = method_exists('WDTTools', 'getUpdateInfo') ? \WDTTools::getUpdateInfo() : [];
        $groups = [];
        foreach (['features' => __('Features', 'wpdatatables'), 'improvements' => __('Improvements', 'wpdatatables'), 'bugfixes' => __('Bug fixes', 'wpdatatables')] as $key => $label) {
            if (!empty($info[$key]) && is_array($info[$key])) $groups[$label] = $info[$key];
        }
        return $groups;
    }

    public static function dismiss(): void
    {
        check_ajax_referer(self::ACTION, 'nonce');
        update_user_meta(get_current_user_id(), self::META, self::RELEASE);
        wp_send_json_success();
    }

    public static function uninstall(): void
    {
        delete_metadata('user', 0, self::META, '', true);
    }
}
