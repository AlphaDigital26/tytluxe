<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

class TripJackLog
{
    /**
     * A failed TripJack call, on the tripjack log channel at the level the
     * error catalogue chose (TripJackErrorCatalog::describe()['logLevel']).
     */
    public static function failure(string $logLevel, string $event, array $context): void
    {
        $logger = Log::channel('tripjack');
        match ($logLevel) {
            'critical' => $logger->critical($event, $context),
            'error' => $logger->error($event, $context),
            'info' => $logger->info($event, $context),
            default => $logger->warning($event, $context),
        };
    }
}
