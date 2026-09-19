<?php

namespace WINV_Vendor\Mpdf\File;

/** @internal */
interface LocalContentLoaderInterface
{
    /**
     * @return string|null
     */
    public function load($path);
}
