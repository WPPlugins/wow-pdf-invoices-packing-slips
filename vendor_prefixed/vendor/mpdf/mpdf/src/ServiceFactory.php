<?php

namespace WINV_Vendor\Mpdf;

use WINV_Vendor\Mpdf\Color\ColorConverter;
use WINV_Vendor\Mpdf\Color\ColorModeConverter;
use WINV_Vendor\Mpdf\Color\ColorSpaceRestrictor;
use WINV_Vendor\Mpdf\Css\BorderMerger;
use WINV_Vendor\Mpdf\Css\CssMerger;
use WINV_Vendor\Mpdf\Css\CssParser;
use WINV_Vendor\Mpdf\Css\InlinePropertyConverter;
use WINV_Vendor\Mpdf\Css\InlineStyleParser;
use WINV_Vendor\Mpdf\Css\NormalizeProperties;
use WINV_Vendor\Mpdf\Css\SelectorParser;
use WINV_Vendor\Mpdf\Css\ShadowParser;
use WINV_Vendor\Mpdf\File\LocalContentLoader;
use WINV_Vendor\Mpdf\Fonts\FontCache;
use WINV_Vendor\Mpdf\Fonts\FontFileFinder;
use WINV_Vendor\Mpdf\Http\CurlHttpClient;
use WINV_Vendor\Mpdf\Http\SocketHttpClient;
use WINV_Vendor\Mpdf\Image\ImageProcessor;
use WINV_Vendor\Mpdf\Pdf\Protection;
use WINV_Vendor\Mpdf\Pdf\Protection\UniqidGenerator;
use WINV_Vendor\Mpdf\Writer\BaseWriter;
use WINV_Vendor\Mpdf\Writer\BackgroundWriter;
use WINV_Vendor\Mpdf\Writer\ColorWriter;
use WINV_Vendor\Mpdf\Writer\BookmarkWriter;
use WINV_Vendor\Mpdf\Writer\FontWriter;
use WINV_Vendor\Mpdf\Writer\FormWriter;
use WINV_Vendor\Mpdf\Writer\ImageWriter;
use WINV_Vendor\Mpdf\Writer\JavaScriptWriter;
use WINV_Vendor\Mpdf\Writer\MetadataWriter;
use WINV_Vendor\Mpdf\Writer\OptionalContentWriter;
use WINV_Vendor\Mpdf\Writer\PageWriter;
use WINV_Vendor\Mpdf\Writer\ResourceWriter;
use WINV_Vendor\Psr\Log\LoggerInterface;
/** @internal */
class ServiceFactory
{
    /**
     * @var \Mpdf\Container\ContainerInterface|null
     */
    private $container;
    public function __construct($container = null)
    {
        $this->container = $container;
    }
    public function getServices(Mpdf $mpdf, LoggerInterface $logger, $config, $languageToFont, $scriptToLanguage, $fontDescriptor, $bmp, $directWrite, $wmf)
    {
        $sizeConverter = new SizeConverter($mpdf->dpi, $mpdf->default_font_size, $mpdf, $logger);
        $colorModeConverter = new ColorModeConverter();
        $colorSpaceRestrictor = new ColorSpaceRestrictor($mpdf, $colorModeConverter);
        $colorConverter = new ColorConverter($mpdf, $colorModeConverter, $colorSpaceRestrictor);
        $tableOfContents = new TableOfContents($mpdf, $sizeConverter);
        $cacheBasePath = $config['tempDir'] . '/mpdf';
        $cache = new Cache($cacheBasePath, $config['cacheCleanupInterval']);
        $fontCache = new FontCache(new Cache($cacheBasePath . '/ttfontdata', $config['cacheCleanupInterval']));
        $fontFileFinder = new FontFileFinder($config['fontDir']);
        if ($this->container && $this->container->has('httpClient')) {
            $httpClient = $this->container->get('httpClient');
        } elseif (\function_exists('curl_init')) {
            $httpClient = new CurlHttpClient($mpdf, $logger);
        } else {
            $httpClient = new SocketHttpClient($logger);
        }
        $localContentLoader = $this->container && $this->container->has('localContentLoader') ? $this->container->get('localContentLoader') : new LocalContentLoader();
        $assetFetcher = $this->container && $this->container->has('assetFetcher') ? $this->container->get('assetFetcher') : new AssetFetcher($mpdf, $localContentLoader, $httpClient, $logger);
        $normalizeProperties = new NormalizeProperties($mpdf, $sizeConverter, $colorConverter);
        $selectorParser = new SelectorParser($mpdf);
        $inlineStyleParser = new InlineStyleParser($normalizeProperties);
        $inlinePropertyConverter = new InlinePropertyConverter($colorConverter);
        $borderMerger = new BorderMerger();
        $cssParser = new CssParser($mpdf, $cache, $sizeConverter, $colorConverter, $assetFetcher);
        $cssMerger = new CssMerger($mpdf, $normalizeProperties, $inlineStyleParser, $selectorParser, $inlinePropertyConverter, $colorConverter, $borderMerger);
        $cssManager = new CssManager($cssParser, $cssMerger);
        $otl = new Otl($mpdf, $fontCache);
        $protection = new Protection(new UniqidGenerator());
        $writer = new BaseWriter($mpdf, $protection);
        $gradient = new Gradient($mpdf, $sizeConverter, $colorConverter, $writer);
        $formWriter = new FormWriter($mpdf, $writer);
        $form = new Form($mpdf, $otl, $colorConverter, $writer, $formWriter);
        $hyphenator = new Hyphenator($mpdf);
        $imageProcessor = new ImageProcessor($mpdf, $otl, $cssManager, $sizeConverter, $colorConverter, $colorModeConverter, $cache, $languageToFont, $scriptToLanguage, $assetFetcher, $logger);
        $tag = new Tag($mpdf, $cache, $cssManager, $form, $otl, $tableOfContents, $sizeConverter, $colorConverter, $imageProcessor, $languageToFont);
        $fontWriter = new FontWriter($mpdf, $writer, $fontCache, $fontDescriptor);
        $metadataWriter = new MetadataWriter($mpdf, $writer, $form, $protection, $logger);
        $imageWriter = new ImageWriter($mpdf, $writer);
        $pageWriter = new PageWriter($mpdf, $form, $writer, $metadataWriter);
        $bookmarkWriter = new BookmarkWriter($mpdf, $writer);
        $optionalContentWriter = new OptionalContentWriter($mpdf, $writer);
        $colorWriter = new ColorWriter($mpdf, $writer);
        $backgroundWriter = new BackgroundWriter($mpdf, $writer);
        $javaScriptWriter = new JavaScriptWriter($mpdf, $writer);
        $resourceWriter = new ResourceWriter($mpdf, $writer, $colorWriter, $fontWriter, $imageWriter, $formWriter, $optionalContentWriter, $backgroundWriter, $bookmarkWriter, $metadataWriter, $javaScriptWriter, $logger);
        return ['otl' => $otl, 'bmp' => $bmp, 'cache' => $cache, 'cssManager' => $cssManager, 'directWrite' => $directWrite, 'fontCache' => $fontCache, 'fontFileFinder' => $fontFileFinder, 'form' => $form, 'gradient' => $gradient, 'tableOfContents' => $tableOfContents, 'tag' => $tag, 'wmf' => $wmf, 'sizeConverter' => $sizeConverter, 'colorConverter' => $colorConverter, 'hyphenator' => $hyphenator, 'localContentLoader' => $localContentLoader, 'httpClient' => $httpClient, 'assetFetcher' => $assetFetcher, 'imageProcessor' => $imageProcessor, 'protection' => $protection, 'languageToFont' => $languageToFont, 'scriptToLanguage' => $scriptToLanguage, 'writer' => $writer, 'fontWriter' => $fontWriter, 'metadataWriter' => $metadataWriter, 'imageWriter' => $imageWriter, 'formWriter' => $formWriter, 'pageWriter' => $pageWriter, 'bookmarkWriter' => $bookmarkWriter, 'optionalContentWriter' => $optionalContentWriter, 'colorWriter' => $colorWriter, 'backgroundWriter' => $backgroundWriter, 'javaScriptWriter' => $javaScriptWriter, 'resourceWriter' => $resourceWriter];
    }
    public function getServiceIds()
    {
        return ['otl', 'bmp', 'cache', 'cssManager', 'directWrite', 'fontCache', 'fontFileFinder', 'form', 'gradient', 'tableOfContents', 'tag', 'wmf', 'sizeConverter', 'colorConverter', 'hyphenator', 'localContentLoader', 'httpClient', 'assetFetcher', 'imageProcessor', 'protection', 'languageToFont', 'scriptToLanguage', 'writer', 'fontWriter', 'metadataWriter', 'imageWriter', 'formWriter', 'pageWriter', 'bookmarkWriter', 'optionalContentWriter', 'colorWriter', 'backgroundWriter', 'javaScriptWriter', 'resourceWriter'];
    }
}
