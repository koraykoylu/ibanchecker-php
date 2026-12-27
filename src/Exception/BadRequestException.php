<?php

declare(strict_types=1);

namespace IbanChecker\Exception;

/**
 * The request was malformed (HTTP 400). The error code is TOO_MANY_IBANS for a
 * bulk call over the size the plan or the trial takes, TEXT_TOO_LONG for an
 * extraction that is too long, INVALID_IDEMPOTENCY_KEY for a key of the wrong
 * shape, and INVALID_QR_FIELD for a payment QR code that cannot be drawn
 * (getResponse()['field'] names the field).
 */
final class BadRequestException extends IbanCheckerException
{
}
