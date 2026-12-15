<?php
declare(strict_types=1);

namespace Upatu\Payments;

/**
 * Mkataba wa mtoa huduma wa malipo. Mfumo wote unaongea na interface hii tu,
 * kwa hiyo AzamPay ikibadilishwa (au tukiongeza mtoa huduma mwingine) hakuna kingine kinachovunjika.
 */
interface PaymentGateway
{
    /**
     * Anzisha makusanyo (mobile money push). Inarudisha rejea ya mtoa huduma.
     * $externalId lazima iwe ya kipekee na thabiti (idempotency), mf. "S12-M3".
     *
     * @return array{success:bool, reference:?string, message:string}
     */
    public function collect(string $externalId, int $amountTzs, string $msisdn, string $provider): array;

    /**
     * Thibitisha hali ya muamala moja kwa moja kwa mtoa huduma
     * (usitegemee callback peke yake).
     *
     * @return array{state:string, raw:array}  state: succeeded|failed|pending
     */
    public function status(string $reference, string $provider): array;

    /**
     * Tuma pesa kwa mpokeaji.
     *
     * @return array{success:bool, reference:?string, message:string}
     */
    public function payout(string $externalId, int $amountTzs, string $msisdn, string $fullName, string $provider): array;
}
