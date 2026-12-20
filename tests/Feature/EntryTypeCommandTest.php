<?php

use App\Facades\EntryType;

use function Pest\Laravel\artisan;

test('lists registered entry types', function () {
    EntryType::register('product', [], 'core');

    artisan('entry-type:list')
        ->expectsTable(['key', 'name', 'slug', 'owner'], [
            ['file', 'File', 'files', 'core'],
            ['page', 'Page', '', 'core'],
            ['product', 'Product', 'products', 'core'],
            ['section', 'Section', 'sections', 'core'],
        ])
        ->assertSuccessful();
});

test('gets an entry type', function () {
    artisan('entry-type:get', ['type' => 'page'])
        ->expectsTable(['field', 'value'], [
            ['key', 'page'],
            ['name', 'Page'],
            ['slug', ''],
            ['icon', 'lucide-file'],
            ['can', 'entries.manage'],
            ['listing', 'pages::dashboard.entries'],
            ['editor', 'pages::dashboard.entry'],
            ['features', 'excerpt, layout, thumbnail'],
            ['owner', 'core'],
        ])
        ->assertSuccessful();
});
