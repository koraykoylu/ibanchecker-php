<?php

declare(strict_types=1);

namespace IbanChecker;

use IbanChecker\Exception\ApiException;
use IbanChecker\Exception\AuthenticationException;
use IbanChecker\Exception\BadRequestException;
use IbanChecker\Exception\IbanCheckerException;
use IbanChecker\Exception\NotFoundException;
use IbanChecker\Exception\RateLimitException;
use IbanChecker\Model\BankRecord;
use IbanChecker\Model\BatchResult;
use IbanChecker\Model\FormatSpec;
use IbanChecker\Model\ValidationResult;

/**
 * Client for the ibanchecker.cash IBAN validation API.
 *
 * Validate IBANs across 92 countries, one at a time or up to 10,000 in one
 * request, extract IBANs from free text, look up country format
 * specifications, resolve SWIFT/BIC codes, and draw payment QR codes.
 *
 * Every method except getFormat() needs an API key; without one the API
 * answers 401 and an AuthenticationException is thrown. A free key covers
 * validate(), 100 requests a month: https://ibanchecker.cash/api-docs.
 * validateBulk(), lookupBic() and paymentQr() need the Basic plan or above, and
 * extract() the Growth plan or above. A key whose email address has a verified account
 * at https://ibanchecker.cash/dashboard can try the methods its plan lacks,
 * at a smaller size. A call outside the key's plan gets 403 with the error
 * code PLAN_REQUIRED, thrown as an ApiException. getFormat() works without a
 * key; it is limited to 100 requests an hour per IP, with or without one. The
 * monthly quota is shared by all keys of the same email address.
 *
 *     $client = new IbanChecker('YOUR_API_KEY');
 *     $result = $client->validate('DE89 3704 0044 0532 0130 00');
 *     if ($result->valid) {
 *         echo $result->bankName, ' ', $result->bic;
 *     }
 */
final class IbanChecker
{
    public const VERSION = '0.3.0';
    public const DEFAULT_BASE_URL = 'https://ibanchecker.cash/api/v1';

    private ?string $apiKey;
    private string $baseUrl;
    private Transport $transport;

    public function __construct(
        ?string $apiKey = null,
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = 10.0,
        ?Transport $transport = null
    ) {
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = $transport ?? new CurlTransport($timeout);
    }

    /**
     * Validate a single IBAN. Any key can call this, a free key included,
     * and each call counts one request.
     *
     * A malformed IBAN is not an exception: the result comes back with
     * valid = false and an error plus errorCode explaining why.
     */
    public function validate(string $iban): ValidationResult
    {
        return ValidationResult::fromArray(
            $this->request('POST', '/validate', ['iban' => $iban])
        );
    }

    /**
     * Validate a list of IBANs in one request. Results come back in the same
     * order as the input.
     *
     * One call takes 500 IBANs on the Basic plan, 2,500 on Starter and 10,000
     * on Growth and Enterprise. A key with a verified account can try it with
     * up to 10. A longer list gets a BadRequestException (TOO_MANY_IBANS). Each
     * IBAN counts one request.
     *
     * An idempotency key makes a retry safe: the same key with the same list
     * is answered again within 24 hours without using more requests. It is 16
     * to 128 visible ASCII characters, a UUID for example.
     *
     * @param iterable<string> $ibans
     */
    public function validateBulk(iterable $ibans, ?string $idempotencyKey = null): BatchResult
    {
        $list = [];
        foreach ($ibans as $iban) {
            $list[] = (string) $iban;
        }

        return BatchResult::fromArray(
            $this->request(
                'POST',
                '/validate/bulk',
                ['ibans' => $list],
                $idempotencyKey === null ? [] : ['Idempotency-Key' => $idempotencyKey]
            )
        );
    }

    /**
     * Draw the EPC payment QR code (GiroCode) for a SEPA account and return the
     * image itself: an SVG, or a PNG with format: 'png'.
     *
     * Needs a key on the Basic plan or above, or a key with a verified account
     * on a trial. Each call counts one request; a refused field gets a
     * BadRequestException (INVALID_QR_FIELD) and counts none. Nothing is
     * stored.
     *
     * @param string                $name                the beneficiary, up to 70 characters
     * @param string|int|float|null $amount              euros, 0.01 to 999999999.99
     * @param string|null           $reference           free text, up to 140 characters
     * @param string|null           $structuredReference an ISO 11649 reference (RF...), instead of $reference
     * @param string|null           $bic                 needed for an account outside the EEA whose bank the API does not hold
     * @param string|null           $purpose             a purpose code of up to four characters
     * @param string|null           $info                a note to the payer, up to 70 characters
     * @param string                $format              'svg' or 'png'
     * @param int                   $size                width in pixels, 128 to 2048
     */
    public function paymentQr(
        string $iban,
        string $name,
        string|int|float|null $amount = null,
        ?string $reference = null,
        ?string $structuredReference = null,
        ?string $bic = null,
        ?string $purpose = null,
        ?string $info = null,
        string $format = 'svg',
        int $size = 512
    ): string {
        $payload = array_filter([
            'iban' => $iban,
            'name' => $name,
            'amount' => $amount,
            'reference' => $reference,
            'structured_reference' => $structuredReference,
            'bic' => $bic,
            'purpose' => $purpose,
            'info' => $info,
            'format' => $format,
            'size' => $size,
        ], static fn ($value) => $value !== null);

        return $this->send('POST', '/qr', $payload, [
            'Accept' => 'image/svg+xml, image/png, application/json',
        ])['body'];
    }

    /**
     * Scan free text (emails, invoices) for IBAN-shaped strings and validate
     * each candidate. Up to 50,000 characters per request.
     *
     * Needs a key on the Growth plan or above. A key with a verified account
     * can try it with up to 5,000 characters per call; more gets a
     * BadRequestException (TEXT_TOO_LONG). Each IBAN found counts one
     * request, with at least one per call.
     */
    public function extract(string $text): BatchResult
    {
        return BatchResult::fromArray(
            $this->request('POST', '/extract', ['text' => $text])
        );
    }

    /**
     * The IBAN format specification for an ISO 3166-1 alpha-2 country code,
     * for example "DE".
     *
     * Works without a key. Limited to 100 requests an hour per IP, with or
     * without one.
     */
    public function getFormat(string $country): FormatSpec
    {
        return FormatSpec::fromArray(
            $this->request('GET', '/formats/' . rawurlencode(strtolower($country)))
        );
    }

    /**
     * Resolve an 8 or 11 character ISO 9362 BIC to a bank record.
     *
     * Needs a key on the Basic plan or above, or a key with a verified
     * account on a trial; it no longer works without a key. Without one the
     * API answers 401 (AuthenticationException); a key whose plan lacks it
     * gets 403 PLAN_REQUIRED (ApiException). Each call counts one request.
     */
    public function lookupBic(string $bic): BankRecord
    {
        return BankRecord::fromArray(
            $this->request('GET', '/swift/' . rawurlencode(strtoupper($bic)))
        );
    }

    /**
     * @param  array<string, mixed>|null $payload
     * @param  array<string, string>     $extraHeaders
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload = null, array $extraHeaders = []): array
    {
        $response = $this->send($method, $path, $payload, $extraHeaders);
        $decoded = json_decode($response['body'], true);
        if ($decoded === null && trim($response['body']) !== '') {
            throw new ApiException('The API returned a body that is not JSON', $response['status']);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>|null $payload
     * @param  array<string, string>     $extraHeaders
     * @return array{status: int, body: string}
     */
    private function send(string $method, string $path, ?array $payload, array $extraHeaders): array
    {
        $headers = $extraHeaders + [
            'Accept' => 'application/json',
            'User-Agent' => 'ibanchecker-php/' . self::VERSION,
        ];
        if ($this->apiKey !== null && $this->apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }

        $body = null;
        if ($payload !== null) {
            $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                throw new IbanCheckerException('Could not encode the request body: ' . json_last_error_msg());
            }
            $body = $encoded;
            $headers['Content-Type'] = 'application/json';
        }

        $response = $this->transport->send($method, $this->baseUrl . $path, $headers, $body);
        $status = $response['status'];

        if ($status >= 400) {
            $decoded = json_decode($response['body'], true);
            $data = is_array($decoded) ? $decoded : [];
            $message = is_string($data['error'] ?? null) ? $data['error'] : 'HTTP ' . $status;
            $errorCode = is_string($data['error_code'] ?? null) ? $data['error_code'] : null;

            throw match ($status) {
                400 => new BadRequestException($message, $status, $errorCode, $data),
                401 => new AuthenticationException($message, $status, $errorCode, $data),
                404 => new NotFoundException($message, $status, $errorCode, $data),
                429 => new RateLimitException($message, $status, $errorCode, $data),
                default => new ApiException($message, $status, $errorCode, $data),
            };
        }

        return $response;
    }
}
