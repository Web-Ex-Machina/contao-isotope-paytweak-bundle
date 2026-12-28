# CHANGELOG
Main changes and versions about Isotope Paytweak bundle

## 1.2 - 2026-12-28
* Security: payment notification is now checked against Paytweak API (`GET links?order_id=`): link must be paid with the order amount
* Security: SSL certificate is now verified on every API call
* Fix: `dev` keys were never used (wrong field tested)
* Fix: refused payment no longer checks out the order, customer can retry
* Fix: notifications for an already checked out order are ignored

## 1.1 - 2024-XX-XX
* Ability to configure your `dev` and `prod` public/private key pairs
* Ability to configure your `scenario` for `prod` configuration
* Ability to choose between `dev` & `prod` configuration

## 1.0 - 2024-02-20
* Bundle Creation
* Basic Paytweak features