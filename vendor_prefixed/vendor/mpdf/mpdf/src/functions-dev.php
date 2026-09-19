<?php

namespace WINV_Vendor;

if (!\function_exists('WINV_Vendor\\dd')) {
    /** @internal */
    function dd(...$args)
    {
        if (\function_exists('WINV_Vendor\\dump')) {
            dump(...$args);
        } else {
            \var_dump(...$args);
        }
        die;
    }
}
