# Uendeshaji (Operations)

## Mazingira
- PHP 8.1+ (ext: pdo_mysql, curl), MariaDB 10.5+, **HTTPS** kwa webhook.
- Mfumo wa fedha unahitaji seva halisi (VPS) yenye cron na HTTPS; hosting ya bure haifai.

## Kusanidi
1. `mysql < database/schema.sql`
2. `cp backend/config.example.php backend/config.php` kisha ujaze (AzamPay sandbox, `admin_phone`, `webhook_secret`).
3. Cron kila dakika 30: `0,30 * * * * php /path/backend/bin/run.php >> /path/backend/storage/cron.log 2>&1`
4. Webhook URL kwa AzamPay: `https://<domain>/webhook.php?k=<webhook_secret>` (document root = `backend/public`).

## Mzunguko mpya (CLI)
```
php backend/bin/cycle.php add-member "Jina" 2557XXXXXXXX Mpesa      # rudia mara 11
php backend/bin/cycle.php create "Upatu 2027" 2027-01-25 1,2,...,11
php backend/bin/cycle.php mandate CYCLE_ID MEMBER_ID                 # kila mwanachama, baada ya idhini yake ya maandishi
php backend/bin/cycle.php activate CYCLE_ID                          # inakataa kama idhini/namba hazijakamilika
php backend/bin/cycle.php status CYCLE_ID
```

## Mtiririko wa kila zamu
`pending -> collecting -> collected -> paid_out` (au `failed`)

| Hatua | Tabia |
|---|---|
| Siku ya zamu | Ombi la malipo kwa wanachama wote; kila mmoja anaidhinisha kwa PIN kwenye simu |
| Kuhakiki | Cron/callback huuliza AzamPay hali halisi (callback si chanzo cha ukweli) |
| Kushindwa | Jaribio hadi 3, kila moja kwenye cron inayofuata; kila jaribio lina `externalId` mpya |
| Majaribio 3 yameshindwa | Zamu inakuwa `failed`, makato yanasimama, msimamizi anaarifiwa. **Waliolipa tayari wanahitaji kurejeshewa kwa mkono** |
| Wote wamelipa | `collected` kisha payout |
| Payout | Bado ni ya mkono (angalia hapa chini): msimamizi analipa kisha `mark-paid SLOT_ID REF` |
| Zamu zote zimelipwa | Mzunguko `completed` |

## Mambo ya wazi (hayajakamilika)
- **Payout ya kiotomatiki** (`/azampay/createtransfer`): muundo haujathibitishwa na AzamPay; `AzamPayGateway::payout` inakataa kwa makusudi.
- **Muundo rasmi wa callback na endpoints**: zimetoka kwenye wrapper za watu wengine; thibitisha kwenye developerdocs.azampay.co.tz kabla ya LIVE.
- **Makato ya kimya ya kadi/benki**: haipo. Mobile money inahitaji PIN kila mwezi.
- **SMS halisi**: `LogNotifier` tu; mtoa huduma wa SMS bado hajachaguliwa.
- **API ya wanachama + UI (React)**: hatua inayofuata.
- **Kisheria**: kukusanya na kushikilia fedha za wengine kunahitaji ushauri wa BoT/wakili; tumia akaunti ya mfanyabiashara ya kampuni, si ya binafsi.
- `PdoStore` imejaribiwa kwenye SQLite kutoka `schema.sql` (si seva ya MariaDB halisi); jaribu kwenye MariaDB kabla ya kutumia.
