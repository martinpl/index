<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\getJson;

test('creates a token authenticating the user in the API, shown once', function () {
    $user = User::factory()->create();

    expect(Artisan::call('user:api-token', ['action' => 'create', 'user' => $user->id, 'token' => 'Headless site']))->toBe(0);

    $token = Str::of(Artisan::output())->trim()->afterLast("\n")->toString();

    assertDatabaseHas('api_tokens', ['tokenable_id' => $user->id, 'tokenable_type' => 'user', 'name' => 'Headless site']);
    assertDatabaseMissing('api_tokens', ['token' => $token]);
    getJson(route('api.user'), ['Authorization' => "Bearer $token"])->assertOk()->assertJsonPath('data.id', $user->id);
});

test('lists the tokens of the user', function () {
    $user = User::factory()->create();
    $user->createToken('Headless site');
    User::factory()->create()->createToken('Other user');

    artisan('user:api-token', ['action' => 'list', 'user' => $user->id])
        ->expectsTable(['id', 'name', 'last used', 'created'], [[1, 'Headless site', 'never', $user->tokens()->sole()->created_at]])
        ->assertSuccessful();
});

test('revokes a token of the user', function () {
    $user = User::factory()->create();
    $token = $user->createToken('Headless site')->accessToken;
    $other = User::factory()->create()->createToken('Other user')->accessToken;

    artisan('user:api-token', ['action' => 'revoke', 'user' => $user->id, 'token' => $other->id])
        ->expectsOutput("Token [$other->id] of user [$user->id] does not exist.")
        ->assertFailed();

    artisan('user:api-token', ['action' => 'revoke', 'user' => $user->id, 'token' => $token->id])
        ->expectsOutput("Revoked token [$token->id] of user [$user->id].")
        ->assertSuccessful();

    assertDatabaseMissing('api_tokens', ['id' => $token->id]);
    assertDatabaseHas('api_tokens', ['id' => $other->id]);
});

test('fails for an unknown user, action or a missing token argument', function () {
    $user = User::factory()->create();

    artisan('user:api-token', ['action' => 'list', 'user' => 99])->expectsOutput('User [99] does not exist.')->assertFailed();
    artisan('user:api-token', ['action' => 'rotate', 'user' => $user->id])->expectsOutput('Action [rotate] is not supported.')->assertFailed();
    artisan('user:api-token', ['action' => 'create', 'user' => $user->id])->expectsOutput('No token name given.')->assertFailed();
    artisan('user:api-token', ['action' => 'revoke', 'user' => $user->id])->expectsOutput('No token ID given.')->assertFailed();
});

test('deletes the tokens of a deleted user', function () {
    $user = User::factory()->create();
    $user->createToken('Headless site');

    $user->delete();

    assertDatabaseCount('api_tokens', 0);
});
