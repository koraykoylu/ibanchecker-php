<?php

declare(strict_types=1);

namespace IbanChecker\Model;

/**
 * The bank's place in the EPC registers on the day of the call. A flag is null
 * when it is not known, and all five are null for a bank that has closed or
 * merged.
 */
final class SchemeParticipation
{
    /** SEPA Credit Transfer. */
    public ?bool $sct = null;

    /** SEPA Instant Credit Transfer. */
    public ?bool $sctInst = null;

    /** SEPA Direct Debit Core. */
    public ?bool $sddCore = null;

    /** SEPA Direct Debit B2B. */
    public ?bool $sddB2b = null;

    /** Verification of Payee, as a responding bank that is ready for operations. */
    public ?bool $vop = null;

    /** @var array<string, mixed> */
    public array $raw = [];

    public static function fromValue(mixed $data): ?self
    {
        if (!is_array($data) || $data === []) {
            return null;
        }
        $self = new self();
        $self->raw = $data;
        $self->sct = isset($data['sct']) ? (bool) $data['sct'] : null;
        $self->sctInst = isset($data['sct_inst']) ? (bool) $data['sct_inst'] : null;
        $self->sddCore = isset($data['sdd_core']) ? (bool) $data['sdd_core'] : null;
        $self->sddB2b = isset($data['sdd_b2b']) ? (bool) $data['sdd_b2b'] : null;
        $self->vop = isset($data['vop']) ? (bool) $data['vop'] : null;

        return $self;
    }
}
