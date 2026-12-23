<?php
declare(strict_types=1);

namespace Upatu\Store;

final class InMemoryStore implements Store
{
    private array $members = [];
    private array $methods = [];
    private array $cycles = [];
    private array $cycleMembers = [];   // cycleId => [memberId => mandateAcceptedBool]
    private array $slots = [];
    private array $contribs = [];       // "slot:member" => row
    private array $payouts = [];        // slotId => row
    public array $auditLog = [];
    private int $seq = 0;

    public function addMember(string $fullName, string $phone, string $passwordHash): int
    {
        foreach ($this->members as $m) {
            if ($m['phone'] === $phone) { throw new \RuntimeException('Namba ya simu tayari imesajiliwa.'); }
        }
        $id = ++$this->seq;
        $this->members[$id] = ['id' => $id, 'full_name' => $fullName, 'phone' => $phone, 'password_hash' => $passwordHash];
        return $id;
    }

    public function setPaymentMethod(int $memberId, string $kind, string $provider, ?string $msisdn, ?string $operator, ?string $label): void
    {
        $this->methods[$memberId][] = compact('kind', 'provider', 'msisdn', 'operator', 'label');
    }

    public function member(int $id): ?array { return $this->members[$id] ?? null; }

    public function paymentMethod(int $memberId): ?array
    {
        $list = array_filter($this->methods[$memberId] ?? [], fn($m) => $m['kind'] === 'mobile_money');
        return $list ? end($list) : null;
    }

    public function createCycle(string $name, int $amount, string $startDate, int $seed, array $slots): int
    {
        $id = ++$this->seq;
        $this->cycles[$id] = ['id' => $id, 'name' => $name, 'contribution_amount' => $amount, 'start_date' => $startDate, 'shuffle_seed' => $seed, 'status' => 'draft'];
        foreach ($slots as $s) {
            $sid = ++$this->seq;
            $this->slots[$sid] = ['id' => $sid, 'cycle_id' => $id, 'slot_no' => $s['slot_no'], 'due_date' => $s['due_date'], 'recipient_id' => $s['recipient_id'], 'status' => 'pending'];
            $this->cycleMembers[$id][$s['recipient_id']] = false;
        }
        return $id;
    }

    public function acceptMandate(int $cycleId, int $memberId): void
    {
        if (!isset($this->cycleMembers[$cycleId][$memberId])) { throw new \RuntimeException('Si mwanachama wa mzunguko huu.'); }
        $this->cycleMembers[$cycleId][$memberId] = true;
    }

    public function membersMissingMandate(int $cycleId): array
    {
        return array_keys(array_filter($this->cycleMembers[$cycleId] ?? [], fn($ok) => !$ok));
    }

    public function setCycleStatus(int $cycleId, string $status): void { $this->cycles[$cycleId]['status'] = $status; }
    public function cycle(int $id): ?array { return $this->cycles[$id] ?? null; }
    public function cycleMemberIds(int $cycleId): array { return array_keys($this->cycleMembers[$cycleId] ?? []); }

    public function slotsForCycle(int $cycleId): array
    {
        $r = array_values(array_filter($this->slots, fn($s) => $s['cycle_id'] === $cycleId));
        usort($r, fn($a, $b) => $a['slot_no'] <=> $b['slot_no']);
        return $r;
    }

    public function dueSlots(string $today): array
    {
        $r = array_values(array_filter($this->slots, fn($s) =>
            ($this->cycles[$s['cycle_id']]['status'] ?? '') === 'active'
            && in_array($s['status'], ['pending', 'collecting', 'collected'], true)
            && $s['due_date'] <= $today));
        usort($r, fn($a, $b) => [$a['due_date'], $a['slot_no']] <=> [$b['due_date'], $b['slot_no']]);
        return $r;
    }

    public function slot(int $id): ?array { return $this->slots[$id] ?? null; }
    public function setSlotStatus(int $id, string $status): void { $this->slots[$id]['status'] = $status; }

    public function contribution(int $slotId, int $memberId): ?array { return $this->contribs["$slotId:$memberId"] ?? null; }

    public function contributionsForSlot(int $slotId): array
    {
        return array_values(array_filter($this->contribs, fn($c) => (int)$c['slot_id'] === $slotId));
    }

    public function saveContribution(array $c): void { $this->contribs["{$c['slot_id']}:{$c['member_id']}"] = $c; }

    public function contributionByExternalId(string $externalId): ?array
    {
        foreach ($this->contribs as $c) {
            if (($c['external_id'] ?? null) === $externalId) { return $c; }
        }
        return null;
    }

    public function payoutForSlot(int $slotId): ?array { return $this->payouts[$slotId] ?? null; }
    public function savePayout(array $p): void { $this->payouts[(int)$p['slot_id']] = $p; }

    public function audit(string $actor, string $action, array $details = []): void
    {
        $this->auditLog[] = compact('actor', 'action', 'details');
    }
}
