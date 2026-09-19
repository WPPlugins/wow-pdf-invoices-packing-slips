<?php

namespace WINV_Vendor\Mpdf\Http;

use WINV_Vendor\Psr\Http\Message\RequestInterface;
/** @internal */
interface ClientInterface
{
    public function sendRequest(RequestInterface $request);
}
