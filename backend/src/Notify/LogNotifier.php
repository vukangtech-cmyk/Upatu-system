<?php
declare(strict_types=1);

namespace Upatu\Notify;

/**
 * Notifier ya sandbox: inaandika ujumbe kwenye kumbukumbu (na faili ukitaka).
 * Mtoa huduma halisi wa SMS (Beem, NextSMS n.k.) atachaguliwa baadaye na kuongezwa kama Notifier mpya.
 */
final class LogNotifier implements Notifier
{
    /** @var array<int,array{to:string,text:string}> */
    public array $sent = [];

    public function __construct(private ?string $file = null) {}

    public function send(string $msisdn, string $text): void
    {
        $this->sent[] = ['to' => $msisdn, 'text' => $text];
        if ($this->file !== null) {
            @file_put_contents($this->file, date('c') . " -> {$msisdn}: {$text}\n", FILE_APPEND | LOCK_EX);
        }
    }
}
