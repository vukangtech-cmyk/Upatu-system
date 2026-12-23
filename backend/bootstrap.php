<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Upatu\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

/** Jenga vitegemezi kutoka config.php (haiko kwenye git). */
function upatu_container(): array
{
    $path = __DIR__ . '/config.php';
    if (!is_file($path)) {
        fwrite(STDERR, "config.php haipo. Nakili backend/config.example.php kuwa backend/config.php na ujaze.\n");
        exit(1);
    }
    $cfg = require $path;

    $store = \Upatu\Store\PdoStore::fromConfig($cfg['db']);
    $gateway = new \Upatu\Payments\AzamPayGateway($cfg['payments']);
    $notifier = new \Upatu\Notify\LogNotifier($cfg['notify_log'] ?? (__DIR__ . '/storage/sms.log'));
    $processor = new \Upatu\SlotProcessor($store, $gateway, $notifier, $cfg['admin_phone']);

    return compact('cfg', 'store', 'gateway', 'notifier', 'processor');
}
