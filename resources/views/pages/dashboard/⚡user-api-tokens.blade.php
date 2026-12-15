<?php

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The API tokens of a user in the user editor, which those who may manage users create, showing each once, and revoke.
 */
new class extends Component
{
    #[Locked]
    public User $user;

    /**
     * The name of the API token to create.
     */
    public string $tokenName = '';

    /**
     * The token just created, shown this once, as only its hash is stored.
     */
    public ?string $plainTextToken = null;

    public function booted(): void
    {
        abort_unless(Gate::allows('users.manage'), 403);
    }

    /**
     * The API tokens of the user, latest first.
     *
     * @return Collection<int, ApiToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        return $this->user->tokens()->latest('id')->get();
    }

    /**
     * Create an API token of the user, showing it once.
     */
    public function createToken(): void
    {
        $this->validate(['tokenName' => ['required', 'string', 'max:255']], [], ['tokenName' => __('name')]);

        $this->plainTextToken = $this->user->createToken($this->tokenName)->plainTextToken;
        $this->reset('tokenName');
        unset($this->tokens);

        $this->dispatch('toast', type: 'success', title: __('Token created.'));
    }

    public function revokeToken(int $id): void
    {
        $this->user->tokens()->whereKey($id)->delete();
        $this->reset('plainTextToken');
        unset($this->tokens);

        $this->dispatch('toast', type: 'success', title: __('Token revoked.'));
    }
};
?>

<section class="flex flex-col gap-4" aria-labelledby="api-tokens">
    <div>
        <h2 id="api-tokens" class="font-medium">{{ __('API tokens') }}</h2>
        <x-ui.typography variant="muted">
            {{ __('Tokens let apps use the API as this user, with their abilities.') }}
        </x-ui.typography>
    </div>

    @if ($plainTextToken)
        <x-ui.alert>
            <x-lucide-key-round />
            <x-ui.alert-title>{{ __('Copy the token now, it will not be shown again.') }}</x-ui.alert-title>
            <x-ui.alert-description>
                <div class="mt-2 flex w-full gap-2" x-data="{ copied: false }">
                    <x-ui.input
                        :value="$plainTextToken"
                        readonly
                        class="flex-1 font-mono"
                        x-on:focus="$el.select()"
                        :aria-label="__('Token')"
                    />
                    <x-ui.button
                        type="button"
                        variant="outline"
                        size="icon"
                        :aria-label="__('Copy token')"
                        x-on:click="navigator.clipboard.writeText({{ Js::from($plainTextToken) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                    >
                        <x-lucide-check x-show="copied" x-cloak />
                        <x-lucide-copy x-show="! copied" />
                    </x-ui.button>
                </div>
            </x-ui.alert-description>
        </x-ui.alert>
    @endif

    @if ($this->tokens->isNotEmpty())
        <div class="overflow-hidden rounded-lg border text-sm">
            @foreach ($this->tokens as $token)
                <div
                    @class(['flex items-center justify-between gap-4 p-4', 'border-b' => ! $loop->last])
                    wire:key="token-{{ $token->id }}"
                >
                    <div class="space-y-1">
                        <p class="font-medium">{{ $token->name }}</p>
                        <p class="text-muted-foreground text-xs">
                            {{ __('Created :time', ['time' => $token->created_at->diffForHumans()]) }}
                            <span class="mx-1 opacity-50">/</span>
                            {{ $token->last_used_at ? __('Last used :time', ['time' => $token->last_used_at->diffForHumans()]) : __('Never used') }}
                        </p>
                    </div>
                    <x-ui.button
                        variant="ghost"
                        size="icon-sm"
                        wire:click="revokeToken({{ $token->id }})"
                        wire:confirm="{{ __('Are you sure you want to revoke the token ":name"? Apps using it can no longer use the API.', ['name' => $token->name]) }}"
                        :aria-label="__('Revoke token')"
                        class="text-destructive hover:bg-destructive/10 hover:text-destructive"
                    >
                        <x-lucide-trash-2 />
                    </x-ui.button>
                </div>
            @endforeach
        </div>
    @endif

    <form wire:submit="createToken" class="flex flex-col gap-2">
        <x-ui.field>
            <x-ui.field-label for="token-name">{{ __('Token name') }}</x-ui.field-label>
            <div class="flex gap-2">
                <x-ui.input
                    id="token-name"
                    wire:model="tokenName"
                    class="max-w-sm"
                    :placeholder="__('e.g. Mobile app')"
                />
                <x-ui.button type="submit" variant="outline">{{ __('Create Token') }}</x-ui.button>
            </div>
            <x-ui.field-error :messages="$errors->get('tokenName')" />
        </x-ui.field>
    </form>
</section>
