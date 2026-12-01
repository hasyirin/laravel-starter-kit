---
paths:
  - 'app/Domain/**/Seeders/*.php'
---

# Seeders

## Extend the shared Seeder and keep seeders idempotent
Extend `App\Domain\Shared\Common\Seeders\Seeder`: return the rows from `data()`, write one row in `each()`, and use `before()` and `after()` for setup and cleanup. Seeding twice must change nothing, so match existing rows with `firstOrCreate()` or skip them. `GeographySeeder` only runs `address:seed`, because laravel-address seeds its own data with upserts.

## Use Faker only in demo seeders
Composer installs no dev dependencies in production. So a seeder that `DatabaseSeeder` or `UpdateSeeder` runs in production must not use `fake()`, `$this->faker`, or a factory that uses Faker. Put demo data in a seeder listed in `system.demo_seeders`. `DatabaseSeeder` runs that list only when the app is not in production and not in testing.
