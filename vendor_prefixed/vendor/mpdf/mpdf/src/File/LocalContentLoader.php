<?php

namespace WINV_Vendor\Mpdf\File;

/** @internal */
class LocalContentLoader implements \WINV_Vendor\Mpdf\File\LocalContentLoaderInterface
{
    public function load($path)
    {
        return \file_get_contents($path);
    }
}
