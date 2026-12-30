<section {{ $attributes->merge(['id' => 'comments']) }}>
    <h2>{{ trans_choice(':count comment|:count comments', $comments->count()) }}</h2>

    @if ($comments->isNotEmpty())
        <ol>
            @foreach ($comments as $comment)
                <li id="comment-{{ $comment->id }}" wire:key="comment-{{ $comment->id }}">
                    <article>
                        <header>
                            <strong>{{ $comment->name }}</strong>
                            <time datetime="{{ $comment->date->toIso8601String() }}">{{ $comment->date->toDateTimeFormat() }}</time>
                        </header>
                        <p>{!! nl2br(e($comment->content)) !!}</p>
                    </article>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($isOpen)
        <form wire:submit="post">
            <h3>{{ __('Leave a comment') }}</h3>

            @if ($status)
                <p role="status">{{ $status }}</p>
            @endif

            @auth
                <p>{{ __('Commenting as :name.', ['name' => auth()->user()->name]) }}</p>
            @else
                <p>
                    <label for="comment-name">{{ __('Name') }}</label>
                    <input
                        id="comment-name"
                        type="text"
                        name="name"
                        wire:model="name"
                        maxlength="255"
                        required
                        autocomplete="name"
                    />
                    @error('name')
                        <span role="alert">{{ $message }}</span>
                    @enderror
                </p>
                <p>
                    <label for="comment-email">{{ __('Email') }}</label>
                    <input
                        id="comment-email"
                        type="email"
                        name="email"
                        wire:model="email"
                        maxlength="255"
                        required
                        autocomplete="email"
                    />
                    @error('email')
                        <span role="alert">{{ $message }}</span>
                    @enderror
                </p>
            @endauth

            {{-- Left empty by people, who do not see it, while bots fill it in. --}}
            <p hidden aria-hidden="true">
                <label for="comment-website">{{ __('Website') }}</label>
                <input
                    id="comment-website"
                    type="text"
                    name="website"
                    wire:model="website"
                    tabindex="-1"
                    autocomplete="off"
                />
            </p>

            <p>
                <label for="comment-text">{{ __('Comment') }}</label>
                <textarea id="comment-text" name="text" wire:model="text" rows="5" maxlength="5000" required></textarea>
                @error('text')
                    <span role="alert">{{ $message }}</span>
                @enderror
            </p>

            <button type="submit" wire:loading.attr="disabled">{{ __('Post comment') }}</button>
        </form>
    @else
        <p>{{ __('Comments are closed.') }}</p>
    @endif
</section>
