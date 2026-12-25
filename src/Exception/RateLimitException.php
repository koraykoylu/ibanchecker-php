<?php

declare(strict_types=1);

namespace IbanChecker\Exception;

/**
 * The monthly quota, shared by all keys of the same email address (error code
 * QUOTA_EXCEEDED), or the hourly per-IP limit on format lookups, with or
 * without a key (RATE_LIMIT_EXCEEDED), was exceeded (HTTP 429). A call that
 * costs more than the requests left this month also gets QUOTA_EXCEEDED; bulk
 * validation counts one request per IBAN and extraction one per IBAN found.
 */
final class RateLimitException extends IbanCheckerException
{
}
