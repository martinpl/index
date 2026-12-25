@props(['field', 'path', 'value' => null])

@php
    use App\Entries\Layout;
    use App\Facades\EntryType;
    use Illuminate\Support\Facades\Gate;

    $value ??= Layout::DEFAULT;
    $layouts = $field->getOptions();
@endphp

@if ($layouts)
    <div class="flex flex-col gap-3">
        <x-schema.select :$field :$path :$value />

        @if (array_key_exists($value, $layouts) && Gate::allows(EntryType::get(Layout::$type)['can']))
            <x-ui.button :href="Layout::named($value)->editUrl()" variant="outline" size="sm" target="_blank">
                <x-lucide-pencil />
                {{ __('Edit layout') }}
            </x-ui.button>
        @endif
    </div>
@endif
