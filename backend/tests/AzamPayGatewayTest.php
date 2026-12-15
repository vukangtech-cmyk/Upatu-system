<?php
declare(strict_types=1);

require __DIR__ . '/../src/Payments/PaymentGateway.php';
require __DIR__ . '/../src/Payments/AzamPayGateway.php';

use Upatu\Payments\AzamPayGateway;

function check(bool $ok, string $msg): void
{
    echo ($ok ? "PASS " : "FAIL ") . $msg . PHP_EOL;
    if (!$ok) { exit(1); }
}

$calls = [];
$http = function (string $method, string $url, array $headers, ?array $json) use (&$calls): array {
    $calls[] = compact('method', 'url', 'headers', 'json');
    if (str_contains($url, 'GenerateToken')) {
        return ['status' => 200, 'body' => ['success' => true, 'data' => ['accessToken' => 'TKN', 'expire' => date('c', time() + 3600)]]];
    }
    if (str_contains($url, '/azampay/mno/checkout')) {
        return ['status' => 200, 'body' => ['success' => true, 'transactionId' => 'TX1', 'message' => 'ok']];
    }
    if (str_contains($url, 'gettransactionstatus')) {
        return ['status' => 200, 'body' => ['data' => 'success', 'success' => true]];
    }
    return ['status' => 404, 'body' => []];
};

$gw = new AzamPayGateway(['app_name' => 'a', 'client_id' => 'c', 'client_secret' => 's', 'api_key' => 'K'], $http);

$r = $gw->collect('S1-M1', 300000, '255712345678', 'Mpesa');
check($r['success'] && $r['reference'] === 'TX1', 'collect inarudisha reference');
check($calls[1]['json']['amount'] === '300000' && $calls[1]['json']['currency'] === 'TZS', 'amount na currency sahihi');
check(in_array('Authorization: Bearer TKN', $calls[1]['headers'], true), 'Bearer token imetumwa');

$gw->collect('S1-M2', 300000, '255712345679', 'Tigo');
$tokenCalls = count(array_filter($calls, fn($c) => str_contains($c['url'], 'GenerateToken')));
check($tokenCalls === 1, 'token inatumika tena (cache)');

check($gw->status('TX1', 'Mpesa')['state'] === 'succeeded', 'status -> succeeded');

try { $gw->collect(str_repeat('x', 129), 1000, '255700000000', 'Mpesa'); check(false, 'externalId ndefu ikataliwe'); }
catch (InvalidArgumentException $e) { check(true, 'externalId ndefu imekataliwa'); }

try { $gw->payout('P1', 3300000, '255700000000', 'Jina', 'Mpesa'); check(false, 'payout lazima ikatae'); }
catch (RuntimeException $e) { check(true, 'payout imekataliwa hadi ithibitishwe'); }

echo "Zote zimepita\n";
