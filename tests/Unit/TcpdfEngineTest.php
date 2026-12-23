<?php

use BoardDocsScraper\Data\SavedAttachment;
use BoardDocsScraper\Pdf\Engines\TcpdfEngine;
use BoardDocsScraper\Pdf\MeetingDocument;
use BoardDocsScraper\Pdf\TcpdfDocument;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfType;
use setasign\Fpdi\PdfReader\PdfReader;

it('preserves imported content, page geometry and destinations when an attachment cannot be merged', function () {
    $source = new TcpdfDocument;
    $source->setPrintHeader(false);
    $source->setPrintFooter(false);
    $source->AddPage('P', 'A4');
    $source->Cell(100, 10, 'First page');
    $source->AddPage('L', 'LETTER');
    $source->Cell(100, 10, 'Second page');

    $dir = sys_get_temp_dir().'/boarddocs-'.bin2hex(random_bytes(8));
    mkdir($dir);
    $html = '<p><b>Agenda</b> <i>items</i></p>';
    $saved = [];
    $base = 'https://go.boarddocs.com/pa/phoe/Board.nsf';
    $files = ['broken.pdf' => '%PDF-1.7 damaged', 'report.pdf' => $source->Output('report.pdf', 'S')];
    foreach ($files as $name => $data) {
        $id = 'ABC123456'.count($saved);
        $url = $base.'/files/'.$id.'/$file/'.$name;
        file_put_contents($dir.'/'.$name, $data);
        $saved[] = new SavedAttachment($name, $dir.'/'.$name, $url, $url, $id);
        $html .= '<p><a href="'.$url.'">'.$name.'</a></p>';
    }

    $document = new MeetingDocument($html, $base, 'pa/phoe', $saved, [], 'Agenda', '2026-01-01', 'Board', 'agenda.pdf');
    $result = (new TcpdfEngine)->render($document);

    expect(is_dir($dir))->toBeFalse()
        ->and($result->pageCount)->toBe(4)
        ->and($result->attachmentToc())->toBe([
            ['title' => 'report.pdf', 'page' => 2],
            ['title' => 'broken.pdf', 'page' => 4],
        ]);

    // Read the actual PDF independently of the renderer and its in-memory index.
    $parser = new PdfParser(StreamReader::createByString($result->bytes));
    $reader = new PdfReader($parser);
    $resolve = fn ($value) => PdfType::resolve($value, $parser);
    expect($reader->getPageCount())->toBe(4)
        ->and($reader->getPage(1)->getContentStream())->toContain('Agenda', 'items')
        ->and($reader->getPage(3)->getWidthAndHeight())->toEqual([792, 612]);

    foreach ([2 => 'First page', 3 => 'Second page'] as $number => $text) {
        $page = $reader->getPage($number);
        $resources = $resolve($page->getAttribute('Resources'));
        $objects = $resolve($resources->value['XObject']);
        expect(preg_match('~/(\w+) Do\b~', $page->getContentStream(), $match))->toBe(1);
        expect($resolve($objects->value[$match[1]])->getUnfilteredStream())->toContain($text);
    }

    $links = $resolve($reader->getPage(1)->getAttribute('Annots'));
    foreach ([4, 2] as $index => $destination) {
        $link = $resolve($links->value[$index]);
        expect($link->value['Dest']->value[0]->value)->toBe($reader->getPage($destination)->getPageObject()->objectNumber);
    }

    $outline = $resolve($parser->getCatalog()->value['Outlines']);
    $bookmark = $resolve($outline->value['First']);
    foreach ([1, 2, 4] as $destination) {
        expect($bookmark->value['Dest']->value[0]->value)->toBe($reader->getPage($destination)->getPageObject()->objectNumber);
        $bookmark = isset($bookmark->value['Next']) ? $resolve($bookmark->value['Next']) : null;
    }

    $annotations = $resolve($reader->getPage(4)->getAttribute('Annots'));
    $attachment = $resolve($annotations->value[0]);
    $spec = $resolve($attachment->value['FS']);
    $embedded = $resolve($spec->value['EF']);
    expect($resolve($embedded->value['F'])->getUnfilteredStream())->toBe($files['broken.pdf']);
});

it('imports an in-memory agenda PDF before adding any other pages', function () {
    $source = new TcpdfDocument;
    $source->AddPage('L', 'LETTER');
    $source->Cell(100, 10, 'Agenda');

    $pdf = new TcpdfDocument;
    $pdf->appendPdf($source->Output('agenda.pdf', 'S'));
    $reader = new PdfReader(new PdfParser(StreamReader::createByString($pdf->Output('merged.pdf', 'S'))));

    expect($reader->getPageCount())->toBe(1)
        ->and($reader->getPage(1)->getWidthAndHeight())->toEqual([792, 612])
        ->and($reader->getPage(1)->getContentStream())->toContain(' Do');
});
