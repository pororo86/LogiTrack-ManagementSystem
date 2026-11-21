<?php

namespace App\Logging;

/** Dipasang di saluran log lewat opsi "tap". */
class RedactSensitive
{
    public function __invoke($logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            if (method_exists($handler, 'pushProcessor')) {
                $handler->pushProcessor(new SensitiveDataProcessor);
            }
        }
    }
}