<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Commands;

use App\Domain\Shared\Documentation\Contracts\Section;
use App\Domain\Shared\Documentation\Support\DocsLanguages;
use App\Domain\Shared\Documentation\Support\Document;
use App\Domain\Shared\Documentation\Support\ReferenceChecker;
use App\Domain\Shared\Documentation\Support\Translations;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\Shared\Permission\Seeders\RoleSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use InvalidArgumentException;
use ReflectionClass;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

#[Description('Fill the generated sections of the docs from the code, and check the code names in the docs')]
#[Signature('docs:generate
        {--check : Write nothing, and fail when a generated section is out of date or a doc names code that does not exist}
        {--path=docs : The folder with the docs, relative to the project root}')]
class GenerateDocs extends Command
{
    use Localizable;

    private const array FAKED_SINGLETONS = ['filesystem.disk', 'filesystem.cloud', 'queue.connection'];

    public function handle(): int
    {
        $connection = config()->string('database.default');
        $store = config()->string('cache.default');
        $roots = collect([
            Storage::class => Storage::getFacadeRoot(),
            Queue::class => Queue::getFacadeRoot(),
            Bus::class => Bus::getFacadeRoot(),
            Mail::class => Mail::getFacadeRoot(),
            Notification::class => Notification::getFacadeRoot(),
        ]);

        try {
            $this->useFakes();
            $this->useDatabase();

            return $this->generate();
        } finally {
            $roots->each(fn (mixed $root, string $facade) => $facade::swap($root));
            $this->forgetFakedSingletons();
            config(['database.default' => $connection, 'cache.default' => $store]);
            resolve(PermissionRegistrar::class)->initializeCache();
            DB::purge('docs');
        }
    }

    private function useFakes(): void
    {
        Storage::swap(new FilesystemManager(app()));

        collect(config()->array('filesystems.disks'))
            ->keys()
            ->each(fn (int|string $disk) => Storage::fake((string) $disk));

        Queue::fake();
        Bus::fake();
        Mail::fake();
        Notification::fake();

        $this->forgetFakedSingletons();
    }

    private function forgetFakedSingletons(): void
    {
        collect(self::FAKED_SINGLETONS)->each(fn (string $name) => app()->forgetInstance($name));
    }

    private function useDatabase(): void
    {
        config([
            'database.connections.docs' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
                'use_native_json' => true,
                'use_native_jsonb' => true,
            ],
            'database.default' => 'docs',
            'cache.default' => 'array',
        ]);

        resolve(PermissionRegistrar::class)->initializeCache();

        $this->callSilently('migrate', ['--force' => true]);
        collect([PermissionSeeder::class, RoleSeeder::class])
            ->merge($this->roleSeeders())
            ->each(fn (string $seeder) => $this->callSilently('db:seed', ['--class' => $seeder, '--force' => true]));
    }

    /**
     * @return Collection<int, class-string<RoleSeeder>>
     */
    private function roleSeeders(): Collection
    {
        $finder = Finder::create()
            ->files()
            ->in(app_path())
            ->path('#(^|/)Seeders/#')
            ->name('*.php');

        if (is_dir(database_path('seeders'))) {
            $finder->append(
                Finder::create()
                    ->files()
                    ->in(database_path('seeders'))
                    ->name('*.php'),
            );
        }

        $files = collect(iterator_to_array($finder, false));

        return $files
            ->map(fn (SplFileInfo $file): string => str($file->getPathname())
                ->after(base_path().'/')
                ->beforeLast('.php')
                ->explode('/')
                ->map(fn (string $part): string => ucfirst($part))
                ->implode('\\'))
            ->filter(fn (string $class): bool => is_subclass_of($class, RoleSeeder::class) && ! new ReflectionClass($class)->isAbstract())
            ->sort()
            ->values();
    }

    private function generate(): int
    {
        $folder = (string) $this->option('path');
        $root = str_starts_with($folder, '/') ? $folder : base_path($folder);
        $checker = new ReferenceChecker;
        $translations = new Translations($root, $folder);
        $stale = [];
        $broken = [];

        foreach (Finder::create()->files()->in($root)->name('*.md')->sortByName() as $file) {
            $path = "{$folder}/{$file->getRelativePathname()}";
            $contents = $file->getContents();
            $generated = new Document($contents)->render(fn (string $name, array $options): string => $this->renderSection($name, $options, $translations, $file->getRelativePathname()));

            if ($generated !== $contents && $this->option('check')) {
                $stale[] = "{$path} is out of date. Run php artisan docs:generate";
            } elseif ($generated !== $contents) {
                file_put_contents($file->getPathname(), $generated);
                $this->components->info("Updated {$path}.");
            }

            foreach (new Document($this->option('check') ? $contents : $generated)->references() as ['line' => $line, 'reference' => $reference]) {
                $problem = $checker->problem($reference);

                if ($problem !== null) {
                    $broken[] = "{$path}:{$line} `{$reference}` {$problem}";
                }
            }
        }

        $translationFindings = $translations->findings();
        $translationProblems = $translationFindings->map(fn (array $finding): string => $finding['problem'])->all();

        if ($stale !== [] || $broken !== [] || $translationProblems !== []) {
            $this->components->error('The docs do not match the code.');
            $this->components->bulletList([...$stale, ...$broken, ...$translationProblems]);

            if ($broken !== []) {
                $this->components->info('Fix each name in backticks, or remove the backticks if it is not a code name.');
            }

            if ($translationFindings->contains('drift', true)) {
                $this->components->info('Make each translation match its main file. The main file is the source of truth.');
            }

            return self::FAILURE;
        }

        $this->components->info('The docs match the code.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $options
     */
    private function renderSection(string $name, array $options, Translations $translations, string $path): string
    {
        $language = $options[DocsLanguages::ATTRIBUTE] ?? DocsLanguages::main();

        throw_if(DocsLanguages::all()->doesntContain($language), InvalidArgumentException::class, "The docs language [{$language}] is not in system.docs.languages.");

        if ($name === Translations::SECTION) {
            return $translations->links($path);
        }

        return $this->withLocale($language, fn (): string => $this->section($name)->render($options));
    }

    private function section(string $name): Section
    {
        $class = 'App\\Domain\\Shared\\Documentation\\Sections\\'.str($name)->studly();
        $section = class_exists($class) ? resolve($class) : null;

        if ($section instanceof Section) {
            return $section;
        }

        throw new InvalidArgumentException("There is no docs section named [{$name}].");
    }
}
