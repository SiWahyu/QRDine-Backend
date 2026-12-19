<?php

namespace App\DTOs;

use App\Http\Requests\Auth\CustomerRegisterRequest;

class CustomerData
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
    ) {}

    public static function fromRequest(CustomerRegisterRequest $request): self
    {
        return new self(
            name: $request->string('name')->toString(),
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),

        );
    }
}