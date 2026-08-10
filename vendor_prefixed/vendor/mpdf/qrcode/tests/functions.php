<?php

namespace WINV_Vendor;

function dd(...$var)
{
    dump(...$var);
    die;
}
