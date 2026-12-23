<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * @return Collection<int, string>
 */
function jobsNamedInActionCode(string $code): Collection
{
    $imports = str($code)->matchAll('/^use\s+([^;]+);/m')->flatMap(function (string $import): array {
        if (! str_contains($import, '{')) {
            return [$import];
        }

        [$prefix, $group] = explode('{', rtrim($import, '}'), 2);

        return collect(explode(',', $group))
            ->map(fn (string $name): string => trim($name))
            ->filter()
            ->map(fn (string $name): string => $prefix.$name)
            ->all();
    });

    $fullNames = str($code)->matchAll('/App\\\\Domain\\\\[\w\\\\]*\\\\Jobs\\\\[\w\\\\]*\w/');

    return $imports->merge($fullNames)
        ->map(fn (string $name): string => str($name)->before(' as ')->trim()->ltrim('\\')->value())
        ->filter(fn (string $name): bool => str_contains($name, '\\Jobs\\'))
        ->unique()
        ->values();
}

test('every queued notification waits for the outer commit', function (): void {
    $notifications = collect(iterator_to_array(Finder::create()->files()->in(app_path('Domain'))->name('*.php')))
        ->map(fn (SplFileInfo $file): string => 'App\\Domain\\'.str($file->getRelativePathname())->replace(['/', '.php'], ['\\', ''])->value())
        ->filter(fn (string $class): bool => class_exists($class) && is_subclass_of($class, Notification::class) && is_subclass_of($class, ShouldQueue::class));

    $immediate = $notifications->reject(fn (string $notification): bool => is_subclass_of($notification, ShouldQueueAfterCommit::class));

    expect($notifications)->not->toBeEmpty()
        ->and($immediate->values()->all())->toBe([], 'These queued notifications do not implement ShouldQueueAfterCommit.');
});

test('every queued job that an action dispatches waits for the outer commit', function (): void {
    $jobs = collect(iterator_to_array(Finder::create()->files()->in(app_path('Domain'))->path('#(^|/)Actions/#')->name('*.php')))
        ->flatMap(fn (SplFileInfo $file): Collection => jobsNamedInActionCode($file->getContents()))
        ->unique()
        ->values();

    $unknown = $jobs->reject(fn (string $job): bool => class_exists($job));
    $immediate = $jobs->filter(fn (string $job): bool => is_subclass_of($job, ShouldQueue::class) && ! is_subclass_of($job, ShouldQueueAfterCommit::class));

    expect($jobs)->not->toBeEmpty()
        ->and($unknown->values()->all())->toBe([], 'Action classes name these jobs, but no such class exists.')
        ->and($immediate->values()->all())->toBe([], 'Action classes dispatch these queued jobs, which do not implement ShouldQueueAfterCommit.');
});
