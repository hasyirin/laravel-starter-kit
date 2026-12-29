<?php

declare(strict_types=1);

use App\Filament\Tables\Columns\TimestampColumn;
use Filament\Tables\Columns\TextColumn;

test('a timestamp column of the model timestamps has a label in the locale of the request', function (string $name, string $locale, string $label): void {
    $column = TimestampColumn::make($name);
    app()->setLocale($locale);

    expect($column->getLabel())->toBe($label);
})->with([
    'created_at in English' => ['created_at', 'en', 'Created'],
    'updated_at in English' => ['updated_at', 'en', 'Updated'],
    'deleted_at in English' => ['deleted_at', 'en', 'Deleted'],
    'created_at in Malay' => ['created_at', 'ms', 'Dicipta'],
    'updated_at in Malay' => ['updated_at', 'ms', 'Dikemas kini'],
    'deleted_at in Malay' => ['deleted_at', 'ms', 'Dipadam'],
]);

test('a label that the table sets wins over the label of the model timestamp', function (): void {
    expect(TimestampColumn::make('created_at')->label('Joined')->getLabel())->toBe('Joined');
});

test('a label that a text column configuration sets wins over the label of the model timestamp', function (): void {
    $column = TextColumn::configureUsing(
        fn (TextColumn $column): TextColumn => $column->label('Joined'),
        during: fn (): TimestampColumn => TimestampColumn::make('created_at'),
    );

    expect($column->getLabel())->toBe('Joined');
});

test('a timestamp column of another column keeps the label from its name', function (): void {
    app()->setLocale('ms');

    expect(TimestampColumn::make('last_used_at')->getLabel())->toBe('Last used at');
});
