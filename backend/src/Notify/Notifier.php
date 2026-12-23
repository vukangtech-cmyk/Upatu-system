<?php
declare(strict_types=1);

namespace Upatu\Notify;

interface Notifier
{
    /** Tuma ujumbe mfupi. Isitupe exception: kushindwa kutuma ujumbe hakuvunji malipo. */
    public function send(string $msisdn, string $text): void;
}
