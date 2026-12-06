<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;

beforeEach(function (): void {
    $this->seed(PermissionSeeder::class);
});

test('a user with an unverified phone number goes to the phone verification page', function (string $route): void {
    $this->skipUnlessFeature(Feature::PhoneVerification);

    $user = User::factory()->unverifiedPhone()->create();
    grantPermissions($user, 'internal.access', 'system.access');
    $this->actingAs($user);

    $this->get(route($route))->assertRedirect(route('phone-verification.notice'));
})->with(['internal.dashboard', 'system.dashboard']);

test('a user with an unverified phone number goes to the phone verification page from an app page', function (): void {
    $this->skipUnlessFeature(Feature::PhoneVerification);

    $this->actingAs(User::factory()->unverifiedPhone()->create());

    $this->get(signedInPage())->assertRedirect(route('phone-verification.notice'));
});

test('user information and preferences stay open to a user with an unverified phone number', function (string $tab): void {
    $this->actingAs(User::factory()->unverifiedPhone()->create());

    $this->get(route('settings', ['tab' => $tab]))->assertOk();
})->with(['user-information', 'preferences']);

test('a user with a verified phone number passes', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(signedInPage())->assertOk();
});

test('a holder of bypass-authorization passes without a phone number', function (): void {
    $user = User::factory()->withoutPhone()->create();
    grantPermissions($user, config()->string('system.permissions.bypass-authorization'));
    $this->actingAs($user);

    $this->get(route('system.dashboard'))->assertOk();
});

test('a holder of bypass-authorization passes without a phone number on an app page', function (): void {
    $user = User::factory()->withoutPhone()->create();
    grantPermissions($user, config()->string('system.permissions.bypass-authorization'));
    $this->actingAs($user);

    $this->get(signedInPage())->assertOk();
});

test('a json request with an unverified phone number is forbidden', function (): void {
    $this->skipUnlessFeature(Feature::PhoneVerification);

    $this->actingAs(User::factory()->unverifiedPhone()->create());

    $this->getJson(signedInPage())->assertForbidden();
});

test('the email check comes before the phone check', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);

    $this->actingAs(User::factory()->unverified()->unverifiedPhone()->create());

    $this->get(signedInPage())->assertRedirect(route('verification.notice'));
});

test('a user with an unverified phone number passes when phone verification is off', function (): void {
    $this->disableFeature(Feature::PhoneVerification, Feature::SmsPasswordReset);
    $this->actingAs(User::factory()->unverifiedPhone()->create());

    $this->get(signedInPage())->assertOk();
});
