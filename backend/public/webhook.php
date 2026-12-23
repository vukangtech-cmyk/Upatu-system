<?php
declare(strict_types=1);

/**
 * Callback ya AzamPay: POST /webhook.php?k=<webhook_secret>
 * - Siri kwenye URL inazuia ping za nasibu (si saini ya AzamPay).
 * - Kila callback inahakikiwa kwa status API kabla ya kitu chochote kubadilika.
 * - Inajibu 200 kila wakati ili AzamPay isirudie bila mwisho; makosa yanaandikwa kwenye audit_log.
 */
require __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }

$c = upatu_container();
$secret = (string)($c['cfg']['payments']['webhook_secret'] ?? '');
if ($secret === '' || !hash_equals($secret, (string)($_GET['k'] ?? ''))) {
    http_response_code(403); echo '{"ok":false}'; exit;
}

$raw = file_get_contents('php://input', false, null, 0, 65536);
$payload = json_decode((string)$raw, true);
if (!is_array($payload)) { echo '{"ok":false,"reason":"bad_json"}'; exit; }

try {
    $res = (new \Upatu\WebhookHandler($c['store'], $c['processor']))->handle($payload);
} catch (Throwable $e) {
    $c['store']->audit('webhook', 'webhook_error', ['error' => $e->getMessage()]);
    $res = ['ok' => false, 'reason' => 'error'];
}
echo json_encode($res);
