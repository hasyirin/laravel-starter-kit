<?php

declare(strict_types=1);

use App\Domain\User\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;

test('the signed-in page needs a verified email and a verified phone', function (): void {
    $route = resolve(Router::class)->getRoutes()->match(Request::create(signedInPage()));

    expect($route->middleware())->toContain('verified', 'phone.verified')
        ->and($route->excludedMiddleware())->not->toContain('verified')
        ->and($route->excludedMiddleware())->not->toContain('phone.verified');
});

test('the signed-in page opens for a user without permissions', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(signedInPage())->assertOk();
});

test('the signed-in page uses the app layout', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(signedInPage())->assertSeeLivewire('layouts.app.navigation');
});
