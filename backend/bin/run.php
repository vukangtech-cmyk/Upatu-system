<?php
declare(strict_types=1);

/**
 * Cron: php backend/bin/run.php
 * Mfano crontab (kila dakika 30):  0,30 * * * * php /path/backend/bin/run.php >> /path/backend/storage/cron.log 2>&1
 */
require __DIR__ . '/../bootstrap.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

@mkdir(__DIR__ . '/../storage', 0775, true);
$lock = fopen(__DIR__ . '/../storage/run.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo date('c') . " tayari inaendeshwa, naruka\n";
    exit(0);   // usiendeshe mara mbili kwa wakati mmoja
}

date_default_timezone_set('Africa/Dar_es_Salaam');
$c = upatu_container();
$res = $c['processor']->runDue(date('Y-m-d'));
echo date('c') . ' ' . json_encode($res) . "\n";
