# CHANGELOG
Main changes and versions about Isotope Paytweak bundle

## 2.0.0 - 2026-12-29
* Contao 5.7, Isotope 3, PHP 8.3
* Payment ported to the Isotope 3 checkout API (`#[AsPayment]`, transaction statuses, rule builder)
* New webhook `/_paytweak/webhook` (replaces the Isotope postsale URL), handled under the transaction lock
* Paytweak PHP wrapper replaced by a Symfony HttpClient client (TLS verified)
* The Isotope transaction ID is the Paytweak `order_id`
* Isotope "debug" setting replaces the DEV/PROD field
* Keys encrypted with libsodium, `plenta/contao-encryption` dropped (keys must be typed again)
* Customer is redirected to Paytweak at once, `mod_wem_iso_paytweak_payment_form` removed
* PHPUnit tests, PHPStan, GitHub CI

## 1.2.0 - 2026-12-28
* Security: payment notification is now checked against Paytweak API (`GET links?order_id=`): link must be paid with the order amount
* Security: SSL certificate is now verified on every API call
* Fix: `dev` keys were never used (wrong field tested)
* Fix: refused payment no longer checks out the order, customer can retry
* Fix: notifications for an already checked out order are ignored

## 1.1.0 - 2025-09-22
* Ability to configure your `dev` and `prod` public/private key pairs
* Ability to configure your `scenario` for `prod` configuration
* Ability to choose between `dev` & `prod` configuration

## 1.0.0 - 2024-02-20
* Bundle Creation
* Basic Paytweak features