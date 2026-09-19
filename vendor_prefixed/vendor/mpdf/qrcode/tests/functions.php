<?php

namespace WINV_Vendor;

/** @internal */
function dd(...$var)
{
    dump(...$var);
    die;
}
