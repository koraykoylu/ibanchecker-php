# ibanchecker/client

Official PHP client for the [ibanchecker.cash](https://ibanchecker.cash) IBAN validation API.

Validate IBANs across 92 countries, one at a time or up to 10,000 in one request, see what to read before you pay an account, extract IBANs from free text, look up country format specifications, resolve SWIFT/BIC codes, and draw payment QR codes. No IBAN data is stored or logged; all validation runs in memory at the edge.

## Install

```bash
composer require ibanchecker/client
```

Requires PHP 8.0 or newer with `ext-curl` and `ext-json`. There are no Composer dependencies.

## Quick start

```php
use IbanChecker\IbanChecker;

// Every method except getFormat() needs an API key. A free key covers
// single IBAN validation, 100 requests a month:
// https://ibanchecker.cash/api-docs
$client = new IbanChecker('YOUR_API_KEY');

$result = $client->validate('DE89 3704 0044 0532 0130 00');
if ($result->valid) {
    echo $result->countryName;  // "Germany"
    echo $result->bankName;     // "Commerzbank AG Cologne"
    echo $result->bic;          // "COBADEFFXXX"
} else {
    echo $result->error;        // human-readable reason
    echo $result->errorCode;    // e.g. "INVALID_COUNTRY"
}
```

## Authentication

Every method except `getFormat()` needs an API key, and that includes `lookupBic()`, which used to work without one. Without a key the API answers HTTP 401 and the client throws an `AuthenticationException`. A free key arrives by email in seconds: request one at [ibanchecker.cash/api-docs](https://ibanchecker.cash/api-docs). Paid plans with a larger quota are at [ibanchecker.cash/pricing](https://ibanchecker.cash/pricing).

```php
$client = new IbanChecker(getenv('IBANCHECKER_API_KEY') ?: null);
```

What a key can call follows its plan:

- A free key covers single IBAN validation (`validate()`), 100 requests a month.
- `validateBulk()`, `lookupBic()` and `paymentQr()` need the Basic plan or above (Basic, Starter, Growth, Enterprise).
- One bulk call takes 500 IBANs on Basic, 2,500 on Starter and 10,000 on Growth and Enterprise.
- `paymentCheck` on a result is filled from the Basic plan, `schemes` from the Starter plan.
- `extract()` needs the Growth plan or above (Growth, Enterprise).

If the key's email address has a verified account at [ibanchecker.cash/dashboard](https://ibanchecker.cash/dashboard), the key can try the methods its plan lacks: `validateBulk()` with up to 10 IBANs per call, `lookupBic()`, `paymentQr()`, and `extract()` with up to 5,000 characters per call. This applies to any plan without the feature; a Basic key with a verified account can try `extract()`, for example. A call over the size the plan or the trial takes gets HTTP 400 with the error code `TOO_MANY_IBANS` (bulk) or `TEXT_TOO_LONG` (extraction), and the client throws a `BadRequestException`. On a plan that includes it, one extraction takes 50,000 characters.

A call outside the key's plan gets HTTP 403 with the error code `PLAN_REQUIRED`. The client has no dedicated class for 403 and throws an `ApiException`: `getStatus()` returns 403, `getErrorCode()` returns `PLAN_REQUIRED`, and `getResponse()` holds the decoded body, including `required_plan` (`basic` or `growth`) and `upgrade_url` (https://ibanchecker.cash/pricing).

`getFormat()` works without a key. It is limited to 100 requests an hour per IP, with or without one; beyond that the API answers HTTP 429 with the error code `RATE_LIMIT_EXCEEDED` and the client throws a `RateLimitException`. This hourly limit applies only to format lookups.

Past the monthly quota the API answers HTTP 429 with the error code `QUOTA_EXCEEDED`, and the client throws a `RateLimitException`; the response body carries an `upgrade_url`. The quota is shared by all keys of the same email address and resets on the 1st of each month (UTC).

`validate()`, `lookupBic()` and `paymentQr()` count one request each. `validateBulk()` counts one request per IBAN sent, and `extract()` one per IBAN found, with at least one per call. A call that costs more than the requests left this month also gets HTTP 429 with `QUOTA_EXCEEDED` (a `RateLimitException`).

## Methods

| Method | Description | API key |
| --- | --- | --- |
| `validate(string $iban)` | Validate a single IBAN. Returns a `ValidationResult`. | Required, any plan (including free) |
| `validateBulk(iterable $ibans, ?string $idempotencyKey = null)` | Validate a list: 500 IBANs on Basic, 2,500 on Starter, 10,000 on Growth and Enterprise (10 on a trial). Returns a `BatchResult`. Counts one request per IBAN. | Required, Basic plan or above |
| `extract(string $text)` | Find and validate IBANs in free text (up to 50,000 chars; 5,000 on a trial). Returns a `BatchResult`. Counts one request per IBAN found, at least one per call. | Required, Growth plan or above |
| `getFormat(string $country)` | IBAN format spec for an ISO country code. Returns a `FormatSpec`. | Not needed |
| `lookupBic(string $bic)` | Resolve an 8 or 11 character BIC. Returns a `BankRecord`. | Required, Basic plan or above |
| `paymentQr(string $iban, string $name, ...)` | Draw the EPC payment QR code for a SEPA account. Returns the image as a string of bytes. | Required, Basic plan or above |

A key with a verified account can try the methods its plan lacks, as described under [Authentication](#authentication).

### Bulk validation

```php
$batch = $client->validateBulk([
    'DE89370400440532013000',
    'GB29NWBK60161331926819',
    'XX00',
]);

echo $batch->validCount, ' of ', $batch->count, ' valid';

foreach ($batch as $result) {      // results come back in input order
    echo $result->iban, ' ', $result->valid ? 'ok' : 'bad', PHP_EOL;
}
```

A call that timed out may still have been charged. Send an idempotency key with it, and the same key with the same list is answered again within 24 hours without using more requests. The key is 16 to 128 visible ASCII characters. The default timeout is 10 seconds; give the client a longer one for a list of thousands.

```php
$client = new IbanChecker('YOUR_API_KEY', timeout: 60.0);
$key = bin2hex(random_bytes(16));   // keep it with the list until you have the answer
$batch = $client->validateBulk($ibans, $key);
```

### Payment check

`$result->paymentCheck` holds what to read before you pay a valid IBAN: `bankStatus` (`"active"`, `"merged"`, `"closed"`, or `null` when no bank is held for the code), `bankCodeWithdrawn`, and `warnings`. A warning has a `code` (`BANK_MERGED`, `BANK_CLOSED`, `BANK_CODE_WITHDRAWN`, `BANK_NOTICE`, `SORT_CODE_MISMATCH`, `NATIONAL_CHECK_FAILED`), a `message`, and, where one is held, the bank's `successor` and the `source` of the notice.

None of it changes `valid`, and it does not say whether the account exists or whose it is. It comes with the Basic plan and above; below it, on trial calls and on an invalid IBAN it is `null`.

```php
$result = $client->validate('ES0200750418150200051332');
foreach ($result->paymentCheck?->warnings ?? [] as $warning) {
    echo $warning->code, ' ', $warning->message, PHP_EOL;       // BANK_MERGED Banco Popular was absorbed by ...
    echo $warning->successor, ' ', $warning->source, PHP_EOL;   // Banco Santander https://www.santander.com/...
}
```

### Payment schemes

`$result->schemes` tells whether the bank takes part in SEPA Credit Transfer (`sct`), SEPA Instant (`sctInst`), the two direct debit schemes (`sddCore`, `sddB2b`) and Verification of Payee (`vop`), as the EPC registers stand on the day of the call. Each is `true`, `false` or `null` when it is not known; all five are `null` for a bank that has closed or merged.

It comes with the Starter plan and above; below it, on trial calls and when the bank is not in the directory it is `null`. `lookupBic()` returns the same `schemes` from the Basic plan.

```php
if ($result->schemes?->sctInst) {
    echo 'The bank takes instant payments';
}
```

### Payment QR code

`paymentQr()` draws the EPC payment QR code, also called GiroCode, that banking apps read to fill in a SEPA transfer. It returns the image itself, an SVG or a PNG.

```php
$png = $client->paymentQr(
    'DE89370400440532013000',
    'Example GmbH',                  // the beneficiary
    amount: '49.90',                 // euros
    reference: 'Invoice 2026-118',
    format: 'png',                   // 'svg' by default
    size: 512                        // pixels, 128 to 2048
);
file_put_contents('invoice.png', $png);
```

A code carries `reference` (free text) or `structuredReference` (ISO 11649, `RF...`), not both. `bic`, `purpose` and `info` are optional. A field that cannot go into the code throws a `BadRequestException` with the error code `INVALID_QR_FIELD` and its name in `getResponse()['field']`, and uses no request. Nothing is stored.

### Extract from text

```php
$batch = $client->extract('Please wire to DE89 3704 0044 0532 0130 00 by Friday.');

foreach ($batch as $result) {
    echo $result->iban, ' ', $result->bankName, PHP_EOL;
}
```

### Country format and BIC lookup

`getFormat()` works without a key. `lookupBic()` needs one on the Basic plan or above, or a trial through a verified account.

```php
$format = $client->getFormat('DE');
echo $format->length, ' ', $format->example;   // 22 DE89370400440532013000

foreach ($format->bbanFields as $field) {
    echo $field->label, ' (', $field->length, ')', PHP_EOL;
}

$bank = $client->lookupBic('DEUTDEFF');
echo $bank->bankName, ' ', $bank->city;        // Deutsche Bank AG Frankfurt  FRANKFURT AM MAIN
```

### The national check digit

For a number of countries the API also runs the national account check digit on top of the ISO 13616 check, and reports it on `nationalCheckValid`. It is advisory: an IBAN with `valid = true` is a valid IBAN whatever this says. A `false` usually means a transcription error in the account number. It is `null` where the country has no such scheme.

```php
$result = $client->validate('DE89370400440532013000');
if ($result->valid && $result->nationalCheckValid === false) {
    echo 'Valid IBAN, but the account number looks mistyped.';
}
```

### Bank logo

`$result->bankLogo` and `$bank->bankLogo` are a `BankLogo` or `null`. It carries the mark the ibanchecker.cash result card shows: a file for light backgrounds, a file for dark backgrounds (the same URL when one file reads on both), whether the dark file needs a light chip behind it, and the format (`svg`, `png` or `webp`). Logos come with the Basic plan and above: on the Free plan, trial calls included, the field is always `null`. On a paid plan it is `null` when no verified logo is held for the bank (every logo is checked by hand against the bank's current mark, so not every bank has one yet) or when the bank code belongs to an institution other than the BIC's holder. The logos are the banks' trademarks, provided to identify the bank.

```php
if ($result->bankLogo !== null) {
    echo $result->bankLogo->onLight, ' ', $result->bankLogo->onDark;
    var_dump($result->bankLogo->darkNeedsLightBacking, $result->bankLogo->format);
}
```

## Error handling

A malformed IBAN is **not** an exception: `validate()` returns a `ValidationResult` with `valid = false`. Exceptions are raised when the API refuses the request (400, an empty IBAN included), the key (401) or the plan (403), when a country code or BIC is not found (404), when a limit is reached (429), and on server-side or transport problems.

```php
use IbanChecker\Exception\ApiException;
use IbanChecker\Exception\AuthenticationException;
use IbanChecker\Exception\NotFoundException;
use IbanChecker\Exception\RateLimitException;

try {
    $bank = $client->lookupBic('ZZZZZZZZ');
} catch (NotFoundException $e) {
    echo 'No bank for that BIC';
} catch (RateLimitException $e) {
    echo 'Limit reached: ', $e->getMessage();   // getErrorCode(): QUOTA_EXCEEDED, or RATE_LIMIT_EXCEEDED from getFormat(), with or without a key
} catch (AuthenticationException $e) {
    echo 'Missing or invalid API key';
} catch (ApiException $e) {
    if ($e->getStatus() === 403 && $e->getErrorCode() === 'PLAN_REQUIRED') {
        $plan = $e->getResponse()['required_plan'] ?? null;   // "basic" or "growth"
        echo 'This call needs the ', $plan, ' plan or above';
    } else {
        throw $e;
    }
}
```

Every exception extends `IbanChecker\Exception\IbanCheckerException` and carries `getStatus()`, `getErrorCode()` and `getResponse()`. A 403 `PLAN_REQUIRED` has no class of its own and arrives as an `ApiException`, the class also used for server-side errors, so check `getErrorCode()` to tell them apart.

## Using your own HTTP stack

The client ships a cURL transport and needs nothing installed. If your application already has an HTTP layer, implement `IbanChecker\Transport` and pass it in. This is also how the test suite runs without a network.

```php
use IbanChecker\IbanChecker;
use IbanChecker\Transport;

final class MyTransport implements Transport
{
    public function send(string $method, string $url, array $headers, ?string $body): array
    {
        // ... return ['status' => int, 'body' => string]
    }
}

$client = new IbanChecker('iban_your_api_key', IbanChecker::DEFAULT_BASE_URL, 10.0, new MyTransport());
```

## Raw responses

Every model keeps the untouched response body on `->raw`, so a field added to the API later is reachable without waiting for a client release.

```php
$result = $client->validate('DE89370400440532013000');
$result->raw['transfer_type'];  // "SEPA+SWIFT"
```

## Tests

```bash
composer install
composer test
```

## Links

- Website: https://ibanchecker.cash
- API documentation: https://ibanchecker.cash/api-docs
- OpenAPI spec: https://ibanchecker.cash/openapi.json
- Free online tools: https://ibanchecker.cash/tools

## License

MIT
