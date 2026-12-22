<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/** In-admin AI uses the authenticated user's existing wpDataTables permissions. */
final class Access
{
    /** The edition is part of the scope: a draft prepared by the other edition is never resumed. */
    public static function scopeHash(): string {
        $p = Edition::permissions();
        $scope = [get_current_blog_id(), get_current_user_id(), current_user_can('manage_options'), Edition::NAME,
            [$p->canListTables(), $p->canListCharts(), $p->getAllowedTableIds(), $p->getAllowedChartIds(), $p->canCreateTables(), $p->canCreateCharts()]];
        return hash('sha256', wp_json_encode($scope));
    }
    public static function canUse(): bool {
        if (!is_user_logged_in()) return false;
        if (current_user_can('manage_options')) return true;
        $permissions = Edition::permissions();
        return $permissions->canListTables() || $permissions->canListCharts() || $permissions->canCreateTables() || $permissions->canCreateCharts();
    }
}
