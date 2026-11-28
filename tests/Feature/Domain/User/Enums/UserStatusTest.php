<?php

declare(strict_types=1);

use App\Domain\User\Enums\UserStatus;

test('an active user is green and a deactivated user is red', function (UserStatus $status, string $color): void {
    expect($status->color())->toBe($color);
})->with([
    'active' => [UserStatus::Active, 'green'],
    'deactivated' => [UserStatus::Deactivated, 'red'],
]);

test('every status has a label', function (UserStatus $status): void {
    expect($status->label())->not->toStartWith('user/');
})->with(UserStatus::cases());
