<?php

declare(strict_types=1);

use App\Http\Enums\Area;
use Illuminate\Routing\Router;

dataset('pages', [
    'a guest page' => ['home', Area::Guest],
    'an app page' => ['settings', Area::App],
    'an internal page' => ['internal.dashboard', Area::Internal],
    'a system page' => ['system.dashboard', Area::System],
]);

test('a request is in the area of its route', function (string $route, Area $area): void {
    request()->setRouteResolver(fn () => resolve(Router::class)->getRoutes()->getByName($route));

    expect(Area::current())->toBe($area);
})->with('pages');

test('a Livewire update is in the area of the page that sent it', function (string $route, Area $area): void {
    $path = resolve(Router::class)->getRoutes()->getByName($route)?->uri();
    request()->headers->set('X-Livewire', '1');
    request()->merge(['components' => [['snapshot' => json_encode(['memo' => ['path' => $path, 'method' => 'GET']])]]]);

    expect(Area::current())->toBe($area);
})->with('pages');

test('a Livewire update from a page without a route is in the guest area', function (): void {
    request()->headers->set('X-Livewire', '1');
    request()->merge(['components' => [['snapshot' => json_encode(['memo' => ['path' => 'no/such/page', 'method' => 'GET']])]]]);

    expect(Area::current())->toBe(Area::Guest);
});

test('an area gives the name that a route has in that area', function (Area $area, string $name): void {
    expect($area->route('settings'))->toBe($name);
})->with([
    'the guest area' => [Area::Guest, 'settings'],
    'the app area' => [Area::App, 'settings'],
    'the internal area' => [Area::Internal, 'internal.settings'],
    'the system area' => [Area::System, 'system.settings'],
]);

test('each area has the route of its home page, and the app area takes it from the config', function (Area $area, string $route): void {
    config(['system.app_home_route' => 'settings']);

    expect($area->homeRoute())->toBe($route);
})->with([
    'the guest area' => [Area::Guest, 'home'],
    'the app area' => [Area::App, 'settings'],
    'the internal area' => [Area::Internal, 'internal.dashboard'],
    'the system area' => [Area::System, 'system.dashboard'],
]);
