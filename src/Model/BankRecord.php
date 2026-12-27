<?php

declare(strict_types=1);

namespace IbanChecker\Model;

/** The institution behind a SWIFT/BIC code. */
final class BankRecord
{
    public ?string $bic = null;
    public ?string $bic8 = null;
    public ?string $bankCode = null;
    public ?string $countryCode = null;
    public ?string $locationCode = null;
    public ?string $branchCode = null;
    public ?string $bankName = null;
    /** Null when no verified logo is held for the bank. */
    public ?BankLogo $bankLogo = null;
    public ?string $city = null;
    public ?string $countryName = null;
    public ?bool $sepa = null;
    public ?string $type = null;
    public ?string $status = null;
    public ?string $address = null;
    public ?string $postalCode = null;
    public ?SchemeParticipation $schemes = null;

    /** The Legal Entity Identifier GLEIF maps to the BIC. */
    public ?string $lei = null;

    /** The date a lapsed LEI registration fell due, as YYYY-MM-DD. */
    public ?string $leiLapsedSince = null;
    public ?RegisteredOffice $registeredOffice = null;

    /** Null when no parent is held, which does not mean the bank is independent. */
    public ?ParentCompany $parentCompany = null;

    /** @var array<string, mixed> */
    public array $raw = [];

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $self = new self();
        $self->raw = $data;
        $self->bankLogo = BankLogo::fromValue($data['bank_logo'] ?? null);
        $self->sepa = isset($data['sepa']) ? (bool) $data['sepa'] : null;
        $self->schemes = SchemeParticipation::fromValue($data['schemes'] ?? null);
        $self->registeredOffice = RegisteredOffice::fromValue($data['registered_office'] ?? null);
        $self->parentCompany = ParentCompany::fromValue($data['parent_company'] ?? null);

        $strings = [
            'bic' => 'bic',
            'bic8' => 'bic8',
            'bank_code' => 'bankCode',
            'country_code' => 'countryCode',
            'location_code' => 'locationCode',
            'branch_code' => 'branchCode',
            'bank_name' => 'bankName',
            'city' => 'city',
            'country_name' => 'countryName',
            'type' => 'type',
            'status' => 'status',
            'address' => 'address',
            'postal_code' => 'postalCode',
            'lei' => 'lei',
            'lei_lapsed_since' => 'leiLapsedSince',
        ];
        foreach ($strings as $key => $property) {
            if (isset($data[$key]) && is_scalar($data[$key])) {
                $self->{$property} = (string) $data[$key];
            }
        }

        return $self;
    }
}
