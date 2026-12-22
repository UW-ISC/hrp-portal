<?php

declare (strict_types=1);
namespace WPDT\Melograno\UsageTracker\Collectors\Plugin;

/**
 * Amelia Stay feature telemetry: payment gateways, pricing/tax rules, iCal OTA channels, and Pro features.
 */
final class AmeliaStayFeatureTelemetry
{
    /**
     * Maps telemetry feature keys to amst_payments.gateway column values.
     *
     * @var array<string, string>
     */
    private const PAYMENT_GATEWAY_MAP = ['stripe' => 'stripe', 'payPal' => 'paypal', 'square' => 'square'];
    /**
     * Maps amst_ical_feeds.provider enum values to telemetry feature keys.
     *
     * @var array<string, string>
     */
    private const ICAL_PROVIDER_MAP = ['booking_com' => 'icalBookingCom', 'airbnb' => 'icalAirbnb', 'vrbo' => 'icalVrbo', 'other' => 'icalOther'];
    /**
     * @return array{
     *     features: array<string, bool>,
     *     feature_metrics: array<string, array{usage_count: int}>
     * }
     */
    public static function collect(?object $wpdb = null, ?int $demoPropertyId = null) : array
    {
        if ($wpdb === null) {
            global $wpdb;
        }
        if (!\is_object($wpdb) || !isset($wpdb->prefix) || !\is_string($wpdb->prefix)) {
            return self::emptyResult();
        }
        if ($demoPropertyId === null) {
            $demoPropertyId = self::resolveDemoPropertyId();
        } elseif ($demoPropertyId <= 0) {
            $demoPropertyId = null;
        }
        try {
            $propertyTelemetry = self::collectPropertyTelemetry($wpdb, $demoPropertyId);
            $gatewayStates = $propertyTelemetry['gateways'] ?? null;
            $activePropertyCount = $propertyTelemetry['active_property_count'] ?? null;
            $usageCounts = self::collectSucceededPaymentCounts($wpdb, $demoPropertyId);
            $extraFeatures = [];
            $hasAnyExtraSource = $propertyTelemetry !== null;
            $featureSources = [self::collectChargeRuleFeatures($wpdb, $demoPropertyId), self::collectIcalFeatures($wpdb, $demoPropertyId), self::collectPricingAndProFeatures($wpdb, $demoPropertyId, $activePropertyCount)];
            foreach ($featureSources as $sourceFeatures) {
                if ($sourceFeatures === null) {
                    continue;
                }
                $hasAnyExtraSource = \true;
                foreach ($sourceFeatures as $featureKey => $value) {
                    $extraFeatures[$featureKey] = $value;
                }
            }
            return self::buildResult($gatewayStates, $usageCounts, $hasAnyExtraSource ? $extraFeatures : null);
        } catch (\Throwable $e) {
            self::logDebugException('Amelia Stay feature telemetry failed', $e);
            return self::emptyResult();
        }
    }
    /**
     * @return array{features: array<string, bool>, feature_metrics: array<string, array{usage_count: int}>}
     */
    private static function emptyResult() : array
    {
        return ['features' => [], 'feature_metrics' => []];
    }
    /**
     * @param array<string, array{enabled: bool, configured: bool}>|null $gatewayStates
     * @param array<string, int>|null $usageCounts
     * @param array<string, bool>|null $extraFeatures
     * @return array{
     *     features: array<string, bool>,
     *     feature_metrics: array<string, array{usage_count: int}>
     * }
     */
    private static function buildResult(?array $gatewayStates, ?array $usageCounts, ?array $extraFeatures = null) : array
    {
        if ($gatewayStates === null && $usageCounts === null && $extraFeatures === null) {
            return self::emptyResult();
        }
        $features = [];
        $featureMetrics = [];
        foreach (\array_keys(self::PAYMENT_GATEWAY_MAP) as $code) {
            $state = $gatewayStates !== null ? $gatewayStates[$code] ?? ['enabled' => \false, 'configured' => \false] : ['enabled' => \false, 'configured' => \false];
            $enabled = $state['enabled'];
            if ($usageCounts === null) {
                if ($enabled) {
                    $features[$code] = $state['configured'];
                }
                continue;
            }
            $usageCount = $usageCounts[$code] ?? 0;
            // Disabled with no history: omit entirely. Disabled with history: metrics only.
            if (!$enabled && $usageCount === 0) {
                continue;
            }
            if ($enabled) {
                $features[$code] = $state['configured'];
            }
            $featureMetrics[$code] = ['usage_count' => $usageCount];
        }
        if (\is_array($extraFeatures)) {
            foreach ($extraFeatures as $featureKey => $value) {
                $features[$featureKey] = $value;
            }
        }
        return ['features' => $features, 'feature_metrics' => $featureMetrics];
    }
    /**
     * @param object $wpdb
     * @return array{
     *     gateways: array<string, array{enabled: bool, configured: bool}>,
     *     active_property_count: int
     * }|null
     */
    private static function collectPropertyTelemetry($wpdb, ?int $demoPropertyId) : ?array
    {
        $states = [];
        foreach (\array_keys(self::PAYMENT_GATEWAY_MAP) as $code) {
            $states[$code] = ['enabled' => \false, 'configured' => \false];
        }
        if (!\method_exists($wpdb, 'get_results')) {
            return null;
        }
        $propertiesTable = $wpdb->prefix . 'amst_properties';
        $sql = 'SELECT id, ' . 'stripe_enabled, stripe_publishable_key, stripe_account_id, stripe_access_token, stripe_livemode, ' . 'paypal_enabled, paypal_merchant_id, paypal_refresh_token, paypal_livemode, ' . 'square_enabled, square_merchant_id, square_location_id, square_access_token, square_refresh_token ' . "FROM {$propertiesTable} WHERE status = 'active'";
        if ($demoPropertyId !== null) {
            $sql = self::appendDemoExclusion($wpdb, $sql, 'id', $demoPropertyId);
        }
        $output = \defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A';
        $rows = $wpdb->get_results($sql, $output);
        $hasError = !empty($wpdb->last_error);
        if (!\is_array($rows) || $hasError) {
            if ($hasError) {
                self::logDebugMessage('Amelia Stay property telemetry query failed: ' . $wpdb->last_error);
            }
            return null;
        }
        $activePropertyCount = 0;
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $activePropertyCount++;
            if ((int) ($row['stripe_enabled'] ?? 0) === 1) {
                $states['stripe']['enabled'] = \true;
                if (self::hasStripeCredentials($row)) {
                    $states['stripe']['configured'] = \true;
                }
            }
            if ((int) ($row['paypal_enabled'] ?? 0) === 1) {
                $states['payPal']['enabled'] = \true;
                if (self::hasPayPalCredentials($row)) {
                    $states['payPal']['configured'] = \true;
                }
            }
            if ((int) ($row['square_enabled'] ?? 0) === 1) {
                $states['square']['enabled'] = \true;
                if (self::hasSquareCredentials($row)) {
                    $states['square']['configured'] = \true;
                }
            }
        }
        return ['gateways' => $states, 'active_property_count' => $activePropertyCount];
    }
    /**
     * @param object $wpdb
     * @return array<string, bool>|null
     */
    private static function collectChargeRuleFeatures($wpdb, ?int $demoPropertyId) : ?array
    {
        if (!\method_exists($wpdb, 'get_results')) {
            return null;
        }
        $chargeRulesTable = $wpdb->prefix . 'amst_charge_rules';
        $propertiesTable = $wpdb->prefix . 'amst_properties';
        $sql = 'SELECT cr.kind, cr.is_inclusive, cr.is_compound ' . "FROM {$chargeRulesTable} cr " . "INNER JOIN {$propertiesTable} p ON p.id = cr.property_id " . 'WHERE cr.is_active = 1 ' . 'AND cr.deleted_at IS NULL ' . "AND p.status = 'active'";
        if ($demoPropertyId !== null) {
            $sql = self::appendDemoExclusion($wpdb, $sql, 'p.id', $demoPropertyId);
        }
        $sql .= ' GROUP BY cr.kind, cr.is_inclusive, cr.is_compound';
        $output = \defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A';
        $rows = $wpdb->get_results($sql, $output);
        $hasError = !empty($wpdb->last_error);
        if (!\is_array($rows) || $hasError) {
            if ($hasError) {
                self::logDebugMessage('Amelia Stay charge rules query failed: ' . $wpdb->last_error);
            }
            return null;
        }
        $features = [];
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $kind = \strtolower(\trim((string) ($row['kind'] ?? '')));
            if ($kind === 'tax') {
                $features['taxes'] = \true;
                if ((int) ($row['is_inclusive'] ?? 0) === 1) {
                    $features['taxInclusive'] = \true;
                } else {
                    $features['taxExclusive'] = \true;
                }
                if ((int) ($row['is_compound'] ?? 0) === 1) {
                    $features['taxCompound'] = \true;
                }
            } elseif ($kind === 'fee') {
                $features['fees'] = \true;
            }
        }
        return $features;
    }
    /**
     * @param object $wpdb
     * @return array<string, bool>|null
     */
    private static function collectIcalFeatures($wpdb, ?int $demoPropertyId) : ?array
    {
        if (!\method_exists($wpdb, 'get_results')) {
            return null;
        }
        $icalFeedsTable = $wpdb->prefix . 'amst_ical_feeds';
        $propertiesTable = $wpdb->prefix . 'amst_properties';
        $sql = 'SELECT DISTINCT f.provider ' . "FROM {$icalFeedsTable} f " . "INNER JOIN {$propertiesTable} p ON p.id = f.property_id " . "WHERE p.status = 'active'";
        if ($demoPropertyId !== null) {
            $sql = self::appendDemoExclusion($wpdb, $sql, 'p.id', $demoPropertyId);
        }
        $output = \defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A';
        $rows = $wpdb->get_results($sql, $output);
        $hasError = !empty($wpdb->last_error);
        if (!\is_array($rows) || $hasError) {
            if ($hasError) {
                self::logDebugMessage('Amelia Stay iCal feeds query failed: ' . $wpdb->last_error);
            }
            return null;
        }
        $features = [];
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $provider = \strtolower(\trim((string) ($row['provider'] ?? '')));
            if (isset(self::ICAL_PROVIDER_MAP[$provider])) {
                $features[self::ICAL_PROVIDER_MAP[$provider]] = \true;
            }
        }
        return $features;
    }
    /**
     * @param object $wpdb
     * @return array<string, bool>|null
     */
    private static function collectPricingAndProFeatures($wpdb, ?int $demoPropertyId, ?int $activePropertyCount) : ?array
    {
        if (!\method_exists($wpdb, 'get_results')) {
            return null;
        }
        $prefix = $wpdb->prefix;
        $propertiesTable = $prefix . 'amst_properties';
        $skipGlobalForDemoOnly = $demoPropertyId !== null && $activePropertyCount === 0;
        $queries = [];
        if (!$skipGlobalForDemoOnly) {
            $couponsTable = $prefix . 'amst_coupons';
            $queries['coupons'] = 'SELECT 1 AS present ' . "FROM {$couponsTable} " . 'WHERE is_active = 1 AND deleted_at IS NULL LIMIT 1';
            $amenitiesTable = $prefix . 'amst_amenities';
            $queries['customAmenities'] = 'SELECT 1 AS present ' . "FROM {$amenitiesTable} " . 'WHERE is_system = 0 LIMIT 1';
        }
        $ratePlansTable = $prefix . 'amst_rate_plans';
        $derivedSql = 'SELECT 1 AS present ' . "FROM {$ratePlansTable} rp " . "INNER JOIN {$propertiesTable} p ON p.id = rp.property_id " . 'WHERE rp.parent_rate_plan_id IS NOT NULL ' . "AND rp.status = 'active' " . "AND p.status = 'active'";
        if ($demoPropertyId !== null) {
            $derivedSql = self::appendDemoExclusion($wpdb, $derivedSql, 'p.id', $demoPropertyId);
        }
        $queries['derivedRatePlans'] = $derivedSql . ' LIMIT 1';
        $restrictionsTable = $prefix . 'amst_restrictions';
        $restrictionsSql = 'SELECT 1 AS present ' . "FROM {$restrictionsTable} r " . "INNER JOIN {$propertiesTable} p ON p.id = r.property_id " . 'WHERE (r.min_los IS NOT NULL OR r.max_los IS NOT NULL OR r.cta = 1 OR r.ctd = 1 OR r.stop_sell = 1) ' . "AND p.status = 'active'";
        if ($demoPropertyId !== null) {
            $restrictionsSql = self::appendDemoExclusion($wpdb, $restrictionsSql, 'p.id', $demoPropertyId);
        }
        $queries['restrictions'] = $restrictionsSql . ' LIMIT 1';
        $policiesTable = $prefix . 'amst_cancellation_policies';
        $rulesTable = $prefix . 'amst_cancellation_rules';
        $policiesSql = 'SELECT 1 AS present ' . "FROM {$policiesTable} cp " . "INNER JOIN {$propertiesTable} p ON p.id = cp.property_id " . "LEFT JOIN {$rulesTable} cr ON cr.property_id = cp.property_id AND cr.policy_id = cp.id " . "WHERE p.status = 'active' " . "AND (cp.is_default = 0 OR cp.deposit_type != 'none' " . "OR (cr.id IS NOT NULL AND (cr.penalty_type != 'none' OR cr.days_before_checkin > 0)))";
        if ($demoPropertyId !== null) {
            $policiesSql = self::appendDemoExclusion($wpdb, $policiesSql, 'p.id', $demoPropertyId);
        }
        $queries['cancellationPolicies'] = $policiesSql . ' LIMIT 1';
        $invoicesTable = $prefix . 'amst_invoices';
        $invoicesSql = 'SELECT 1 AS present ' . "FROM {$invoicesTable} inv " . "INNER JOIN {$propertiesTable} p ON p.id = inv.property_id " . "WHERE inv.status = 'issued' " . "AND p.status = 'active'";
        if ($demoPropertyId !== null) {
            $invoicesSql = self::appendDemoExclusion($wpdb, $invoicesSql, 'p.id', $demoPropertyId);
        }
        $queries['invoices'] = $invoicesSql . ' LIMIT 1';
        $features = [];
        $anySucceeded = \false;
        foreach ($queries as $featureKey => $sql) {
            $present = self::hasMatchingRow($wpdb, $sql, $featureKey);
            if ($present === null) {
                continue;
            }
            $anySucceeded = \true;
            if ($present) {
                $features[$featureKey] = \true;
            }
        }
        return $anySucceeded ? $features : null;
    }
    /**
     * @param object $wpdb
     */
    private static function hasMatchingRow($wpdb, string $sql, string $featureKey) : ?bool
    {
        $output = \defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A';
        $rows = $wpdb->get_results($sql, $output);
        $hasError = !empty($wpdb->last_error);
        if (!\is_array($rows) || $hasError) {
            if ($hasError) {
                self::logDebugMessage("Amelia Stay {$featureKey} query failed: " . $wpdb->last_error);
            }
            return null;
        }
        return $rows !== [];
    }
    /**
     * @param array<string, mixed> $row
     */
    private static function hasStripeCredentials(array $row) : bool
    {
        return \trim((string) ($row['stripe_publishable_key'] ?? '')) !== '' && \trim((string) ($row['stripe_access_token'] ?? '')) !== '' && \strpos(\trim((string) ($row['stripe_account_id'] ?? '')), 'acct_') === 0 && ($row['stripe_livemode'] ?? null) !== null;
    }
    /**
     * @param array<string, mixed> $row
     */
    private static function hasPayPalCredentials(array $row) : bool
    {
        return \trim((string) ($row['paypal_merchant_id'] ?? '')) !== '' && \trim((string) ($row['paypal_refresh_token'] ?? '')) !== '' && ($row['paypal_livemode'] ?? null) !== null;
    }
    /**
     * @param array<string, mixed> $row
     */
    private static function hasSquareCredentials(array $row) : bool
    {
        return \trim((string) ($row['square_merchant_id'] ?? '')) !== '' && \trim((string) ($row['square_location_id'] ?? '')) !== '' && \trim((string) ($row['square_access_token'] ?? '')) !== '' && \trim((string) ($row['square_refresh_token'] ?? '')) !== '';
    }
    /**
     * @param object $wpdb
     * @return array<string, int>|null
     */
    private static function collectSucceededPaymentCounts($wpdb, ?int $demoPropertyId) : ?array
    {
        $counts = \array_fill_keys(\array_keys(self::PAYMENT_GATEWAY_MAP), 0);
        if (!\method_exists($wpdb, 'get_results')) {
            return null;
        }
        $paymentsTable = $wpdb->prefix . 'amst_payments';
        $sql = 'SELECT gateway, COUNT(*) AS cnt ' . "FROM {$paymentsTable} " . "WHERE kind = 'payment' " . "AND status = 'succeeded' " . 'AND deleted_at IS NULL ' . "AND gateway IN ('stripe', 'paypal', 'square')";
        if ($demoPropertyId !== null) {
            $sql = self::appendDemoExclusion($wpdb, $sql, 'property_id', $demoPropertyId);
        }
        $sql .= ' GROUP BY gateway';
        $output = \defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A';
        $rows = $wpdb->get_results($sql, $output);
        $hasError = !empty($wpdb->last_error);
        if (!\is_array($rows) || $hasError) {
            if ($hasError) {
                self::logDebugMessage('Amelia Stay payment count query failed: ' . $wpdb->last_error);
            }
            return null;
        }
        $reverseMap = \array_flip(self::PAYMENT_GATEWAY_MAP);
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $gateway = \strtolower(\trim((string) ($row['gateway'] ?? '')));
            if (!isset($reverseMap[$gateway])) {
                continue;
            }
            $code = $reverseMap[$gateway];
            $counts[$code] = \max(0, (int) ($row['cnt'] ?? 0));
        }
        return $counts;
    }
    /**
     * @param object $wpdb
     */
    private static function appendDemoExclusion($wpdb, string $sql, string $column, int $demoPropertyId) : string
    {
        $clause = " AND {$column} != %d";
        if (\method_exists($wpdb, 'prepare')) {
            return (string) $wpdb->prepare($sql . $clause, $demoPropertyId);
        }
        return $sql . " AND {$column} != " . (int) $demoPropertyId;
    }
    public static function resolveDemoPropertyId() : ?int
    {
        if (!\function_exists('get_option')) {
            return null;
        }
        $demo = \get_option('ameliastay_demo', null);
        if (!\is_array($demo) || !isset($demo['property_id'])) {
            return null;
        }
        $propertyId = (int) $demo['property_id'];
        return $propertyId > 0 ? $propertyId : null;
    }
    private static function logDebugException(string $context, \Throwable $e) : void
    {
        self::logDebugMessage($context . ': ' . $e->getMessage());
    }
    private static function logDebugMessage(string $message) : void
    {
        if (!\defined('WP_DEBUG') || !\WP_DEBUG) {
            return;
        }
        \error_log('[melograno/usage-tracker] ' . $message);
    }
}
