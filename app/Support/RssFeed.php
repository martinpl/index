<?php

namespace App\Support;

use App\Models\Entry;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use XMLWriter;

/**
 * An RSS 2.0 feed of entries, with the HTML of their blocks as their content.
 */
class RssFeed
{
    /**
     * @param  Collection<int, Entry>  $entries
     */
    public function __construct(
        public string $title,
        public string $url,
        public Collection $entries,
    ) {}

    public function toXml(): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');

        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:atom', 'http://www.w3.org/2005/Atom');
        $xml->writeAttribute('xmlns:content', 'http://purl.org/rss/1.0/modules/content/');

        $xml->startElement('channel');
        $xml->writeElement('title', $this->title);
        $xml->writeElement('link', url('/'));
        $xml->startElement('atom:link');
        $xml->writeAttribute('href', $this->url);
        $xml->writeAttribute('rel', 'self');
        $xml->writeAttribute('type', 'application/rss+xml');
        $xml->endElement();
        $xml->writeElement('description', setting('site_tagline', autoload: true));
        $xml->writeElement('language', str_replace('_', '-', app()->getLocale()));
        $xml->writeElement('lastBuildDate', $this->updated()->toRssString());

        foreach ($this->entries as $entry) {
            $this->writeItem($xml, $entry);
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    protected function writeItem(XMLWriter $xml, Entry $entry): void
    {
        $xml->startElement('item');
        $xml->writeElement('title', $entry->name);
        $xml->writeElement('link', $entry->url());
        $xml->writeElement('pubDate', $entry->date->toRssString());

        if (filled($excerpt = $entry->excerpt())) {
            $xml->writeElement('description', $excerpt);
        }

        if ($entry->hasBlocks()) {
            $xml->writeElement('content:encoded', $entry->content->toHtml());
        }

        $xml->endElement();
    }

    /**
     * When the feed last changed: when its latest modified entry was, or now without entries.
     */
    protected function updated(): CarbonInterface
    {
        return $this->entries->max('modified') ?? now();
    }
}
