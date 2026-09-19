<?php

namespace WINV_Vendor\Mpdf\PsrLogAwareTrait;

use WINV_Vendor\Psr\Log\LoggerInterface;
/** @internal */
trait PsrLogAwareTrait
{
    /**
     * @var \Psr\Log\LoggerInterface
     */
    protected $logger;
    public function setLogger(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }
}
