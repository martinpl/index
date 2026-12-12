<x-layouts::app :title="__('Dashboard')">
    @can('health.manage')
        <livewire:health.status />
    @endcan
</x-layouts::app>
