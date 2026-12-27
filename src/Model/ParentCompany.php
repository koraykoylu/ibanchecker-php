<?php

declare(strict_types=1);

namespace IbanChecker\Model;

/** The group a bank belongs to. */
final class ParentCompany
{
    public string $name = '';
    public ?string $legalName = null;
    public string $countryCode = '';
    public string $countryName = '';
    public ?string $lei = null;

    /** @var array<string, mixed> */
    public array $raw = [];

    public static function fromValue(mixed $data): ?self
    {
        if (!is_array($data) || $data === []) {
            return null;
        }
        $self = new self();
        $self->raw = $data;
        $self->name = is_scalar($data['name'] ?? null) ? (string) $data['name'] : '';
        $self->legalName = is_scalar($data['legal_name'] ?? null) ? (string) $data['legal_name'] : null;
        $self->countryCode = is_scalar($data['country_code'] ?? null) ? (string) $data['country_code'] : '';
        $self->countryName = is_scalar($data['country_name'] ?? null) ? (string) $data['country_name'] : '';
        $self->lei = is_scalar($data['lei'] ?? null) ? (string) $data['lei'] : null;

        return $self;
    }
}
