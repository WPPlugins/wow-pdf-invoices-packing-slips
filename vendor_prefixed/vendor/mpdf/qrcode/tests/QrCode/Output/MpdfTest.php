<?php

namespace WINV_Vendor\Mpdf\QrCode\Output;

use WINV_Vendor\Mockery;
use WINV_Vendor\Mpdf\QrCode\QrCode;
/**
 * @group unit
 * @internal
 */
class MpdfTest extends \WINV_Vendor\Yoast\PHPUnitPolyfills\TestCases\TestCase
{
    public function testOutputL()
    {
        $code = new QrCode('LOREM IPSUM 2019');
        $mpdf = Mockery::mock('WINV_Vendor\\Mpdf\\Mpdf');
        $mpdf->shouldReceive('SetDrawColor')->once();
        $mpdf->shouldReceive('SetFillColor')->twice();
        $mpdf->shouldReceive('Rect')->times(233);
        $output = new Mpdf();
        $output->output($code, $mpdf, 0, 0, 0);
    }
    public function testOutputLDisableBorder()
    {
        $code = new QrCode('LOREM IPSUM 2019');
        $code->disableBorder();
        $mpdf = Mockery::mock('WINV_Vendor\\Mpdf\\Mpdf');
        $mpdf->shouldReceive('SetDrawColor')->once();
        $mpdf->shouldReceive('SetFillColor')->twice();
        $mpdf->shouldReceive('Rect')->times(233);
        $output = new Mpdf();
        $output->output($code, $mpdf, 0, 0, 0);
    }
    public function testOutputQ()
    {
        $code = new QrCode('LOREM IPSUM 2019', QrCode::ERROR_CORRECTION_QUARTILE);
        $mpdf = Mockery::mock('WINV_Vendor\\Mpdf\\Mpdf');
        $mpdf->shouldReceive('SetDrawColor')->once();
        $mpdf->shouldReceive('SetFillColor')->twice();
        $mpdf->shouldReceive('Rect')->times(217);
        $output = new Mpdf();
        $output->output($code, $mpdf, 0, 0, 0);
    }
    public function testOutputQDisableBorder()
    {
        $code = new QrCode('LOREM IPSUM 2019', QrCode::ERROR_CORRECTION_QUARTILE);
        $code->disableBorder();
        $mpdf = Mockery::mock('WINV_Vendor\\Mpdf\\Mpdf');
        $mpdf->shouldReceive('SetDrawColor')->once();
        $mpdf->shouldReceive('SetFillColor')->twice();
        $mpdf->shouldReceive('Rect')->times(217);
        $output = new Mpdf();
        $output->output($code, $mpdf, 0, 0, 0);
    }
    protected function tear_down()
    {
        parent::tear_down();
        if ($container = Mockery::getContainer()) {
            $this->addToAssertionCount($container->mockery_getExpectationCount());
        }
        Mockery::close();
    }
}
