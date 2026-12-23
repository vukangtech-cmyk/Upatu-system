<?php
declare(strict_types=1);

namespace Upatu;

use Upatu\Store\Store;

/** Shughuli za msimamizi: kuunda na kuwasha mzunguko kwa usalama. */
final class CycleAdmin
{
    public function __construct(private Store $store) {}

    /** @param int[] $memberIds */
    public function create(string $name, string $startDate, array $memberIds, int $amount = 300000, ?int $seed = null): int
    {
        $seed ??= random_int(1, PHP_INT_MAX >> 1);
        $slots = Rotation::build($memberIds, $startDate, $amount, $seed);
        $id = $this->store->createCycle($name, $amount, $startDate, $seed, $slots);
        $this->store->audit('admin', 'cycle_created', ['cycle' => $id, 'seed' => $seed, 'members' => count($memberIds)]);
        return $id;
    }

    /** Haiwashi mzunguko kama mwanachama yeyote hajakubali makato au hana namba ya mobile money. */
    public function activate(int $cycleId): void
    {
        $missing = $this->store->membersMissingMandate($cycleId);
        if ($missing) {
            throw new \RuntimeException('Hawajakubali makato ya kiotomatiki: member ' . implode(', ', $missing));
        }
        $noMethod = [];
        foreach ($this->store->cycleMemberIds($cycleId) as $mid) {
            $pm = $this->store->paymentMethod($mid);
            if (!$pm || empty($pm['msisdn']) || empty($pm['operator'])) { $noMethod[] = $mid; }
        }
        if ($noMethod) {
            throw new \RuntimeException('Hawana namba ya mobile money: member ' . implode(', ', $noMethod));
        }
        $this->store->setCycleStatus($cycleId, 'active');
        $this->store->audit('admin', 'cycle_activated', ['cycle' => $cycleId]);
    }
}
