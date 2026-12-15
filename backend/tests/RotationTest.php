<?php
declare(strict_types=1);

require __DIR__ . '/../src/Rotation.php';

use Upatu\Rotation;

function check(bool $ok, string $msg): void
{
    echo ($ok ? "PASS " : "FAIL ") . $msg . PHP_EOL;
    if (!$ok) { exit(1); }
}

$ids = range(1, 11);
$a = Rotation::build($ids, '2027-01-25', 300000, 12345);
$b = Rotation::build($ids, '2027-01-25', 300000, 12345);

check(count($a) === 11, 'slots 11');
check($a === $b, 'seed ileile = ratiba ileile');
check(count(array_unique(array_column($a, 'recipient_id'))) === 11, 'kila mwanachama anapokea mara moja');
check($a[0]['payout'] === 3300000, 'payout = 3,300,000');
check($a[0]['due_date'] === '2027-01-25' && $a[10]['due_date'] === '2027-11-25', 'tarehe zinaenda mwezi kwa mwezi');

$c = Rotation::build([1, 2, 3], '2027-01-31', 100000, 1);
check($c[1]['due_date'] === '2027-02-28', 'Jan 31 -> Feb 28 (hakuna kuruka mwezi)');

echo "Zote zimepita\n";
