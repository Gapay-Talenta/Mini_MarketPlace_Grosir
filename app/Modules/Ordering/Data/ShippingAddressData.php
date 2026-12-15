<?php

namespace App\Modules\Ordering\Data;

/**
 * DTO data alamat pengiriman tervalidasi untuk pembuatan order induk.
 */
final readonly class ShippingAddressData
{
    public function __construct(
        public string $receiverName,
        public string $phone,
        public string $addressLine,
        public string $city,
        public string $postalCode,
        public ?string $notes = null,
    ) {}

    /**
     * @param  array{
     *     receiver_name: string,
     *     phone: string,
     *     address_line: string,
     *     city: string,
     *     postal_code: string,
     *     notes?: string|null
     * }  $data
     */
    public static function fromArray(array $data): self
    {
        $rawNotes = isset($data['notes']) ? trim((string) $data['notes']) : '';

        return new self(
            receiverName: trim($data['receiver_name']),
            phone: trim($data['phone']),
            addressLine: trim($data['address_line']),
            city: trim($data['city']),
            postalCode: trim($data['postal_code']),
            notes: $rawNotes !== '' ? $rawNotes : null,
        );
    }

    /**
     * Konversi ke payload kolom tabel `shipping_addresses`.
     *
     * @return array{
     *     receiver_name: string,
     *     phone: string,
     *     address_line: string,
     *     city: string,
     *     postal_code: string,
     *     notes: string|null
     * }
     */
    public function toDatabaseAttributes(): array
    {
        return [
            'receiver_name' => $this->receiverName,
            'phone' => $this->phone,
            'address_line' => $this->addressLine,
            'city' => $this->city,
            'postal_code' => $this->postalCode,
            'notes' => $this->notes,
        ];
    }
}
