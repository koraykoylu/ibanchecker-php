<?php

declare(strict_types=1);

namespace IbanChecker\Model;

/** One thing to read before paying the account. */
final class PaymentWarning
{
    /**
     * BANK_MERGED, BANK_CLOSED, BANK_CODE_WITHDRAWN, BANK_NOTICE,
     * SORT_CODE_MISMATCH or NATIONAL_CHECK_FAILED.
     */
    public string $code = '';
    public string $message = '';

    /** The bank that took over, where one is held. */
    public ?string $successor = null;

    /** The address the notice comes from, where one is held. */
    public ?string $source = null;

    /** @var array<string, mixed> */
    public array $raw = [];

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $self = new self();
        $self->raw = $data;
        $self->code = is_scalar($data['code'] ?? null) ? (string) $data['code'] : '';
        $self->message = is_scalar($data['message'] ?? null) ? (string) $data['message'] : '';
        $self->successor = is_scalar($data['successor'] ?? null) ? (string) $data['successor'] : null;
        $self->source = is_scalar($data['source'] ?? null) ? (string) $data['source'] : null;

        return $self;
    }
}
