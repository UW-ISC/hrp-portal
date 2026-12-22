<?php
/** @copyright © Melograno Venture Studio. @licence See LICENCE.md. */
namespace WPDataTables\Services\Ai;

/** Small database lease; independent of persistent object-cache availability.
 * One option per user/site, no prompt, key or provider response is stored.
 * Every attempted generation consumes allowance, including failures.
 */
class ProviderRequestGuard
{
    const WINDOW = 60;
    const ALLOWANCE = 12;
    const LEASE = 600;

    public function run(callable $generate)
    {
        global $wpdb;
        $user = (int) get_current_user_id();
        if ($user < 1) {
            throw new ProviderRequestException(__('Sign in before using AI.', 'wpdatatables'), 403);
        }
        // Capture the table as well as the key: callbacks can switch blogs.
        $table = $wpdb->options;
        $key = '_wdt_ai_guard_' . (int) get_current_blog_id() . '_' . $user;
        $token = wp_generate_uuid4();
        $owned = null;
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $now = (int) $wpdb->get_var('SELECT UNIX_TIMESTAMP()');
            if ($now < 1) $this->unavailable();
            $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM `$table` WHERE option_name = %s", $key));
            if ($wpdb->last_error) $this->unavailable();
            $state = $raw === null ? ['requests' => [], 'until' => 0, 'owner' => ''] : json_decode($raw, true);
            if (!is_array($state) || !isset($state['requests'], $state['until'], $state['owner']) || !is_array($state['requests'])) $this->unavailable();
            if ($state['until'] > $now) {
                throw new ProviderRequestException(__('An AI request is already running. Please wait for its reply.', 'wpdatatables'), 429, min(30, $state['until'] - $now));
            }
            $requests = array_values(array_filter($state['requests'], function ($time) use ($now) { return is_int($time) && $time > $now - self::WINDOW; }));
            if (count($requests) >= self::ALLOWANCE) {
                throw new ProviderRequestException(__('Please wait a moment before sending more AI requests.', 'wpdatatables'), 429, max(1, min($requests) + self::WINDOW - $now));
            }
            $requests[] = $now;
            $next = wp_json_encode(['requests' => $requests, 'until' => $now + self::LEASE, 'owner' => $token]);
            $changed = $raw === null
                ? $wpdb->query($wpdb->prepare("INSERT IGNORE INTO `$table` (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $next))
                : $wpdb->query($wpdb->prepare("UPDATE `$table` SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s", $next, $key, $raw));
            if ($changed === false) $this->unavailable();
            if ($changed === 1) { $owned = $next; break; }
        }
        if ($owned === null) $this->unavailable();
        try {
            return $generate();
        } finally {
            // Compare the exact acquired state: an expired worker must never
            // release a replacement worker's lease or reset its allowance.
            $released = wp_json_encode(['requests' => $requests, 'until' => 0, 'owner' => '']);
            $wpdb->query($wpdb->prepare("UPDATE `$table` SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s", $released, $key, $owned));
            // Failed release safely leaves a lease until expiry; do not hide
            // the original provider result/error with a second exception.
        }
    }

    private function unavailable()
    {
        throw new ProviderRequestException(__('AI request protection is temporarily unavailable. Please try again shortly.', 'wpdatatables'), 503, 5);
    }
}
