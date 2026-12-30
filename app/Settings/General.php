<?php

namespace App\Settings;

use App\Entries\File;
use App\Facades\Role;
use App\Schema\Combobox;
use App\Schema\Component;
use App\Schema\FilePicker;
use App\Schema\Number;
use App\Schema\Select;
use App\Schema\Tab;
use App\Schema\Tabs;
use App\Schema\Text;
use App\Schema\Toggle;
use Closure;
use DateTimeZone;
use Locale;
use ResourceBundle;

class General
{
    /**
     * The longest side uploaded images are shrunk to unless another one is set, in pixels.
     */
    const MAX_IMAGE_SIZE = 3840;

    /**
     * @return array{title: string, page_title: string, can: string, position: int, autoload: bool, schema: Closure(): list<Component>}
     */
    public static function config(): array
    {
        return [
            'title' => 'General',
            'page_title' => 'General Settings',
            'can' => 'settings.manage',
            'position' => 0,
            'autoload' => true,
            'schema' => static::schema(...),
        ];
    }

    /**
     * @return list<Component>
     */
    public static function schema(): array
    {
        return [
            Tabs::make()->schema([
                Tab::make('identity')->label(__('Identity'))->schema([
                    Text::make('site_name')->label(__('Site name'))->required()->rules('max:255'),
                    Text::make('site_tagline')
                        ->label(__('Site tagline'))
                        ->description(__('In a few words, explain what this site is about.'))
                        ->rules('max:255'),
                    FilePicker::make('site_logo')->label(__('Site logo'))->type('image'),
                    FilePicker::make('site_icon')
                        ->label(__('Site icon'))
                        ->description(__('Shown in browser tabs and bookmarks. Use a square image of at least 512 by 512 pixels.'))
                        ->type('image'),
                ]),
                Tab::make('sign-up')->label(__('Sign up'))->schema([
                    Toggle::make('users_can_register')->label(__('Anyone can register')),
                    Select::make('default_role')
                        ->label(__('New user default role'))
                        ->options(fn (): array => Role::list()->map(fn (array $role): string => __($role['name']))->all()),
                ]),
                Tab::make('localization')->label(__('Localization'))->schema([
                    Combobox::make('locale')
                        ->label(__('Language'))
                        ->options(static::locales(...))
                        ->default(config('app.locale')),
                    Combobox::make('timezone')
                        ->label(__('Timezone'))
                        ->description(__('Dates are shown in this timezone.'))
                        ->options(fn (): array => array_combine($timezones = DateTimeZone::listIdentifiers(), $timezones))
                        ->default('UTC'),
                    Text::make('date_format')
                        ->label(__('Date format'))
                        ->view('settings.date-format')
                        ->rules('max:255')
                        ->default('Y-m-d'),
                    Text::make('time_format')
                        ->label(__('Time format'))
                        ->view('settings.time-format')
                        ->rules('max:255')
                        ->default('H:i'),
                    Select::make('week_starts_on')
                        ->label(__('Week starts on'))
                        ->options(fn (): array => collect(range(0, 6))
                            ->mapWithKeys(fn (int $day): array => [$day => mb_ucfirst(now()->weekday($day)->dayName)])
                            ->all())
                        ->default('1'),
                ]),
                Tab::make('images')->label(__('Images'))->schema([
                    Toggle::make('shrink_images')
                        ->label(__('Shrink large images'))
                        ->description(__('Images larger than the maximum size are shrunk to it when they are uploaded. Images already in the file library are kept as they are.'))
                        ->default(true),
                    Number::make('max_image_size')
                        ->label(__('Maximum image size'))
                        ->description(__('The longest side of images, in pixels.'))
                        ->showWhen('shrink_images')
                        ->rules('integer')
                        ->min(500)
                        ->max(20000)
                        ->default(self::MAX_IMAGE_SIZE),
                ]),
            ]),
        ];
    }

    /**
     * The languages known to the system, without regional variants like `pl_PL`, labeled in their own language.
     *
     * @return array<string, string>
     */
    public static function locales(): array
    {
        return collect(ResourceBundle::getLocales(''))
            ->filter(fn (string $locale): bool => $locale === Locale::getPrimaryLanguage($locale))
            ->mapWithKeys(fn (string $locale): array => [$locale => mb_ucfirst(Locale::getDisplayName($locale, $locale))])
            ->sort()
            ->all();
    }

    /**
     * The format dates are shown in.
     */
    public static function dateFormat(): string
    {
        return setting('date_format', 'Y-m-d');
    }

    /**
     * The format times are shown in.
     */
    public static function timeFormat(): string
    {
        return setting('time_format', 'H:i');
    }

    /**
     * The image representing the site, like in its header, or null when none is chosen or it was deleted.
     */
    public static function logo(): ?File
    {
        return static::image('site_logo');
    }

    /**
     * The square image representing the site in browser tabs and bookmarks, or null when none is chosen or it was deleted.
     */
    public static function icon(): ?File
    {
        return static::image('site_icon');
    }

    /**
     * The image of the file library chosen in the autoloaded setting of the given key.
     */
    protected static function image(string $key): ?File
    {
        $id = setting($key, autoload: true);

        return filled($id) ? File::query()->ofType('image')->find($id) : null;
    }

    /**
     * The longest side uploaded images are shrunk to, in pixels, or null when they are kept as they are.
     */
    public static function maxImageSize(): ?int
    {
        return setting('shrink_images', true) ? setting('max_image_size', self::MAX_IMAGE_SIZE) : null;
    }
}
