<?php

declare(strict_types=1);

namespace IbanChecker\Model;

/**
 * The registered office as a public register gives it. For a foreign bank's
 * branch it can be the bank's office abroad.
 */
final class RegisteredOffice
{
    /** The whole address on one line. */
    public string $address = '';
    public ?string $postalCode = null;
    public ?string $city = null;
    public string $countryCode = '';

    /** "gleif", or "giava" for Banca d'Italia's register. */
    public string $source = '';

    /** @var array<string, mixed> */
    public array $raw = [];

    public static function fromValue(mixed $data): ?self
    {
        if (!is_array($data) || $data === []) {
            return null;
        }
        $self = new self();
        $self->raw = $data;
        $self->address = is_scalar($data['address'] ?? null) ? (string) $data['address'] : '';
        $self->postalCode = is_scalar($data['postal_code'] ?? null) ? (string) $data['postal_code'] : null;
        $self->city = is_scalar($data['city'] ?? null) ? (string) $data['city'] : null;
        $self->countryCode = is_scalar($data['country_code'] ?? null) ? (string) $data['country_code'] : '';
        $self->source = is_scalar($data['source'] ?? null) ? (string) $data['source'] : '';

        return $self;
    }
}
