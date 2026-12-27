<?php

declare(strict_types=1);

namespace IbanChecker\Model;

/**
 * The bank's standing and the warnings a payer should read. None of it changes
 * $valid, and it does not say whether the account exists or whose it is.
 */
final class PaymentCheck
{
    /** "active", "merged" or "closed"; null when no bank is held for the code. */
    public ?string $bankStatus = null;

    /** True when the national register has withdrawn the bank code while the institution goes on. */
    public ?bool $bankCodeWithdrawn = null;

    /** @var list<PaymentWarning> */
    public array $warnings = [];

    /** @var array<string, mixed> */
    public array $raw = [];

    public static function fromValue(mixed $data): ?self
    {
        if (!is_array($data) || $data === []) {
            return null;
        }
        $self = new self();
        $self->raw = $data;
        $self->bankStatus = is_scalar($data['bank_status'] ?? null) ? (string) $data['bank_status'] : null;
        $self->bankCodeWithdrawn = isset($data['bank_code_withdrawn']) ? (bool) $data['bank_code_withdrawn'] : null;
        foreach (is_array($data['warnings'] ?? null) ? $data['warnings'] : [] as $warning) {
            if (is_array($warning)) {
                $self->warnings[] = PaymentWarning::fromArray($warning);
            }
        }

        return $self;
    }
}
