<?php

namespace WINV_Vendor\Mpdf\Container;

/** @internal */
interface ContainerInterface
{
    public function get($id);
    public function has($id);
}
