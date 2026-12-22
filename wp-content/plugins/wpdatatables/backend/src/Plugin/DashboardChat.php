<?php
namespace WPDataTables\Plugin;

defined('ABSPATH') or die('Access denied.');

/** Each user can hide the Tabella AI chat on the Dashboard; the choice is remembered until they show it again. */
final class DashboardChat
{
    const META = 'wdt_tabella_dashboard_hidden';
    const ARG = 'wdt_tabella_chat';

    public static function register(): void
    {
        if (is_admin()) add_action('admin_init', [self::class, 'handle']);
    }

    public static function hidden(): bool
    {
        $user = get_current_user_id();
        return $user && get_user_meta($user, self::META, true);
    }

    public static function url(bool $show): string
    {
        return wp_nonce_url(admin_url('admin.php?page=wpdatatables-dashboard&' . self::ARG . '=' . ($show ? 'show' : 'hide')), self::ARG);
    }

    public static function handle(): void
    {
        if (wp_doing_ajax() || !isset($_GET['page'], $_GET[self::ARG]) || $_GET['page'] !== 'wpdatatables-dashboard' || !is_string($_GET[self::ARG])) return;
        check_admin_referer(self::ARG);
        $user = get_current_user_id();
        if ($_GET[self::ARG] === 'hide') update_user_meta($user, self::META, 1);
        elseif ($_GET[self::ARG] === 'show') delete_user_meta($user, self::META);
        wp_safe_redirect(admin_url('admin.php?page=wpdatatables-dashboard'));
        exit;
    }

    public static function uninstall(): void
    {
        delete_metadata('user', 0, self::META, '', true);
    }
}
