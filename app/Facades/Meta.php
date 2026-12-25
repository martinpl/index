<?php

namespace App\Facades;

use Illuminate\Support\Facades\Facade;

class Meta extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \App\Foundation\Meta::class;
    }
}
