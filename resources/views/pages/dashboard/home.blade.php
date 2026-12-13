<x-layouts::app :title="__('Dashboard')">
    @can('health.manage')
        <livewire:health.status :lazy="\App\Facades\SiteHealth::hasAsyncChecks()" />
    @endcan
</x-layouts::app>
