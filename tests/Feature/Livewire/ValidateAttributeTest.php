<?php

declare(strict_types=1);

use Livewire\Features\SupportValidation\BaseValidate;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

test('no class in app/Livewire uses the Validate attribute or its old name Rule', function (): void {
    $classes = collect(iterator_to_array(Finder::create()->files()->in(app_path('Livewire'))->name('*.php')))
        ->map(fn (SplFileInfo $file): string => 'App\\Livewire\\'.str($file->getRelativePathname())->replace(['/', '.php'], ['\\', ''])->value())
        ->values();

    $offending = $classes->filter(function (string $class): bool {
        $reflection = new ReflectionClass($class);

        return collect([$reflection, ...$reflection->getProperties(), ...$reflection->getMethods()])
            ->contains(fn (ReflectionClass|ReflectionProperty|ReflectionMethod $member): bool => $member->getAttributes(BaseValidate::class, ReflectionAttribute::IS_INSTANCEOF) !== []);
    });

    expect($classes)->not->toBeEmpty()
        ->and($offending->values()->all())->toBe([], 'These classes use #[Validate] or #[Rule]. Put the rules in rules() or in the validate() call.');
});
