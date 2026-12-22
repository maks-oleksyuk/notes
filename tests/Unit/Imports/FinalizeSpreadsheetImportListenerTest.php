<?php

declare(strict_types=1);

use App\Imports\Filament\FinalizeSpreadsheetImportListener;
use App\Imports\Filament\SpreadsheetImporter;
use App\Imports\UserImporter;
use Filament\Actions\Imports\Models\FailedImportRow;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

covers(FinalizeSpreadsheetImportListener::class, SpreadsheetImporter::class);

beforeEach(function (): void {
    Storage::fake('local');
    $this->listener = App::make(FinalizeSpreadsheetImportListener::class);
});

function createFailedRows(Import $import, int $count): void
{
    for ($row = 0; $row < $count; $row++) {
        new FailedImportRow()->forceFill([
            'import_id' => $import->getKey(),
            'data' => ['name' => 'Bad', 'email' => 'broken'],
            'validation_error' => 'The email field must be a valid email address.',
        ])->save();
    }
}

describe('Import | Filament | FinalizeSpreadsheetImportListener', function (): void {
    it('does nothing for a stateless importer', function (): void {
        DB::enableQueryLog();

        $this->listener->handle(new UserImporter);
        $this->listener->handleFailure(new UserImporter);

        expect(DB::getQueryLog())->toBeEmpty();
    });

    it('completes the import, deletes the upload and notifies the owner', function (): void {
        Storage::disk('local')->put('imports/users.xlsx', 'content');
        $import = createImport(['processed_rows' => 5, 'successful_rows' => 5]);

        $this->listener->handle(new UserImporter(importId: $import->id));
        $import->refresh();

        expect($import->completed_at)->not->toBeNull()
            ->and($import->total_rows)->toBe(5)
            ->and(Storage::disk('local')->exists('imports/users.xlsx'))->toBeFalse()
            ->and(importNotification($import)['actions'])->toBeEmpty();
    });

    it('summarises the outcome in the notification', function (int $processed, int $successful, int $failed, string $status, string $body): void {
        $import = createImport(['processed_rows' => $processed, 'successful_rows' => $successful]);
        createFailedRows($import, $failed);

        $this->listener->handle(new UserImporter(importId: $import->id));

        expect(importNotification($import))->toMatchArray(['status' => $status, 'body' => $body]);
    })->with([
        'all imported' => [5, 5, 0, 'success', 'Imported 5 rows.'],
        'some skipped' => [5, 3, 0, 'success', 'Imported 3 rows. 2 rows skipped.'],
        'one skipped' => [2, 1, 0, 'success', 'Imported 1 row. 1 row skipped.'],
        'some failed' => [3, 2, 1, 'warning', 'Imported 2 rows. 1 row failed to import.'],
        'all failed' => [2, 0, 2, 'danger', 'Imported 0 rows. 2 rows failed to import.'],
    ]);

    it('links a relative signed download of the failed rows', function (): void {
        $import = createImport(['processed_rows' => 3, 'successful_rows' => 2]);
        createFailedRows($import, 1);

        $this->listener->handle(new UserImporter(importId: $import->id, authGuard: 'web'));

        /** @var list<array<string, mixed>> $actions */
        $actions = importNotification($import)['actions'];

        expect($actions)->toHaveCount(1)
            ->and($actions[0]['url'])->toContain('failed-rows', 'web', 'signature=')->not->toStartWith('http')
            ->and($actions[0]['shouldOpenUrlInNewTab'])->toBeTrue();
    });

    it('does not finalize the same import twice', function (): void {
        $import = createImport(['processed_rows' => 1, 'successful_rows' => 1]);

        $this->listener->handle(new UserImporter(importId: $import->id));
        $this->listener->handle(new UserImporter(importId: $import->id));
        $this->listener->handleFailure(new UserImporter(importId: $import->id));

        expect(importNotification($import)['status'])->toBe('success');
    });

    it('closes a failed import and notifies the owner with danger status', function (): void {
        Storage::disk('local')->put('imports/users.xlsx', 'content');
        $import = createImport(['processed_rows' => 4, 'successful_rows' => 4]);

        $this->listener->handleFailure(new UserImporter(importId: $import->id));
        $import->refresh();

        expect($import->completed_at)->not->toBeNull()
            ->and($import->total_rows)->toBe(4)
            ->and(Storage::disk('local')->exists('imports/users.xlsx'))->toBeFalse()
            ->and(importNotification($import)['status'])->toBe('danger')
            ->and(importNotification($import)['body'])->toContain('4 rows were processed');
    });
});
