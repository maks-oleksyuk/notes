<?php

declare(strict_types=1);

use App\Filament\Resources\User\Pages\ListUsers;
use App\Filament\Resources\User\Tables\UsersTable;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\BaseFilter;

use function Pest\Livewire\livewire;

covers(UsersTable::class);

beforeEach(function (): void {
    $this->actingAs(User::factory()->superAdmin()->create());
});

describe('Filament | User Table', function (): void {
    it('renders valid table configuration', function (): void {
        $user = User::factory()->create();

        livewire(ListUsers::class)
            ->assertTableColumnExists('name')
            ->assertTableColumnExists('email')
            ->assertTableColumnExists('created_at')
            ->assertTableFilterExists('name')
            ->assertTableFilterExists('email')
            ->assertActionExists(TestAction::make(ViewAction::class)->table($user))
            ->assertActionExists(TestAction::make(DeleteAction::class)->table($user))
            ->selectTableRecords([$user->getKey()])
            ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
            ->assertActionVisible(TestAction::make(DeleteBulkAction::class)->table()->bulk())
            ->assertActionExists(TestAction::make(DeleteBulkAction::class)->table()->bulk());
    });

    it('configures the :dataset text filter', function (string $filter, string $label, string $placeholder): void {
        livewire(ListUsers::class)
            ->assertTableFilterExists($filter, function (BaseFilter $tableFilter) use ($label, $placeholder): bool {
                $field = $tableFilter->getFormSchema()[0];
                assert($field instanceof TextInput);

                return $field->getLabel() === $label && $field->getPlaceholder() === $placeholder;
            });
    })->with([
        'name' => ['name', 'Name', 'Enter name to filter'],
        'email' => ['email', 'Email', 'Enter email to filter'],
    ]);

    it('filters records by :dataset', function (string $filter): void {
        $users = User::factory()->count(5)->create();
        $filteredUser = $users->firstOrFail();

        livewire(ListUsers::class)
            ->assertCanSeeTableRecords($users)
            ->filterTable($filter, [$filter => $filteredUser->getAttribute($filter)])
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$filteredUser])
            ->assertCanNotSeeTableRecords($users->skip(1))
            ->resetTableFilters()
            ->filterTable($filter, [$filter => ''])
            ->assertCanSeeTableRecords($users);
    })->with(['name', 'email']);
});
