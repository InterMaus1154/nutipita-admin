<?php

namespace App\Helpers;

use Psr\Log\LoggerInterface;

class JobQueuedListener
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function handle(JobQueued $event): void
    {
        $message = sprintf('Job %s queued', is_object($event->originalEvent->job) ? $event->originalEvent->job::class : (string)$event->originalEvent->job);
        $this->logger->info($message);
    }
}
