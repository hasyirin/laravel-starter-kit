<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

test('each form with a secret field sends it by POST', function (): void {
    $form = '/<(form|x-card\.group)(?=[\s>])((?:"[^"]*"|\'[^\']*\'|[^\'">])*)>(.*?)<\/\1>/s';
    $secretField = '/<x-input\.password\b|<flux:otp\b|\btype=["\']password["\']|(?:wire:model|x-model)[\w.:-]*=["\'][^"\']*(?:password|token|secret|recovery_code)/i';

    $secretForms = collect(iterator_to_array(Finder::create()->files()->in(resource_path('views'))->name('*.blade.php'), false))
        ->flatMap(function (SplFileInfo $view) use ($form, $secretField): array {
            preg_match_all($form, $view->getContents(), $matches, PREG_SET_ORDER);

            return collect($matches)
                ->filter(fn (array $match): bool => $match[1] === 'form' || preg_match('/(?:^|\s)form(?=\s|$)/', $match[2]) === 1)
                ->filter(fn (array $match): bool => preg_match($secretField, $match[3]) === 1)
                ->map(fn (array $match): array => ['view' => $view->getRelativePathname(), 'post' => preg_match('/\bmethod=["\']post["\']/i', $match[2]) === 1])
                ->all();
        });
    $views = $secretForms->where('post', false)->pluck('view')->unique()->sort()->values()->all();

    expect($secretForms->pluck('view'))->toContain('livewire/auth/partials/confirm-identity/password.blade.php')
        ->and($views)->toBeEmpty('These views have a form with a secret field and no method="POST": '.implode(', ', $views));
});
