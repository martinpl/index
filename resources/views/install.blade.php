<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ __('Install') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml" />
    @fonts
    <script>
        document.documentElement.classList.toggle('dark', matchMedia('(prefers-color-scheme: dark)').matches);
    </script>
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen antialiased">
    <div class="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
        <div class="flex w-full max-w-sm flex-col gap-6">
            <x-app-logo-icon class="text-foreground mx-auto size-9 fill-current" />
            <x-auth-header
                :title="__('Install your site')"
                :description="__('Name your site and create its administrator')"
            />
            <x-ui.field-error :messages="$errors->get('environment')" />
            <form method="POST" action="{{ url('/') }}" class="flex flex-col gap-6">
                @foreach ([
                    ['site_name', __('Site name'), 'text', 'off'],
                    ['name', __('Admin name'), 'text', 'name'],
                    ['email', __('Admin email'), 'email', 'email'],
                    ['password', __('Password'), 'password', 'new-password'],
                    ['password_confirmation', __('Confirm password'), 'password', 'new-password'],
                ] as [$name, $label, $type, $autocomplete])
                    <x-ui.field>
                        <x-ui.field-label :for="$name">{{ $label }}</x-ui.field-label>
                        <x-ui.input
                            :id="$name"
                            :name="$name"
                            :type="$type"
                            :value="$type === 'password' ? null : request()->string($name)"
                            :autocomplete="$autocomplete"
                            :toggle="false"
                            required
                        />
                        <x-ui.field-error :messages="$errors->get($name)" />
                    </x-ui.field>
                @endforeach
                <x-ui.button type="submit" class="w-full">{{ __('Install') }}</x-ui.button>
            </form>
        </div>
    </div>
</body>
</html>
