<?php

declare(strict_types=1);

use App\Livewire\Components\Option;
use App\Livewire\Components\OptionGroup;

test('an option group decides which of its options are hidden when it renders', function (): void {
    $hidden = false;

    $group = OptionGroup::make('Food', [Option::make('lunch')->hidden(function () use (&$hidden): bool {
        return $hidden;
    })]);

    $hidden = true;

    expect($group->label())->toBe('Food')
        ->and($group->options())->toBeEmpty();
});
