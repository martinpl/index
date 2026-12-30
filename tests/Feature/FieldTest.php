<?php

use App\Models\Setting;
use App\Schema\Combobox;
use App\Schema\Component;
use App\Schema\DateTime;
use App\Schema\Group;
use App\Schema\Links;
use App\Schema\Number;
use App\Schema\Radio;
use App\Schema\Repeater;
use App\Schema\Select;
use App\Schema\Text;
use App\Schema\Toggle;
use App\Schema\Url;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;

/**
 * @param  list<Component>  $schema
 * @param  array<string, mixed>  $values
 * @return array<string, list<string>>
 */
function validateSchema(array $schema, array $values): array
{
    $form = Group::make('values')->schema($schema);

    return Validator::make(['values' => $values], $form->getRules('values'), [], $form->getValidationAttributes('values'))
        ->errors()
        ->toArray();
}

test('fields validate nested values and name them by their labels', function () {
    $schema = [
        Text::make('title')->label('Page title')->required(),
        Number::make('count')->min(1),
        Select::make('layout')->options(['wide' => 'Wide', 'narrow' => 'Narrow']),
        Group::make('seo')->schema([Text::make('description')->rules('max:5')]),
        Repeater::make('faq')->schema([Text::make('question')->required()]),
    ];

    expect(validateSchema($schema, [
        'count' => 0,
        'layout' => 'full',
        'seo' => ['description' => 'Too long'],
        'faq' => [['question' => '']],
    ]))->toBe([
        'values.title' => ['The page title field is required.'],
        'values.count' => ['The count field must be at least 1.'],
        'values.layout' => ['The selected layout is invalid.'],
        'values.seo.description' => ['The description field must not be greater than 5 characters.'],
        'values.faq.0.question' => ['The question field is required.'],
    ])->and(validateSchema($schema, ['title' => 'Home', 'count' => '2', 'layout' => 'wide', 'faq' => []]))->toBe([]);
});

test('url fields accept paths on the site, anchors, queries and web, email and phone addresses', function (string $url) {
    expect(validateSchema([Url::make('link')], ['link' => $url]))->toBe([]);
})->with(['/about', '#team', '?page=2', 'https://example.com', 'HTTP://EXAMPLE.COM', 'mailto:hello@example.com', 'tel:+420123456789']);

test('url fields reject addresses running scripts and others the site cannot link to', function (string $url) {
    expect(validateSchema([Url::make('link')], ['link' => $url]))->toBe([
        'values.link' => ['The link field must be a path on the site, like /about, or a web, email or phone address.'],
    ]);
})->with(['javascript:alert(1)', 'JavaScript:alert(1)', ' javascript:alert(1)', 'data:text/html,hello', 'about', 'ftp://example.com']);

test('links fields require a label and a URL the site may link to', function () {
    expect(validateSchema([Links::make('links')], ['links' => [
        ['label' => '', 'url' => 'javascript:alert(1)'],
        ['label' => 'About', 'url' => '/about'],
    ]]))->toBe([
        'values.links.0.label' => ['The label field is required.'],
        'values.links.0.url' => ['The url field must be a path on the site, like /about, or a web, email or phone address.'],
    ]);
});

test('links fields leave out the links missing a label or leading to a URL the site may not link to', function () {
    expect(Links::make('links')->cast([
        ['label' => 'About', 'url' => '/about'],
        ['label' => '', 'url' => '/team'],
        ['label' => 'Script', 'url' => 'javascript:alert(1)'],
        ['label' => 'Draft', 'url' => null],
        ['label' => 'Docs', 'url' => 'https://docs.example.com', 'extra' => 'dropped'],
    ]))->toBe([
        ['label' => 'About', 'url' => '/about'],
        ['label' => 'Docs', 'url' => 'https://docs.example.com'],
    ]);
});

test('fields cast values and fill in defaults', function () {
    $form = Group::make('values')->schema([
        Text::make('title'),
        Number::make('count')->default(3),
        Toggle::make('featured'),
        Repeater::make('faq')->schema([Text::make('question'), Toggle::make('open')->default(true)]),
    ]);

    expect($form->getDefault())->toBe(['title' => null, 'count' => 3, 'featured' => false, 'faq' => []])
        ->and($form->cast([
            'title' => '',
            'count' => '2.5',
            'featured' => 1,
            'faq' => [3 => ['question' => 'Why?', 'extra' => 'dropped']],
            'unknown' => 'dropped',
        ]))->toBe([
            'title' => null,
            'count' => 2.5,
            'featured' => true,
            'faq' => [['question' => 'Why?', 'open' => true]],
        ]);
});

test('hidden fields are left out of their parent field', function () {
    $form = Group::make('values')->schema([
        Text::make('title')->required(),
        Text::make('subtitle')->required()->visible(fn (): bool => false),
        Repeater::make('faq')->schema([Text::make('question'), Text::make('answer')->visible(false)]),
    ]);

    expect($form->getDefault())->toBe(['title' => null, 'faq' => []])
        ->and($form->cast(['title' => 'Home', 'subtitle' => 'dropped', 'faq' => [['question' => 'Why?', 'answer' => 'dropped']]]))
        ->toBe(['title' => 'Home', 'faq' => [['question' => 'Why?']]])
        ->and(validateSchema($form->getSchema(), ['title' => 'Home']))->toBe([]);
});

test('layout components hold their fields among the values of their parent', function () {
    $form = Group::make('values')->schema([
        Text::make('title'),
        layout([Text::make('subtitle')->required(), Toggle::make('featured')]),
        layout([Text::make('teaser')])->visible(false),
    ]);

    expect($form->getDefault())->toBe(['title' => null, 'subtitle' => null, 'featured' => false])
        ->and($form->cast(['subtitle' => 'Hello', 'teaser' => 'dropped']))->toBe(['title' => null, 'subtitle' => 'Hello', 'featured' => false])
        ->and(validateSchema($form->getSchema(), []))->toBe(['values.subtitle' => ['The subtitle field is required.']]);
});

test('combobox fields render their options to be searched, with one choosing none when clearable', function () {
    $this->withViewErrors([]);
    $field = Combobox::make('layout')->options(['wide' => 'Wide', 'narrow' => 'Narrow']);
    $render = fn (): string => Blade::render('<x-dynamic-component :component="$field->view" :$field path="values.layout" />', ['field' => $field]);

    expect($render())->toContain('data-slot="combobox"', 'Narrow')->not->toContain('None');

    $field->clearable();

    expect($render())->toContain('None');
});

test('radio fields render a radio for each option', function () {
    $this->withViewErrors([]);
    $field = Radio::make('layout')->options(['wide' => 'Wide', 'narrow' => 'Narrow']);

    expect(Blade::render('<x-dynamic-component :component="$field->view" :$field path="values.layout" />', ['field' => $field]))
        ->toContain('role="radiogroup"', 'data-value="wide"', 'Wide', 'data-value="narrow"', 'Narrow');
});

test('repeater fields add and remove the rows of their path', function () {
    $this->withViewErrors([]);
    $field = Repeater::make('links')->schema([Text::make('url')]);

    $html = html_entity_decode(Blade::render('<x-dynamic-component :component="$field->view" :$field path="values.links" :$value />', [
        'field' => $field,
        'value' => [['url' => '/about']],
    ]));

    expect($html)->not->toContain('@js(')
        ->toContain("\$wire.\$set('values.links', \$wire.\$get('values.links').filter((row, index) => index !== 0))")
        ->toContain("\$wire.\$set('values.links', [...(\$wire.\$get('values.links') ?? []), JSON.parse('{\\u0022url\\u0022:null}')])");
});

test('fields can be rendered with another component', function () {
    expect(Radio::make('format')->view)->toBe('schema.radio')
        ->and(Radio::make('format')->view('settings.date-format')->view)->toBe('settings.date-format');
});

test('date and time fields hold the time of the site and store it in UTC, also inside groups and repeaters', function () {
    Setting::set('timezone', 'Europe/Warsaw', 'core');
    $form = Group::make('values')->schema([
        DateTime::make('starts_at'),
        Repeater::make('sessions')->schema([Group::make('time')->schema([DateTime::make('at')])]),
    ]);
    $held = ['starts_at' => '2026-07-01T12:20:30', 'sessions' => [['time' => ['at' => '2026-01-05T08:00:00']]]];
    $stored = ['starts_at' => '2026-07-01T10:20:30Z', 'sessions' => [['time' => ['at' => '2026-01-05T07:00:00Z']]]];

    expect($form->serialize($held))->toBe($stored)
        ->and($form->serialize($stored))->toBe($stored)
        ->and($form->cast($stored))->toBe($held)
        ->and($form->cast($held))->toBe($held);
});

test('links fields store no links leading to a URL the site may not link to', function () {
    $form = Group::make('values')->schema([Links::make('links')]);

    expect($form->serialize(['links' => [['label' => 'Bad', 'url' => 'javascript:alert(1)'], ['label' => 'About', 'url' => '/about']]]))
        ->toBe(['links' => [['label' => 'About', 'url' => '/about']]]);
});

test('fields format their value for people', function () {
    Setting::set('timezone', 'Europe/Warsaw', 'core');
    $layout = Select::make('layout')->options(['wide' => 'Wide']);
    $date = DateTime::make('date');

    expect(Text::make('title')->format('Home'))->toBe('Home')
        ->and(Text::make('title')->format(''))->toBeNull()
        ->and($layout->format('wide'))->toBe('Wide')
        ->and($layout->format('missing'))->toBeNull()
        ->and($layout->format(null))->toBeNull()
        ->and($date->format('2026-07-01T10:20:00Z'))->toBe('2026-07-01 12:20')
        ->and($date->format('2026-07-01T12:20'))->toBe('2026-07-01 12:20')
        ->and($date->format('soon'))->toBeNull()
        ->and($date->format(null))->toBeNull();
});

test('forms show their fields by position, keeping the order of the ones sharing one', function () {
    $form = Group::make('values')->schema([
        Text::make('title'),
        Text::make('subtitle')->position(20),
        Text::make('text'),
        Text::make('badge')->position(10),
    ]);

    expect(array_column($form->getSchema(), 'name'))->toBe(['badge', 'subtitle', 'title', 'text']);
});

test('select fields resolve their options once', function () {
    $resolved = 0;
    $field = Select::make('author')->options(function () use (&$resolved): array {
        $resolved++;

        return ['1' => 'Jane'];
    });

    expect($field->getOptions())->toBe($field->getChoices())
        ->and($field->format('1'))->toBe('Jane')
        ->and($resolved)->toBe(1);
});
