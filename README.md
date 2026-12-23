# Upatu Automation System

Mfumo wa upatu (rotating savings) kwa wafanyakazi 11. Kila mwezi kila mwanachama anachangia TZS 300,000; mwanachama mmoja kwa zamu anapokea TZS 3,300,000; wote wanapata ujumbe.

## Kanuni muhimu za muundo

1. **Hatuhifadhi namba za kadi.** Kadi/Mobile Money zinaunganishwa kupitia mtoa huduma wa malipo mwenye leseni (mfano Selcom, AzamPay, ClickPesa, DPO, Flutterwave). Sisi tunahifadhi `provider_token` tu.
2. **Hatushiki pesa wenyewe.** Makusanyo na malipo yanapita kwa mtoa huduma mwenye leseni ya Benki Kuu ya Tanzania (BoT). Mfumo huu ni daftari (ledger), ratiba na arifa.
3. **Idhini ya maandishi** ya kila mwanachama (mandate) kabla ya makato ya kiotomatiki.
4. Pesa zote ni nambari kamili za TZS (hakuna decimals).

## Mzunguko

- Wanachama 11 = miezi 11 ya malipo (kila mmoja anapokea mara moja). Ukitaka miezi 12, ongeza mwanachama wa 12 (au mwezi wa akiba).
- Mpangilio wa zamu unaamuliwa mwanzo kwa kura (seed inarekodiwa ili iweze kuthibitishwa) na hauwezi kubadilishwa mzunguko ukishaanza.

## Muundo

```
backend/src/Rotation.php        # ratiba ya zamu (kura ya uwazi)
backend/src/SlotProcessor.php   # injini: makusanyo, retry, payout, arifa
backend/src/CycleAdmin.php      # kuunda/kuwasha mzunguko kwa usalama
backend/src/WebhookHandler.php  # callback ya AzamPay (inahakikiwa kwa status API)
backend/src/Payments/           # PaymentGateway + AzamPayGateway (sandbox)
backend/src/Store/              # PdoStore (MariaDB) + InMemoryStore
backend/bin/run.php             # cron
backend/bin/cycle.php           # CLI ya msimamizi
backend/public/webhook.php      # endpoint ya callback
backend/tests/run-all.sh        # test zote
backend/config.example.php      # mipangilio (nakili kuwa config.php)
database/schema.sql             # MariaDB
docs/                           # nyaraka
frontend/                       # (hatua zijazo) React UI
```

## Hali ya mradi

Imekamilika: ratiba ya zamu, AzamPay (sandbox), scheduler yenye retry na ulinzi dhidi ya makato mara mbili, callback iliyohakikiwa, CLI ya msimamizi, test.
Angalia [docs/OPERATIONS.md](docs/OPERATIONS.md) kwa uendeshaji na mambo ya wazi.

## Hatua zijazo

1. Thibitisha na AzamPay: payout (createtransfer), callback rasmi, makato ya mara kwa mara
2. SMS halisi (Beem / NextSMS)
3. API ya wanachama (usajili, idhini ya makato, dashboard)
4. UI ya kipekee (React)
5. Mkataba wa wanachama na ushauri wa kisheria/BoT
