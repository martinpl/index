<?php

namespace App\Foundation;

use App\Facades\Metabox;
use App\Models\Term;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

class TermType extends Type
{
    protected string $model = Term::class;

    protected string $label = 'Term type';

    /**
     * @param  array{name?: string, entry_types?: list<string>, hierarchical?: bool, can?: string, ui?: bool, api?: bool, model?: class-string<Term>}  $config  Terms of a `hierarchical` type may have a parent, like categories. The `can` ability allows managing the terms of the type. Without `ui`, the dashboard has no page, menu item or metabox for the terms, like file folders, which the file library manages itself. Without `api`, the JSON API leaves the terms out.
     */
    protected function attributes(string $key, array $config): array
    {
        return [
            'name' => $config['name'] ?? Str::headline($key),
            'entry_types' => $config['entry_types'] ?? [],
            'hierarchical' => $config['hierarchical'] ?? false,
            'can' => $config['can'] ?? 'entries.manage',
            'ui' => $config['ui'] ?? true,
            'api' => $config['api'] ?? true,
        ];
    }

    /**
     * Add a metabox to the editor of the entry types the term type belongs to, for choosing the terms of an entry,
     * listing child terms under their parents, unless the term type hides its UI.
     *
     * @param  array{key: string, name: string, entry_types: list<string>, ui: bool, owner: string}  $type
     */
    protected function registered(array $type): void
    {
        if (! $type['ui']) {
            return;
        }

        Metabox::register("terms.{$type['key']}", [
            'render' => function () use ($type): View {
                return view('metaboxes.terms', [
                    'termType' => $type['key'],
                    'name' => Str::plural($type['name']),
                    'terms' => Term::nest(Term::whereType($type['key'])->orderBy('name')->get(['id', 'name', 'parent_id'])),
                ]);
            },
            'with' => ['title' => Str::plural($type['name'])],
            'location' => array_map(fn (string $entryType): string => "entry.$entryType", $type['entry_types']),
            'position' => 20,
        ], $type['owner']);
    }
}
