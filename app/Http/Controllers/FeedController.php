<?php

namespace App\Http\Controllers;

use App\Facades\EntryType;
use App\Facades\Theme;
use App\Hooks\Document;
use App\Models\Entry;
use App\Support\RssFeed;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Serves the RSS feeds of the entry types supporting the `feed` feature, at their slug with the `.rss` extension, like
 * `posts.rss`, listing as many of their latest entries as its `limit` option.
 */
class FeedController extends Controller
{
    /**
     * Serve the feed of the entry type at the path.
     */
    public function __invoke(string $path): Response
    {
        $entryType = EntryType::forFeedPath($path);
        abort_if(! $entryType || Theme::isHeadless(), 404);

        $entries = Entry::whereType($entryType['key'])
            ->latest('date')
            ->latest('id')
            ->limit(EntryType::feature($entryType['key'], 'feed')['limit'])
            ->get();

        $feed = new RssFeed(static::title($entryType), url($path), $entries);

        return response($feed->toXml(), headers: ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    /**
     * The title of the feed of the entry type, made of its plural name and the site name, like the titles of pages are.
     *
     * @param  array<string, mixed>  $entryType
     */
    public static function title(array $entryType): string
    {
        return Document::titleFor(__(Str::plural($entryType['name'])));
    }
}
