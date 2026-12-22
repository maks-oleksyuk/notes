<?php

declare(strict_types=1);

use App\Imports\Filament\SpreadsheetImporter;
use App\Imports\UserImporter;
use App\Models\User;
use Filament\Actions\Imports\ImportColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Events\AfterChunk;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\ImportFailed;

covers(SpreadsheetImporter::class);

/**
 * Minimal importer whose columns and record resolution are supplied per test.
 *
 * @param  Closure(): ImportColumn[]  $columns
 * @param  (Closure(array<string, ?string>): ?Model)|null  $resolveRecord
 */
function inlineImporter(Closure $columns, ?Closure $resolveRecord = null): SpreadsheetImporter
{
    $importer = new class extends SpreadsheetImporter
    {
        /** @var Closure(): ImportColumn[] */
        public static Closure $columns;

        /** @var (Closure(array<string, ?string>): ?Model)|null */
        public static ?Closure $resolveRecord = null;

        public static function getColumns(): array
        {
            return (self::$columns)();
        }

        public function resolveRecord(array $row): ?Model
        {
            return self::$resolveRecord instanceof Closure ? (self::$resolveRecord)($row) : null;
        }
    };

    $importer::$columns = $columns;
    $importer::$resolveRecord = $resolveRecord;

    return $importer;
}

/**
 * @return Closure(): ImportColumn[]
 */
function requiredNameColumn(): Closure
{
    return fn (): array => [ImportColumn::make('name')->rules(['required'])];
}

describe('Import | Filament | SpreadsheetImporter', function (): void {
    it('reports an exception thrown by resolveRecord and records it as a failed row', function (): void {
        Exceptions::fake();

        $importer = inlineImporter(requiredNameColumn(), fn (): never => throw new RuntimeException('boom'));
        $importer->model(['name' => 'Anything']);

        expect($importer->failedRows)->toHaveCount(1)
            ->and($importer->failedRows[0]['errors'])->toBe(['boom'])
            ->and($importer->importedRows)->toBe(0);

        Exceptions::assertReported(RuntimeException::class);
    });

    it('records a readable error instead of raw SQL on a unique constraint violation', function (): void {
        $importer = inlineImporter(requiredNameColumn(), fn (): never => throw new UniqueConstraintViolationException(
            'pgsql', 'insert into users', [], new Exception('duplicate key'),
        ));
        $importer->model(['name' => 'Dup']);

        expect($importer->failedRows[0]['errors'])->toBe(['Duplicate value: a record with the same unique field already exists.']);
    });

    it('builds columns and validation rules only once for many rows', function (): void {
        $columnBuilds = 0;
        $ruleEvaluations = 0;

        $importer = inlineImporter(function () use (&$columnBuilds, &$ruleEvaluations): array {
            $columnBuilds++;

            return [ImportColumn::make('name')->rules(function () use (&$ruleEvaluations): array {
                $ruleEvaluations++;

                return ['required'];
            })];
        });

        $importer->model(['name' => 'First']);
        $importer->model(['name' => 'Second']);

        expect($columnBuilds)->toBe(1)
            ->and($ruleEvaluations)->toBe(1);
    });

    it('coerces a non-string scalar cell value to a string when mapping rows', function (): void {
        $importer = inlineImporter(requiredNameColumn());
        $importer->model(['name' => 42]);

        expect($importer->skippedRows)->toBe(1)
            ->and($importer->failedRows)->toBeEmpty();
    });

    it('builds a template export replacing non-scalar examples with an empty string', function (): void {
        $export = inlineImporter(fn (): array => [
            ImportColumn::make('name')->example('Alice'),
            ImportColumn::make('age')->example(42),
            ImportColumn::make('code'),
        ])::makeTemplateExport();

        expect($export->headings())->toBe(['name', 'age', 'code'])
            ->and($export->array())->toBe([['Alice', '42', '']]);
    });

    it('provides empty defaults for the optional importer hooks', function (): void {
        $importer = inlineImporter(fn (): array => []);

        expect($importer::getOptionsFormComponents())->toBeEmpty()
            ->and($importer::getModalDescription())->toBeNull()
            ->and($importer::getFileUploadHint())->toBeNull()
            ->and($importer->chunkSize())->toBe(1000)
            ->and($importer->registerEvents())->toHaveKeys([AfterChunk::class, AfterImport::class, ImportFailed::class]);
    });

    it('buffers progress counters and failed rows until the chunk is flushed', function (): void {
        $import = createImport();
        $importer = new UserImporter(importId: $import->id);

        $importer->model(['name' => 'Valid', 'email' => 'valid@example.com']);
        $importer->model(['name' => 'Bad', 'email' => 'not-an-email']);

        expect($import->refresh()->processed_rows)->toBe(0);

        ($importer->registerEvents()[AfterChunk::class])();
        $import->refresh();

        expect($import->processed_rows)->toBe(2)
            ->and($import->successful_rows)->toBe(1)
            ->and($import->failedRows()->sole()->validation_error)->not->toBeEmpty();

        $this->assertDatabaseHas(User::class, ['email' => 'valid@example.com']);
    });

    it('resets the buffer after each flush so chunks accumulate without double counting', function (): void {
        $import = createImport();
        $importer = new UserImporter(importId: $import->id);
        $flush = $importer->registerEvents()[AfterChunk::class];

        $importer->model(['name' => 'Alice', 'email' => 'alice@example.com']);
        $flush();
        $flush();
        $importer->model(['name' => 'Bob', 'email' => 'bob@example.com']);
        $flush();

        expect($import->refresh()->processed_rows)->toBe(2)
            ->and($import->successful_rows)->toBe(2);
    });

    it('skips the flush query when no rows are buffered', function (): void {
        $importer = new UserImporter(importId: createImport()->id);
        $flush = $importer->registerEvents()[AfterChunk::class];

        DB::enableQueryLog();
        $flush();

        expect(DB::getQueryLog())->toBeEmpty();
    });

    it('flushes progress and finalizes the import when the AfterImport event fires', function (): void {
        Storage::fake('local');
        User::factory()->create(['email' => 'existing@example.com']);

        $import = createImport();
        $importer = new UserImporter(options: ['skipExisting' => true], importId: $import->id);
        $importer->model(['name' => 'Whoever', 'email' => 'existing@example.com']);

        ($importer->registerEvents()[AfterImport::class])();
        $import->refresh();

        expect($import->processed_rows)->toBe(1)
            ->and($import->successful_rows)->toBe(0)
            ->and($import->completed_at)->not->toBeNull()
            ->and(importNotification($import)['status'])->toBe('success');
    });
});
