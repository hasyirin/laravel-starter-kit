# Composer Dev Dependencies Follow APP_ENV and Demo Seeders Run Outside Production and Testing

`deploy/install.sh` and `deploy/update.sh` read APP_ENV from `.env`. When the value is `production`, Composer installs no dev dependencies. Any other value, such as `staging`, installs them. The two scripts share this rule in `deploy/env.sh`, so an update cannot remove packages that the install added. A staging server can then seed demo data with Faker, which is a dev dependency.

An app lists its demo seeders in `system.demo_seeders`. `DatabaseSeeder` runs that list last, and only when the app is not in production and not in testing. `UpdateSeeder` never runs it. A seeder that runs in production must not use Faker, because production has no dev dependencies.

Before this, both scripts always used `--no-dev`. A seeder that used Faker stopped the install on every server, staging too.

## Considered Options

- **Move Faker to `require`**: rejected. Production would get a package that it does not need, and random data could reach a production seed without an error. Fixed data in production seeders is safer.
- **One DemoSeeder class that apps fill**: rejected. Apps keep pulling the kit, so each later kit change to that file could conflict. A config list follows `system.update_seeders`, which apps already know.
- **Install dev dependencies for the seed, then remove them**: rejected. It runs Composer twice and makes the scripts more complex.
- **Refuse `local` and `testing` on a server**: rejected. A developer can run `deploy/install.sh` on a local or test machine on purpose.
- **Run the demo seeders in testing too**: rejected. Tests that seed `DatabaseSeeder` got the demo data. Demo seeders often use Faker and make many rows, so the tests got slower and could depend on random data. An app built from the kit already skipped its demo data in testing.
- **A config list of environments that skip the demo seeders**: rejected. `testing` is the environment name of Laravel and `phpunit.xml`, and no app needs another name.
- **Block APP_DEBUG on staging at boot, as in production**: rejected. Staging sometimes needs debug mode. The scripts print a warning instead.
- **Guess `production` when `.env` has no valid APP_ENV**: rejected. A wrong guess either breaks the staging seed or puts dev tools on production. The scripts stop with a message.

## Consequences

- A server that is not production has Debugbar, Boost, Pail, Pest and the other dev tools. With APP_DEBUG on, error pages show stack traces and request data, and Debugbar shows queries and session data, to every visitor. Set `DEBUGBAR_ENABLED=false` to keep the error pages without Debugbar.
- A `.env` copied from `.env.example` and not edited has APP_ENV=local and APP_DEBUG=true. The install then adds the dev dependencies and runs the demo seeders, and it prints the warning at the end.
- Both scripts stop when `.env` has no valid APP_ENV, or when the shell exports an APP_ENV that differs from `.env`. Before this, `deploy/update.sh` ran with `--no-dev` in these cases.
- The first `deploy/update.sh` run that pulls `deploy/env.sh` still runs the old script, with `--no-dev`. A staging server gets the dev dependencies on the next update.
- A server with APP_ENV=testing gets the dev dependencies but no demo data. A shared QA or demo server uses `staging`.
- A demo seeder added after the install does not run by itself. Run it by hand with `php artisan db:seed --class=` and the class name.
- A change of APP_ENV from a test value to `production` makes the next update remove the dev dependencies.
