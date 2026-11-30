# Changelog

All notable changes to this project are documented in this file.

## [1.3.0] - Unreleased

Uses hash v2. Install this version before the Sipay hash v1 cutoff ([PS-3655](https://sipay.atlassian.net/browse/PS-3655)).

### Changed

- Every request that carries a `hash_key` is signed with hash v2: `hex(HMAC-SHA256(app_secret, fields joined with '|'))`. This covers card payments (2D, 3D and saved card), payment link, complete payment, confirm payment, status check, refund, card save, card update and card delete. Hash v1 is not sent as a fallback.
- `total` on card payments and payment links, and `amount` on refunds, are sent as the same string that the hash signs, not as a JSON number. A float is written with `.` and at most 4 decimals, independent of the locale and the `precision` setting. Anything that is not a number or a plain decimal string (e.g. `'1e2'`, `'100,50'`, `true`, `NAN`) throws `Sipay\Exceptions\InvalidArgumentException`.
- Signed text values (`invoice_id`, card holder name, `customer_number`, `card_token`, `order_id`, `status`, `currency_code`) are trimmed when set, including Unicode spaces such as a no-break space, because Sipay trims them before it checks the hash.
- `installments_number` on card payments is sent as an int. A value that is not a whole number of at least 1 throws `Sipay\Exceptions\InvalidArgumentException`.
- A refund amount that is not greater than 0 throws `InvalidArgumentException`. Before, a `"0"` amount reached the API, which refunds the remaining balance of the sale for it.
- A signed value that contains `|`, `<`, `>` or an HTML entity, or an empty API secret, throws `InvalidArgumentException` before the request is sent.

### Added

- `HashKey::generateHashKeyV2()`, `HashKey::validateHashKeyV2()` and `HashKey::isV2()`.
- `HashKey::validateResponseHashKey()` checks the v2 `hash_key` of a 3D redirect, a 2D response or, with `HashKey::SALE_WEBHOOK_FIELDS`, a sale webhook. It fails for an empty API secret.
- `NonSecurePayment::validateResponseHashKey()`, and `getTotal()` / `getCurrencyCode()` for the signed values that a v2 response carries.
- Samples `validate_return_url_hash_key.php` and `validate_sale_webhook_hash_key.php`, which show the whole "is this order paid" check. `create_non_secure_payment.php` now checks the response hash, status, total and currency.

### Deprecated

- `HashKey::validateHashKey()` (v1 response check) and `HashKey::generateHashKey()` (v1). They will be removed in the first release after the Sipay hash v1 cutoff. `validateHashKey()` raises an `E_USER_WARNING` when it gets a v2 hash, which it cannot read.

### Upgrade Notes

- Release order: Sipay must accept hash v2 in production before you deploy this version. If it does not, every payment fails with an invalid hash error.
- No new setting. The same API key, API secret and merchant key are used.
- If you check the response hash with `HashKey::validateHashKey()` (or your own copy of the v1 decrypt), move to `HashKey::validateResponseHashKey()` (or `NonSecurePayment::validateResponseHashKey()` for 2D). Requests from this version get v2 response hashes for 2D, 3D and saved-card payments, which the v1 check cannot read: every successful payment would look failed.
- Payment-link and hosted-page results (return URL and sale webhook) keep a v1 hash until the Sipay hash v1 cutoff, and get v2 after it. Until then, confirm those payments with the status check instead of the response hash.
- A valid hash does not mean the payment succeeded. Check the status, and compare `total` and `currency_code` with your own order. Handle each `invoice_id` once.
- If you pass `0` as a refund amount, or an installments number below 1, the SDK now throws instead of sending the request.

## [1.2.0] - 2026-10-02

### Added

- Card holder IP address for card payments: `setIp()` / `getIp()` on `NonSecurePaymentInvoice`, `SecurePaymentInvoice` and `SavedCardPaymentInvoice`, sent to the API as `ip` ([PS-3458](https://sipay.atlassian.net/browse/PS-3458)). `setIp()` accepts a single valid IPv4 or IPv6 address, converts IPv4-mapped IPv6 (`::ffff:…`) to IPv4, and throws `Sipay\Exceptions\InvalidArgumentException` for anything else.
- Payment samples now send the card holder IP address.

### Upgrade Notes

- No breaking changes. `ip` is only sent when `setIp()` is called, so existing integrations keep working.
- If your merchant account has the "Cardholder IP" billing field set to mandatory, payments without a valid IP are rejected. Call `setIp()` with the end user's IP address (not your server's) on every card payment. See the "Card Holder IP Address" section in the README.

## [1.1.0] - 2026-10-02

- No library changes: CI and the release workflow only.

## [1.0.0] - 2025-05-23

- Initial release.
