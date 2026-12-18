<?php

use App\Models\Dealership;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('dealership users are redirected to their portal dashboard', function () {
    $dealership = Dealership::factory()->create();
    $user = User::factory()->forDealership($dealership)->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('portal.dashboard'));
});

test('administrators are redirected to the administration dashboard', function () {
    $user = User::factory()->admin()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('admin.dashboard'));
});
