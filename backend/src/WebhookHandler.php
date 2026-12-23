<?php
declare(strict_types=1);

namespace Upatu;

use Upatu\Store\Store;

/**
 * Callback ya AzamPay. Muundo wa callback haujathibitishwa rasmi, kwa hiyo tunautumia kama KIASHIRIA tu:
 * tunatafuta muamala wetu kwa externalId, kisha SlotProcessor inauliza AzamPay hali halisi (status API).
 * Callback bandia haiwezi kuweka malipo kuwa "yamefanikiwa".
 */
final class WebhookHandler
{
    public function __construct(private Store $store, private SlotProcessor $processor) {}

    /** @return array{ok:bool, reason?:string, slot_status?:string} */
    public function handle(array $payload): array
    {
        $ext = '';
        foreach (['utilityref', 'externalId', 'externalreference', 'reference'] as $key) {
            if (!empty($payload[$key]) && is_string($payload[$key])) { $ext = $payload[$key]; break; }
        }
        if ($ext === '' || strlen($ext) > 128) {
            return ['ok' => false, 'reason' => 'no_reference'];
        }
        $c = $this->store->contributionByExternalId($ext);
        if ($c === null) {
            return ['ok' => false, 'reason' => 'unknown_reference'];
        }
        $status = $this->processor->processSlot((int)$c['slot_id'], false);
        return ['ok' => true, 'slot_status' => $status];
    }
}
