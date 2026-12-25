<?php

namespace App\Foundation;

use App\Facades\Meta;
use App\Models\Term;
use App\Schema\Collapsible;
use App\Schema\View;
use Illuminate\Support\Str;

class TermType extends Type
{
    protected string $model = Term::class;

    protected string $label = 'Term type';

    /**
     * @param  array{name?: string, entry_types?: list<string>, hierarchical?: bool, can?: string, ui?: bool, api?: bool, model?: class-string<Term>}  $config  Terms of a `hierarchical` type may have a parent, like categories. The `can` ability allows managing the terms of the type. Without `ui`, the dashboard has no page, menu item or box in the entry editor for the terms, like file folders, which the file library manages itself. Without `api`, the JSON API leaves the terms out.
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
     * Let the editor of the entry types the term type belongs to choose the terms of an entry, collapsed under the name of the
     * term type, listing child terms under their parents, unless the term type hides its UI. Terms are no meta, so the schema
     * only shows them.
     *
     * @param  array{key: string, name: string, entry_types: list<string>, ui: bool, owner: string}  $type
     */
    protected function registered(array $type): void
    {
        if (! $type['ui']) {
            return;
        }

        Meta::register("terms.{$type['key']}", [
            'schema' => fn (): array => [
                Collapsible::make(__(Str::plural($type['name'])))->schema([
                    View::make('schema.terms')->with(fn (): array => [
                        'termType' => $type['key'],
                        'name' => Str::plural($type['name']),
                        'terms' => Term::nest(Term::whereType($type['key'])->orderBy('name')->get(['id', 'name', 'parent_id'])),
                    ]),
                ]),
            ],
            'location' => array_map(fn (string $entryType): string => "entry.$entryType", $type['entry_types']),
            'position' => 20,
        ], $type['owner']);
    }
}
