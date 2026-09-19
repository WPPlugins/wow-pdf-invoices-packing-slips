<?php

/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace WINV_Vendor\setasign\Fpdi\Tfpdf;

use WINV_Vendor\setasign\Fpdi\FpdfTplTrait;
/**
 * Class FpdfTpl
 *
 * We need to change some access levels and implement the setPageFormat() method to bring back compatibility to tFPDF.
 * @internal
 */
class FpdfTpl extends \WINV_Vendor\tFPDF
{
    use FpdfTplTrait;
}
