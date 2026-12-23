<?php
declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Upatu\CycleAdmin;
use Upatu\Notify\LogNotifier;
use Upatu\Payments\PaymentGateway;
use Upatu\Rotation;
use Upatu\SlotProcessor;
use Upatu\Store\InMemoryStore;
use Upatu\Store\PdoStore;
use Upatu\Store\Store;
use Upatu\WebhookHandler;

function check(bool $ok, string $msg): void
{
    echo ($ok ? "PASS " : "FAIL ") . $msg . PHP_EOL;
    if (!$ok) { exit(1); }
}

final class FakeGateway implements PaymentGateway
{
    public array $collects = [];
    public array $payouts = [];
    public array $states = [];          // reference => succeeded|failed
    public bool $payoutWorks = false;

    public function collect(string $externalId, int $amountTzs, string $msisdn, string $provider): array
    {
        $this->collects[] = $externalId;
        return ['success' => true, 'reference' => 'TX-' . $externalId, 'message' => 'ok'];
    }
    public function status(string $reference, string $provider): array
    {
        return ['state' => $this->states[$reference] ?? 'pending', 'raw' => []];
    }
    public function payout(string $externalId, int $amountTzs, string $msisdn, string $fullName, string $provider): array
    {
        if (!$this->payoutWorks) { throw new RuntimeException('payout haijaunganishwa'); }
        $this->payouts[] = compact('externalId', 'amountTzs', 'msisdn');
        return ['success' => true, 'reference' => 'PAY-' . $externalId, 'message' => 'ok'];
    }
}

function sqliteStore(): PdoStore
{
    $ddl = file_get_contents(__DIR__ . '/../../database/schema.sql');
    $ddl = preg_replace('/\)\s*ENGINE=InnoDB;/', ');', $ddl);
    $ddl = preg_replace('/(?:BIGINT|INT) UNSIGNED AUTO_INCREMENT PRIMARY KEY/', 'INTEGER PRIMARY KEY AUTOINCREMENT', $ddl);
    $ddl = preg_replace('/ENUM\([^)]*\)/', 'TEXT', $ddl);
    $ddl = str_replace('ON UPDATE CURRENT_TIMESTAMP', '', $ddl);
    $ddl = preg_replace('/\b(TINYINT|BIGINT|INT) UNSIGNED\b/', 'INTEGER', $ddl);
    $ddl = preg_replace('/\bJSON\b/', 'TEXT', $ddl);
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec($ddl);
    return new PdoStore($pdo);
}

function setStates(FakeGateway $gw, Store $store, int $slotId, callable $stateFor): void
{
    foreach ($store->contributionsForSlot($slotId) as $c) {
        if ($c['status'] === 'pending' && $c['provider_ref'] && !isset($gw->states[$c['provider_ref']])) {
            $s = $stateFor((int)$c['member_id']);
            if ($s !== null) { $gw->states[$c['provider_ref']] = $s; }
        }
    }
}

function scenario(string $label, Store $store): void
{
    echo "--- {$label} ---\n";
    $gw = new FakeGateway();
    $notifier = new LogNotifier();
    $admin = '255700000000';
    $p = new SlotProcessor($store, $gw, $notifier, $admin);
    $adminAlerts = fn() => count(array_filter($notifier->sent, fn($m) => $m['to'] === $admin));

    $ids = [];
    for ($i = 1; $i <= 3; $i++) {
        $id = $store->addMember("Mwanachama $i", "25571000000$i", 'x');
        $store->setPaymentMethod($id, 'mobile_money', 'azampay', "25571000000$i", 'Mpesa', 'M-Pesa');
        $ids[] = $id;
    }

    $admin_ = new CycleAdmin($store);
    $cid = $admin_->create('Test', '2027-01-25', $ids, 100000, 7);
    $threw = false;
    try { $admin_->activate($cid); } catch (RuntimeException $e) { $threw = true; }
    check($threw, 'kuwasha mzunguko kunakataliwa bila idhini ya makato');
    foreach ($ids as $id) { $store->acceptMandate($cid, $id); }
    $admin_->activate($cid);

    $slot1 = (int)$store->slotsForCycle($cid)[0]['id'];
    $slot2 = (int)$store->slotsForCycle($cid)[1]['id'];
    $slot3 = (int)$store->slotsForCycle($cid)[2]['id'];

    check($p->runDue('2027-01-24') === [], 'kabla ya tarehe hakuna kinachotokea');

    $p->runDue('2027-01-25');
    check(count($gw->collects) === 3, 'makato 3 yameombwa siku ya zamu');
    check($store->slot($slot1)['status'] === 'collecting', 'zamu 1 = collecting');
    $p->runDue('2027-01-25');
    check(count($gw->collects) === 3, 'kuendesha tena hakulipishi mara mbili');

    // callback: ya kigeni inapuuzwa, ya kweli inahakiki bila kuanzisha makato mapya
    $wh = new WebhookHandler($store, $p);
    check($wh->handle(['utilityref' => 'U999-M1-A1'])['ok'] === false, 'callback ya muamala usiojulikana inapuuzwa');
    $ext = $store->contributionsForSlot($slot1)[0]['external_id'];
    $before = count($gw->collects);
    check($wh->handle(['utilityref' => $ext])['ok'] === true, 'callback ya kweli inakubaliwa');
    check(count($gw->collects) === $before, 'callback haianzishi makato');

    // mwanachama wa pili anashindwa, wengine wanafanikiwa
    setStates($gw, $store, $slot1, fn($m) => $m === $ids[1] ? 'failed' : 'succeeded');
    $p->runDue('2027-01-25');
    check($store->contribution($slot1, $ids[1])['status'] === 'failed' && (int)$store->contribution($slot1, $ids[1])['attempts'] === 1, 'aliyeshindwa amerekodiwa (jaribio 1)');
    check(count($gw->collects) === 3, 'retry haifanyiki ndani ya mzunguko uleule wa cron');

    $p->runDue('2027-01-26');
    check(count($gw->collects) === 4, 'retry inafanyika cron inayofuata');
    setStates($gw, $store, $slot1, fn($m) => 'succeeded');
    $p->runDue('2027-01-26');
    check($store->slot($slot1)['status'] === 'collected', 'wote wamelipa -> collected');
    check($store->payoutForSlot($slot1)['status'] === 'pending', 'payout ya mkono inasubiri');
    $alerts = $adminAlerts();
    check($alerts >= 1, 'msimamizi amearifiwa kulipa mwenyewe');
    $p->runDue('2027-01-27');
    $p->runDue('2027-01-28');
    check($adminAlerts() === $alerts, 'hakuna spam ya arifa kwa msimamizi');
    check($store->payoutForSlot($slot1)['amount'] === 300000 || (int)$store->payoutForSlot($slot1)['amount'] === 300000, 'kiasi cha payout = 3 x 100,000');

    $p->markPaidManually($slot1, 'BANK-REF-1');
    check($store->slot($slot1)['status'] === 'paid_out', 'markPaidManually -> paid_out');
    $recipient = (int)$store->slot($slot1)['recipient_id'];
    $rphone = $store->member($recipient)['phone'];
    check((bool)array_filter($notifier->sent, fn($m) => $m['to'] === $rphone && str_contains($m['text'], 'Hongera')), 'mpokeaji amepata ujumbe wa pongezi');

    // zamu 2 na payout ya kiotomatiki
    $gw->payoutWorks = true;
    $p->runDue('2027-02-25');
    setStates($gw, $store, $slot2, fn($m) => 'succeeded');
    $p->runDue('2027-02-25');
    check($store->slot($slot2)['status'] === 'paid_out' && $gw->payouts[0]['amountTzs'] === 300000, 'payout ya kiotomatiki 300,000');

    // zamu 3: mmoja anashindwa mara 3 -> zamu inasimama
    $p->runDue('2027-03-25');
    for ($i = 0; $i < 7; $i++) {
        setStates($gw, $store, $slot3, fn($m) => $m === $ids[0] ? 'failed' : 'succeeded');
        $p->runDue('2027-03-26');
    }
    check($store->slot($slot3)['status'] === 'failed', 'jaribio 3 limeshindwa -> zamu failed');
    $n = count($gw->collects);
    $p->runDue('2027-03-30');
    check(count($gw->collects) === $n, 'zamu failed haifanyi makato zaidi');
    check($store->cycle($cid)['status'] === 'active', 'mzunguko haujakamilika');
}

function scenarioComplete(Store $store): void
{
    $gw = new FakeGateway();
    $gw->payoutWorks = true;
    $notifier = new LogNotifier();
    $p = new SlotProcessor($store, $gw, $notifier, '255700000000');
    $ids = [];
    for ($i = 1; $i <= 2; $i++) {
        $id = $store->addMember("Mtu $i", "25572000000$i", 'x');
        $store->setPaymentMethod($id, 'mobile_money', 'azampay', "25572000000$i", 'Tigo', null);
        $ids[] = $id;
    }
    $a = new CycleAdmin($store);
    $cid = $a->create('Mdogo', '2027-01-10', $ids, 50000, 3);
    foreach ($ids as $id) { $store->acceptMandate($cid, $id); }
    $a->activate($cid);
    foreach ($store->slotsForCycle($cid) as $s) {
        $p->runDue($s['due_date']);
        setStates($gw, $store, (int)$s['id'], fn($m) => 'succeeded');
        $p->runDue($s['due_date']);
    }
    check($store->cycle($cid)['status'] === 'completed', 'mzunguko unakamilika baada ya zamu zote');
}

scenario('InMemoryStore', new InMemoryStore());
scenario('PdoStore (SQLite kutoka schema.sql)', sqliteStore());
scenarioComplete(new InMemoryStore());
scenarioComplete(sqliteStore());
echo "Zote zimepita\n";
