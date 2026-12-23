<?php
declare(strict_types=1);

/**
 * CLI ya msimamizi.
 *   php backend/bin/cycle.php add-member "Jina Kamili" 2557XXXXXXXX Mpesa
 *   php backend/bin/cycle.php create "Upatu 2027" 2027-01-25 1,2,3,...,11 [kiasi=300000]
 *   php backend/bin/cycle.php mandate CYCLE_ID MEMBER_ID     (mwanachama amekubali makato; rekodi ya idhini yake ya maandishi ihifadhiwe)
 *   php backend/bin/cycle.php activate CYCLE_ID
 *   php backend/bin/cycle.php status CYCLE_ID
 *   php backend/bin/cycle.php mark-paid SLOT_ID REF
 */
require __DIR__ . '/../bootstrap.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use Upatu\CycleAdmin;

$c = upatu_container();
$store = $c['store'];
$cmd = $argv[1] ?? '';

try {
    switch ($cmd) {
        case 'add-member':
            [$name, $phone, $op] = [$argv[2] ?? '', $argv[3] ?? '', $argv[4] ?? ''];
            if (!preg_match('/^2557\d{8}$/', $phone) || !in_array($op, ['Mpesa', 'Tigo', 'Airtel', 'Halopesa', 'Azampesa'], true) || $name === '') {
                throw new InvalidArgumentException('Tumia: add-member "Jina" 2557XXXXXXXX Mpesa|Tigo|Airtel|Halopesa|Azampesa');
            }
            $id = $store->addMember($name, $phone, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT));
            $store->setPaymentMethod($id, 'mobile_money', 'azampay', $phone, $op, $op);
            echo "Mwanachama #{$id} ameongezwa\n";
            break;

        case 'create':
            $ids = array_map('intval', explode(',', $argv[4] ?? ''));
            $id = (new CycleAdmin($store))->create($argv[2] ?? '', $argv[3] ?? '', $ids, (int)($argv[5] ?? 300000));
            echo "Mzunguko #{$id} umeundwa (draft). Ratiba:\n";
            foreach ($store->slotsForCycle($id) as $s) {
                echo "  zamu {$s['slot_no']}  {$s['due_date']}  mpokeaji: " . $store->member((int)$s['recipient_id'])['full_name'] . "\n";
            }
            break;

        case 'mandate':
            $store->acceptMandate((int)($argv[2] ?? 0), (int)($argv[3] ?? 0));
            $store->audit('admin', 'mandate_recorded', ['cycle' => (int)$argv[2], 'member' => (int)$argv[3]]);
            echo "Idhini imerekodiwa\n";
            break;

        case 'activate':
            (new CycleAdmin($store))->activate((int)($argv[2] ?? 0));
            echo "Mzunguko umewashwa\n";
            break;

        case 'status':
            $cid = (int)($argv[2] ?? 0);
            $cy = $store->cycle($cid) ?? throw new RuntimeException('Mzunguko haupo');
            echo "Mzunguko #{$cid} {$cy['name']} [{$cy['status']}] kiasi {$cy['contribution_amount']}\n";
            foreach ($store->slotsForCycle($cid) as $s) {
                $paid = count(array_filter($store->contributionsForSlot((int)$s['id']), fn($x) => $x['status'] === 'succeeded'));
                echo "  zamu {$s['slot_no']} #{$s['id']} {$s['due_date']} {$s['status']} ({$paid} wamelipa) -> "
                    . $store->member((int)$s['recipient_id'])['full_name'] . "\n";
            }
            break;

        case 'mark-paid':
            $c['processor']->markPaidManually((int)($argv[2] ?? 0), $argv[3] ?? throw new InvalidArgumentException('Weka REF'));
            echo "Imerekodiwa kama imelipwa\n";
            break;

        default:
            fwrite(STDERR, "Amri haijulikani. Angalia maelezo juu ya faili hili.\n");
            exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Kosa: ' . $e->getMessage() . "\n");
    exit(1);
}
