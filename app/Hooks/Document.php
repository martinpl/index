<?php

namespace App\Hooks;

use App\Attributes\Action;
use App\Facades\Assets;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Http\Controllers\FeedController;
use App\Models\Entry;
use Illuminate\Foundation\Vite;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

class Document
{
    /**
     * Print the title of the page, escaped, made of its own title and the site name. Its own title is the name of the
     * entry the site shows, which the routes rendering other pages, like those of plugins, set through the
     * `document.title` filter, which leaves the titles of feeds alone.
     */
    #[Action('head')]
    public function title(): void
    {
        $title = Filter::apply('document.title', Entry::current()?->name);

        echo '<title>'.e(static::titleFor($title)).'</title>';
    }

    /**
     * The title made of the given parts followed by the site name, leaving out blank ones, like the titles of pages and
     * feeds, which plugins change through the `title.parts`, `title.separator` and `title` filters.
     */
    public static function titleFor(?string ...$parts): string
    {
        $separator = Filter::apply('title.separator', ' - ');
        $parts = Filter::apply('title.parts', array_values(array_filter([...$parts, setting('site_name')], filled(...))));

        return Filter::apply('title', implode($separator, $parts));
    }

    /**
     * Print the description of the page, escaped, which is the tagline of the site unless plugins change it.
     */
    #[Action('head')]
    public function description(): void
    {
        $description = Filter::apply('description', setting('site_tagline', autoload: true));

        if (filled($description)) {
            echo '<meta name="description" content="'.e($description).'" />';
        }
    }

    /**
     * Link the RSS feeds of the entry types with one, so browsers and feed readers find them from any page of the site.
     */
    #[Action('head')]
    public function feeds(): void
    {
        foreach (EntryType::withFeature('feed') as $entryType) {
            echo '<link rel="alternate" type="application/rss+xml" title="'.e(FeedController::title($entryType)).'" href="'.e(url(EntryType::feedPath($entryType['key']))).'" />';
        }
    }

    #[Action('head')]
    public function icon(): void
    {
        echo view('partials.site-icon')->render();
    }

    #[Action('head')]
    public function siteAssets(): void
    {
        echo Assets::render('site');
    }

    #[Action('dashboard.head')]
    public function dashboardAssets(): void
    {
        echo Assets::render('dashboard');
    }

    #[Action(['body.open', 'dashboard.body.open'])]
    public function adminBar(): void
    {
        if (auth()->guest()) {
            return;
        }

        echo view('partials.admin-bar.admin-bar')->render();
    }

    #[Action('head')]
    public function adminBarStyles(): void
    {
        if (auth()->guest()) {
            return;
        }

        echo FrontendAssets::styles();
        echo app(Vite::class)(['resources/css/app.css', 'resources/js/head.js']);
    }

    #[Action('footer')]
    public function adminBarScripts(): void
    {
        if (auth()->guest()) {
            return;
        }

        echo FrontendAssets::scripts();
    }
}
