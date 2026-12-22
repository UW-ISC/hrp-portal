<?php
namespace WPDataTables\Services\Tabella;

use WPDataTables\Services\Ai\AiService;
use Throwable;
use WP_Error;

defined('ABSPATH') or die('Access denied.');

/** Shared Free/paid setup boundary; no paid-only permissions, CRUD or MCP imports. */
final class ConnectionService
{
    private $ai;

    public function __construct($ai = null)
    {
        $this->ai = $ai ?: (class_exists(AiService::class) ? new AiService() : null);
    }

    public function status(): array
    {
        $base = ['state' => 'restricted', 'available' => false, 'verified' => false, 'models' => [], 'defaultModel' => '', 'settingsUrl' => '', 'settingsLabel' => '', 'identityVersion' => Identity::VERSION];
        if (!Access::canUse()) {
            $base['message'] = __('I can guide you here, but a site administrator needs to connect and test the AI provider.', 'wpdatatables');
            return $base;
        }
        if (!$this->ai) {
            $base['state'] = 'unsupported';
            $base['message'] = __('This build does not include the WordPress AI integration. Your manual table and chart tools still work.', 'wpdatatables');
            return $base;
        }
        try {
            $ready = $this->ai->isAvailable();
            $base['state'] = $ready ? 'configured' : $this->ai->getUnavailableReasonCode();
            $base['available'] = $ready;
            $base['message'] = $ready
                ? __('WordPress reports an available text model. Send a tiny test greeting to check that the provider can respond.', 'wpdatatables')
                : $this->setupMessage($base['state']);
            $base['settingsUrl'] = current_user_can('manage_options') ? $this->ai->getSettingsUrl() : '';
            $base['settingsLabel'] = current_user_can('manage_options') ? $this->ai->getSettingsActionLabel() : '';
            if ($ready) {
                foreach ($this->ai->listTextModels() as $model) {
                    if (!is_array($model) || empty($model['id'])) continue;
                    $base['models'][] = ['id' => sanitize_text_field($model['id']), 'name' => sanitize_text_field($model['name'] ?? $model['id']), 'provider' => sanitize_text_field($model['provider'] ?? '')];
                }
                $base['defaultModel'] = $this->ai->defaultModel();
                $verifiedModel = get_transient(self::verificationKey());
                if (is_string($verifiedModel) && ($verifiedModel === '' || in_array($verifiedModel, array_column($base['models'], 'id'), true))) {
                    $base['verified'] = true;
                    $base['state'] = 'verified';
                    if ($verifiedModel !== '') $base['defaultModel'] = $verifiedModel;
                    $base['message'] = __('Your provider is verified. You can chat with Tabella AI above.', 'wpdatatables');
                }
            } else {
                self::clearVerification();
            }
        } catch (Throwable $e) {
            self::clearVerification();
            $base['state'] = 'error';
            $base['available'] = false;
            $base['message'] = __('I couldn’t read the WordPress connection status. Try again, or check Settings → Connectors.', 'wpdatatables');
        }
        return $base;
    }

    private static function verificationKey(): string { return 'wdt_tabella_verified_' . get_current_blog_id() . '_' . get_current_user_id(); }
    public static function markVerified(string $model): void { set_transient(self::verificationKey(), $model, DAY_IN_SECONDS); }
    public static function clearVerification(): void { delete_transient(self::verificationKey()); }

    /** Rejected credentials or model access, judged from the provider status or message without exposing it. */
    public static function isAuthError(Throwable $e): bool
    {
        $code = (int) $e->getCode();
        if (in_array($code, [401, 403], true)) return true;
        // Any other explicit HTTP status wins over the wording of the message.
        if ($code >= 400 && $code < 600) return false;
        return !self::isUsageError($e) && (bool) preg_match('/\b(401|403)\b|unauthori[sz]ed|forbidden|authentication.(failed|error)|not.authenticated|invalid.{0,12}(api.?)?key|permission.denied/i', $e->getMessage());
    }

    /** Rate limit or spent credit, judged from the provider status or message without exposing it. */
    public static function isUsageError(Throwable $e): bool { return in_array($e->getCode(), [402, 429], true) || preg_match('/402|429|rate.limit|quota|credit|insufficient.balance/i', $e->getMessage()); }

    private function setupMessage(string $state): string
    {
        if ($state === 'unsupported') return __('I need the WordPress AI client to connect to a model. Ask your administrator to update to a supported WordPress version; your manual tools still work.', 'wpdatatables');
        if ($state === 'disabled') return __('WordPress AI is currently disabled. Open the settings below to enable it, then come back and I’ll check again.', 'wpdatatables');
        return __('Let’s connect your provider. In WordPress Settings → Connectors, install a supported connector if needed and enter your provider’s API key. Then return here; I’ll keep your idea ready.', 'wpdatatables');
    }

    /** Only a fixed greeting is sent. Never accept user text/site context here. */
    public function test(string $model)
    {
        $state = $this->status();
        if (!$state['available']) return new WP_Error('tabella_unavailable', $state['message'], ['status' => 409]);
        if ($model !== '' && !in_array($model, array_column($state['models'], 'id'), true)) {
            return new WP_Error('tabella_model', __('That model is no longer available. Refresh the connection status.', 'wpdatatables'), ['status' => 400]);
        }
        $key = 'wdt_tabella_test_' . get_current_blog_id() . '_' . get_current_user_id();
        if (get_transient($key)) return new WP_Error('tabella_cooldown', __('Please wait a moment before sending another test greeting.', 'wpdatatables'), ['status' => 429]);
        set_transient($key, 1, 15);
        try {
            $result = $this->ai->generateJson(Identity::systemInstruction(), 'Connection test only. Return exactly {"ready":true}. No site data is provided.', 64, $model);
            if (($result['ready'] ?? null) !== true) {
                self::clearVerification();
                return new WP_Error('tabella_response', __('The provider responded, but the structured reply was not valid. Try another text model or check its connector.', 'wpdatatables'), ['status' => 502]);
            }
            self::markVerified($model);
            return ['state' => 'verified', 'message' => __('Hello back! Your provider answered my test greeting. We can now discuss your idea and build a plan together.', 'wpdatatables')];
        } catch (\WPDataTables\Services\Ai\ProviderRequestException $guard) { return $guard->toWpError(); } catch (Throwable $e) {
            self::clearVerification();
            // Never expose provider bodies: they can contain endpoints, keys or account details.
            $rateLimited = self::isUsageError($e);
            return new WP_Error($rateLimited ? 'tabella_rate_limit' : 'tabella_provider_error', $rateLimited
                ? __('The provider is busy or its usage allowance needs attention. Check your provider account, then try again.', 'wpdatatables')
                : __('The test greeting did not complete. Check the provider credentials and model access in WordPress, then try again.', 'wpdatatables'), ['status' => $rateLimited ? 429 : 502]);
        }
    }
}
