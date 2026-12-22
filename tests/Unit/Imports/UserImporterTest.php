<?php

declare(strict_types=1);

use App\Imports\Filament\SpreadsheetImporter;
use App\Imports\UserImporter;
use App\Models\User;
use Filament\Actions\Imports\ImportColumn;
use Illuminate\Support\Collection;

covers(UserImporter::class, SpreadsheetImporter::class);

describe('Import | User', function (): void {
    it('rejects an email containing whitespace instead of importing it', function (): void {
        $importer = new UserImporter;

        $importer->model(['name' => 'John', 'email' => 'john1 @example.com']);

        expect($importer->failedRows)->toHaveCount(1)
            ->and($importer->importedRows)->toBe(0);

        $this->assertDatabaseMissing(User::class, ['email' => 'john1 @example.com']);
    });

    it('imports a valid row', function (): void {
        User::factory()->create();

        $importer = new UserImporter(options: ['skipExisting' => true]);

        $importer->model(['name' => 'Jane', 'email' => 'jane@example.com']);

        expect($importer->importedRows)->toBe(1)
            ->and($importer->skippedRows)->toBe(0)
            ->and($importer->failedRows)->toBeEmpty();

        $this->assertDatabaseHas(User::class, ['email' => 'jane@example.com', 'name' => 'Jane']);
    });

    it('trims surrounding whitespace before validating and saving', function (): void {
        $importer = new UserImporter;

        $importer->model(['name' => '  Spacey  ', 'email' => '  spacey@example.com  ']);

        expect($importer->importedRows)->toBe(1);

        $this->assertDatabaseHas(User::class, ['email' => 'spacey@example.com', 'name' => 'Spacey']);
    });

    it('skips existing users when skipExisting is enabled', function (): void {
        $user = User::factory()->create(['name' => 'Original']);

        $importer = new UserImporter(options: ['skipExisting' => true]);

        $importer->model(['name' => 'Replacement', 'email' => $user->email]);

        expect($importer->skippedRows)->toBe(1)
            ->and($importer->importedRows)->toBe(0)
            ->and($importer->failedRows)->toBeEmpty()
            ->and($user->refresh()->name)->toBe('Original');
    });

    it('updates existing users unless skipExisting is enabled', function (array $options): void {
        /** @var array<string, mixed> $options */
        $user = User::factory()->create(['name' => 'Original']);

        $importer = new UserImporter(options: $options);
        $importer->model(['name' => 'Replacement', 'email' => $user->email]);

        expect($importer->importedRows)->toBe(1)
            ->and($importer->skippedRows)->toBe(0)
            ->and($user->refresh()->name)->toBe('Replacement');

        $this->assertDatabaseCount(User::class, 1);
    })->with([
        'no options' => [[]],
        'skipExisting disabled' => [['skipExisting' => false]],
    ]);

    it('remaps spreadsheet headings to column names through the mapping', function (): void {
        $importer = new UserImporter(mapping: ['name' => 'full_name', 'email' => 'mail']);

        $importer->model(['full_name' => 'Mapped', 'mail' => 'mapped@example.com', 'irrelevant' => 'noise']);

        expect($importer->importedRows)->toBe(1);

        $this->assertDatabaseHas(User::class, ['email' => 'mapped@example.com', 'name' => 'Mapped']);
    });

    it('records every validation error for a failed row alongside its data', function (): void {
        $importer = new UserImporter;

        $importer->model(['name' => null, 'email' => 'not-an-email']);

        expect($importer->failedRows)->toHaveCount(1)
            ->and($importer->failedRows[0]['row'])->toBe(['name' => null, 'email' => 'not-an-email'])
            ->and($importer->failedRows[0]['errors'])->toHaveCount(2);
    });

    it('defines validation rules and mapping guesses for each column', function (): void {
        $columns = new Collection(UserImporter::getColumns())->keyBy(fn (ImportColumn $column): string => $column->getName());

        expect($columns->map(fn (ImportColumn $column): array => $column->getDataValidationRules())->all())->toBe([
            'name' => ['required', 'max:255'],
            'email' => ['required', 'email:strict'],
        ])
            ->and($columns['name']->getGuesses())->toContain('full_name', 'fullname')
            ->and($columns['email']->getGuesses())->toContain('e-mail', 'mail', 'email address');
    });

    it('describes the import modal and its skip existing option', function (): void {
        $components = UserImporter::getOptionsFormComponents();

        expect(UserImporter::getModalDescription())->not->toBeEmpty()
            ->and(UserImporter::getFileUploadHint())->toBe('Supported: CSV, XLS, XLSX')
            ->and($components)->toHaveCount(1)
            ->and($components[0]->getName())->toBe('skipExisting')
            ->and($components[0]->getDefaultState())->toBeFalse();
    });
});
