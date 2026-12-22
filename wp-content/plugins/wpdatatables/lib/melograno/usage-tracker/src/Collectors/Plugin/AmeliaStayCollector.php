<?php

declare (strict_types=1);
namespace WPDT\Melograno\UsageTracker\Collectors\Plugin;

use WPDT\Melograno\UsageTracker\Collectors\BaseCollector;
use WPDT\Melograno\UsageTracker\Collectors\ConsentNoticeCollectorInterface;
class AmeliaStayCollector extends BaseCollector implements ConsentNoticeCollectorInterface
{
    /** @var array<string, string> */
    private const LICENSE_TIER_MAP = ['free' => 'free', 'starter' => 'starter', 'basic' => 'basic', 'professional' => 'professional', 'developer' => 'developer'];
    /** @var list<string> */
    private const ALLOWED_PROPERTY_TYPES = ['hotel', 'vacation_rental', 'bnb', 'hostel', 'resort'];
    public function getPluginSlug() : string
    {
        return 'ameliastay';
    }
    public function getConsentOptionName() : string
    {
        return 'ameliastay_usage_tracking_consent';
    }
    public function getNoticeOptionName() : string
    {
        return 'ameliastay_show_usage_tracking_notice';
    }
    public function getOptInMigrationVersion() : ?string
    {
        return null;
    }
    public function shouldEnableConsentByDefault() : bool
    {
        return $this->isProPluginActive();
    }
    public function shouldShowAdminNotice() : bool
    {
        return \true;
    }
    public function shouldMigrateConsentOnUpgrade() : bool
    {
        return \false;
    }
    public function getConsentNoticeAjaxPrefix() : string
    {
        return 'ameliastay';
    }
    /**
     * @return array{
     *     accentColor: string,
     *     iconUrl: string,
     *     iconAlt: string,
     *     title: string,
     *     description: string,
     *     enableLabel: string,
     *     learnMoreLabel: string,
     *     learnMoreUrl: string,
     *     dismissLabel: string,
     *     spaPageId?: string|null,
     *     spaAppRootSelector?: string|null
     * }
     */
    public function getConsentNoticePresentation() : array
    {
        $pluginUrl = \defined('AMELIA_STAY_URL') ? AMELIA_STAY_URL : '';
        return ['accentColor' => '#4a3bd6', 'iconUrl' => $pluginUrl . 'public/img/amelia-logo-admin-icon.svg', 'iconAlt' => 'Amelia Stay', 'title' => \__('Improve Amelia Stay', 'ameliastay'), 'description' => \__('Help us improve Amelia Stay by sharing anonymous data about your plugin usage. No personal data is collected.', 'ameliastay'), 'enableLabel' => \__('Improve plugin', 'ameliastay'), 'learnMoreLabel' => \__('Learn more', 'ameliastay'), 'learnMoreUrl' => 'https://wpamelia.com/usage-data-privacy/', 'dismissLabel' => \__('Dismiss this notice.', 'ameliastay'), 'spaPageId' => 'ameliastay-admin', 'spaAppRootSelector' => '#ameliastay-admin'];
    }
    public function renderConsentAdminNotice() : void
    {
        if (!$this->isOnAmeliaStayAdminPage() || $this->isOnWelcomePage()) {
            return;
        }
        $version = \defined('AMELIA_STAY_VERSION') ? AMELIA_STAY_VERSION : '0.1.0';
        \wp_enqueue_style('ameliastay-usage-tracking-notice-css', $this->getResourcesUrl() . '/usage-tracking-notice.css', [], $version);
        $usageTrackingCollector = $this;
        $usageTrackingNoticePresentation = $this->getConsentNoticePresentation();
        include \dirname(\dirname(\dirname(__DIR__))) . '/resources/usage-tracking-notice.php';
    }
    /**
     * Maps Amelia Stay tier slugs to normalized telemetry license slugs.
     */
    public static function normalizeLicenseTier(?string $licenseTier) : ?string
    {
        if ($licenseTier === null) {
            return null;
        }
        $trimmed = \trim($licenseTier);
        if ($trimmed === '') {
            return null;
        }
        $key = \strtolower($trimmed);
        return self::LICENSE_TIER_MAP[$key] ?? null;
    }
    /**
     * @return array<string, mixed>
     */
    protected function pluginPayload() : array
    {
        $data = ['plugin_version' => \defined('AMELIA_STAY_VERSION') ? AMELIA_STAY_VERSION : null];
        $licenseTier = self::normalizeLicenseTier($this->resolveLicenseTier());
        if ($licenseTier !== null) {
            $data['license'] = $licenseTier;
        }
        $data['license_activated'] = $this->resolveLicenseActivated();
        $setupMethod = $this->resolveSetupMethod();
        if ($setupMethod !== null) {
            $data['setup_method'] = $setupMethod;
        }
        $propertyProfile = $this->resolvePropertyProfile();
        if ($propertyProfile !== null) {
            $data['properties_count'] = $propertyProfile['properties_count'];
            if ($propertyProfile['property_types'] !== []) {
                $data['property_types'] = $propertyProfile['property_types'];
            }
        }
        $accommodationTypesCount = $this->resolveAccommodationTypesCount();
        if ($accommodationTypesCount !== null) {
            $data['accommodation_types_count'] = $accommodationTypesCount;
        }
        $accommodationsCount = $this->resolveAccommodationsCount();
        if ($accommodationsCount !== null) {
            $data['accommodations_count'] = $accommodationsCount;
        }
        $featureTelemetry = $this->resolveFeatures();
        if ($featureTelemetry !== null) {
            // Empty PHP arrays become JSON [] and fail BI object validation;
            // always emit a JSON object for features.
            $data['features'] = $featureTelemetry['features'] === [] ? new \stdClass() : $featureTelemetry['features'];
            if ($featureTelemetry['feature_metrics'] !== []) {
                $data['feature_metrics'] = $featureTelemetry['feature_metrics'];
            }
        }
        return \array_filter($data, static function ($value) {
            return $value !== null;
        });
    }
    protected function resolveLicenseTier() : ?string
    {
        if (!$this->isProPluginActive()) {
            return 'free';
        }
        if (\defined('AMELIA_STAY_PRO_LICENSE_TIER') && \is_string(AMELIA_STAY_PRO_LICENSE_TIER) && \trim(AMELIA_STAY_PRO_LICENSE_TIER) !== '') {
            return AMELIA_STAY_PRO_LICENSE_TIER;
        }
        if (\function_exists('apply_filters')) {
            return (string) \apply_filters('ameliastay_license_tier', 'free');
        }
        return 'free';
    }
    protected function resolveLicenseActivated() : bool
    {
        if (!$this->isProPluginActive() || !\function_exists('get_option')) {
            return \false;
        }
        $key = \get_option('ameliastay_pro_license_key', '');
        if (!\is_string($key) || \trim($key) === '') {
            return \false;
        }
        $check = \get_option('ameliastay_pro_license_check', null);
        if (!\is_array($check)) {
            return \false;
        }
        return ($check['status'] ?? null) === 'valid';
    }
    /**
     * How the welcome setup was completed: the plugin records the applied plan in
     * `ameliastay_ai.applied_plan_id` ('manual' for the form, the AI plan id otherwise).
     *
     * @return string|null 'ai', 'manual', or null when no setup was applied
     */
    protected function resolveSetupMethod() : ?string
    {
        if (!\function_exists('get_option')) {
            return null;
        }
        $state = \get_option('ameliastay_ai', null);
        if (!\is_array($state)) {
            return null;
        }
        $planId = $state['applied_plan_id'] ?? null;
        if (!\is_string($planId) || \trim($planId) === '') {
            return null;
        }
        return $planId === 'manual' ? 'manual' : 'ai';
    }
    protected function resolveAccommodationTypesCount(?object $wpdb = null) : ?int
    {
        if ($wpdb === null) {
            global $wpdb;
        }
        if (!\is_object($wpdb) || !isset($wpdb->prefix) || !\is_string($wpdb->prefix) || !\method_exists($wpdb, 'get_var')) {
            return null;
        }
        try {
            $typesTable = $wpdb->prefix . 'amst_accommodation_types';
            $propertiesTable = $wpdb->prefix . 'amst_properties';
            $demoPropertyId = AmeliaStayFeatureTelemetry::resolveDemoPropertyId();
            $sql = 'SELECT COUNT(*) ' . "FROM {$typesTable} at " . "INNER JOIN {$propertiesTable} p ON p.id = at.property_id " . 'WHERE at.deleted_at IS NULL ' . "AND at.status = 'active' " . "AND p.status = 'active'";
            if ($demoPropertyId !== null) {
                $clause = ' AND p.id != %d';
                $sql = \method_exists($wpdb, 'prepare') ? (string) $wpdb->prepare($sql . $clause, $demoPropertyId) : $sql . ' AND p.id != ' . (int) $demoPropertyId;
            }
            $count = $wpdb->get_var($sql);
            if (!empty($wpdb->last_error) || $count === null || $count === \false || $count === '') {
                return null;
            }
            return \max(0, (int) $count);
        } catch (\Throwable $e) {
            return null;
        }
    }
    /**
     * @return array{properties_count: int, property_types: array<string, int>}|null
     */
    protected function resolvePropertyProfile(?object $wpdb = null) : ?array
    {
        if ($wpdb === null) {
            global $wpdb;
        }
        if (!\is_object($wpdb) || !isset($wpdb->prefix) || !\is_string($wpdb->prefix) || !\method_exists($wpdb, 'get_results')) {
            return null;
        }
        try {
            $propertiesTable = $wpdb->prefix . 'amst_properties';
            $demoPropertyId = AmeliaStayFeatureTelemetry::resolveDemoPropertyId();
            $sql = 'SELECT type, COUNT(*) AS cnt ' . "FROM {$propertiesTable} " . "WHERE status = 'active'";
            if ($demoPropertyId !== null) {
                $clause = ' AND id != %d';
                $sql = \method_exists($wpdb, 'prepare') ? (string) $wpdb->prepare($sql . $clause, $demoPropertyId) : $sql . ' AND id != ' . (int) $demoPropertyId;
            }
            $sql .= ' GROUP BY type';
            $output = \defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A';
            $rows = $wpdb->get_results($sql, $output);
            if (!\is_array($rows) || !empty($wpdb->last_error)) {
                return null;
            }
            $propertiesCount = 0;
            $propertyTypes = [];
            foreach ($rows as $row) {
                if (!\is_array($row)) {
                    continue;
                }
                $type = \strtolower(\trim((string) ($row['type'] ?? '')));
                $cnt = \max(0, (int) ($row['cnt'] ?? 0));
                if ($cnt <= 0 || !\in_array($type, self::ALLOWED_PROPERTY_TYPES, \true)) {
                    continue;
                }
                $propertiesCount += $cnt;
                $propertyTypes[$type] = ($propertyTypes[$type] ?? 0) + $cnt;
            }
            return ['properties_count' => $propertiesCount, 'property_types' => $propertyTypes];
        } catch (\Throwable $e) {
            return null;
        }
    }
    protected function resolveAccommodationsCount(?object $wpdb = null) : ?int
    {
        if ($wpdb === null) {
            global $wpdb;
        }
        if (!\is_object($wpdb) || !isset($wpdb->prefix) || !\is_string($wpdb->prefix) || !\method_exists($wpdb, 'get_var')) {
            return null;
        }
        try {
            $accommodationsTable = $wpdb->prefix . 'amst_accommodations';
            $propertiesTable = $wpdb->prefix . 'amst_properties';
            $demoPropertyId = AmeliaStayFeatureTelemetry::resolveDemoPropertyId();
            $sql = 'SELECT COUNT(*) ' . "FROM {$accommodationsTable} a " . "INNER JOIN {$propertiesTable} p ON p.id = a.property_id " . "WHERE a.status = 'active' " . "AND p.status = 'active'";
            if ($demoPropertyId !== null) {
                $clause = ' AND p.id != %d';
                $sql = \method_exists($wpdb, 'prepare') ? (string) $wpdb->prepare($sql . $clause, $demoPropertyId) : $sql . ' AND p.id != ' . (int) $demoPropertyId;
            }
            $count = $wpdb->get_var($sql);
            if (!empty($wpdb->last_error) || $count === null || $count === \false || $count === '') {
                return null;
            }
            return \max(0, (int) $count);
        } catch (\Throwable $e) {
            return null;
        }
    }
    /**
     * @return array{
     *     features: array<string, bool>,
     *     feature_metrics: array<string, array{usage_count: int}>
     * }|null null when collection fails
     */
    protected function resolveFeatures() : ?array
    {
        try {
            return AmeliaStayFeatureTelemetry::collect();
        } catch (\Throwable $e) {
            return null;
        }
    }
    protected function isProPluginActive() : bool
    {
        return \defined('AMELIA_STAY_PRO_VERSION');
    }
    private function getResourcesUrl() : string
    {
        $pluginUrl = \defined('AMELIA_STAY_URL') ? AMELIA_STAY_URL : '';
        return $pluginUrl . 'vendor/melograno/usage-tracker/resources';
    }
    private function isOnAmeliaStayAdminPage() : bool
    {
        $page = $this->currentAdminPageSlug();
        if ($page !== '' && \strpos($page, 'ameliastay') === 0) {
            return \true;
        }
        $screen = \function_exists('get_current_screen') ? \get_current_screen() : null;
        return $screen !== null && \strpos($screen->id, 'ameliastay') !== \false;
    }
    private function isOnWelcomePage() : bool
    {
        return $this->currentAdminPageSlug() === 'ameliastay-welcome';
    }
    private function currentAdminPageSlug() : string
    {
        return isset($_GET['page']) ? \sanitize_text_field(\wp_unslash((string) $_GET['page'])) : '';
    }
}
