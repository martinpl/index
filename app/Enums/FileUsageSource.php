<?php

namespace App\Enums;

/**
 * Where a file of the file library is chosen.
 */
enum FileUsageSource: string
{
    /**
     * In the blocks of an entry's content, like an image block.
     */
    case Content = 'content';

    /**
     * In a meta of an entry, like its thumbnail, chosen in a field of a meta schema.
     */
    case Meta = 'meta';

    /**
     * In a setting, like the site logo, chosen on a settings page.
     */
    case Setting = 'setting';
}
