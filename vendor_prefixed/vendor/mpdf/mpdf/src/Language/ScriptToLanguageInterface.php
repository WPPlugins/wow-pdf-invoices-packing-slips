<?php

namespace WINV_Vendor\Mpdf\Language;

/** @internal */
interface ScriptToLanguageInterface
{
    public function getLanguageByScript($script);
    public function getLanguageDelimiters($language);
}
