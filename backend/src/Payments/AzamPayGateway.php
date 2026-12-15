<?php
declare(strict_types=1);

namespace Upatu\Payments;

/**
 * AzamPay (SANDBOX kwa chaguo-msingi).
 *
 * TAHADHARI: endpoints hapa zimechukuliwa kutoka nyaraka za wrapper ya tatu (Go, v0.2.3, 2023),
 * si moja kwa moja kutoka nyaraka rasmi za AzamPay. Thibitisha kila endpoint, header na muundo wa
 * callback kwenye https://developerdocs.azampay.co.tz kabla ya kwenda LIVE.
 */
final class AzamPayGateway implements PaymentGateway
{
    private ?string $token = null;
    private int $tokenExpiresAt = 0;

    /** @var callable */
    private $http;

    /**
     * @param array{app_name:string,client_id:string,client_secret:string,api_key:string,
     *              api_base?:string,auth_url?:string} $cfg
     * @param callable|null $http fn(string $method,string $url,array $headers,?array $json): array{status:int,body:array}
     */
    public function __construct(private array $cfg, ?callable $http = null)
    {
        $this->cfg += [
            'api_base' => 'https://sandbox.azampay.co.tz',
            'auth_url' => 'https://authenticator-sandbox.azampay.co.tz/AppRegistration/GenerateToken',
        ];
        $this->http = $http ?? [self::class, 'curlRequest'];
    }

    public function collect(string $externalId, int $amountTzs, string $msisdn, string $provider): array
    {
        $this->assertExternalId($externalId);
        $res = $this->call('POST', '/azampay/mno/checkout', [
            'accountNumber' => $msisdn,
            'amount'        => (string)$amountTzs,
            'currency'      => 'TZS',
            'externalId'    => $externalId,
            'provider'      => $provider,   // Airtel | Tigo | Halopesa | Azampesa | Mpesa
        ]);
        $b = $res['body'];
        return [
            'success'   => (bool)($b['success'] ?? false),
            'reference' => $b['transactionId'] ?? null,
            'message'   => (string)($b['message'] ?? ''),
        ];
    }

    public function status(string $reference, string $provider): array
    {
        $q = http_build_query(['pgReferenceId' => $reference, 'bankName' => $provider]);
        $res = $this->call('GET', '/azampay/gettransactionstatus?' . $q, null);
        $raw = $res['body'];
        $text = strtolower((string)($raw['data'] ?? $raw['message'] ?? ''));
        $state = 'pending';
        if (str_contains($text, 'success')) { $state = 'succeeded'; }
        elseif (str_contains($text, 'fail')) { $state = 'failed'; }
        return ['state' => $state, 'raw' => $raw];
    }

    public function payout(string $externalId, int $amountTzs, string $msisdn, string $fullName, string $provider): array
    {
        // Muundo wa createtransfer kwa mobile money haujathibitishwa kutoka nyaraka rasmi.
        // Tunakataa kwa makusudi badala ya kubahatisha kwenye pesa halisi.
        throw new \RuntimeException(
            'Payout haijaunganishwa: thibitisha muundo wa /azampay/createtransfer na AzamPay kwanza.'
        );
    }

    // ---- ndani ----

    private function token(): string
    {
        if ($this->token !== null && time() < $this->tokenExpiresAt - 60) {
            return $this->token;
        }
        $r = ($this->http)('POST', $this->cfg['auth_url'], ['Content-Type: application/json'], [
            'appName'      => $this->cfg['app_name'],
            'clientId'     => $this->cfg['client_id'],
            'clientSecret' => $this->cfg['client_secret'],
        ]);
        $data = $r['body']['data'] ?? [];
        if (empty($data['accessToken'])) {
            throw new \RuntimeException('AzamPay: imeshindwa kupata token (' . ($r['body']['message'] ?? 'hakuna ujumbe') . ')');
        }
        $this->token = (string)$data['accessToken'];
        $exp = $data['expire'] ?? null;
        $this->tokenExpiresAt = $exp ? (int)strtotime((string)$exp) : time() + 3000;
        return $this->token;
    }

    /** @return array{status:int, body:array} */
    private function call(string $method, string $path, ?array $json): array
    {
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->token(),
            'X-API-Key: ' . $this->cfg['api_key'],
        ];
        return ($this->http)($method, rtrim($this->cfg['api_base'], '/') . $path, $headers, $json);
    }

    private function assertExternalId(string $id): void
    {
        if ($id === '' || strlen($id) > 128 || !preg_match('/^[\x20-\x7E]+$/', $id)) {
            throw new \InvalidArgumentException('externalId lazima iwe ASCII, 1-128 herufi.');
        }
    }

    /** @return array{status:int, body:array} */
    public static function curlRequest(string $method, string $url, array $headers, ?array $json): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
        ]);
        if ($json !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
        }
        $out = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($out === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('AzamPay network error: ' . $err);
        }
        curl_close($ch);
        $body = json_decode((string)$out, true);
        return ['status' => $status, 'body' => is_array($body) ? $body : ['raw' => $out]];
    }
}
