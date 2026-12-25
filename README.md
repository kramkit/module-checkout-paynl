# KramKit Checkout PAY.

This optional Magento 2 module adds hosted payments from the official PAY. Magento plugin to KramKit Checkout. Magento places the order before sending the shopper through the plugin's own payment redirect. The PAY. plugin manages transaction creation, payment status, return, exchange notifications, and recovery after the handoff. [PAY. Magento setup](https://developer.pay.nl/docs/magento2) · [PAY. gateway redirect](https://developer.pay.nl/docs/standard-payment-flow)

## Install with Composer

This release candidate is for staging and provider sandbox testing. From your staging Magento project root, install the exact candidate with Composer.

```sh
composer require 'kramkit/module-checkout-paynl:0.1.0-rc.1'
```

## Requirements and setup

1. Install `paynl/magento2-plugin:~4.1.2` and KramKit Checkout 0.6.2 or a later 0.6 release. Install `kramkit/module-checkout-paynl` through your Magento release process, or extract the module into `app/code/KramKit/CheckoutPayNL`.
2. Enable `KramKit_CheckoutPayNL` alongside `Paynl_Payment` and `KramKit_Checkout`, then run Magento's setup and deployment steps.
3. Configure the token code, API token, and sales location under **Stores > Configuration > Pay. > Setup**. Enable the methods first for the sales location in My.Pay. and then for the corresponding store scope under **Pay. > Payment Methods**. [Official plugin package](https://packagist.org/packages/paynl/magento2-plugin)
4. Add the supported methods to the allowed payments in KramKit Checkout for the same scope. For MetJeBank, turn off the bank picker in Magento so the shopper can select their bank after the redirect.

## Supported methods

The code for each method includes the `paynl_payment_` prefix.

| Payment method | Code suffix |
| --- | --- |
| Alipay | `alipay` |
| Alipay+ | `alipayplus` |
| American Express | `amex` |
| Apple Pay | `applepay` |
| BANCOMAT Pay | `bancomat` |
| Bancontact | `mistercash` |
| Bank Transfer | `overboeking` |
| Bizum | `bizum` |
| BLIK | `blik` |
| Brite | `brite` |
| Credit and Debit Cards | `creditcardgroup` |
| EPS | `eps` |
| Google Wallet | `googlepay` |
| iDEAL | `ideal` |
| Maestro | `maestro` |
| Mastercard | `mastercard` |
| MB WAY | `mbway` |
| MetJeBank | `metjebank` |
| MobilePay | `mobilepay` |
| Multibanco | `multibanco` |
| PayPal | `paypal` |
| paysafecard | `paysafecard` |
| Pix | `pix` |
| Przelewy24 | `przelewy24` |
| Satispay | `satispay` |
| Swish | `swish` |
| Trustly | `trustly` |
| TWINT | `twint` |
| Vipps | `vipps` |
| Visa | `visa` |
| WeChat Pay | `wechatpay` |
| Wero | `wero` |

Availability follows the PAY. sales location, store configuration, device eligibility on the hosted payment page, and Magento's cart payment list. KramKit also applies the method's PAY. customer group, company, and disallowed shipping method settings to the current cart. The bridge checks the store's configured PAY. credentials locally and calls no PAY. endpoints during payment selection.

## Checkout and fallback

- Both **GET (Default)** and **Session** under PAY.'s **Payment Redirect Mode** are supported. The GET mode sends the Magento masked cart reference for guests and the native customer cart ID for signed-in shoppers. The session mode uses Magento's checkout session.
- Use standard Magento checkout for product-exclusive methods or configurations that require any PAY. checkout fields, a bank picker, extra frontend validation, or cart preservation on redirect. PAY. gift cards, buy now pay later, direct debit, pay links, invoicing, in-store terminals, and express or embedded payment components use their own flows.
- Apple Pay and Google Wallet use the hosted payment flow. The shopper's device and the sales location determine whether each wallet is available. Bank Transfer and Multibanco payments may remain pending until the shopper completes the payment.
- If KramKit cannot prepare a valid redirect reference, it keeps the shopper and their cart in checkout. The PAY. plugin handles the return, cancellation, and errors after the handoff according to its configured payment workflow.

In PAY. test mode, place a guest order and a signed-in order with an enabled method. Confirm the hosted page has the expected order amount and method, then verify the order status after payment. Also verify the return and cart behavior after cancellation. Keep the official storefront return and exchange routes available. [PAY. test and return configuration](https://developer.pay.nl/docs/magento2)

## Third-party software

KramKit develops this extension independently. Product names identify compatible services and software. The trademarks belong to their respective owners. References to these products do not imply sponsorship or endorsement. The [MIT license](LICENSE) covers KramKit code. Each external package or service retains its own terms.
