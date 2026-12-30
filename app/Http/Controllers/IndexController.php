<?php

namespace App\Http\Controllers;

use App\Entries\Page;
use App\Facades\EntryType;
use App\Facades\Theme;
use App\Models\Entry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class IndexController extends Controller
{
    /**
     * Show the published entry at the path, or the page shown when a page is not found, with a not found status,
     * like at the path of that page itself. The home page is only shown at the root of the site, where its own path
     * redirects to, without browsers remembering it, as another page may become the home page.
     */
    public function __invoke(Request $request, ?string $path = null): Response|RedirectResponse
    {
        abort_if(Theme::isHeadless(), 404);

        $path = trim($path ?? '', '/');
        $entry = $this->findEntry($path);

        if ($path && $entry instanceof Page && $entry->role() === 'home') {
            return redirect()->to(url()->query('/', $request->query()), 301, ['Cache-Control' => 'no-cache']);
        }

        if ($entry && ! ($entry instanceof Page && $entry->role() === Page::NOT_FOUND)) {
            return $this->show($entry);
        }

        $notFound = Page::shownFor(Page::NOT_FOUND);

        abort_if(is_null($notFound), 404);

        return $this->show($notFound, 404);
    }

    /**
     * Find the published entry at the given path, the home page for an empty one.
     */
    protected function findEntry(string $path): ?Entry
    {
        if (! $path) {
            return Page::for('home');
        }

        return Entry::where('slug', Str::afterLast($path, '/'))
            ->whereIn('type', EntryType::withoutInternal()->keys())
            ->get()
            ->first(fn (Entry $entry): bool => $entry->path() === $path);
    }

    /**
     * Show the entry as the one the site is showing, which the title of the page names.
     */
    protected function show(Entry $entry, int $status = 200): Response
    {
        $entry->makeCurrent();

        return response()->view('index', ['entry' => $entry], $status);
    }
}
