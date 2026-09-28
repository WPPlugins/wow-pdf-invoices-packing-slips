<?php

namespace WINV_Vendor\Mpdf\Http;

use WINV_Vendor\Psr\Http\Message\RequestInterface;
interface ClientInterface
{
    public function sendRequest(RequestInterface $request);
}
