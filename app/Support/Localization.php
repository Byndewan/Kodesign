<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\URL;

class Localization
{
    /** Aktifkan bahasa untuk request ini (app locale, URL default, Carbon). */
    public static function apply(string $locale): void
    {
        $locale = Locales::isSupported($locale) ? $locale : Locales::default();

        app()->setLocale($locale);
        URL::defaults(['locale' => $locale]);
        Carbon::setLocale($locale);
    }
}
