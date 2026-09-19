<?php

namespace WINV_Vendor\Mpdf\QrCode\Output;

use WINV_Vendor\Mpdf\QrCode\QrCode;
/**
 * @group unit
 * @internal
 */
class HtmlTest extends \WINV_Vendor\Yoast\PHPUnitPolyfills\TestCases\TestCase
{
    public function testOutput()
    {
        $code = new QrCode('LOREM IPSUM 2019');
        $output = new Html();
        $data = $output->output($code);
        $filename = __DIR__ . '/../../reference/LOREM-IPSUM-2019-L.html';
        \file_put_contents($filename, $data);
        $this->assertSame($data, \file_get_contents($filename));
        $code->disableBorder();
        $data = $output->output($code);
        $filename = __DIR__ . '/../../reference/LOREM-IPSUM-2019-L-noborder.html';
        \file_put_contents($filename, $data);
        $this->assertSame($data, \file_get_contents($filename));
        $code = new QrCode('LOREM IPSUM 2019', QrCode::ERROR_CORRECTION_QUARTILE);
        $data = $output->output($code);
        $filename = __DIR__ . '/../../reference/LOREM-IPSUM-2019-Q.html';
        \file_put_contents($filename, $data);
        $this->assertSame($data, \file_get_contents($filename));
    }
}
