<?php

declare(strict_types=1);

namespace Sipay\Utils;

use Sipay\Exceptions\InvalidArgumentException;
use Sipay\TestCase;

class HashKeyTest extends TestCase
{
    private const SECRET = 'example_app_secret_0123456789abcd';

    private const OTHER_SECRET = 'another_app_secret_0123456789abcd';

    /**
     * The fixed vector from the hash v2 spec, shared with Sipay's reference implementations.
     */
    public function testGenerateHashKeyV2MatchesTheReferenceVector(): void
    {
        $hashKey = HashKey::generateHashKeyV2(['100.0000', 1, 'TRY', '$2y$10$EXAMPLEmerchantKey', 'INV-1'], self::SECRET);

        $this->assertSame('8ff8d35824948e3279608f69748bab5f6d5f2a4577b57344935e2898c9dd8674', $hashKey);
    }

    public function testGenerateHashKeyV2SignsNullAsAnEmptyString(): void
    {
        $this->assertSame(
            hash_hmac('sha256', '|INV-1|merchant', self::SECRET),
            HashKey::generateHashKeyV2([null, 'INV-1', 'merchant'], self::SECRET)
        );
    }

    public function testGenerateHashKeyV2SignsAmountsExactlyAsGiven(): void
    {
        $this->assertNotSame(
            HashKey::generateHashKeyV2(['100.00', 'INV-1'], self::SECRET),
            HashKey::generateHashKeyV2(['100', 'INV-1'], self::SECRET)
        );
    }

    public function testGenerateHashKeyV2RejectsAValueWithTheSeparator(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A value signed in the hash key must not contain "|".');

        HashKey::generateHashKeyV2(['100.00', 'INV|1'], self::SECRET);
    }

    public function testGenerateHashKeyV2RejectsANonScalarValue(): void
    {
        $this->expectException(InvalidArgumentException::class);

        HashKey::generateHashKeyV2([['merchant']], self::SECRET);
    }

    public function htmlValueProvider(): array
    {
        return [
            '<' => ['A<B'],
            '>' => ['A>B'],
            'named entity' => ['A&amp;B'],
            'numeric entity' => ['A&#60;B'],
            'hex entity' => ['A&#x3c;B'],
        ];
    }

    /**
     * Sipay sanitises HTML in these values before it checks the hash.
     *
     * @dataProvider htmlValueProvider
     */
    public function testGenerateHashKeyV2RejectsHtmlInAValue(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not contain "<", ">" or an HTML entity');

        HashKey::generateHashKeyV2(['100.00', $value], self::SECRET);
    }

    public function testGenerateHashKeyV2AcceptsAnAmpersandThatIsNotAnEntity(): void
    {
        $this->assertTrue(HashKey::isV2(HashKey::generateHashKeyV2(['100.00', 'A & B'], self::SECRET)));
    }

    public function testGenerateHashKeyV2RejectsAnEmptySecret(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The app secret must not be empty.');

        HashKey::generateHashKeyV2(['100.00', 'INV-1'], '');
    }

    public function testValidateHashKeyV2AcceptsAValidHash(): void
    {
        $parts = ['100.00', 1, 'TRY', 'merchant', 'INV-1'];
        $hashKey = HashKey::generateHashKeyV2($parts, self::SECRET);

        $this->assertTrue(HashKey::validateHashKeyV2($hashKey, $parts, self::SECRET));
        $this->assertTrue(HashKey::validateHashKeyV2(strtoupper($hashKey), $parts, self::SECRET));
    }

    public function testValidateHashKeyV2RejectsAChangedField(): void
    {
        $hashKey = HashKey::generateHashKeyV2(['100.00', 'INV-1'], self::SECRET);

        $this->assertFalse(HashKey::validateHashKeyV2($hashKey, ['100.01', 'INV-1'], self::SECRET));
        $this->assertFalse(HashKey::validateHashKeyV2($hashKey, ['INV-1', '100.00'], self::SECRET));
    }

    public function testValidateHashKeyV2RejectsAnotherSecret(): void
    {
        $hashKey = HashKey::generateHashKeyV2(['100.00', 'INV-1'], self::OTHER_SECRET);

        $this->assertFalse(HashKey::validateHashKeyV2($hashKey, ['100.00', 'INV-1'], self::SECRET));
    }

    public function brokenHashProvider(): array
    {
        $hashKey = HashKey::generateHashKeyV2(['100.00', 'INV-1'], self::SECRET);
        $flipped = ($hashKey[0] === 'a' ? 'b' : 'a') . substr($hashKey, 1);

        return [
            'one hex digit changed' => [$flipped],
            '63 characters' => [substr($hashKey, 0, 63)],
            '65 characters' => [$hashKey . 'a'],
            'non-hex character' => ['g' . substr($hashKey, 1)],
            'empty' => [''],
            'v1 bundle' => [HashKey::generateHashKey(['100.00', 'INV-1'], self::SECRET)],
        ];
    }

    /**
     * @dataProvider brokenHashProvider
     */
    public function testValidateHashKeyV2RejectsABrokenHash(string $hashKey): void
    {
        $this->assertFalse(HashKey::validateHashKeyV2($hashKey, ['100.00', 'INV-1'], self::SECRET));
    }

    public function testValidateHashKeyV2RejectsAReceivedValueWithTheSeparator(): void
    {
        $hashKey = HashKey::generateHashKeyV2(['100.00', 'INV', '1'], self::SECRET);

        $this->assertFalse(HashKey::validateHashKeyV2($hashKey, ['100.00', 'INV|1'], self::SECRET));
    }

    /**
     * Without the secret check, a hash made with an empty key would pass when the secret is
     * missing from the config (e.g. getenv() returning false in a non-strict file).
     */
    public function testValidationFailsForAnEmptySecret(): void
    {
        $response = ['payment_status' => '1', 'total' => '1000.00', 'invoice_id' => 'INV-9', 'order_id' => 'X', 'currency_code' => 'TRY'];
        $response['hash_key'] = hash_hmac('sha256', '1|1000.00|INV-9|X|TRY', '');

        $this->assertFalse(HashKey::validateHashKeyV2($response['hash_key'], ['1', '1000.00', 'INV-9', 'X', 'TRY'], ''));
        $this->assertFalse(HashKey::validateResponseHashKey($response, ''));
    }

    /**
     * The 3D result reaches the return URL as a query string or a form post.
     */
    public function testValidateResponseHashKeySurvivesAQueryStringRoundTrip(): void
    {
        $response = ['payment_status' => '1', 'total' => '100.50', 'invoice_id' => 'INV 1+ü&x', 'order_id' => 'ORD-1', 'currency_code' => 'TRY'];
        $response['hash_key'] = hash_hmac('sha256', implode('|', $response), self::SECRET);

        parse_str(http_build_query($response), $received);

        $this->assertTrue(HashKey::validateResponseHashKey($received, self::SECRET));
    }

    public function testValidateResponseHashKeyChecksAPaymentResponse(): void
    {
        $response = [
            'payment_status' => '1',
            'total' => '150',
            'invoice_id' => 'INV-1',
            'order_id' => 'ORD-1',
            'currency_code' => 'TRY',
            'status_description' => 'not signed',
        ];
        $response['hash_key'] = hash_hmac('sha256', '1|150|INV-1|ORD-1|TRY', self::SECRET);

        $this->assertTrue(HashKey::validateResponseHashKey($response, self::SECRET));

        $response['payment_status'] = '0';
        $this->assertFalse(HashKey::validateResponseHashKey($response, self::SECRET));
    }

    public function testValidateResponseHashKeyChecksASaleWebhook(): void
    {
        $webhook = [
            'status' => 'Completed',
            'total' => '150.00',
            'invoice_id' => 'INV-1',
            'order_id' => 'ORD-1',
            'currency_code' => 'TRY',
            'hash_key' => hash_hmac('sha256', 'Completed|150.00|INV-1|ORD-1|TRY', self::SECRET),
        ];

        $this->assertTrue(HashKey::validateResponseHashKey($webhook, self::SECRET, HashKey::SALE_WEBHOOK_FIELDS));
        $this->assertFalse(HashKey::validateResponseHashKey($webhook, self::SECRET));
    }

    public function testValidateResponseHashKeySignsAMissingFieldAsAnEmptyString(): void
    {
        $response = [
            'payment_status' => 1,
            'total' => '150',
            'invoice_id' => 'INV-1',
            'currency_code' => 'TRY',
            'hash_key' => hash_hmac('sha256', '1|150|INV-1||TRY', self::SECRET),
        ];

        $this->assertTrue(HashKey::validateResponseHashKey($response, self::SECRET));
    }

    public function invalidResponseProvider(): array
    {
        $fields = ['payment_status' => '1', 'total' => '150', 'invoice_id' => 'INV-1', 'order_id' => 'ORD-1', 'currency_code' => 'TRY'];
        $hashKey = hash_hmac('sha256', '1|150|INV-1|ORD-1|TRY', self::SECRET);

        return [
            'no hash_key' => [$fields],
            'hash_key is not a string' => [$fields + ['hash_key' => [$hashKey]]],
            'a signed field is an array' => [['total' => ['150']] + $fields + ['hash_key' => $hashKey]],
            'v1 hash_key' => [$fields + ['hash_key' => HashKey::generateHashKey(array_values($fields), self::SECRET)]],
        ];
    }

    /**
     * @dataProvider invalidResponseProvider
     */
    public function testValidateResponseHashKeyRejectsAnInvalidResponse(array $response): void
    {
        $this->assertFalse(HashKey::validateResponseHashKey($response, self::SECRET));
    }

    public function testIsV2TellsTheVersionsApartByShape(): void
    {
        $this->assertTrue(HashKey::isV2(str_repeat('a', 64)));
        $this->assertTrue(HashKey::isV2(str_repeat('A', 64)));
        $this->assertFalse(HashKey::isV2(HashKey::generateHashKey(['1', '2'], self::SECRET)));
        $this->assertFalse(HashKey::isV2(str_repeat('a', 64) . "
"));
    }

    public function amountProvider(): array
    {
        return [
            'string as given' => ['100.00', '100.00'],
            'string without surrounding spaces' => [' 100.00 ', '100.00'],
            'int' => [100, '100'],
            'float with decimals' => [100.5, '100.5'],
            'whole float' => [100.0, '100'],
            'float that needs rounding to print' => [100.1, '100.1'],
            'float with more than 4 decimals' => [0.123456, '0.1235'],
            'tiny float' => [0.00001, '0'],
            'tiny negative float' => [-0.00001, '0'],
            'null' => [null, null],
        ];
    }

    /**
     * @dataProvider amountProvider
     */
    public function testFormatAmount($amount, ?string $expected): void
    {
        $this->assertSame($expected, HashKey::formatAmount($amount));
    }

    public function invalidAmountProvider(): array
    {
        return [
            'NAN' => [NAN],
            'INF' => [INF],
            'bool' => [true],
            'exponent string' => ['1e2'],
            'comma decimal' => ['100,50'],
            'text' => ['abc'],
            'empty string' => [''],
            'array' => [['100']],
        ];
    }

    /**
     * @dataProvider invalidAmountProvider
     */
    public function testFormatAmountRejectsAValueThatIsNotAnAmount($amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('An amount must be a number, or a decimal string such as "100.50".');

        HashKey::formatAmount($amount);
    }

    public function trimProvider(): array
    {
        return [
            'ASCII spaces' => [" \t12345\n ", '12345'],
            'no-break space' => ["12345\u{00A0}", '12345'],
            'zero-width space' => ["\u{200B}12345", '12345'],
            'byte order mark' => ["\u{FEFF}12345", '12345'],
            'inner spaces kept' => ["\u{00A0}AHMET YILMAZ ", 'AHMET YILMAZ'],
            'not valid UTF-8' => [" \xC3(12345 ", "\xC3(12345"],
            'not a string' => [12345, 12345],
        ];
    }

    /**
     * Sipay also trims Unicode spaces before it checks the hash.
     *
     * @dataProvider trimProvider
     */
    public function testTrimValue($value, $expected): void
    {
        $this->assertSame($expected, HashKey::trimValue($value));
    }

    /**
     * A (string) cast of a float depends on the "precision" setting.
     */
    public function testFormatAmountDoesNotDependOnPrecision(): void
    {
        $precision = ini_get('precision');
        ini_set('precision', '17');

        try {
            $this->assertSame('100.1', HashKey::formatAmount(100.1));
            $this->assertSame('50.1', HashKey::formatAmount(50.1));
        } finally {
            ini_set('precision', $precision);
        }
    }

    public function testDeprecatedV1ValidationStillDecryptsAV1ResponseHash(): void
    {
        $hashKey = HashKey::generateHashKey(['1', '100.00', 'INV-1', 'ORD-1', 'TRY'], self::SECRET);

        $this->assertSame(['1', '100.00', 'INV-1', 'ORD-1', 'TRY'], HashKey::validateHashKey($hashKey, self::SECRET));
    }

    /**
     * After an upgrade, responses are v2: the v1 check must not fail silently on them.
     */
    public function testDeprecatedV1ValidationWarnsForAV2Hash(): void
    {
        $warnings = [];
        set_error_handler(function (int $level, string $message) use (&$warnings) {
            $warnings[] = [$level, $message];

            return true;
        });

        try {
            $result = HashKey::validateHashKey(hash_hmac('sha256', '1|100.00|INV-1|ORD-1|TRY', self::SECRET), self::SECRET);
        } finally {
            restore_error_handler();
        }

        $this->assertSame(['', 0, 0, 0, ''], $result);
        $this->assertCount(1, $warnings);
        $this->assertSame(E_USER_WARNING, $warnings[0][0]);
        $this->assertStringContainsString('validateResponseHashKey()', $warnings[0][1]);
    }
}
