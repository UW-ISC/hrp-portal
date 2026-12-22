<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');

/** Cooperative foreground limit. It cannot cancel an in-flight connector request. */
final class RequestBudget
{
    private $clock;
    private $started;
    private $providers = 0;
    private $tools = 0;
    private $tokens = 0;
    public function __construct($clock = null) {
        $this->clock = $clock ?: static function () { return microtime(true); };
        $this->started = ($this->clock)();
    }
    public function check(): void {
        if (($this->clock)() - $this->started >= 90) throw new RequestBudgetExceeded();
    }
    public function provider(int $tokens, int $reserveReplyTokens = 0): void {
        $this->check();
        if ($this->providers + 1 + ($reserveReplyTokens ? 1 : 0) > 3 || $this->tokens + $tokens + $reserveReplyTokens > 7800) throw new RequestBudgetExceeded();
        // Failed attempts consume their reservation too.
        $this->providers++; $this->tokens += $tokens;
    }
    public function tool(): void {
        $this->check();
        if ($this->tools >= 4) throw new RequestBudgetExceeded();
        $this->tools++;
    }
    public function remainingProviderCalls(): int { return 3 - $this->providers; }
    public function remainingSeconds(): float { return max(0.0, 90 - (($this->clock)() - $this->started)); }
    public function snapshot(): array {
        return ['providerCalls'=>$this->providers, 'toolCalls'=>$this->tools, 'reservedOutputTokens'=>$this->tokens,
            'elapsedSeconds'=>round(($this->clock)() - $this->started, 2),
            'limits'=>['providerCalls'=>3, 'toolCalls'=>4, 'outputTokens'=>7800, 'cooperativeSeconds'=>90]];
    }
    public static function error() {
        return new \WP_Error('tabella_request_budget', __('This request reached its foreground work limit. Your previous draft is still available. Narrow the request or continue in another message.', 'wpdatatables'), ['status'=>400]);
    }
}
final class RequestBudgetExceeded extends \RuntimeException {}
