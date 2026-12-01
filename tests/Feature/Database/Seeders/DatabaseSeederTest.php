<?php

declare(strict_types=1);

use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Seeder;

/**
 * @return ArrayObject<int, string>
 */
function bindDatabaseSeederStubs(): ArrayObject
{
    $ran = new ArrayObject;

    $demo = new class($ran) extends Seeder
    {
        /**
         * @param  ArrayObject<int, string>  $ran
         */
        public function __construct(private readonly ArrayObject $ran) {}

        public function run(): void
        {
            $this->ran->append('demo');
        }
    };
    app()->instance($demo::class, $demo);

    $excluded = [DatabaseSeeder::class, $demo::class];

    app()->beforeResolving(function (string $abstract) use ($ran, $excluded): void {
        if (! is_subclass_of($abstract, Seeder::class)) {
            return;
        }

        if (in_array($abstract, $excluded, true)) {
            return;
        }

        app()->instance($abstract, new class($ran, $abstract) extends Seeder
        {
            /**
             * @param  ArrayObject<int, string>  $ran
             */
            public function __construct(private readonly ArrayObject $ran, private readonly string $name) {}

            public function run(): void
            {
                $this->ran->append($this->name);
            }
        });
    });

    config(['system.demo_seeders' => [$demo::class]]);

    return $ran;
}

test('the database seeder runs the demo seeders last when the app is not in production or testing', function (): void {
    $ran = bindDatabaseSeederStubs();
    app()->detectEnvironment(fn (): string => 'local');

    $this->artisan('db:seed')->assertSuccessful();

    $order = $ran->getArrayCopy();

    expect(count($order))->toBeGreaterThan(1)
        ->and(last($order))->toBe('demo');
});

test('the database seeder does not run the demo seeders in testing', function (): void {
    $ran = bindDatabaseSeederStubs();

    $this->artisan('db:seed')->assertSuccessful();

    expect(app()->environment())->toBe('testing')
        ->and($ran->getArrayCopy())->not->toBeEmpty()
        ->and($ran->getArrayCopy())->not->toContain('demo');
});

test('the database seeder does not run the demo seeders in production', function (): void {
    $ran = bindDatabaseSeederStubs();
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

    expect($ran->getArrayCopy())->not->toBeEmpty()
        ->and($ran->getArrayCopy())->not->toContain('demo');
});
