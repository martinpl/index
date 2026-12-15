<?php

use App\Facades\Role;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

test('shows the user of the token with their roles', function () {
    Role::create('editor');
    $user = User::factory()->create(['name' => 'Jane', 'email' => 'jane@example.com']);
    $user->giveRole('editor');
    Sanctum::actingAs($user);

    getJson(route('api.user'))
        ->assertOk()
        ->assertExactJson(['data' => ['id' => $user->id, 'name' => 'Jane', 'email' => 'jane@example.com', 'roles' => ['editor']]]);
});
