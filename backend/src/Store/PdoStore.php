<?php
declare(strict_types=1);

namespace Upatu\Store;

/** Uhifadhi wa MariaDB/MySQL kupitia PDO (SQL ya kawaida tu, kwa hiyo inajaribika pia kwenye SQLite). */
final class PdoStore implements Store
{
    public function __construct(private \PDO $db)
    {
        $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
    }

    public static function fromConfig(array $db): self
    {
        $pdo = new \PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['name']),
            $db['user'],
            $db['pass'],
            [\PDO::ATTR_EMULATE_PREPARES => false]
        );
        return new self($pdo);
    }

    private function one(string $sql, array $p = []): ?array
    {
        $st = $this->db->prepare($sql);
        $st->execute($p);
        $r = $st->fetch();
        return $r === false ? null : $r;
    }

    /** @return array<int,array> */
    private function all(string $sql, array $p = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    private function run(string $sql, array $p = []): void
    {
        $this->db->prepare($sql)->execute($p);
    }

    public function addMember(string $fullName, string $phone, string $passwordHash): int
    {
        $this->run('INSERT INTO members (full_name, phone, password_hash) VALUES (?,?,?)', [$fullName, $phone, $passwordHash]);
        return (int)$this->db->lastInsertId();
    }

    public function setPaymentMethod(int $memberId, string $kind, string $provider, ?string $msisdn, ?string $operator, ?string $label): void
    {
        $this->run(
            'INSERT INTO payment_methods (member_id, provider, kind, msisdn, operator, label) VALUES (?,?,?,?,?,?)',
            [$memberId, $provider, $kind, $msisdn, $operator, $label]
        );
    }

    public function member(int $id): ?array
    {
        return $this->one('SELECT * FROM members WHERE id = ?', [$id]);
    }

    public function paymentMethod(int $memberId): ?array
    {
        return $this->one("SELECT * FROM payment_methods WHERE member_id = ? AND kind = 'mobile_money' ORDER BY id DESC LIMIT 1", [$memberId]);
    }

    public function createCycle(string $name, int $amount, string $startDate, int $seed, array $slots): int
    {
        $this->db->beginTransaction();
        try {
            $this->run(
                "INSERT INTO cycles (name, contribution_amount, start_date, shuffle_seed, status) VALUES (?,?,?,?, 'draft')",
                [$name, $amount, $startDate, $seed]
            );
            $cycleId = (int)$this->db->lastInsertId();
            foreach ($slots as $s) {
                $this->run(
                    "INSERT INTO slots (cycle_id, slot_no, due_date, recipient_id, status) VALUES (?,?,?,?, 'pending')",
                    [$cycleId, $s['slot_no'], $s['due_date'], $s['recipient_id']]
                );
                $this->run('INSERT INTO cycle_members (cycle_id, member_id) VALUES (?,?)', [$cycleId, $s['recipient_id']]);
            }
            $this->db->commit();
            return $cycleId;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function acceptMandate(int $cycleId, int $memberId): void
    {
        $st = $this->db->prepare('UPDATE cycle_members SET mandate_accepted_at = CURRENT_TIMESTAMP WHERE cycle_id = ? AND member_id = ?');
        $st->execute([$cycleId, $memberId]);
        if ($st->rowCount() !== 1) {
            throw new \RuntimeException('Si mwanachama wa mzunguko huu.');
        }
    }

    public function membersMissingMandate(int $cycleId): array
    {
        $rows = $this->all('SELECT member_id FROM cycle_members WHERE cycle_id = ? AND mandate_accepted_at IS NULL ORDER BY member_id', [$cycleId]);
        return array_map(fn($r) => (int)$r['member_id'], $rows);
    }

    public function setCycleStatus(int $cycleId, string $status): void
    {
        $this->run('UPDATE cycles SET status = ? WHERE id = ?', [$status, $cycleId]);
    }

    public function cycle(int $id): ?array
    {
        return $this->one('SELECT * FROM cycles WHERE id = ?', [$id]);
    }

    public function cycleMemberIds(int $cycleId): array
    {
        $rows = $this->all('SELECT member_id FROM cycle_members WHERE cycle_id = ? ORDER BY member_id', [$cycleId]);
        return array_map(fn($r) => (int)$r['member_id'], $rows);
    }

    public function slotsForCycle(int $cycleId): array
    {
        return $this->all('SELECT * FROM slots WHERE cycle_id = ? ORDER BY slot_no', [$cycleId]);
    }

    public function dueSlots(string $today): array
    {
        return $this->all(
            "SELECT s.* FROM slots s JOIN cycles c ON c.id = s.cycle_id
              WHERE c.status = 'active' AND s.status IN ('pending','collecting','collected') AND s.due_date <= ?
              ORDER BY s.due_date, s.slot_no",
            [$today]
        );
    }

    public function slot(int $id): ?array
    {
        return $this->one('SELECT * FROM slots WHERE id = ?', [$id]);
    }

    public function setSlotStatus(int $id, string $status): void
    {
        $this->run('UPDATE slots SET status = ? WHERE id = ?', [$status, $id]);
    }

    public function contribution(int $slotId, int $memberId): ?array
    {
        return $this->one('SELECT * FROM contributions WHERE slot_id = ? AND member_id = ?', [$slotId, $memberId]);
    }

    public function contributionsForSlot(int $slotId): array
    {
        return $this->all('SELECT * FROM contributions WHERE slot_id = ? ORDER BY member_id', [$slotId]);
    }

    public function saveContribution(array $c): void
    {
        $existing = $this->contribution((int)$c['slot_id'], (int)$c['member_id']);
        if ($existing === null) {
            $this->run(
                'INSERT INTO contributions (slot_id, member_id, amount, status, provider_ref, external_id, attempts) VALUES (?,?,?,?,?,?,?)',
                [$c['slot_id'], $c['member_id'], $c['amount'], $c['status'], $c['provider_ref'] ?? null, $c['external_id'] ?? null, $c['attempts'] ?? 0]
            );
        } else {
            $this->run(
                'UPDATE contributions SET status = ?, provider_ref = ?, external_id = ?, attempts = ? WHERE slot_id = ? AND member_id = ?',
                [$c['status'], $c['provider_ref'] ?? null, $c['external_id'] ?? null, $c['attempts'] ?? 0, $c['slot_id'], $c['member_id']]
            );
        }
    }

    public function contributionByExternalId(string $externalId): ?array
    {
        return $this->one('SELECT * FROM contributions WHERE external_id = ?', [$externalId]);
    }

    public function payoutForSlot(int $slotId): ?array
    {
        return $this->one('SELECT * FROM payouts WHERE slot_id = ?', [$slotId]);
    }

    public function savePayout(array $p): void
    {
        if ($this->payoutForSlot((int)$p['slot_id']) === null) {
            $this->run(
                'INSERT INTO payouts (slot_id, member_id, amount, status, provider_ref) VALUES (?,?,?,?,?)',
                [$p['slot_id'], $p['member_id'], $p['amount'], $p['status'], $p['provider_ref'] ?? null]
            );
        } else {
            $this->run(
                'UPDATE payouts SET status = ?, provider_ref = ?, amount = ? WHERE slot_id = ?',
                [$p['status'], $p['provider_ref'] ?? null, $p['amount'], $p['slot_id']]
            );
        }
    }

    public function audit(string $actor, string $action, array $details = []): void
    {
        $this->run('INSERT INTO audit_log (actor, action, details) VALUES (?,?,?)', [$actor, $action, json_encode($details, JSON_UNESCAPED_UNICODE)]);
    }
}
