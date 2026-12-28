# Isotope Paytweak Interface
This bundle adds support for payment interface Paytweak to Isotope ecommerce bundle.

## Security warning (versions before 1.2)
Versions 1.0 and 1.1 trust the Paytweak notification without checking it, ignore the SSL certificate, never use the `dev` keys, and check out the order when payment is refused. An attacker can mark an order paid without paying. **Update to 1.2 or later.**

## Install
Use composer to install this bundle: `composer require webexmachina/contao-isotope-paytweak-bundle`

Or use the Contao Manager.

## Paytweak Documentation
Paytweak API documentation (english) can be found here: [https://api.paytweak.dev/doc/en/](https://api.paytweak.dev/doc/en/)
French version is here: [https://api.paytweak.dev/doc/fr/](https://api.paytweak.dev/doc/fr/)
There is no other languages available at the moment.

The bundle includes the PHP Wrapper provided by the documentation, since there is no dedicated repository for that.
Note that we added a namespace in order to use the library without having to use a include instruction.
Check usage section below.

## Bundle configuration
Create a new Isotope Payment, fill the `prod` and `dev` public/private keys provided by Paytweak, then pick the mode. `DEV` uses the dev keys and `api.paytweak.dev`, `PROD` uses the prod keys and `api.paytweak.com`.

## Bundle usage
This section explains how to use the bundle and more precisely the Paytweak features. If a feature, listed in Paytweak API, is not documented here, assume it is not included inside this bundle. You can request it with an issue in Github.

Note: This bundle filters Paytweak push requests to only deal with PAYMENT notice. Paytweak send also EMAIL requests, that we do not really care to validate an order.

### Test cards
You can find test payment cards here: [https://docs.axepta.bnpparibas/display/DOCBNP/Cartes+de+test+-+Autorisation](https://docs.axepta.bnpparibas/display/DOCBNP/Cartes+de+test+-+Autorisation).

## Possible enhancements
* Add a setting to automaticly redirect user to payment link once the checkout form is displayed
* Add a setting to display the QRCode, the link, or both
* Put Paytweak vars (status) in class constants to make it easier to understand 

## Payment validation
Paytweak notifications are not signed. On a `PAYMENT` notice with status 5 or 9, the bundle calls `GET links?order_id=...` and checks out the order only if the link is `paid` and `payment_info.paid_amount` equals the order total. A refused payment leaves the order open, so the customer can retry.