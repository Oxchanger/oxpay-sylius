# OxPay Crypto Payment Gateway Plugin for Sylius

[![Live Gateway](https://img.shields.io/badge/Live-oxwallet.app%2Foxpay-7c3aed)](https://oxwallet.app/oxpay)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Accept **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, Base, ERC-20), USDC, TON, SOL, BTC & more** in **Sylius 1.13 / 2.0** with **0.5% flat fee**, **zero KYC**, and **optional Non-Custodial Direct Wallet settlement** powered by **OxPay / OxWallet**.

## Features

- **Native Sylius Payment Gateway Bundle:** Registers the `oxpay` gateway configuration type in Sylius Admin with full Symfony validation.
- **Hosted Crypto Checkout (`CaptureAction`):** Creates an OxPay invoice via `POST /v1/pay/invoices` and redirects customers cleanly to OxPay checkout.
- **HMAC-SHA256 Verified Webhooks (`/oxpay/webhook`):** Verifies `X-OxPay-Timestamp` + `X-OxPay-Signature` with constant-time `hash_equals`.
- **Idempotent Sylius State Machine Transitions:**
  - `PAID` / `OVERPAID`: Applies `complete` transition idempotently and saves `oxpay_tx_hash` in payment details.
  - `PARTIALLY_PAID`: Records partial payment note and crypto receipt metadata in payment details.
  - `EXPIRED` / `FAILED`: Applies `cancel` transition for pending payments.
  - `webhook.test`: Responds with HTTP 200 verification JSON.

## Installation

1. Require the bundle via Composer:
   ```bash
   composer require oxlabs/oxpay-sylius
   ```
2. Register the bundle in `config/bundles.php` (if not auto-registered):
   ```php
   OxLabs\OxPaySyliusPlugin\OxPaySyliusPlugin::class => ['all' => true],
   ```
3. Import routes in `config/routes/oxpay.yaml`:
   ```yaml
   oxlabs_oxpay:
       resource: "@OxPaySyliusPlugin/config/routes.yaml"
   ```
4. Clear cache:
   ```bash
   bin/console cache:clear
   ```

## Configuration

1. Open **[OxWallet Merchant Hub](https://oxwallet.app/oxpay)** and generate your **API Key (`X-OxPay-Key`)** and **Webhook Secret**.
2. In Sylius Admin, go to **Configuration -> Payment methods -> Create -> OxPay Crypto Payment Gateway (OxWallet)**.
3. Enter your **OxPay API Base URL** (`https://oxwallet.app`), **API Key**, **Webhook Secret**, and **Custody Mode**.
4. Set your Webhook URL in OxPay Merchant Hub to `https://yourstore.com/oxpay/webhook` and click **Test Webhook**.

## Links

- **OxPay Merchant Portal:** [https://oxwallet.app/oxpay](https://oxwallet.app/oxpay)
- **Repository:** [https://github.com/Oxchanger/oxpay-sylius](https://github.com/Oxchanger/oxpay-sylius)

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Founding 50 Offer (0% up to $10K, then 0.5% flat):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_sylius)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_sylius)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_sylius)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_sylius)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

MIT License — see [LICENSE](LICENSE).
