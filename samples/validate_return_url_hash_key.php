<?php

declare(strict_types=1);

require_once('test_config.php');
/**
 * @var Sipay\SipayOptions $sipayOptions
 */

use Sipay\Utils\HashKey;

// Your return_url / cancel_url for a 3D payment. Sipay redirects the card holder here with the
// result. The browser carries these values, so check all of them before you mark an order as paid.
//
// Payment-link and hosted-page payments are signed with hash v1 until the Sipay hash v1 cutoff,
// so this check fails for them until then. Confirm those payments server to server instead
// (samples/check_transaction_status.php).
$params = $_POST ?: $_GET;

// 1. The hash proves that Sipay sent these values. It signs payment_status, total, invoice_id,
//    order_id and currency_code.
if (!HashKey::validateResponseHashKey($params, $sipayOptions->getApiSecret())) {
    exit('Invalid response hash.');
}

// 2. Find the order by the signed invoice_id, not by the session or the URL, and handle each
//    invoice once: the hash has no nonce, so a genuine result can be sent again.
$order = findOrderByInvoiceId((string)$params['invoice_id']);
if ($order === null || $order['paid']) {
    exit('Unknown or already processed invoice.');
}

// 3. A failed payment has a valid hash too.
if ((string)$params['payment_status'] !== '1') {
    exit('Payment failed.');
}

// 4. The amount and currency must be the ones of this order. Compare the total as a number:
//    Sipay may write it in another format than you sent ("100" for "100.00").
if (
    abs((float)$params['total'] - (float)$order['total']) > 0.0001
    || (string)$params['currency_code'] !== $order['currency']
) {
    exit('Amount or currency mismatch.');
}

// Optionally confirm the payment with samples/check_transaction_status.php before you ship it.
dump('Order ' . $params['invoice_id'] . ' is paid.');

/**
 * Stands in for your own order lookup.
 */
function findOrderByInvoiceId(string $invoiceId): ?array
{
    return ['invoice_id' => $invoiceId, 'total' => '100.00', 'currency' => 'TRY', 'paid' => false];
}
