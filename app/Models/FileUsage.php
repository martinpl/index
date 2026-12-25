<?php

namespace App\Models;

use App\Blocks\BlockCollection;
use App\Entries\File;
use App\Enums\FileUsageSource;
use App\Facades\EntryType;
use App\Facades\Meta;
use App\Facades\Settings;
use App\Models\Concerns\BelongsToSite;
use App\Schema\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Where a file of the file library is chosen: in the content or a meta of an entry, or in a setting, recorded whenever they are saved,
 * so the file library shows where its files are used, and which are not used anywhere.
 *
 * @property int $file_id
 * @property FileUsageSource $source
 * @property int|null $entry_id
 * @property string|null $key The key of the meta or setting.
 */
class FileUsage extends Model
{
    use BelongsToSite;

    public $timestamps = false;

    protected $table = 'file_usages';

    protected function casts(): array
    {
        return [
            'source' => FileUsageSource::class,
        ];
    }

    /**
     * The entry choosing the file in its content or meta, whatever its status, as files chosen in trashed entries are still used.
     *
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class)->withAnyStatus();
    }

    /**
     * Record the files chosen in the blocks of the entry's content, unless entries of its type cast their content to something else,
     * like files to the path of the file, or menus to their items.
     */
    public static function recordContent(Entry $entry): void
    {
        $content = $entry->getAttribute('content');

        if ($content instanceof BlockCollection) {
            static::record(FileUsageSource::Content, $entry->getKey(), null, $content->fileIds());
        }
    }

    /**
     * Record the files chosen in the meta, by the meta schema of the entry type defining it, or forget them when
     * the meta was deleted.
     */
    public static function recordMeta(EntryMeta $meta): void
    {
        $fileIds = $meta->exists
            ? static::metaComponent($meta->entry()->withAnyStatus()->value('type'), $meta->key)?->getFileIds($meta->value) ?? []
            : [];

        static::record(FileUsageSource::Meta, $meta->entry_id, $meta->key, $fileIds);
    }

    /**
     * The component holding the value of the meta of the entries of the type, or null when no meta schema defines it.
     */
    protected static function metaComponent(string $type, string $key): ?Field
    {
        return Meta::holders(EntryType::metaLocations($type))[$key]['component'] ?? null;
    }

    /**
     * Record the files chosen in the setting, by the field of the settings page storing it, or forget them when the setting was deleted.
     */
    public static function recordSetting(Setting $setting): void
    {
        $fileIds = $setting->exists ? Settings::fieldFor($setting->key)?->getFileIds($setting->value) ?? [] : [];

        static::record(FileUsageSource::Setting, null, $setting->key, $fileIds);
    }

    /**
     * Record again where every file is chosen, from the content and meta of every entry and from every setting, like after a plugin
     * adding fields that choose files was activated, returning how many usages were recorded.
     */
    public static function rebuild(): int
    {
        static::query()->delete();

        Entry::withAnyStatus()
            ->where('type', '!=', File::$type)
            ->with('meta')
            ->lazyById()
            ->each(function (Entry $entry): void {
                static::recordContent($entry);
                $entry->meta->each(static::recordMeta(...));
            });

        Setting::query()->lazyById()->each(static::recordSetting(...));

        return static::query()->count();
    }

    /**
     * Replace the files recorded as chosen in the given place with the given ones, leaving out IDs that are not of files.
     *
     * @param  list<int>  $fileIds
     */
    public static function record(FileUsageSource $source, ?int $entryId, ?string $key, array $fileIds): void
    {
        static::query()->where(['source' => $source, 'entry_id' => $entryId, 'key' => $key])->delete();

        if (! $fileIds) {
            return;
        }

        $rows = File::query()
            ->whereKey($fileIds)
            ->pluck('id')
            ->map(fn (int $fileId): array => ['file_id' => $fileId, 'source' => $source->value, 'entry_id' => $entryId, 'key' => $key])
            ->all();

        static::query()->insert($rows);
    }

    /**
     * Describe where the file is chosen: the `title` of the entry or settings page, the `context` naming the type of the entry
     * or the settings, and the field, the `url` editing it, unless no settings page stores the setting anymore, and whether it was `trashed`.
     *
     * @return array{title: string, context: string, url: string|null, trashed: bool}
     */
    public function describe(): array
    {
        if ($this->source === FileUsageSource::Setting) {
            $page = Settings::pageFor((string) $this->key);
            $field = Settings::fieldFor((string) $this->key);

            return [
                'title' => __($page ? Settings::get($page)['page_title'] : 'Settings'),
                'context' => $field?->getLabel() ?? Str::headline((string) $this->key),
                'url' => $page ? route('dashboard.settings', $page) : null,
                'trashed' => false,
            ];
        }

        $entry = $this->entry;
        $field = $this->source === FileUsageSource::Content
            ? __('Content')
            : static::metaComponent($entry->type, (string) $this->key)?->getLabel() ?? Str::headline((string) $this->key);

        return [
            'title' => $entry->name,
            'context' => __(EntryType::get($entry->type)['name'] ?? Str::headline($entry->type)).' · '.$field,
            'url' => $entry->editUrl(),
            'trashed' => $entry->trashed(),
        ];
    }
}
