<?php

namespace BoardDocsScraper\Pdf;

use Com\Tecnick\Pdf\Import\PageTemplateInterface;
use TCPDF;

final class TcpdfDocument extends TCPDF
{
    private static function fontDirectory(): string
    {
        return dirname(__DIR__, 2).'/resources/fonts/core';
    }

    protected function fileAllowedPaths(): array
    {
        return [...parent::fileAllowedPaths(), self::fontDirectory()];
    }

    /**
     * Register core metrics before TCPDF's constructor selects Helvetica.
     * Keep this document independent of the application's K_PATH_FONTS.
     */
    protected function engineInit(string $unit): void
    {
        parent::engineInit($unit);
        $engine = $this->engine();

        foreach (['helvetica', 'courier', 'times', 'symbol', 'zapfdingbats'] as $family) {
            $styles = in_array($family, ['symbol', 'zapfdingbats'], true) ? [''] : ['', 'B', 'I', 'BI'];
            foreach ($styles as $style) {
                $path = self::fontDirectory().'/'.$family.strtolower($style).'.json';
                $engine->font->addFont($engine->pon, $family, $style, $path);
            }
        }
    }

    /** @return array<int, PageTemplateInterface> */
    public function importFile(string $path): array
    {
        $engine = $this->engine();

        return $engine->importPages($engine->setImportSourceFile($path));
    }

    public function appendPdf(string $bytes): void
    {
        $engine = $this->engine();
        $this->appendPages($engine->importPages($engine->setImportSourceData($bytes)));
    }

    /** @param array<int, PageTemplateInterface> $pages */
    public function appendPages(array $pages): void
    {
        $engine = $this->engine();
        foreach ($pages as $page) {
            $width = $engine->toUnit($page->getWidth());
            $height = $engine->toUnit($page->getHeight());
            $this->AddPage($width > $height ? 'L' : 'P', [$width, $height]);
            $engine->useImportedPage($page, 0, 0);
        }
    }
}
