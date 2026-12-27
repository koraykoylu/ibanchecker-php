# Changelog

## 0.3.0

- `paymentCheck` on `ValidationResult` (Basic plan and above): the bank's status, whether its code has been withdrawn, and the warnings to read before paying the account, each with its source where one is held
- `schemes` on `ValidationResult` (Starter plan and above) and on `BankRecord`: the bank's place in the EPC registers for SCT, SCT Inst, SDD Core, SDD B2B and Verification of Payee
- `paymentQr()`: the EPC payment QR code (GiroCode) for a SEPA account, as an SVG or PNG image
- `validateBulk()` takes an idempotency key, so a call that timed out can be sent again without being charged twice
- `address`, `postalCode`, `lei`, `leiLapsedSince`, `registeredOffice` and `parentCompany` on `BankRecord`
- One bulk call takes 500 IBANs on the Basic plan, 2,500 on Starter and 10,000 on Growth and Enterprise. The limit is the API's, so earlier versions of this client have it too

## 0.2.1

Documentation only; the client's behaviour is unchanged.

- The limit of 100 requests an hour on `getFormat` is per IP and applies with or without a key
- The monthly quota is shared by all keys of the same email address
- The error docs name HTTP 400 (an empty IBAN passed to `validate` included) and HTTP 404 beside the other refusals
- Bank logos come with the Basic plan and above; on the Free plan and on trial calls the logo field is empty

## 0.2.0

- `bankLogo` on `ValidationResult` and `BankRecord`, as a new `BankLogo` model: the bank's logo, from the API's new `bank_logo` field on validation, bulk validation, extraction and BIC lookup. It holds a file for light and for dark backgrounds, whether the dark file needs a light backing, and the format; it is empty when no verified logo is held for the bank

## 0.1.2

Documentation only, for changes in the API.

- Every endpoint except `getFormat` now requires an API key. `lookupBic`
  used to work without one; without a key it now gets 401 and the client
  throws `AuthenticationException`.
- What a key can call follows its plan: a free key covers `validate` (100
  requests a month), `validateBulk` and `lookupBic` need Basic or above, and
  `extract` needs Growth or above. A key whose email address has a verified
  account at https://ibanchecker.cash/dashboard can try the methods its plan
  lacks: bulk validation up to 10 IBANs per call, BIC lookup, and extraction
  up to 5,000 characters per call.
- A call outside the key's plan gets 403 with `PLAN_REQUIRED`; the client
  throws it as an `ApiException`, and `getResponse()` carries
  `required_plan` and `upgrade_url`. A trial call over the trial size gets
  400 with `TOO_MANY_IBANS` or `TEXT_TOO_LONG` (a `BadRequestException`).
- Bulk validation counts one request per IBAN and extraction one per IBAN
  found (at least one per call). A call that costs more than the requests
  left this month gets 429 with `QUOTA_EXCEEDED`.
- The keyless limit of 100 requests an hour per IP now covers `getFormat`
  only.
- `IbanChecker::VERSION` (sent in the User-Agent) is now `0.1.2`.

The client's behaviour does not change.

## 0.1.1

Documentation only; the client's behaviour is unchanged.

- The API now requires a key for `validate`, `validateBulk` and `extract`;
  without one it answers 401 and the client throws `AuthenticationException`.
  The README, docblocks and quick start now construct the client with a key.
- A free key covers 100 requests a month. Past the quota the API answers 429
  with `QUOTA_EXCEEDED` (a `RateLimitException`).
- `getFormat` and `lookupBic` still work without a key, limited to 100
  requests an hour per IP.
- `IbanChecker::VERSION` (sent in the User-Agent) is now `0.1.1`.

## 0.1.0

First release.

- `validate`, `validateBulk`, `extract`, `getFormat` and `lookupBic`
- Typed models for every response, with the raw body kept on `->raw`
- Typed exceptions for 400, 401, 404, 429 and other failures; a malformed
  IBAN is a result with `valid = false`, never an exception
- No required Composer dependencies; ships a cURL transport and accepts any
  `Transport` implementation instead
