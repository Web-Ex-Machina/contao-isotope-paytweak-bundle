# Isotope Paytweak Interface
This bundle adds the [Paytweak](https://www.paytweak.com/) payment method (PayByLink) to Isotope eCommerce.

| Version | Contao | Isotope | PHP |
|---|---|---|---|
| 2.x | 5.7 | 3.0 | 8.3+ |
| 1.x | 4.9 – 4.13 | 2.6 – 2.9 | 7.4+ |

## Security warning (versions before 1.2)
Versions 1.0 and 1.1 trust the Paytweak notification without checking it, ignore the SSL certificate, never use the `dev` keys, and check out the order when payment is refused. An attacker can mark an order paid without paying. **Update to 1.2 or later** (Contao 4) or to 2.x (Contao 5.7).

## Install
Use composer to install this bundle: `composer require webexmachina/contao-isotope-paytweak-bundle`

Or use the Contao Manager. Then update the database.

## Configuration
1. Create an Isotope payment method of type **Paytweak**.
2. Fill the production keys (`api.paytweak.com`) and, for tests, the sandbox keys (`api.paytweak.dev`). Keys are stored encrypted with a key derived from `kernel.secret`.
3. Pick the **processing**, **paid** and **failed** transaction statuses.
4. Optional: a Paytweak scenario ID (production only).
5. In the Paytweak dashboard, set the callback URL to `https://your-site.tld/_paytweak/webhook` (POST or GET, JSON or form data).

The Isotope **debug** setting switches the payment to the Paytweak sandbox with the sandbox keys.

Paytweak sandbox keys: write to hello@paytweak.dev. Test cards: [https://docs.axepta.bnpparibas/display/DOCBNP/Cartes+de+test+-+Autorisation](https://docs.axepta.bnpparibas/display/DOCBNP/Cartes+de+test+-+Autorisation).

## How it works
1. At checkout, the bundle creates a Paytweak link (`POST links`) with the Isotope transaction ID as `order_id`, the amount, currency, language, customer and cart. The customer is redirected to the link.
2. Paytweak calls the webhook. Only `PAYMENT` notices are handled.
3. Paytweak notices are **not signed**, so the payload is never trusted. With status 5 (authorized) or 9 (processed), the bundle calls `GET links?order_id=…` and marks the transaction paid only if the link is `paid` and `payment_info.paid_amount` equals the order total.
4. A refused payment leaves the transaction open: the customer can retry from the order details page.

Notifications are processed under the Isotope transaction lock, and a transaction already paid or cancelled is never changed again. Every notice is stored as a transaction event. Logs go to the `isotope.payment.paytweak` channel.

## Upgrade from 1.x
* Isotope 3 replaces the old payment models: review the payment method and pick its transaction statuses.
* `plenta/contao-encryption` is no longer used. **Type the Paytweak keys again** after the upgrade (old values cannot be read and show up empty).
* The `DEV` / `PROD` mode field is replaced by the Isotope **debug** setting.
* The Isotope postsale URL is replaced by `/_paytweak/webhook`: update the callback URL in the Paytweak dashboard.
* The `mod_wem_iso_paytweak_payment_form` template is gone: the customer is redirected to Paytweak right away.

## Development
```bash
composer install
composer test
composer phpstan
```

## Paytweak documentation
English: [https://api.paytweak.dev/doc/en/](https://api.paytweak.dev/doc/en/) — French: [https://api.paytweak.dev/doc/fr/](https://api.paytweak.dev/doc/fr/)

## Possible enhancements
* Display the QR code as an alternative to the redirect
* Handle refunds and cancellations (status 7, 8) from the webhook
