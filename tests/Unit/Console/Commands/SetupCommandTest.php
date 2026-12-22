<?php

declare(strict_types=1);

use App\Console\Commands\SetupCommand;
use Barryvdh\LaravelIdeHelper\Console\EloquentCommand as LaravelIdeHelperEloquentCommand;
use Barryvdh\LaravelIdeHelper\Console\GeneratorCommand as LaravelIdeHelperGeneratorCommand;
use Barryvdh\LaravelIdeHelper\Console\MetaCommand as LaravelIdeHelperMetaCommand;
use Barryvdh\LaravelIdeHelper\Console\ModelsCommand as LaravelIdeHelperModelsCommand;
use Barryvdh\LaravelIdeHelper\Generator as LaravelIdeHelperGenerator;
use Filament\Support\Commands\UpgradeCommand as FilamentUpgradeCommand;
use Illuminate\Foundation\Console\VendorPublishCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\PendingCommand;
use Mockery as m;
use phpmock\phpunit\PHPMock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

covers(SetupCommand::class);

pest()->use(PHPMock::class);

beforeEach(function (): void {
    $this->filamentUpgrade = $this->mock(FilamentUpgradeCommand::class)->shouldIgnoreMissing();
    $this->vendorPublish = $this->mock(VendorPublishCommand::class)->shouldIgnoreMissing();

    $this->filamentUpgrade->shouldReceive('run')->once()->andReturn(Command::SUCCESS);

    foreach (['public', 'laravel-assets', 'scribe-external'] as $tag) {
        $this->vendorPublish->shouldReceive('run')
            ->once()
            ->with(m::on(fn (ArrayInput $input): bool => $input->getParameterOption('--tag') === $tag
                && $input->getParameterOption('--force') === true), m::any())
            ->andReturn(Command::SUCCESS);
    }
});

describe('Console | Commands | Setup', function (): void {
    it('generates IDE helpers only on local when ide-helper is installed', function (string $env, bool $ideHelperInstalled, bool $generates): void {
        $this->getFunctionMock('App\Console\Commands', 'class_exists')
            ->expects($env === 'local' ? $this->once() : $this->never())
            ->with(LaravelIdeHelperGenerator::class)
            ->willReturn($ideHelperInstalled);

        foreach ([
            LaravelIdeHelperMetaCommand::class,
            LaravelIdeHelperGeneratorCommand::class,
            LaravelIdeHelperModelsCommand::class,
            LaravelIdeHelperEloquentCommand::class,
        ] as $class) {
            $expectation = $this->mock($class)->shouldIgnoreMissing()->shouldReceive('run')->times($generates ? 1 : 0)->andReturn(Command::SUCCESS);

            if ($class === LaravelIdeHelperModelsCommand::class) {
                $expectation->with(m::on(fn (ArrayInput $input): bool => $input->getParameterOption('--write-mixin') === true), m::any());
            }
        }

        $command = $this->artisan(SetupCommand::class, ['--env' => $env]);
        assert($command instanceof PendingCommand);

        $command->assertSuccessful()
            ->expectsOutputToContain('Setup application')
            ->expectsOutputToContain('Filament upgrade')
            ->expectsOutputToContain('Publishing assets for tag: [public]')
            ->expectsOutputToContain('Publishing assets for tag: [laravel-assets]')
            ->expectsOutputToContain('Publishing assets for tag: [scribe-external]');
    })->with([
        'local with ide-helper' => ['local', true, true],
        'local without ide-helper' => ['local', false, false],
        'production' => ['production', true, false],
    ]);

    it('ends output with a blank line', function (): void {
        Artisan::call(SetupCommand::class, ['--env' => 'production'], $output = new BufferedOutput);

        expect($output->fetch())->toEndWith(PHP_EOL.PHP_EOL);
    });
});
