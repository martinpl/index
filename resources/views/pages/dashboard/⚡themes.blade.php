<?php

use App\Actions\InstallTheme;
use App\Concerns\InstallsPackages;
use App\Facades\Theme;
use App\Listing\Action;
use App\Listing\Column;
use App\Listing\Listing;
use App\Listing\WithListing;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Component;

new class extends Component
{
    use InstallsPackages;
    use WithListing;

    public function boot(): void
    {
        abort_unless(Gate::allows('themes.manage'), 403);
    }

    protected function installPackage(string $source): string
    {
        return Theme::manifest(Theme::path(app(InstallTheme::class)($source)))['name'];
    }

    /**
     * @return Collection<string, array{slug: string, name: string, version: string|null, description: string|null, status: string}>
     */
    protected function records(): Collection
    {
        return Theme::list();
    }

    /**
     * @return list<Column>
     */
    protected function columns(): array
    {
        return [
            Column::make('name')
                ->label(__('Theme'))
                ->sortable()
                ->searchable()
                ->hideable(false)
                ->image(fn (array $theme): HtmlString => new HtmlString(($screenshot = Theme::screenshot($theme['slug']))
                    ? '<img src="'.e($screenshot).'" alt="" loading="lazy" class="object-cover object-top" />'
                    : '<span class="text-muted-foreground flex items-center justify-center">'.svg('lucide-palette', 'size-1/2 max-h-12 max-w-12')->toHtml().'</span>'))
                ->states(fn (array $theme): array => [when($theme['status'] === 'active', __('Active'))]),
            Column::make('description')->label(__('Description'))->searchable(),
            Column::make('version')->label(__('Version')),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function actions(): array
    {
        return [
            Action::make('activate')
                ->label(__('Activate'))
                ->icon('lucide-power')
                ->reload()
                ->visible(fn (array $theme): bool => $theme['status'] === 'inactive')
                ->handle(fn (Collection $themes) => Theme::activate($themes->keys()->first()))
                ->successMessage(fn (Collection $themes): string => __(':theme activated.', ['theme' => $themes->first()['name']])),
            Action::make('deactivate')
                ->label(__('Deactivate'))
                ->icon('lucide-power-off')
                ->reload()
                ->confirm(__('Are you sure you want to deactivate the theme? Without an active theme the site runs headless, serving no frontend.'))
                ->visible(fn (array $theme): bool => $theme['status'] === 'active')
                ->handle(fn (Collection $themes) => Theme::deactivate($themes->keys()->first()))
                ->successMessage(fn (Collection $themes): string => __(':theme deactivated.', ['theme' => $themes->first()['name']])),
        ];
    }

    protected function configure(Listing $listing): void
    {
        $listing->defaultSort('name')->layouts(['grid', 'table']);
    }

    public function render(): View
    {
        return $this->view()->title(__('Themes'));
    }
};
?>

<x-slot:actions>
    <x-package-installer.button for="theme-installer" :open="$adding">{{ __('Add Theme') }}</x-package-installer.button>
</x-slot:actions>

<div class="flex flex-col gap-8">
    <x-package-installer.panel id="theme-installer" :open="$adding" />
    <x-listing :$listing />
</div>
