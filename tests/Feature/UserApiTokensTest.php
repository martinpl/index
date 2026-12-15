<?php

use App\Models\ApiToken;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['users.manage']));
});

test('users without the ability cannot manage API tokens', function () {
    $user = User::factory()->create();

    actingAs(User::factory()->create());

    Livewire::test('pages::dashboard.user-api-tokens', ['user' => $user])->assertForbidden();
});

test('creates an API token of the user, showing it once', function () {
    $user = User::factory()->create();

    $component = Livewire::test('pages::dashboard.user-api-tokens', ['user' => $user])
        ->call('createToken')
        ->assertHasErrors(['tokenName' => 'required'])
        ->set('tokenName', 'Deploy script')
        ->call('createToken')
        ->assertHasNoErrors()
        ->assertSet('tokenName', '')
        ->assertDispatched('toast', title: 'Token created.')
        ->assertSee('Deploy script');

    $token = $component->get('plainTextToken');

    expect(ApiToken::findToken($token)->tokenable->is($user))->toBeTrue();

    Livewire::test('pages::dashboard.user-api-tokens', ['user' => $user])
        ->assertSet('plainTextToken', null)
        ->assertDontSee($token);
});

test('revokes an API token of the user, and not those of other users', function () {
    $user = User::factory()->create();
    $token = $user->createToken('Deploy script')->accessToken;
    $otherToken = User::factory()->create()->createToken('Other app')->accessToken;

    Livewire::test('pages::dashboard.user-api-tokens', ['user' => $user])
        ->call('revokeToken', $otherToken->id)
        ->call('revokeToken', $token->id)
        ->assertDispatched('toast', title: 'Token revoked.')
        ->assertDontSee('Deploy script');

    expect(ApiToken::find($token->id))->toBeNull()
        ->and(ApiToken::find($otherToken->id))->not->toBeNull();
});

test('does not change which user the tokens belong to', function () {
    $user = User::factory()->create();

    Livewire::test('pages::dashboard.user-api-tokens', ['user' => $user])->set('user', User::factory()->create());
})->throws(CannotUpdateLockedPropertyException::class);
