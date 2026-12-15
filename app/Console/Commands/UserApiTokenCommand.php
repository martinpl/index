<?php

namespace App\Console\Commands;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('user:api-token
    {action : The action to perform (create, list or revoke)}
    {user : The ID of the user}
    {token? : The name of the token to create, or the ID of the token to revoke}')]
#[Description('Manages the API tokens of a user')]
class UserApiTokenCommand extends Command
{
    public function handle(): int
    {
        $action = $this->argument('action');
        if (! in_array($action, ['create', 'list', 'revoke'])) {
            $this->error("Action [$action] is not supported.");

            return self::FAILURE;
        }

        $userId = $this->argument('user');
        $user = User::find($userId);
        if (! $user) {
            $this->error("User [$userId] does not exist.");

            return self::FAILURE;
        }

        if ($action === 'list') {
            return $this->list($user);
        }

        $token = $this->argument('token');
        if ($token === null) {
            $this->error($action === 'create' ? 'No token name given.' : 'No token ID given.');

            return self::FAILURE;
        }

        return $action === 'create' ? $this->create($user, $token) : $this->revoke($user, $token);
    }

    private function list(User $user): int
    {
        $tokens = $user->tokens()->orderBy('id')->get();
        if ($tokens->isEmpty()) {
            $this->info('No tokens found.');

            return self::SUCCESS;
        }

        $this->table(['id', 'name', 'last used', 'created'], $tokens
            ->map(fn (ApiToken $token): array => [$token->id, $token->name, $token->last_used_at ?? 'never', $token->created_at]));

        return self::SUCCESS;
    }

    /**
     * Create the token, showing it this once, as only its hash is stored.
     */
    private function create(User $user, string $name): int
    {
        $token = $user->createToken($name);

        $this->info("Created token [{$token->accessToken->id}] of user [$user->id]. Copy it now, it will not be shown again:");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }

    private function revoke(User $user, string $tokenId): int
    {
        if (! $user->tokens()->whereKey($tokenId)->delete()) {
            $this->error("Token [$tokenId] of user [$user->id] does not exist.");

            return self::FAILURE;
        }

        $this->info("Revoked token [$tokenId] of user [$user->id].");

        return self::SUCCESS;
    }
}
