<?php

declare(strict_types=1);

use App\Filament\Actions\SpreadsheetImportAction;
use App\Imports\UserImporter;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Models\Import;
use Filament\Actions\View\ActionsIconAlias;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Fixtures\Imports\StubImporter;

covers(SpreadsheetImportAction::class);

/**
 * Invoke a non-public method of a UserImporter-backed action.
 */
function callImportAction(string $method, mixed ...$arguments): mixed
{
    $action = SpreadsheetImportAction::make()->importer(UserImporter::class);

    return new ReflectionMethod($action, $method)->invoke($action, ...$arguments);
}

describe('Filament | Action | SpreadsheetImport', function (): void {
    it('builds heading options, flagging duplicates and dropping non-scalars', function (mixed $headings, array $expected): void {
        expect(callImportAction('headingOptions', $headings))->toBe($expected);
    })->with([
        'null' => [null, []],
        'string' => ['string', []],
        'int' => [42, []],
        'unique headings' => [['name', 'email', 'phone'], ['name' => 'name', 'email' => 'email', 'phone' => 'phone']],
        'duplicates' => [['email', 'email', 'name', 'name', 'phone'], ['email' => '⚠ email', 'name' => '⚠ name', 'phone' => 'phone']],
        'non-scalars' => [['name', null, [], 'email'], ['name' => 'name', 'email' => 'email']],
        'non-string scalars' => [[1.5, 'name'], ['1.5' => '1.5', 'name' => 'name']],
    ]);

    it('guesses the first heading matching a slugified guess', function (array $guesses, ?string $expected): void {
        expect(callImportAction('guessHeading', $guesses, ['name', 'full_name', 'email']))->toBe($expected);
    })->with([
        'match' => [['full name', 'full_name'], 'full_name'],
        'no match' => [['phone'], null],
    ]);

    it('detects no headings when the upload path cannot be resolved', function (?string $path): void {
        expect(callImportAction('detectHeadings', $path))->toBeEmpty();
    })->with(['', null]);

    it('reads, casts to string, and drops blank cells from a spreadsheet heading row', function (): void {
        Storage::fake('local');
        Storage::disk('local')->put('imports/headings.xlsx', 'x');
        Excel::shouldReceive('toArray')->once()->andReturn([[['name', 42, '   ']]]);

        expect(callImportAction('detectHeadings', 'imports/headings.xlsx'))->toBe(['name', '42']);
    });

    describe('runImport()', function (): void {
        beforeEach(function (): void {
            Excel::fake();
            Storage::fake('local');
            Storage::disk('local')->put('imports/users.csv', "name,email\nJane,jane@example.com");
            $this->actingAs(User::factory()->create());
        });

        it('returns early without creating an import when the file path is invalid', function (mixed $file): void {
            callImportAction('runImport', ['file' => $file]);

            $this->assertDatabaseEmpty(Import::class);
        })->with(['empty' => '', 'not a string' => [[]]]);

        it('records the import with zero total rows until finalization updates it', function (): void {
            // A bare string path (not the array FileUpload state) exercises the non-array branch.
            callImportAction('runImport', [
                'file' => 'imports/users.csv',
                'mapping' => ['name' => 'name', 'email' => 'email'],
            ]);

            expect(Import::query()->sole()->total_rows)->toBe(0);
        });

        it('hands the importer a filtered mapping and the options from the array file state', function (): void {
            StubImporter::reset();
            $action = SpreadsheetImportAction::make()->importer(StubImporter::class);

            new ReflectionMethod($action, 'runImport')->invoke($action, [
                'file' => ['imports/users.csv'],
                'mapping' => ['name' => 'name', 'email' => '', 'phone' => 'phone'],
                'options' => ['skipExisting' => true],
            ]);

            expect(StubImporter::$capturedMapping)->toBe(['name' => 'name', 'phone' => 'phone'])
                ->and(StubImporter::$capturedOptions)->toBe(['skipExisting' => true]);
        });
    });

    it('has a default name of import', function (): void {
        expect(SpreadsheetImportAction::getDefaultName())->toBe('import');
    });

    describe('configuration', function (): void {
        it('configures the modal from the importer', function (): void {
            $action = SpreadsheetImportAction::make()->importer(UserImporter::class);

            expect($action->getIcon())->toBe(Heroicon::OutlinedDocumentArrowUp)
                ->and($action->getModalDescription())->toBe(UserImporter::getModalDescription())
                ->and($action->getModalWidth())->toBe(Width::ExtraLarge)
                ->and($action->getModalSubmitActionLabel())->toBe(__('filament-actions::import.modal.actions.import.label'))
                ->and($action->getModalFooterActionsAlignment())->toBe(Alignment::End)
                ->and($action->getGroupedIcon())->toBe(Heroicon::ArrowUpTray)
                ->and($action->getLabel())->toBe(__('filament-actions::import.label', ['label' => $action->getPluralModelLabel()]))
                ->and($action->getModalHeading())->toBe(__('filament-actions::import.modal.heading', ['label' => $action->getTitleCasePluralModelLabel()]));
        });

        it('uses a registered icon alias for the grouped icon when one is set', function (): void {
            FilamentIcon::register([ActionsIconAlias::IMPORT_ACTION_GROUPED => Heroicon::Star]);

            $action = SpreadsheetImportAction::make()->importer(UserImporter::class);

            expect($action->getGroupedIcon())->toBe(Heroicon::Star);
        });

        it('keeps the model label in modal heading even when a custom button label is set', function (): void {
            $action = SpreadsheetImportAction::make()
                ->importer(UserImporter::class)
                ->pluralModelLabel('users')
                ->label('Import');

            expect($action->getModalHeading())->toBe('Import Users')
                ->and($action->getLabel())->toBe('Import');
        });
    });

    describe('buildSchema()', function (): void {
        it('assembles the import modal schema', function (): void {
            $action = SpreadsheetImportAction::make()->importer(UserImporter::class);

            /** @var list<Component> $schema */
            $schema = new ReflectionMethod($action, 'buildSchema')->invoke($action);
            assert($schema[2] instanceof FileUpload);

            expect($schema)->toHaveCount(5)
                ->and($schema[0])->toBeInstanceOf(Hidden::class)
                ->and($schema[1])->toBeInstanceOf(Actions::class)
                ->and($schema[2]->getMaxSize())->toBe(5120)
                ->and($schema[2]->getAcceptedFileTypes())->toBe([
                    'text/csv',
                    'text/x-csv',
                    'application/csv',
                    'application/x-csv',
                    'text/comma-separated-values',
                    'text/x-comma-separated-values',
                    'text/plain',
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])
                ->and($schema[3])->toBeInstanceOf(Fieldset::class)
                ->and($schema[3]->getColumns('lg'))->toBe(1)
                ->and($schema[4])->toBeInstanceOf(Fieldset::class);

            /** @var list<Action> $downloads */
            $downloads = $schema[1]->getDefaultChildComponents();
            expect($downloads)->toHaveCount(2)
                ->and($downloads[0]->getName())->toBe('downloadCsvTemplate')
                ->and($downloads[0]->getLabel())->toBe(__('filament/import.templates.download', ['format' => 'CSV']))
                ->and($downloads[1]->getName())->toBe('downloadXlsxTemplate')
                ->and($downloads[1]->getLabel())->toBe(__('filament/import.templates.download', ['format' => 'XLSX']));

            /** @var list<Component> $mappingFields */
            $mappingFields = $schema[3]->getDefaultChildComponents();
            assert($mappingFields[0] instanceof Select);

            expect($mappingFields)->toHaveCount(2)
                ->and($mappingFields[0]->isNative())->toBeFalse()
                ->and($mappingFields[1])->toBeInstanceOf(Select::class);
        });

        it('toggles the options fieldset visibility by whether the importer exposes option components', function (bool $hasOptions, bool $visible): void {
            StubImporter::reset();
            StubImporter::$optionComponents = $hasOptions ? [Hidden::make('skipExisting')] : [];

            $action = SpreadsheetImportAction::make()->importer(StubImporter::class);

            /** @var list<Component> $schema */
            $schema = new ReflectionMethod($action, 'buildSchema')->invoke($action);

            expect($schema[4]->isVisible())->toBe($visible);
        })->with([
            'hidden when none' => [false, false],
            'visible when present' => [true, true],
        ]);

        it('labels mapping fields from the column label, humanizing the name when none is set', function (): void {
            StubImporter::reset();
            StubImporter::$columns = [
                ImportColumn::make('email_address')->label('Custom Email'),
                ImportColumn::make('first_name'),
            ];

            $action = SpreadsheetImportAction::make()->importer(StubImporter::class);

            /** @var list<Component> $schema */
            $schema = new ReflectionMethod($action, 'buildSchema')->invoke($action);

            /** @var list<Select> $mappingFields */
            $mappingFields = $schema[3]->getDefaultChildComponents();

            // Explicit label is kept; a column without one falls back to the humanized name.
            expect($mappingFields[0]->getLabel())->toBe('Custom Email')
                ->and($mappingFields[1]->getLabel())->toBe('First Name');
        });
    });
});
