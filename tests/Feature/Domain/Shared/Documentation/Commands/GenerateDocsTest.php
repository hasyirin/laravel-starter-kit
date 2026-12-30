<?php

declare(strict_types=1);

use App\Domain\Shared\Documentation\Contracts\Section;
use App\Domain\Shared\Documentation\Sections\PermissionMatrix;
use App\Domain\Shared\Permission\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\QueueFake;
use Tests\Fixtures\Seeders\RecordingSeeder;

beforeEach(function (): void {
    $this->docs = sys_get_temp_dir().'/docs-'.Str::random(8);
    File::ensureDirectoryExists($this->docs);
});

afterEach(function (): void {
    File::deleteDirectory($this->docs);
});

test('it fills the generated sections from the code, and the check passes after that', function (): void {
    config(['system.roles.system-admin' => 'system-admin']);
    File::put("{$this->docs}/permissions.md", "# Permissions\n\n<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");
    $connection = config('database.default');

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();
    $this->artisan('docs:generate', ['--path' => $this->docs, '--check' => true])->assertSuccessful();

    expect(File::get("{$this->docs}/permissions.md"))
        ->toStartWith("# Permissions\n\n<!-- generated:permission-matrix -->\n\n| Permission ")
        ->toContain('| `internal.access` ', 'System Administrator')
        ->and(config('database.default'))->toBe($connection);
});

test('the database diagram shows a json column as json', function (): void {
    File::put("{$this->docs}/database.md", "<!-- generated:erd -->\n<!-- /generated:erd -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect(File::get("{$this->docs}/database.md"))->toContain("        json credential\n");
});

test('the check fails without writing when a generated section is out of date', function (): void {
    $stale = "<!-- generated:permission-matrix -->\nold\n<!-- /generated:permission-matrix -->\n";
    File::put("{$this->docs}/permissions.md", $stale);

    $this->artisan('docs:generate', ['--path' => $this->docs, '--check' => true])
        ->expectsOutputToContain('permissions.md is out of date. Run php artisan docs:generate')
        ->assertFailed();

    expect(File::get("{$this->docs}/permissions.md"))->toBe($stale);
});

test('it reports code names that do not exist, outside code blocks', function (): void {
    File::put("{$this->docs}/guide.md", implode("\n", [
        'Read `routes/web.php` and `routes/missing.php`.',
        '',
        '```php',
        '// `routes/ignored.php`',
        '```',
    ]));

    $this->artisan('docs:generate', ['--path' => $this->docs])
        ->expectsOutputToContain('guide.md:1 `routes/missing.php` is not a file, folder, or translation key')
        ->doesntExpectOutputToContain('routes/ignored.php')
        ->assertFailed();
});

test('it checks the code names after a marker in a code block', function (): void {
    File::put("{$this->docs}/guide.md", "```markdown\n<!-- generated:permission-matrix -->\n```\n\nRead `routes/missing.php`.\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])
        ->expectsOutputToContain('guide.md:5 `routes/missing.php` is not a file, folder, or translation key')
        ->assertFailed();
});

test('the check reports the line of a code name in the file as it is', function (): void {
    File::put("{$this->docs}/guide.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\nRead `routes/missing.php`.\n");

    $this->artisan('docs:generate', ['--path' => $this->docs, '--check' => true])
        ->expectsOutputToContain('guide.md:3 `routes/missing.php` is not a file, folder, or translation key')
        ->assertFailed();
});

test('it fails on a broken generated section', function (string $contents, string $message): void {
    File::put("{$this->docs}/guide.md", $contents);

    expect(fn () => $this->artisan('docs:generate', ['--path' => $this->docs])->run())->toThrow(InvalidArgumentException::class, $message);
})->with([
    'an unknown section' => ["<!-- generated:unknown -->\n<!-- /generated:unknown -->\n", 'There is no docs section named [unknown].'],
    'a missing closing marker' => ["<!-- generated:permission-matrix -->\n", 'A generated section has no matching closing marker.'],
]);

test('it leaves markers in code blocks alone', function (string $contents): void {
    File::put("{$this->docs}/guide.md", $contents);

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect(File::get("{$this->docs}/guide.md"))->toBe($contents);
})->with([
    'a section' => ["```markdown\n<!-- generated:unknown -->\n<!-- /generated:unknown -->\n```\n"],
    'an opening marker' => ["```markdown\n<!-- generated:permission-matrix -->\n```\n"],
]);

test('it seeds only the permissions and the roles, not the app seeders', function (): void {
    config(['system.roles.system-admin' => 'system-admin']);
    $seeder = new class extends Seeder
    {
        public bool $ran = false;

        public function run(): void
        {
            $this->ran = true;
        }
    };
    $this->app->instance(DatabaseSeeder::class, $seeder);
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect($seeder->ran)->toBeFalse()
        ->and(File::get("{$this->docs}/permissions.md"))->toContain('| `internal.access` ', 'System Administrator');
});

test('it seeds every concrete seeder that extends the role seeder, so the matrix shows its roles', function (): void {
    config(['system.roles.system-admin' => 'system-admin']);
    $this->app->useAppPath(base_path('tests/Fixtures'));
    $this->app->instance(RecordingSeeder::class, $recording = new RecordingSeeder);
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect(File::get("{$this->docs}/permissions.md"))->toContain('| Permission ', 'System Administrator', 'auditor')
        ->and($recording->seeded)->toBeEmpty();
});

test('it fakes the disks, queues, jobs, mail, and notifications during the run, and gives the real ones back after it', function (): void {
    $storage = Storage::getFacadeRoot();
    $mail = Mail::getFacadeRoot();
    $queue = Queue::getFacadeRoot();
    $bus = Bus::getFacadeRoot();
    $notification = Notification::getFacadeRoot();
    $disks = collect(config()->array('filesystems.disks'))
        ->keys()
        ->map(fn (int|string $disk): string => (string) $disk);
    $path = 'docs-'.Str::random(8).'.txt';
    $section = new class($disks->all(), $path) implements Section
    {
        /** @var array<string, bool> */
        public array $fakes = [];

        /**
         * @param  list<string>  $disks
         */
        public function __construct(private readonly array $disks, private readonly string $path) {}

        public function render(array $options): string
        {
            foreach ($this->disks as $disk) {
                Storage::disk($disk)->put($this->path, 'docs');
            }

            $this->fakes = [
                'storage' => collect($this->disks)->every(fn (string $disk): bool => str(Storage::disk($disk)->path(''))->startsWith(storage_path("framework/testing/disks/{$disk}"))),
                'mail' => Mail::isFake(),
                'queue' => Queue::isFake(),
                'bus' => Bus::isFake(),
                'notification' => Notification::isFake(),
                'roles' => Role::query()->exists(),
            ];

            return '';
        }
    };
    $this->app->instance(PermissionMatrix::class, $section);
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    $localDisks = $disks
        ->filter(fn (string $disk): bool => config("filesystems.disks.{$disk}.driver") === 'local')
        ->values();

    expect($section->fakes)->toBe(['storage' => true, 'mail' => true, 'queue' => true, 'bus' => true, 'notification' => true, 'roles' => true])
        ->and($localDisks->all())->not->toBeEmpty()
        ->and($localDisks->reject(fn (string $disk): bool => Storage::disk($disk)->missing($path))->all())->toBeEmpty()
        ->and(Storage::getFacadeRoot())->toBe($storage)
        ->and(Mail::getFacadeRoot())->toBe($mail)
        ->and(Queue::getFacadeRoot())->toBe($queue)
        ->and(Bus::getFacadeRoot())->toBe($bus)
        ->and(Notification::getFacadeRoot())->toBe($notification)
        ->and(resolve(Factory::class))->toBe($mail);
});

test('the default disk and queue connection that the run resolves are the real ones after it', function (): void {
    $section = new class implements Section
    {
        public ?Filesystem $disk = null;

        public ?QueueContract $queue = null;

        public function render(array $options): string
        {
            $this->disk = resolve(Filesystem::class);
            $this->queue = resolve(QueueContract::class);

            return '';
        }
    };
    $this->app->instance(PermissionMatrix::class, $section);
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect($section->queue)->toBeInstanceOf(QueueFake::class)
        ->and(resolve(Filesystem::class))->not->toBe($section->disk)
        ->and(resolve(Filesystem::class)->path(''))->not->toContain('framework/testing')
        ->and(resolve(QueueContract::class))->not->toBeInstanceOf(QueueFake::class);
});

test('a run that fails gives the real disks, queues, and mail back', function (): void {
    $storage = Storage::getFacadeRoot();
    $mail = Mail::getFacadeRoot();
    $queue = Queue::getFacadeRoot();
    File::put("{$this->docs}/guide.md", "<!-- generated:unknown -->\n<!-- /generated:unknown -->\n");

    expect(fn () => $this->artisan('docs:generate', ['--path' => $this->docs])->run())->toThrow(InvalidArgumentException::class)
        ->and(Storage::getFacadeRoot())->toBe($storage)
        ->and(Mail::getFacadeRoot())->toBe($mail)
        ->and(Queue::getFacadeRoot())->toBe($queue)
        ->and(Mail::isFake())->toBeFalse()
        ->and(Queue::isFake())->toBeFalse()
        ->and(Bus::isFake())->toBeFalse()
        ->and(Notification::isFake())->toBeFalse();
});

test('the docs match the code with every feature off', function (): void {
    $app = require base_path('bootstrap/app.php');
    $app->afterBootstrapping(LoadConfiguration::class, fn (Application $app) => $app->make(Repository::class)->set('system.features', []));
    $app->make(Kernel::class)->bootstrap();
    $this->app = $app;
    $this->restoreInMemoryDatabase();

    expect(Route::has('password.sms'))->toBeFalse();

    $this->artisan('docs:generate', ['--check' => true])->assertSuccessful();
});

test('a section renders in the language that its marker names, and the marker keeps the language', function (): void {
    config([
        'system.docs.languages' => ['en', 'ms'],
        'system.roles.system-admin' => 'system-admin',
        'system.permissions.bypass-authorization' => 'bypass-authorization',
    ]);
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix language=\"ms\" -->\n<!-- /generated:permission-matrix -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect(File::get("{$this->docs}/permissions.md"))
        ->toStartWith("<!-- generated:permission-matrix language=\"ms\" -->\n\n| Akses ")
        ->toContain('Peranan dengan `bypass-authorization` melepasi setiap semakan.');
});

test('a section that names no language renders in the main docs language', function (): void {
    config(['system.docs.languages' => ['ms', 'en'], 'system.roles.system-admin' => 'system-admin']);
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect(File::get("{$this->docs}/permissions.md"))->toContain('| Akses ', '| Label ');
});

test('a section that names no language does not follow the language of the app', function (): void {
    config([
        'system.docs.languages' => ['en'],
        'system.roles.system-admin' => 'system-admin',
        'system.permissions.bypass-authorization' => 'bypass-authorization',
    ]);
    app()->setLocale('ms');
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect(File::get("{$this->docs}/permissions.md"))->toContain('| Permission ', 'A role with `bypass-authorization` passes every check.')
        ->and(app()->getLocale())->toBe('ms');
});

test('a section in a language outside the docs languages fails', function (string $section): void {
    config(['system.docs.languages' => ['en']]);
    File::put("{$this->docs}/guide.md", "<!-- generated:{$section} language=\"ms\" -->\n<!-- /generated:{$section} -->\n");

    expect(fn () => $this->artisan('docs:generate', ['--path' => $this->docs])->run())
        ->toThrow(InvalidArgumentException::class, 'The docs language [ms] is not in system.docs.languages.');
})->with(['permission-matrix', 'erd']);

test('the database diagram and the test rules are the same in each docs language', function (string $section, string $attributes): void {
    config(['system.docs.languages' => ['en', 'ms']]);
    File::put("{$this->docs}/main.md", "<!-- generated:{$section}{$attributes} -->\n<!-- /generated:{$section} -->\n");
    File::put("{$this->docs}/malay.md", "<!-- generated:{$section}{$attributes} language=\"ms\" -->\n<!-- /generated:{$section} -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect(str_replace(' language="ms"', '', File::get("{$this->docs}/malay.md")))->toBe(File::get("{$this->docs}/main.md"));
})->with([
    'erd' => ['erd', ''],
    'test-rules' => ['test-rules', ' path="tests/Feature/Domain/Shared/Documentation/Support"'],
]);

test('an empty list of docs languages makes a section fail', function (): void {
    config(['system.docs.languages' => []]);
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");

    expect(fn () => $this->artisan('docs:generate', ['--path' => $this->docs])->run())
        ->toThrow(InvalidArgumentException::class, 'The docs need at least one language in system.docs.languages.');
});

test('the language of the app comes back after a run and after a section that fails', function (): void {
    config(['system.docs.languages' => ['ms']]);
    app()->setLocale('en');
    File::put("{$this->docs}/permissions.md", "<!-- generated:permission-matrix -->\n<!-- /generated:permission-matrix -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    expect(app()->getLocale())->toBe('en');

    File::put("{$this->docs}/workflow.md", "<!-- generated:transitions -->\n<!-- /generated:transitions -->\n");

    expect(fn () => $this->artisan('docs:generate', ['--path' => $this->docs])->run())->toThrow(InvalidArgumentException::class, 'A state section needs a model')
        ->and(app()->getLocale())->toBe('en');
});

test('with one docs language a file in a language folder is not compared, and the run writes nothing', function (): void {
    config(['system.docs.languages' => ['en']]);
    File::ensureDirectoryExists("{$this->docs}/modules/ms");
    File::put("{$this->docs}/modules/permission.md", "# Permissions\n\n## Rules\n");
    File::put("{$this->docs}/modules/ms/permission.md", "# Kebenaran\n\n### Peraturan\n\nLihat [Surat](missing.md).\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();
    $this->artisan('docs:generate', ['--path' => $this->docs, '--check' => true])->assertSuccessful();

    expect(File::get("{$this->docs}/modules/permission.md"))->toBe("# Permissions\n\n## Rules\n")
        ->and(File::get("{$this->docs}/modules/ms/permission.md"))->toBe("# Kebenaran\n\n### Peraturan\n\nLihat [Surat](missing.md).\n");
});

test('the languages section links the versions of a module doc, and the check passes after a run', function (): void {
    config(['system.docs.languages' => ['en', 'ms'], 'system.languages' => ['en' => 'English', 'ms' => 'Bahasa Melayu']]);
    File::ensureDirectoryExists("{$this->docs}/modules/ms");
    File::put("{$this->docs}/modules/permission.md", "# Permissions\n\n<!-- generated:languages -->\n<!-- /generated:languages -->\n\n## Rules\n");
    File::put("{$this->docs}/modules/ms/permission.md", "# Kebenaran\n\n<!-- generated:languages language=\"ms\" -->\n<!-- /generated:languages -->\n\n## Peraturan\n");
    File::put("{$this->docs}/modules/letters.md", "# Letters\n\n<!-- generated:languages -->\n<!-- /generated:languages -->\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])->assertSuccessful();

    $written = collect(['permission.md', 'ms/permission.md', 'letters.md'])->mapWithKeys(fn (string $file): array => [$file => File::get("{$this->docs}/modules/{$file}")]);

    $this->artisan('docs:generate', ['--path' => $this->docs, '--check' => true])->assertSuccessful();
    $this->artisan('docs:generate', ['--path' => $this->docs])->doesntExpectOutputToContain('Updated')->assertSuccessful();

    expect($written->all())->toBe([
        'permission.md' => "# Permissions\n\n<!-- generated:languages -->\n\n**English** | [Bahasa Melayu](ms/permission.md)\n\n<!-- /generated:languages -->\n\n## Rules\n",
        'ms/permission.md' => "# Kebenaran\n\n<!-- generated:languages language=\"ms\" -->\n\n[English](../permission.md) | **Bahasa Melayu**\n\n<!-- /generated:languages -->\n\n## Peraturan\n",
        'letters.md' => "# Letters\n\n<!-- generated:languages -->\n\n\n\n<!-- /generated:languages -->\n",
    ]);
});

test('a translation that does not match its main file fails the run and the check, with one hint', function (bool $check): void {
    config(['system.docs.languages' => ['en', 'ms']]);
    File::ensureDirectoryExists("{$this->docs}/modules/ms");
    File::put("{$this->docs}/modules/permission.md", "# Permissions\n\n<!-- generated:languages -->\n\n**English** | [Bahasa Melayu](ms/permission.md)\n\n<!-- /generated:languages -->\n\n## Rules\n");
    File::put("{$this->docs}/modules/ms/permission.md", "# Kebenaran\n\n<!-- generated:languages language=\"ms\" -->\n\n[English](../permission.md) | **Bahasa Melayu**\n\n<!-- /generated:languages -->\n\n### Peraturan\n");

    $this->artisan('docs:generate', ['--path' => $this->docs, '--check' => $check])
        ->expectsOutputToContain("{$this->docs}/modules/ms/permission.md:9 has a level 3 heading where {$this->docs}/modules/permission.md:9 has a level 2 heading")
        ->expectsOutputToContain('Make each translation match its main file. The main file is the source of truth.')
        ->assertFailed();
})->with(['a run' => false, 'the check' => true]);

test('a translation problem that is not a difference from the main file fails without the hint', function (): void {
    config(['system.docs.languages' => ['en', 'ms']]);
    File::ensureDirectoryExists("{$this->docs}/modules/ms");
    File::put("{$this->docs}/modules/ms/orphan.md", "# Yatim\n\nLihat [Surat](letters.md).\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])
        ->expectsOutputToContain("{$this->docs}/modules/ms/orphan.md is a translation of {$this->docs}/modules/orphan.md, which does not exist")
        ->expectsOutputToContain("{$this->docs}/modules/ms/orphan.md:3 links to [letters.md], which is not a file")
        ->doesntExpectOutputToContain('Make each translation match its main file.')
        ->assertFailed();
});

test('a normal run reports the line of a translation problem in the text that it wrote', function (): void {
    config(['system.docs.languages' => ['en', 'ms']]);
    File::ensureDirectoryExists("{$this->docs}/modules/ms");
    File::put("{$this->docs}/modules/permission.md", "# Permissions\n\n<!-- generated:languages -->\n\n**English** | [Bahasa Melayu](ms/permission.md)\n\n<!-- /generated:languages -->\n\n## Rules\n");
    File::put("{$this->docs}/modules/ms/permission.md", "# Kebenaran\n\n<!-- generated:languages language=\"ms\" -->\n<!-- /generated:languages -->\n\n### Peraturan\n");

    $this->artisan('docs:generate', ['--path' => $this->docs])
        ->expectsOutputToContain("{$this->docs}/modules/ms/permission.md:9 has a level 3 heading where {$this->docs}/modules/permission.md:9 has a level 2 heading")
        ->assertFailed();
});
