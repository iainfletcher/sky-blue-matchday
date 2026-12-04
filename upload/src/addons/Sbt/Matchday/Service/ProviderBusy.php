<?php
namespace Sbt\Matchday\Service;

/** Retry a busy local gate promptly, or back off after an actual HTTP 429. */
final class ProviderBusy extends \RuntimeException
{
    public function __construct(string $message, private int $retrySeconds=10)
    {
        parent::__construct($message);
    }

    public function retrySeconds(): int { return $this->retrySeconds; }
}
