<?php

declare(strict_types=1);

namespace Sipay\Utils;

use Sipay\Exceptions\InvalidArgumentException;

class HashKey
{
    /**
     * Fields Sipay signs, in order, in a v2 payment response: the 2D response and the 3D
     * redirect to the return / cancel URL.
     */
    public const PAYMENT_RESPONSE_FIELDS = ['payment_status', 'total', 'invoice_id', 'order_id', 'currency_code'];

    /**
     * Fields Sipay signs, in order, in a v2 sale webhook. Only the first field differs from
     * a payment response: the webhook sends the transaction state name as "status".
     */
    public const SALE_WEBHOOK_FIELDS = ['status', 'total', 'invoice_id', 'order_id', 'currency_code'];

    private const SEPARATOR = '|';

    private const HTML_PATTERN = '/[<>]|&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i';

    private const DECIMAL_PATTERN = '/\A-?[0-9]+(?:\.[0-9]+)?\z/';

    private const SURROUNDING_SPACE_PATTERN = '/\A[\s\p{Z}\x{200B}\x{FEFF}]+|[\s\p{Z}\x{200B}\x{FEFF}]+\z/u';

    /**
     * Hash v2: hex(HMAC-SHA256(app_secret, fields joined with '|')), 64 hex characters.
     *
     * Each value is signed exactly as it is sent, so the request must carry the same string
     * (e.g. a total of "100.00" and "100" give different hashes). A null value is signed as ''.
     *
     * @throws InvalidArgumentException when the app secret is empty, or a value is not a scalar,
     *                                  contains '|', or contains '<', '>' or an HTML entity
     */
    public static function generateHashKeyV2(array $parts, string $appSecret): string
    {
        if ($appSecret === '') {
            throw new InvalidArgumentException('The app secret must not be empty.');
        }

        $values = [];

        foreach ($parts as $part) {
            $value = self::formatValue($part);

            // The value is deliberately not echoed: it may be a card number or a holder name.
            if (strpos($value, self::SEPARATOR) !== false) {
                throw new InvalidArgumentException('A value signed in the hash key must not contain "|".');
            }

            // Sipay sanitises HTML in these values before it checks the hash, so the hash would
            // not match what it checks.
            if (preg_match(self::HTML_PATTERN, $value) === 1) {
                throw new InvalidArgumentException(
                    'A value signed in the hash key must not contain "<", ">" or an HTML entity.'
                );
            }

            $values[] = $value;
        }

        return hash_hmac('sha256', implode(self::SEPARATOR, $values), $appSecret);
    }

    /**
     * Checks a v2 hash against the values it signs, in the order Sipay signs them. Values are
     * compared exactly as received. A v1 hash, anything that is not 64 hex characters, or an
     * empty app secret fails.
     */
    public static function validateHashKeyV2(string $hashKey, array $parts, string $appSecret): bool
    {
        if ($appSecret === '' || !self::isV2($hashKey)) {
            return false;
        }

        try {
            $expected = self::generateHashKeyV2($parts, $appSecret);
        } catch (InvalidArgumentException $e) {
            return false;
        }

        return hash_equals($expected, strtolower($hashKey));
    }

    /**
     * Checks the v2 hash_key of a Sipay response against the values in the same response:
     * the 3D redirect parameters (e.g. $_POST / $_GET on the return URL), the 2D response data,
     * or, with SALE_WEBHOOK_FIELDS, the sale webhook payload. A missing field is signed as ''.
     *
     * A valid hash only proves that Sipay sent these values. It does not mean the payment
     * succeeded: check the status, total and currency against your own order as well.
     */
    public static function validateResponseHashKey(
        array $response,
        string $appSecret,
        array $fields = self::PAYMENT_RESPONSE_FIELDS
    ): bool {
        $hashKey = $response['hash_key'] ?? null;

        if (!is_string($hashKey)) {
            return false;
        }

        $parts = [];

        foreach ($fields as $field) {
            $value = $response[$field] ?? null;

            if ($value !== null && !is_scalar($value)) {
                return false;
            }

            $parts[] = $value;
        }

        return self::validateHashKeyV2($hashKey, $parts, $appSecret);
    }

    /**
     * A v2 hash is 64 hex characters; a v1 hash is an "iv:salt:ciphertext" bundle.
     */
    public static function isV2(string $hashKey): bool
    {
        return preg_match('/\A[0-9a-f]{64}\z/i', $hashKey) === 1;
    }

    /**
     * The string a value is signed as, and should be sent as.
     *
     * @internal
     *
     * @throws InvalidArgumentException when the value is not a scalar or null
     */
    public static function formatValue($value): string
    {
        if ($value === null) {
            return '';
        }

        if (!is_scalar($value)) {
            throw new InvalidArgumentException('A value signed in the hash key must be a scalar.');
        }

        return (string)$value;
    }

    /**
     * The string an amount (a payment total or a refund amount) is signed and sent as.
     *
     * A string is sent as given, without surrounding spaces. A float is written with '.' and at
     * most 4 decimals, whatever the locale or the "precision" setting: 100.5 is sent as "100.5"
     * and 100.0 as "100". Pass a string such as '100.50' for a fixed format.
     *
     * @internal
     *
     * @throws InvalidArgumentException when the value is not an int, a finite float or a decimal
     *                                  string such as "100.50"
     */
    public static function formatAmount($value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value)) {
            return (string)$value;
        }

        if (is_float($value) && is_finite($value)) {
            $amount = rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');

            return $amount === '-0' ? '0' : $amount;
        }

        if (is_string($value) && preg_match(self::DECIMAL_PATTERN, $amount = self::trimValue($value)) === 1) {
            return $amount;
        }

        // The value is deliberately not echoed, like the other signed values.
        throw new InvalidArgumentException('An amount must be a number, or a decimal string such as "100.50".');
    }

    /**
     * Sipay trims signed text values before it checks the hash, so the SDK sends and signs them
     * trimmed too. Like Sipay, this also removes Unicode spaces such as a no-break space, a
     * zero-width space or a byte order mark.
     *
     * @internal
     */
    public static function trimValue($value)
    {
        if (!is_string($value)) {
            return $value;
        }

        $trimmed = preg_replace(self::SURROUNDING_SPACE_PATTERN, '', $value);

        // Not valid UTF-8: fall back to the ASCII spaces.
        return $trimmed === null ? trim($value) : $trimmed;
    }

    /**
     * Hash v1 (AES-256-CBC bundle). Sipay rejects it after the hash v1 cutoff.
     *
     * @deprecated since 1.3.0, use generateHashKeyV2(). Will be removed in the first release
     *             after the Sipay hash v1 cutoff.
     */
    public static function generateHashKey(array $parts, string $app_secret): string
    {

        //$data = $total . '|' . $installment . '|' . $currency_code . '|' . $merchant_key . '|' . $invoice_id;
        $data = implode("|", $parts);

        $iv = substr(sha1((string)mt_rand()), 0, 16);
        $password = sha1($app_secret);

        $salt = substr(sha1((string)mt_rand()), 0, 4);
        $saltWithPassword = hash('sha256', $password . $salt);

        $encrypted = openssl_encrypt(
            "$data",
            'aes-256-cbc',
            "$saltWithPassword",
            0,
            $iv
        );
        $msg_encrypted_bundle = "$iv:$salt:$encrypted";
        $msg_encrypted_bundle = str_replace('/', '__', $msg_encrypted_bundle);

        return $msg_encrypted_bundle;
    }

    /**
     * Decrypts a v1 response hash. A v1 hash is not authenticated: whoever holds one valid
     * hash can change the status in it without the app secret, so do not trust its result alone.
     *
     * @deprecated since 1.3.0, use validateResponseHashKey() / validateHashKeyV2(). Sipay sends
     *             v2 response hashes for v2 requests, and only v2 after the hash v1 cutoff. Will be
     *             removed in the first release after the cutoff.
     */
    public static function validateHashKey(string $hashKey, string $secretKey): array
    {
        if (self::isV2($hashKey)) {
            // Requests from this SDK get v2 response hashes. Without this, every payment would
            // silently look failed to code that still uses this method.
            trigger_error(
                'HashKey::validateHashKey() cannot read a v2 hash; use HashKey::validateResponseHashKey().',
                E_USER_WARNING
            );
        }

        $status = $currencyCode = "";
        $total = $invoiceId = $orderId = 0;

        if (!empty($hashKey)) {
            $hashKey = str_replace('__', '/', $hashKey);
            $password = sha1($secretKey);

            $components = explode(':', $hashKey);
            if (count($components) > 2) {
                $iv = $components[0] ?? "";
                $salt = $components[1] ?? "";
                $salt = hash('sha256', $password . $salt);
                $encryptedMsg = $components[2] ?? "";

                $decryptedMsg = openssl_decrypt($encryptedMsg, 'aes-256-cbc', $salt, 0, $iv);

                if (is_string($decryptedMsg) && strpos($decryptedMsg, '|') !== false) {
                    $array = explode('|', $decryptedMsg);
                    $status = $array[0] ?? 0;
                    $total = $array[1] ?? 0;
                    $invoiceId = $array[2] ?? '0';
                    $orderId = $array[3] ?? 0;
                    $currencyCode = $array[4] ?? '';
                }
            }
        }

        return [$status, $total, $invoiceId, $orderId, $currencyCode];
    }
}
