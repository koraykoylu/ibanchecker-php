<?php

declare(strict_types=1);

namespace IbanChecker\Tests;

use IbanChecker\Exception\ApiException;
use IbanChecker\Exception\AuthenticationException;
use IbanChecker\Exception\BadRequestException;
use IbanChecker\Exception\IbanCheckerException;
use IbanChecker\Exception\NotFoundException;
use IbanChecker\Exception\RateLimitException;
use IbanChecker\IbanChecker;
use IbanChecker\Model\ValidationResult;
use IbanChecker\Transport;
use PHPUnit\Framework\TestCase;

/** Records what it was asked for and replays a canned response. */
final class FakeTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string|null}> */
    public array $calls = [];

    private int $status;
    private string $payload;

    /** @param array<string, mixed> $body */
    public function __construct(int $status, array $body)
    {
        $this->status = $status;
        $this->payload = (string) json_encode($body);
    }

    public function send(string $method, string $url, array $headers, ?string $body): array
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        return ['status' => $this->status, 'body' => $this->payload];
    }
}

final class IbanCheckerTest extends TestCase
{
    public function testValidateReturnsAPopulatedResult(): void
    {
        $transport = new FakeTransport(200, [
            'valid' => true,
            'iban' => 'DE89370400440532013000',
            'formatted' => 'DE89 3704 0044 0532 0130 00',
            'country' => 'DE',
            'country_name' => 'Germany',
            'bank_name' => 'Commerzbank AG Cologne',
            'bic' => 'COBADEFFXXX',
            'sepa' => true,
            'national_check_valid' => true,
        ]);

        $result = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $transport))
            ->validate('DE89 3704 0044 0532 0130 00');

        $this->assertInstanceOf(ValidationResult::class, $result);
        $this->assertTrue($result->valid);
        $this->assertSame('Germany', $result->countryName);
        $this->assertSame('COBADEFFXXX', $result->bic);
        $this->assertTrue($result->sepa);
        $this->assertTrue($result->nationalCheckValid);
        $this->assertSame('DE89370400440532013000', $result->raw['iban']);

        $call = $transport->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame(IbanChecker::DEFAULT_BASE_URL . '/validate', $call['url']);
        $this->assertSame('{"iban":"DE89 3704 0044 0532 0130 00"}', $call['body']);
    }

    public function testAMalformedIbanIsAResultNotAnException(): void
    {
        $transport = new FakeTransport(200, [
            'valid' => false,
            'iban' => 'XX00',
            'error' => 'IBAN is too short',
            'error_code' => 'INVALID_LENGTH',
        ]);

        $result = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $transport))->validate('XX00');

        $this->assertFalse($result->valid);
        $this->assertSame('INVALID_LENGTH', $result->errorCode);
        $this->assertNull($result->nationalCheckValid);
    }

    public function testApiKeyBecomesABearerHeaderAndIsOmittedWithoutOne(): void
    {
        $withKey = new FakeTransport(200, ['valid' => true, 'iban' => 'DE89370400440532013000']);
        (new IbanChecker('iban_test_key', IbanChecker::DEFAULT_BASE_URL, 10.0, $withKey))->validate('DE89');
        $this->assertSame('Bearer iban_test_key', $withKey->calls[0]['headers']['Authorization']);

        $withoutKey = new FakeTransport(200, ['valid' => true, 'iban' => 'DE89370400440532013000']);
        (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $withoutKey))->validate('DE89');
        $this->assertArrayNotHasKey('Authorization', $withoutKey->calls[0]['headers']);
    }

    public function testValidateBulkKeepsInputOrderAndCounts(): void
    {
        $transport = new FakeTransport(200, [
            'count' => 2,
            'valid_count' => 1,
            'invalid_count' => 1,
            'results' => [
                ['valid' => true, 'iban' => 'DE89370400440532013000'],
                ['valid' => false, 'iban' => 'XX00'],
            ],
        ]);

        $batch = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $transport))
            ->validateBulk(['DE89370400440532013000', 'XX00']);

        $this->assertSame(2, $batch->count);
        $this->assertSame(1, $batch->validCount);
        $this->assertSame(1, $batch->invalidCount);
        $this->assertCount(2, $batch);

        $ibans = [];
        foreach ($batch as $result) {
            $ibans[] = $result->iban;
        }
        $this->assertSame(['DE89370400440532013000', 'XX00'], $ibans);
    }

    public function testExtractReadsIbansOutOfText(): void
    {
        $transport = new FakeTransport(200, [
            'count' => 1,
            'valid_count' => 1,
            'invalid_count' => 0,
            'results' => [['valid' => true, 'iban' => 'DE89370400440532013000', 'bank_name' => 'Commerzbank AG Cologne']],
        ]);

        $batch = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $transport))
            ->extract('Please wire to DE89 3704 0044 0532 0130 00 by Friday.');

        $this->assertCount(1, $batch);
        $this->assertSame('Commerzbank AG Cologne', $batch->results[0]->bankName);
    }

    public function testGetFormatParsesBbanFields(): void
    {
        $transport = new FakeTransport(200, [
            'country_code' => 'DE',
            'country_name' => 'Germany',
            'length' => 22,
            'sepa' => true,
            'example' => 'DE89370400440532013000',
            'bban_fields' => [
                ['label' => 'BLZ', 'length' => 8, 'type' => 'numeric', 'description' => '8-digit Bankleitzahl'],
                ['label' => 'Account number', 'length' => 10, 'type' => 'numeric'],
            ],
        ]);

        $format = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $transport))->getFormat('DE');

        $this->assertSame(22, $format->length);
        $this->assertTrue($format->sepa);
        $this->assertCount(2, $format->bbanFields);
        $this->assertSame('BLZ', $format->bbanFields[0]->label);
        $this->assertSame(8, $format->bbanFields[0]->length);
        $this->assertStringEndsWith('/formats/de', $transport->calls[0]['url']);
    }

    public function testLookupBicUppercasesThePath(): void
    {
        $transport = new FakeTransport(200, [
            'bic' => 'DEUTDEFFXXX',
            'bic8' => 'DEUTDEFF',
            'bank_name' => 'Deutsche Bank AG',
            'city' => 'Frankfurt am Main',
            'sepa' => true,
        ]);

        $bank = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $transport))->lookupBic('deutdeff');

        $this->assertSame('Deutsche Bank AG', $bank->bankName);
        $this->assertSame('DEUTDEFF', $bank->bic8);
        $this->assertStringEndsWith('/swift/DEUTDEFF', $transport->calls[0]['url']);
    }

    public function testErrorStatusesMapToTypedExceptions(): void
    {
        $cases = [
            400 => BadRequestException::class,
            401 => AuthenticationException::class,
            404 => NotFoundException::class,
            429 => RateLimitException::class,
            500 => ApiException::class,
        ];

        foreach ($cases as $status => $expected) {
            $transport = new FakeTransport($status, ['error' => 'nope', 'error_code' => 'SOME_CODE']);
            $client = new IbanChecker('iban_test_key', IbanChecker::DEFAULT_BASE_URL, 10.0, $transport);

            try {
                $client->lookupBic('ZZZZZZZZ');
                $this->fail('Expected ' . $expected . ' for HTTP ' . $status);
            } catch (IbanCheckerException $e) {
                $this->assertInstanceOf($expected, $e);
                $this->assertSame($status, $e->getStatus());
                $this->assertSame('SOME_CODE', $e->getErrorCode());
                $this->assertSame('nope', $e->getMessage());
                $this->assertIsArray($e->getResponse());
            }
        }
    }

    public function testANonJsonBodyOnASuccessfulStatusIsAnApiException(): void
    {
        $transport = new class implements Transport {
            public function send(string $method, string $url, array $headers, ?string $body): array
            {
                return ['status' => 200, 'body' => '<html>maintenance</html>'];
            }
        };

        $this->expectException(ApiException::class);
        (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $transport))->validate('DE89');
    }

    public function testBaseUrlOverrideDropsATrailingSlash(): void
    {
        $transport = new FakeTransport(200, ['valid' => true, 'iban' => 'DE89']);
        (new IbanChecker(null, 'https://example.test/v1/', 10.0, $transport))->validate('DE89');

        $this->assertSame('https://example.test/v1/validate', $transport->calls[0]['url']);
    }

    public function testBankLogoIsMappedAndNullWhenAbsent(): void
    {
        $logo = [
            'on_light' => 'https://logos.ibanchecker.cash/logos/CFTEMTM1-site.svg',
            'on_dark' => 'https://logos.ibanchecker.cash/logos/CFTEMTM1-site-w.svg',
            'dark_needs_light_backing' => false,
            'format' => 'svg',
        ];
        $result = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, new FakeTransport(200, ['valid' => true, 'iban' => 'X', 'bank_logo' => $logo])))->validate('X');
        $this->assertNotNull($result->bankLogo);
        $this->assertSame($logo['on_dark'], $result->bankLogo->onDark);
        $this->assertFalse($result->bankLogo->darkNeedsLightBacking);
        $this->assertSame('svg', $result->bankLogo->format);

        $bank = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, new FakeTransport(200, ['bic' => 'CFTEMTM1', 'bank_logo' => $logo])))->lookupBic('CFTEMTM1');
        $this->assertSame($logo['on_light'], $bank->bankLogo?->onLight);

        $none = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, new FakeTransport(200, ['valid' => true, 'iban' => 'X', 'bank_logo' => null])))->validate('X');
        $this->assertNull($none->bankLogo);
        $missing = (new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, new FakeTransport(200, ['valid' => true, 'iban' => 'X'])))->validate('X');
        $this->assertNull($missing->bankLogo);
    }

    private const MERGED = [
        'valid' => true,
        'iban' => 'ES0200750418150200051332',
        'payment_check' => [
            'bank_status' => 'merged',
            'bank_code_withdrawn' => false,
            'warnings' => [[
                'code' => 'BANK_MERGED',
                'message' => 'Banco Popular was absorbed by Banco Santander.',
                'successor' => 'Banco Santander',
                'source' => 'https://www.santander.com/',
            ]],
        ],
        'schemes' => ['sct' => null, 'sct_inst' => null, 'sdd_core' => null, 'sdd_b2b' => null, 'vop' => null],
    ];

    private static function client(Transport $transport): IbanChecker
    {
        return new IbanChecker(null, IbanChecker::DEFAULT_BASE_URL, 10.0, $transport);
    }

    public function testPaymentCheckAndSchemesAreMapped(): void
    {
        $result = self::client(new FakeTransport(200, self::MERGED))->validate('ES02');
        $this->assertSame('merged', $result->paymentCheck?->bankStatus);
        $this->assertFalse($result->paymentCheck->bankCodeWithdrawn);
        $this->assertCount(1, $result->paymentCheck->warnings);
        $this->assertSame('BANK_MERGED', $result->paymentCheck->warnings[0]->code);
        $this->assertSame('Banco Santander', $result->paymentCheck->warnings[0]->successor);
        $this->assertSame('https://www.santander.com/', $result->paymentCheck->warnings[0]->source);
        $this->assertNotNull($result->schemes);
        $this->assertNull($result->schemes->sct);

        $body = ['valid' => true, 'iban' => 'X', 'schemes' => ['sct' => true, 'sct_inst' => false]];
        $schemes = self::client(new FakeTransport(200, $body))->validate('X')->schemes;
        $this->assertTrue($schemes?->sct);
        $this->assertFalse($schemes->sctInst);
        $this->assertNull($schemes->vop);
    }

    public function testPaymentFieldsAreNullBelowTheirPlan(): void
    {
        foreach ([[], ['payment_check' => null, 'schemes' => null]] as $extra) {
            $result = self::client(new FakeTransport(200, ['valid' => true, 'iban' => 'X'] + $extra))->validate('X');
            $this->assertNull($result->paymentCheck);
            $this->assertNull($result->schemes);
        }
    }

    public function testBulkSendsAnIdempotencyKeyOnlyWhenGiven(): void
    {
        $transport = new FakeTransport(200, ['count' => 1, 'valid_count' => 1, 'invalid_count' => 0, 'results' => [self::MERGED]]);
        $client = self::client($transport);
        $batch = $client->validateBulk(['ES02'], '0f8fad5b-d9cb-469f-a165-70867728950e');
        $this->assertSame('0f8fad5b-d9cb-469f-a165-70867728950e', $transport->calls[0]['headers']['Idempotency-Key']);
        $this->assertSame('application/json', $transport->calls[0]['headers']['Accept']);
        $this->assertSame('BANK_MERGED', $batch->results[0]->paymentCheck?->warnings[0]->code);

        $client->validateBulk(['ES02']);
        $this->assertArrayNotHasKey('Idempotency-Key', $transport->calls[1]['headers']);
    }

    public function testPaymentQrReturnsTheImageUntouched(): void
    {
        $transport = new class implements Transport {
            /** @var array<string, mixed> */
            public array $sent = [];

            public function send(string $method, string $url, array $headers, ?string $body): array
            {
                $this->sent = ['method' => $method, 'url' => $url, 'body' => json_decode((string) $body, true)];

                return ['status' => 200, 'body' => "\x89PNG\r\n\x1a\n\x00\xff"];
            }
        };

        $image = self::client($transport)->paymentQr(
            'DE89370400440532013000',
            'Example GmbH',
            amount: '49.90',
            structuredReference: 'RF18539007547034',
            format: 'png'
        );

        $this->assertSame("\x89PNG\r\n\x1a\n\x00\xff", $image);
        $this->assertSame('POST', $transport->sent['method']);
        $this->assertSame(IbanChecker::DEFAULT_BASE_URL . '/qr', $transport->sent['url']);
        $this->assertSame([
            'iban' => 'DE89370400440532013000',
            'name' => 'Example GmbH',
            'amount' => '49.90',
            'structured_reference' => 'RF18539007547034',
            'format' => 'png',
            'size' => 512,
        ], $transport->sent['body']);
    }

    public function testARefusedQrFieldIsNamed(): void
    {
        $transport = new FakeTransport(400, ['error' => 'Too large.', 'error_code' => 'INVALID_QR_FIELD', 'field' => 'amount']);
        try {
            self::client($transport)->paymentQr('DE89370400440532013000', 'Example GmbH', 1000000000000);
            $this->fail('No exception');
        } catch (BadRequestException $e) {
            $this->assertSame('INVALID_QR_FIELD', $e->getErrorCode());
            $this->assertSame('amount', $e->getResponse()['field'] ?? null);
        }
    }

    public function testLookupBicMapsTheRegisterFields(): void
    {
        $bank = self::client(new FakeTransport(200, [
            'bic' => 'HYVEDEMM',
            'address' => 'Arabellastraße 12',
            'postal_code' => '81925',
            'schemes' => ['sct' => true, 'sct_inst' => true, 'sdd_core' => true, 'sdd_b2b' => true, 'vop' => true],
            'lei' => '2ZCNRR8UK83OBTEK2170',
            'lei_lapsed_since' => null,
            'registered_office' => [
                'address' => 'Arabellastr. 12, 81925 München',
                'postal_code' => '81925',
                'city' => 'München',
                'country_code' => 'DE',
                'source' => 'gleif',
            ],
            'parent_company' => [
                'name' => 'UniCredit S.p.A.',
                'legal_name' => null,
                'country_code' => 'IT',
                'country_name' => 'Italy',
                'lei' => '549300TRUWO2CD2G5692',
            ],
        ]))->lookupBic('HYVEDEMM');
        $this->assertTrue($bank->schemes?->vop);
        $this->assertSame('81925', $bank->postalCode);
        $this->assertSame('München', $bank->registeredOffice?->city);
        $this->assertSame('UniCredit S.p.A.', $bank->parentCompany?->name);
        $this->assertNull($bank->parentCompany->legalName);
        $this->assertNull($bank->leiLapsedSince);
    }
}
