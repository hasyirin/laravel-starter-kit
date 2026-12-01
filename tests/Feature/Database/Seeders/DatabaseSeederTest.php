<?php

declare(strict_types=1);

use App\Domain\Shared\Geography\Seeders\GeographySeeder;
use App\Domain\Shared\Organization\Seeders\OrganizationSeeder;
use App\Domain\User\Seeders\UserSeeder;
use Database\Seeders\UpdateSeeder;
use Illuminate\Database\Seeder;

/**
 * @return ArrayObject<int, string>
 */
function bindDatabaseSeederStubs(): ArrayObject
{
    $ran = new ArrayObject;

    foreach ([GeographySeeder::class, OrganizationSeeder::class, UpdateSeeder::class, UserSeeder::class] as $class) {
        $stub = new class($ran, $class) extends Seeder
        {
            /**
             * @param  ArrayObject<int, string>  $ran
             */
            public function __construct(private readonly ArrayObject $ran, private readonly string $name) {}

            public function run(): void
            {
                $this->ran->append($this->name);
            }
        };
        app()->instance($class, $stub);
    }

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
