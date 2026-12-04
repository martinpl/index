<?php

namespace App\Facades;

use Illuminate\Support\Facades\Facade;

class ImageSizes extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \App\Foundation\ImageSizes::class;
    }
}
