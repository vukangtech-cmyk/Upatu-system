<?php
declare(strict_types=1);

namespace Upatu\Store;

/** Mkataba wa uhifadhi. PdoStore (MariaDB) kwa uzalishaji, InMemoryStore kwa test za haraka. */
interface Store
{
    // --- uandikishaji ---
    public function addMember(string $fullName, string $phone, string $passwordHash): int;
    public function setPaymentMethod(int $memberId, string $kind, string $provider, ?string $msisdn, ?string $operator, ?string $label): void;
    public function member(int $id): ?array;
    /** Njia ya mobile money ya hivi karibuni, au null. */
    public function paymentMethod(int $memberId): ?array;

    // --- mizunguko ---
    /** @param array<int,array{slot_no:int,due_date:string,recipient_id:int,payout:int}> $slots */
    public function createCycle(string $name, int $amount, string $startDate, int $seed, array $slots): int;
    public function acceptMandate(int $cycleId, int $memberId): void;
    /** @return int[] */
    public function membersMissingMandate(int $cycleId): array;
    public function setCycleStatus(int $cycleId, string $status): void;
    public function cycle(int $id): ?array;
    /** @return int[] */
    public function cycleMemberIds(int $cycleId): array;
    /** @return array<int,array> */
    public function slotsForCycle(int $cycleId): array;

    // --- zamu ---
    /** Zamu za mizunguko hai zenye status pending|collecting|collected na due_date <= $today. */
    public function dueSlots(string $today): array;
    public function slot(int $id): ?array;
    public function setSlotStatus(int $id, string $status): void;

    // --- michango na malipo ---
    public function contribution(int $slotId, int $memberId): ?array;
    /** @return array<int,array> */
    public function contributionsForSlot(int $slotId): array;
    public function saveContribution(array $c): void;
    public function contributionByExternalId(string $externalId): ?array;
    public function payoutForSlot(int $slotId): ?array;
    public function savePayout(array $p): void;

    public function audit(string $actor, string $action, array $details = []): void;
}
