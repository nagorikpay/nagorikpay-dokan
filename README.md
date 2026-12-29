<p align="center"><img src="https://raw.githubusercontent.com/nagorikpay/nagorikpay/main/assets/logo.png" alt="NagorikPay" width="340" /></p>

# NagorikPay for Dokan / WooCommerce

Accept payments in your WooCommerce or Dokan multivendor store through [NagorikPay](https://nagorikpay.com) — bKash, Nagad, Rocket, Upay and bank.

## Dokan compatibility

This plugin registers a standard WooCommerce payment gateway, which is exactly what Dokan works with:

- Customers pay the full order amount once at checkout through NagorikPay, including orders containing products from multiple vendors.
- When the verified payment marks the order as paid, Dokan splits the order per vendor and calculates vendor commissions and balances as usual.
- Vendor withdrawals are then handled through Dokan's normal withdrawal system; no extra configuration is needed in this plugin.

It also works on a plain WooCommerce store without Dokan.

## Requirements

- WordPress with WooCommerce installed and active (Dokan optional, for multivendor stores)
- PHP 7.2 or later
- A NagorikPay merchant account and brand API key

## Installation

1. Download this repository as a ZIP.
2. In WordPress Admin, go to **Plugins > Add New > Upload Plugin** and upload the ZIP.
3. Activate **NagorikPay for Dokan / WooCommerce**.

## Configuration

Go to **WooCommerce > Settings > Payments > NagorikPay** and set:

| Field | Description |
| --- | --- |
| Enable/Disable | Turn the gateway on or off at checkout |
| Title | Gateway name shown to customers |
| API Key | Your NagorikPay brand API key |
| Webhook Secret | Webhook signing secret from NagorikPay (leave empty to sign with the API key) |
| Currency Rate to BDT | Conversion rate used when the order currency is not BDT (e.g. `110` for USD) |

## How it works

- The customer chooses NagorikPay at checkout and is redirected to the NagorikPay payment page to pay with bKash, Nagad, Rocket, Upay or bank.
- NagorikPay sends a signed webhook to `/?wc-api=WC_NagorikPay_Dokan_Gateway` on your site.
- The plugin verifies the webhook HMAC signature, verifies the transaction server-to-server with NagorikPay, and checks that the order reference and paid BDT amount match before marking the order paid. Already-paid orders are never processed twice.

## Support

- Website: https://nagorikpay.com
- Email: support@nagorikpay.com
- Developer docs: https://nagorikpay.com/developers
