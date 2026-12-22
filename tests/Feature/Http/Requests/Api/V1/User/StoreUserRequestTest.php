<?php

declare(strict_types=1);

use App\Http\Requests\Api\V1\User\StoreUserRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

covers(StoreUserRequest::class);

describe('API | V1 | User | StoreUserRequest', function (): void {
    it('validates rules', function (): void {
        $rules = new StoreUserRequest()->rules();
        $hasPasswordRule = new Collection($rules['password'])->contains(fn ($rule): bool => $rule instanceof Password);

        expect($rules['name'])->toContain('required', 'string', 'max:255')
            ->and($rules['email'])->toContain('required', 'string', 'email', 'max:255', 'unique:users,email')
            ->and($rules['password'])->toContain('required')
            ->and($hasPasswordRule)->toBeTrue();
    });

    it('enforces Password::defaults() validation rules', function (string $password, bool $shouldPass): void {
        $rules = new StoreUserRequest()->rules();

        $validator = Validator::make(
            ['password' => $password],
            ['password' => $rules['password']]
        );

        expect($validator->passes())->toBe($shouldPass);
    })->with([
        'valid password with all requirements' => ['!Password123', true],
        'password too short' => ['Pass1!', false],
        'password without numbers' => ['Password!', false],
        'password without symbols' => ['Password0', false],
        'password without uppercase' => ['password0!', false],
        'password without lowercase' => ['PASSW0RD!', false],
    ]);

    it('documents every validated field for Scribe', function (): void {
        $request = new StoreUserRequest;

        expect($request->bodyParameters())->toHaveKeys(array_keys($request->rules()))
            ->toHaveSameSize($request->rules())
            ->each->toHaveKeys(['description', 'example']);
    });
});
