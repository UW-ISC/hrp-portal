<?php
namespace WPDataTables\Plugin;

defined('ABSPATH') or die('Access denied.');

/**
 * The redesigned admin is the default. "Switch to classic" is remembered per user until "Try the new design".
 * Templates and asset loaders read $_GET['wdt_ui'], so the mode is resolved once, before they run.
 */
final class DesignMode
{
    const META = 'wdt_classic_design';

    public static function register(): void
    {
        if (is_admin()) add_action('init', [self::class, 'resolve'], 1);
    }

    public static function resolve(): void
    {
        if (wp_doing_ajax() || empty($_GET['page']) || !is_string($_GET['page']) || strpos($_GET['page'], 'wpdatatables') !== 0) return;
        $requested = isset($_GET['wdt_ui']) && is_string($_GET['wdt_ui']) ? $_GET['wdt_ui'] : '';
        $user = get_current_user_id();
        if ($requested === 'classic') { if ($user) update_user_meta($user, self::META, 1); return; }
        if ($requested === 'preview') { if ($user) delete_user_meta($user, self::META); return; }
        if ($user && get_user_meta($user, self::META, true)) { unset($_GET['wdt_ui'], $_REQUEST['wdt_ui']); return; }
        $_GET['wdt_ui'] = $_REQUEST['wdt_ui'] = 'preview';
    }

    public static function uninstall(): void
    {
        delete_metadata('user', 0, self::META, '', true);
    }
}
