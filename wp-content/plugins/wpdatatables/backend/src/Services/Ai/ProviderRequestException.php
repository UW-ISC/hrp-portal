<?php
/** @copyright © Melograno Venture Studio. @licence See LICENCE.md. */
namespace WPDataTables\Services\Ai;

class ProviderRequestException extends \RuntimeException
{
    private $retryAfter;
    public function __construct($message, $status = 429, $retryAfter = 1)
    {
        parent::__construct($message, $status);
        $this->retryAfter = max(1, (int) $retryAfter);
    }
    public function toWpError()
    {
        return new \WP_Error('tabella_provider_guard', $this->getMessage(), [
            'status' => $this->getCode(), 'retry_after' => $this->retryAfter,
        ]);
    }
}
