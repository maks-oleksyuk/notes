<?php

declare(strict_types=1);

use App\Http\Requests\Api\V1\User\UpdateUserRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rules\Unique;

covers(UpdateUserRequest::class);

describe('API | V1 | User | UpdateUserRequest', function (): void {
    it('validates rules', function (): void {
        $rules = new UpdateUserRequest()->rules();
        $hasEmailUniqueRule = new Collection($rules['email'])->contains(fn ($rule): bool => $rule instanceof Unique);
        $hasPasswordRule = new Collection($rules['password'])->contains(fn ($rule): bool => $rule instanceof Password);

        expect($rules['name'])->toContain('sometimes', 'string', 'max:255')
            ->and($rules['email'])->toContain('sometimes', 'string', 'email', 'max:255')
            ->and($hasEmailUniqueRule)->toBeTrue()
            ->and($rules['password'])->toContain('sometimes')
            ->and($hasPasswordRule)->toBeTrue();
    });

    it('enforces Password::defaults() validation rules when password is provided', function (string $password, bool $shouldPass): void {
        $rules = new UpdateUserRequest()->rules();

        $validator = Validator::make(
            ['password' => $password],
            ['password' => $rules['password']]
        );

        expect($validator->passes())->toBe($shouldPass);
    })->with([
        'valid password with all requirements' => ['!Password123', true],
        'password too short' => ['Pass1!', false],
        'password without numbers' => ['Password!', false],
        'password without symbols' => ['Password1', false],
        'password without uppercase' => ['password1!', false],
        'password without lowercase' => ['PASSW0RD!', false],
    ]);

    it('documents every validated field for Scribe', function (): void {
        $request = new UpdateUserRequest;

        expect($request->bodyParameters())->toHaveKeys(array_keys($request->rules()))
            ->toHaveSameSize($request->rules())
            ->each->toHaveKeys(['description', 'example']);
    });
});
