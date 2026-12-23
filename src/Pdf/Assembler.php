<?php

namespace BoardDocsScraper\Pdf;

use BoardDocsScraper\Data\SavedAttachment;
use Com\Tecnick\Pdf\Import\PageTemplateInterface;

/**
 * Shared PDF assembly helpers used by both engines: probing attachment PDFs,
 * appending them with bookmarks, and building an embedded-files page for
 * non-PDF (or unparseable) attachments.
 */
class Assembler
{
    /**
     * Build a configured TCPDF instance from a MeetingDocument's options.
     */
    public static function newPdf(MeetingDocument $d): TcpdfDocument
    {
        $format = strtoupper((string) $d->option('page_size', 'LETTER'));
        $orientation = strtoupper((string) $d->option('orientation', 'P'));
        $orientation = $orientation !== '' ? $orientation[0] : 'P';
        $m = (array) $d->option('margins', ['top' => 15, 'right' => 15, 'bottom' => 15, 'left' => 15]);

        $pdf = new TcpdfDocument($orientation, 'mm', $format, true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCreator('laravel-boarddocs-scraper');
        $pdf->SetAuthor('BoardDocs Scraper');
        $pdf->SetTitle(trim($d->title.' — '.$d->date));
        $pdf->SetSubject($d->committee);
        $pdf->SetMargins((float) ($m['left'] ?? 15), (float) ($m['top'] ?? 15), (float) ($m['right'] ?? 15));
        $pdf->SetAutoPageBreak(true, (float) ($m['bottom'] ?? 15));
        $pdf->SetFont('helvetica', '', 10);

        return $pdf;
    }

    /**
     * Import before predicting links so unreadable files go to the embedded
     * attachments page without shifting subsequent destinations.
     *
     * @param  SavedAttachment[]  $saved
     * @return array<int, array<int, PageTemplateInterface>>
     */
    public static function prepare(TcpdfDocument $pdf, array $saved): array
    {
        $pages = [];
        foreach ($saved as $i => $att) {
            $pages[$i] = [];
            if ($att->isPdf()) {
                try {
                    $pages[$i] = $pdf->importFile($att->path);
                } catch (\Exception) {
                    // Encrypted or invalid PDFs are handled like non-PDF files.
                }
            }
        }

        return $pages;
    }

    /**
     * Append attachments to $pdf: merge importable PDFs inline (with a bookmark
     * per attachment) and list the rest on a single embedded-files page.
     *
     * @param  SavedAttachment[]  $saved
     * @param  array<int, array<int, PageTemplateInterface>>  $pages
     * @return array{0: array<int,int>, 1: array<int, array{title:string,page:int}>}  [pageForIndex, toc]
     */
    public static function append(TcpdfDocument $pdf, array $saved, array $pages, bool $embedNonPdf): array
    {
        $pageForIndex = [];
        $toc = [];
        $embeds = [];

        foreach ($saved as $i => $att) {
            if (empty($pages[$i])) {
                $embeds[] = $i;
                continue;
            }

            $page = $pdf->getNumPages() + 1;
            $pdf->appendPages($pages[$i]);
            $pageForIndex[$i] = $page;
            $pdf->Bookmark($att->bookmark, 0, 0, $page);
            $toc[] = ['title' => $att->bookmark, 'page' => $page];
        }

        if ($embedNonPdf && ! empty($embeds)) {
            $pdf->AddPage();
            $embedPage = $pdf->getPage();
            $pdf->SetFont('helvetica', 'B', 13);
            $pdf->Cell(0, 10, 'Embedded Attachments', 0, 1);
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Ln(2);

            foreach ($embeds as $i) {
                $att = $saved[$i];
                try {
                    $y = $pdf->GetY();
                    $pdf->Annotation(12, $y, 6, 6, $att->bookmark, [
                        'Subtype' => 'FileAttachment',
                        'Name' => 'Paperclip',
                        'FS' => $att->path,
                    ]);
                } catch (\Throwable $e) {
                    // Embedding is best-effort; keep the listing regardless.
                }
                $pdf->Cell(6, 7, '', 0, 0);
                $pdf->Cell(0, 7, $att->bookmark, 0, 1);

                $pageForIndex[$i] = $embedPage;
                $pdf->Bookmark($att->bookmark, 0, 0, $embedPage);
                $toc[] = ['title' => $att->bookmark, 'page' => $embedPage];
            }
        }

        return [$pageForIndex, $toc];
    }

    /**
     * Predict the destination page of every attachment before assembly, so the
     * agenda's links can be rewritten to point at them.
     *
     * @param  array<int, array<int, PageTemplateInterface>>  $pages
     * @return array<int, int>  saved-index => 1-based PDF page
     */
    public static function predictPages(int $agendaPageCount, array $pages, bool $embedNonPdf): array
    {
        $pageForIndex = [];
        $cursor = $agendaPageCount;
        foreach ($pages as $i => $templates) {
            if ($templates !== []) {
                $pageForIndex[$i] = $cursor + 1;
                $cursor += count($templates);
            }
        }

        if ($embedNonPdf) {
            foreach ($pages as $i => $templates) {
                $pageForIndex[$i] ??= $cursor + 1;
            }
        }

        return $pageForIndex;
    }

    /**
     * @param  array<int, string>  $tempFiles
     */
    public static function cleanup(array $tempFiles): void
    {
        $dirs = [];
        foreach ($tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
            $dirs[dirname($file)] = true;
        }
        foreach (array_keys($dirs) as $dir) {
            if (is_dir($dir)) {
                @rmdir($dir);
            }
        }
    }
}
