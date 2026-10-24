<?php

use Illuminate\Support\Facades\Route;

it('does not activate local command registration or a new control route from the contract alone', function () {
    $uri = 'api/v1/sites/{site_key}/sync/local-commands';
    $routes = collect(Route::getRoutes()->getRoutes());
    expect($routes->contains(fn ($route) => $route->uri() === $uri))->toBeFalse();
});
