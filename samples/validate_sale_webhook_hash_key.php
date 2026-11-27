<?php

declare(strict_types=1);

require_once('test_config.php');
/**
 * @var Sipay\SipayOptions $sipayOptions
 */

use Sipay\Utils\HashKey;

// Your sale webhook endpoint (sale_web_hook_key). The webhook signs status, total, invoice_id,
// order_id and currency_code: "status" in place of the redirect's "payment_status".
//
// Payment-link and hosted-page payments are signed with hash v1 until the Sipay hash v1 cutoff,
// so this check fails for them until then. Confirm those payments server to server instead
// (samples/check_transaction_status.php).
$payload = $_POST;

// 1. The hash proves that Sipay sent these values.
if (!HashKey::validateResponseHashKey($payload, $sipayOptions->getApiSecret(), HashKey::SALE_WEBHOOK_FIELDS)) {
    http_response_code(400);
    exit('Invalid webhook hash.');
}

// 2. Find the order by the signed invoice_id, and handle each invoice once: the hash has no
//    nonce, so a genuine webhook can be sent again.
$order = findOrderByInvoiceId((string)$payload['invoice_id']);
if ($order === null || $order['paid']) {
    exit('Unknown or already processed invoice.');
}

// 3. A failed payment has a valid hash too. A successful sale has the status "Completed".
if ((string)$payload['status'] !== 'Completed') {
    exit('Payment not completed.');
}

// 4. The amount and currency must be the ones of this order. Compare the total as a number:
//    Sipay may write it in another format than you sent ("100" for "100.00").
if (
    abs((float)$payload['total'] - (float)$order['total']) > 0.0001
    || (string)$payload['currency_code'] !== $order['currency']
) {
    http_response_code(400);
    exit('Amount or currency mismatch.');
}

dump('Order ' . $payload['invoice_id'] . ' is paid.');

/**
 * Stands in for your own order lookup.
 */
function findOrderByInvoiceId(string $invoiceId): ?array
{
    return ['invoice_id' => $invoiceId, 'total' => '100.00', 'currency' => 'TRY', 'paid' => false];
}
