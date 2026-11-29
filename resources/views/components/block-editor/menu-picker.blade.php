@props(['field', 'path', 'value' => null])

@php
    use App\Entries\Menu;
    use App\Facades\EntryType;
    use Illuminate\Support\Facades\Gate;

    $menus = $field->getOptions();
    $canManage = Gate::allows(EntryType::get(Menu::$type)['can']);
@endphp

<div class="flex flex-col gap-3">
    <x-schema.select :$field :$path :$value />

    @if ($canManage && filled($value) && array_key_exists($value, $menus))
        <x-ui.button :href="Menu::named($value)->editUrl()" variant="outline" size="sm" target="_blank">
            <x-lucide-pencil />
            {{ __('Edit menu') }}
        </x-ui.button>
    @elseif ($canManage && empty($menus))
        <x-ui.button :href="route('dashboard.entries.create', Menu::$type)" variant="outline" size="sm" target="_blank">
            <x-lucide-plus />
            {{ __('Add menu') }}
        </x-ui.button>
    @endif
</div>
