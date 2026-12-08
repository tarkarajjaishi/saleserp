<?php
namespace App\Http\Controllers;

/** Obsolete manager. All language writes use LanguageSettingController. */
class TranslationController extends Controller
{
    public function __call($method, $parameters) { abort(410, 'Use Languages & Translations.'); }
}
