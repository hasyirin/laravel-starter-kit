<?php

declare(strict_types=1);

use App\Livewire\Concerns\CanBeDisabled;
use Livewire\Features\SupportReactiveProps\CannotMutateReactivePropException;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Tests\Fixtures\Livewire\ArchivedLockable;
use Tests\Fixtures\Livewire\Lockable;

test('a component is enabled unless the parent disables it', function (bool $disabled): void {
    $component = Livewire::test(Lockable::class, ['disabled' => $disabled]);

    expect($component->instance()->isDisabled())->toBe($disabled);
    $component->assertViewHas('disabled', $disabled)
        ->assertSeeText($disabled ? 'Read only' : 'Editable');
})->with([
    'enabled' => [false],
    'disabled' => [true],
]);

test('the browser cannot turn off the disabled prop', function (): void {
    Livewire::test(Lockable::class, ['disabled' => true])->set('disabled', false);
})->throws(CannotMutateReactivePropException::class);

test('a component can disable itself with its own rule', function (): void {
    Livewire::test(ArchivedLockable::class)
        ->assertViewHas('disabled', true)
        ->call('save')
        ->assertForbidden();
});

test('only an enabled component runs its actions', function (bool $disabled): void {
    $component = Livewire::test(Lockable::class, ['disabled' => $disabled])->call('save');

    if ($disabled) {
        $component->assertForbidden();
    } else {
        $component->assertSet('saved', true);
    }
})->with([
    'enabled' => [false],
    'disabled' => [true],
]);

test('every component that can be disabled and has its own save() calls ensureEnabled() in it', function (): void {
    $components = collect(iterator_to_array(Finder::create()->files()->in(app_path('Livewire'))->notPath('#(^|/)Forms/#')->name('*.php')))
        ->map(fn (SplFileInfo $file): string => 'App\\Livewire\\'.str($file->getRelativePathname())->replace(['/', '.php'], ['\\', ''])->value())
        ->filter(fn (string $component): bool => in_array(CanBeDisabled::class, class_uses_recursive($component), true) && method_exists($component, 'save'))
        ->mapWithKeys(fn (string $component): array => [$component => new ReflectionMethod($component, 'save')])
        ->filter(fn (ReflectionMethod $save, string $component): bool => $save->getDeclaringClass()->getName() === $component);

    $unguarded = $components->reject(function (ReflectionMethod $save): bool {
        $body = collect(file((string) $save->getFileName()))->slice($save->getStartLine() - 1, $save->getEndLine() - $save->getStartLine() + 1)->implode('');

        return str_contains($body, '$this->ensureEnabled();');
    });

    expect($components)->not->toBeEmpty()
        ->and($unguarded->keys()->all())->toBe([], 'These components do not call ensureEnabled() in save().');
});
