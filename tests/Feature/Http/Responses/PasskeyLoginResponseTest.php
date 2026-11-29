<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Http\Enums\Area;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;

beforeEach(function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);
});

test('a passkey login sends the browser to the highest area the user can open', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'system.access');
    $this->actingAs($user);
    $request = Request::create(route('passkey.login'), 'POST', server: ['HTTP_ACCEPT' => 'application/json']);

    $response = TestResponse::fromBaseResponse(resolve(PasskeyLoginResponse::class)->toResponse($request));

    $response->assertOk()->assertExactJson(['redirect' => route(Area::System->homeRoute())]);
});
