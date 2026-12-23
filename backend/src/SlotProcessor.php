<?php
declare(strict_types=1);

namespace Upatu;

use Upatu\Notify\Notifier;
use Upatu\Payments\PaymentGateway;
use Upatu\Store\Store;

/**
 * Injini ya zamu. Inaendeshwa na cron (mfano kila dakika 30) na pia na callback.
 * Kila hatua ni idempotent: kuiendesha mara nyingi hakulipishi mtu mara mbili.
 *
 * Hali za zamu:  pending -> collecting -> collected -> paid_out   (au failed)
 */
final class SlotProcessor
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(
        private Store $store,
        private PaymentGateway $gateway,
        private Notifier $notifier,
        private string $adminPhone
    ) {}

    /** @return array<int,string> slotId => hali ya mwisho */
    public function runDue(string $today): array
    {
        $out = [];
        foreach ($this->store->dueSlots($today) as $slot) {
            $id = (int)$slot['id'];
            try {
                $out[$id] = $this->processSlot($id);
            } catch (\Throwable $e) {
                $this->store->audit('system', 'slot_error', ['slot' => $id, 'error' => $e->getMessage()]);
                $this->notifyAdmin("Hitilafu kwenye zamu #{$id}: " . $e->getMessage());
                $out[$id] = 'error';
            }
        }
        return $out;
    }

    /**
     * @param bool $allowNewCollections false = ni kuhakiki malipo yaliyoombwa tu (callback);
     *                                  haianzishi wala haijaribu tena makato.
     */
    public function processSlot(int $slotId, bool $allowNewCollections = true): string
    {
        $slot = $this->store->slot($slotId) ?? throw new \RuntimeException("Zamu #{$slotId} haipo.");
        $status = (string)$slot['status'];

        if ($status === 'paid_out' || $status === 'failed') {
            return $status;
        }
        if ($status === 'collected') {
            return $this->payout($slot);
        }

        $cycle = $this->store->cycle((int)$slot['cycle_id']) ?? throw new \RuntimeException('Mzunguko haupo.');
        $amount = (int)$cycle['contribution_amount'];
        $memberIds = $this->store->cycleMemberIds((int)$slot['cycle_id']);

        if ($status === 'pending') {
            if (!$allowNewCollections) { return 'pending'; }
            $this->store->setSlotStatus($slotId, 'collecting');
            foreach ($memberIds as $mid) {
                $this->tell($mid, 'Habari ' . $this->name($mid) . ', leo ni siku ya mchango wa upatu: TZS ' . self::tzs($amount)
                    . '. Utapokea ombi la malipo kwenye simu yako, tafadhali liidhinishe.');
            }
            $this->store->audit('system', 'slot_collecting', ['slot' => $slotId]);
        }

        $allSucceeded = true;
        $exhausted = [];
        foreach ($memberIds as $mid) {
            $c = $this->store->contribution($slotId, $mid) ?? [
                'slot_id' => $slotId, 'member_id' => $mid, 'amount' => $amount,
                'status' => 'pending', 'provider_ref' => null, 'external_id' => null, 'attempts' => 0,
            ];
            if ($c['status'] !== 'succeeded') {
                if ($c['status'] === 'pending' && !empty($c['provider_ref'])) {
                    $c = $this->reconcile($c);
                } elseif ($allowNewCollections) {
                    $c = $this->attemptCollect($c, $amount);
                }
                $this->store->saveContribution($c);
            }
            if ($c['status'] !== 'succeeded') {
                $allSucceeded = false;
                if ($c['status'] === 'failed' && (int)$c['attempts'] >= self::MAX_ATTEMPTS) {
                    $exhausted[] = $mid;
                }
            }
        }

        if ($exhausted) {
            $this->store->setSlotStatus($slotId, 'failed');
            $names = implode(', ', array_map(fn($m) => $this->name($m), $exhausted));
            $this->store->audit('system', 'slot_failed', ['slot' => $slotId, 'members' => $exhausted]);
            $this->notifyAdmin("Zamu #{$slotId} imesimamishwa: makato ya {$names} yameshindwa mara " . self::MAX_ATTEMPTS
                . '. Hakuna makato zaidi yatakayofanywa. Wengine waliolipa wanaweza kuhitaji kurejeshewa.');
            return 'failed';
        }

        if ($allSucceeded) {
            $this->store->setSlotStatus($slotId, 'collected');
            $this->store->audit('system', 'slot_collected', ['slot' => $slotId]);
            return $this->payout($this->store->slot($slotId));
        }
        return 'collecting';
    }

    /** Msimamizi anathibitisha amemlipa mpokeaji nje ya mfumo (payout haijaunganishwa bado). */
    public function markPaidManually(int $slotId, string $reference): void
    {
        $slot = $this->store->slot($slotId) ?? throw new \RuntimeException("Zamu #{$slotId} haipo.");
        if ($slot['status'] !== 'collected') {
            throw new \RuntimeException('Zamu lazima iwe "collected" (makusanyo yamekamilika) kabla ya kuthibitisha malipo.');
        }
        $p = $this->store->payoutForSlot($slotId) ?? throw new \RuntimeException('Rekodi ya payout haipo.');
        $p['status'] = 'succeeded';
        $p['provider_ref'] = $reference;
        $this->store->savePayout($p);
        $this->finishSlot($slot, (int)$p['amount'], $reference);
    }

    // ---- ndani ----

    private function attemptCollect(array $c, int $amount): array
    {
        if ((int)$c['attempts'] >= self::MAX_ATTEMPTS) {
            return $c;
        }
        $mid = (int)$c['member_id'];
        $pm = $this->store->paymentMethod($mid);
        if (!$pm || empty($pm['msisdn']) || empty($pm['operator'])) {
            $c['status'] = 'failed';
            $c['attempts'] = self::MAX_ATTEMPTS;
            $this->store->audit('system', 'no_payment_method', ['member' => $mid, 'slot' => $c['slot_id']]);
            $this->tell($mid, 'Hatuna namba ya mobile money kwa ajili ya mchango wako. Wasiliana na msimamizi haraka.');
            return $c;
        }

        $c['attempts'] = (int)$c['attempts'] + 1;
        $c['external_id'] = sprintf('U%d-M%d-A%d', $c['slot_id'], $mid, $c['attempts']);
        try {
            $r = $this->gateway->collect($c['external_id'], $amount, (string)$pm['msisdn'], (string)$pm['operator']);
        } catch (\Throwable $e) {
            $r = ['success' => false, 'reference' => null, 'message' => $e->getMessage()];
        }

        if ($r['success']) {
            if (empty($r['reference'])) {
                $this->store->audit('system', 'collect_no_reference', ['external_id' => $c['external_id']]);
            }
            $c['provider_ref'] = $r['reference'] ?: $c['external_id'];
            $c['status'] = 'pending';
        } else {
            $c['provider_ref'] = null;
            $c['status'] = 'failed';
            $this->store->audit('system', 'collect_failed', ['external_id' => $c['external_id'], 'message' => $r['message']]);
            $this->tell($mid, 'Ombi la malipo ya TZS ' . self::tzs($amount) . ' limeshindwa (jaribio ' . $c['attempts'] . '/' . self::MAX_ATTEMPTS
                . '). Hakikisha una salio na simu ipo hewani; tutajaribu tena.');
        }
        return $c;
    }

    private function reconcile(array $c): array
    {
        $mid = (int)$c['member_id'];
        $pm = $this->store->paymentMethod($mid);
        try {
            // Tunauliza AzamPay moja kwa moja; hatuamini callback peke yake.
            $s = $this->gateway->status((string)$c['provider_ref'], (string)($pm['operator'] ?? ''));
        } catch (\Throwable $e) {
            $this->store->audit('system', 'status_error', ['external_id' => $c['external_id'], 'error' => $e->getMessage()]);
            return $c;
        }
        if ($s['state'] === 'succeeded') {
            $c['status'] = 'succeeded';
            $this->tell($mid, 'Mchango wako wa TZS ' . self::tzs((int)$c['amount']) . ' umepokelewa. Asante.');
        } elseif ($s['state'] === 'failed') {
            $c['status'] = 'failed';
            $this->store->audit('system', 'collect_declined', ['external_id' => $c['external_id']]);
            if ((int)$c['attempts'] < self::MAX_ATTEMPTS) {
                $this->tell($mid, 'Malipo hayakukamilika (jaribio ' . $c['attempts'] . '/' . self::MAX_ATTEMPTS . '). Tutajaribu tena.');
            }
        }
        return $c;
    }

    private function payout(array $slot): string
    {
        $slotId = (int)$slot['id'];
        $existing = $this->store->payoutForSlot($slotId);
        if ($existing !== null) {
            if ($existing['status'] === 'succeeded') {
                $this->finishSlot($slot, (int)$existing['amount'], (string)$existing['provider_ref']);
                return 'paid_out';
            }
            // Rekodi ipo (pending/failed): usirudie kulipa kiotomatiki. Salama zaidi dhidi ya malipo mara mbili.
            return 'collected';
        }

        $total = 0;
        foreach ($this->store->contributionsForSlot($slotId) as $c) {
            if ($c['status'] === 'succeeded') { $total += (int)$c['amount']; }
        }
        $rid = (int)$slot['recipient_id'];
        $payout = ['slot_id' => $slotId, 'member_id' => $rid, 'amount' => $total, 'status' => 'pending', 'provider_ref' => null];
        $this->store->savePayout($payout);   // rekodi nia KABLA ya kupiga gateway

        $pm = $this->store->paymentMethod($rid);
        try {
            if (!$pm) { throw new \RuntimeException('Mpokeaji hana namba ya mobile money.'); }
            $r = $this->gateway->payout('P' . $slotId, $total, (string)$pm['msisdn'], $this->name($rid), (string)$pm['operator']);
        } catch (\RuntimeException $e) {
            $this->store->audit('system', 'payout_manual_required', ['slot' => $slotId, 'amount' => $total, 'reason' => $e->getMessage()]);
            $this->notifyAdmin('Lipa mwenyewe: zamu #' . $slotId . ' imekusanya TZS ' . self::tzs($total) . '. Mpokeaji: ' . $this->name($rid)
                . ' (' . $this->member($rid)['phone'] . '). Baada ya kulipa: php backend/bin/cycle.php mark-paid ' . $slotId . ' <REF>');
            return 'collected';
        }

        if ($r['success']) {
            $payout['status'] = 'succeeded';
            $payout['provider_ref'] = $r['reference'];
            $this->store->savePayout($payout);
            $this->finishSlot($slot, $total, (string)$r['reference']);
            return 'paid_out';
        }
        $payout['status'] = 'failed';
        $this->store->savePayout($payout);
        $this->notifyAdmin("Payout ya zamu #{$slotId} imeshindwa: " . $r['message']);
        return 'collected';
    }

    private function finishSlot(array $slot, int $total, string $reference): void
    {
        $slotId = (int)$slot['id'];
        $this->store->setSlotStatus($slotId, 'paid_out');
        $this->store->audit('system', 'slot_paid_out', ['slot' => $slotId, 'amount' => $total, 'ref' => $reference]);

        $rid = (int)$slot['recipient_id'];
        $cycleId = (int)$slot['cycle_id'];
        $this->tell($rid, 'Hongera ' . $this->name($rid) . '! Umepokea TZS ' . self::tzs($total) . ' ya upatu wa mwezi huu. Ref: ' . $reference);
        foreach ($this->store->cycleMemberIds($cycleId) as $mid) {
            if ($mid !== $rid) {
                $this->tell($mid, 'Upatu wa mwezi huu: ' . $this->name($rid) . ' amepokea TZS ' . self::tzs($total) . '.');
            }
        }

        $all = $this->store->slotsForCycle($cycleId);
        $done = array_filter($all, fn($s) => $s['status'] === 'paid_out');
        if (count($done) === count($all)) {
            $this->store->setCycleStatus($cycleId, 'completed');
            foreach ($this->store->cycleMemberIds($cycleId) as $mid) {
                $this->tell($mid, 'Mzunguko wa upatu umekamilika. Kila mwanachama amepokea zamu yake. Asanteni!');
            }
        }
    }

    private function member(int $id): array
    {
        return $this->store->member($id) ?? ['full_name' => "#{$id}", 'phone' => ''];
    }

    private function name(int $id): string
    {
        return (string)$this->member($id)['full_name'];
    }

    private function tell(int $memberId, string $text): void
    {
        $phone = (string)$this->member($memberId)['phone'];
        if ($phone === '') { return; }
        try { $this->notifier->send($phone, $text); } catch (\Throwable $e) {
            $this->store->audit('system', 'notify_failed', ['member' => $memberId, 'error' => $e->getMessage()]);
        }
    }

    private function notifyAdmin(string $text): void
    {
        try { $this->notifier->send($this->adminPhone, '[ADMIN] ' . $text); } catch (\Throwable $e) { /* usivunje mtiririko */ }
    }

    private static function tzs(int $n): string
    {
        return number_format($n);
    }
}
