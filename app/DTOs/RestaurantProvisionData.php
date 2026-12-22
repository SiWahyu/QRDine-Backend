<?php

namespace App\DTOs;

use App\Http\Requests\Restaurant\StoreRestaurantRequest;

class RestaurantProvisionData
{
    public function __construct(
        public string $name,
        public float $taxPercentage,
        public float $serviceCharge,
        public ?string $phone,
        public ?string $address,
        public string $ownerName,
        public string $ownerEmail,
        public string $ownerPassword,
    ) {}

    public static function fromRequest(StoreRestaurantRequest $request): self
    {
        return new self(
            name: $request->string('name')->toString(),
            taxPercentage: (float) $request->input('tax_percentage'),
            serviceCharge: (float) $request->input('service_charge'),
            phone: $request->filled('phone') ? $request->string('phone')->toString() : null,
            address: $request->filled('address') ? $request->string('address')->toString() : null,
            ownerName: $request->string('owner_name')->toString(),
            ownerEmail: $request->string('owner_email')->toString(),
            ownerPassword: $request->string('owner_password')->toString(),
        );
    }
}
