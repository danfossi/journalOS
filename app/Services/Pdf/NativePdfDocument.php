<?php

declare(strict_types=1);

namespace App\Services\Pdf;

/**
 * Pure PHP zero-dependency archival A4 PDF 1.4 writer.
 *
 * Features:
 * - Standard A4 pages (595.28 x 841.89 pt) with consistent typography & print margins
 * - Cover page, auto-numbered Table of Contents, running headers, and "Page X of Y" footers
 * - Multi-page tables with automatic header repetition and alternating row shading
 * - Native PDF vector bar & line charts (sharp at any zoom / print DPI)
 * - Native JPEG (/DCTDecode) and 8-bit RGB/Grayscale/RGBA PNG (/FlateDecode) embedding
 * - FlateDecode (zlib) stream compression for durable, compact archival files
 */
final class NativePdfDocument
{
    private const float PAGE_W = 595.28;

    private const float PAGE_H = 841.89;

    private const float MARGIN_L = 48.0;

    private const float MARGIN_R = 48.0;

    private const float MARGIN_T = 56.0;

    private const float MARGIN_B = 52.0;

    private const float CONTENT_W = 499.28;

    private string $runningHeader = 'JournalOS — Complete Historical Life Report';

    /** @var array<int, string> 1-indexed page stream buffers */
    private array $pages = [];

    /** @var array<int, bool> whether page is cover (suppresses header/footer) */
    private array $coverPages = [];

    private int $currentPage = 0;

    private float $y = 0.0;

    private ?int $tocPageIndex = null;

    /** @var array<int, array{title: string, page: int}> */
    private array $tocEntries = [];

    /** @var array<int, array{name: string, width: int, height: int, bits: int, color_space: string, filter: string, data: string}> */
    private array $images = [];

    public function setRunningHeader(string $header): void
    {
        $this->runningHeader = $header;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * @param  array<string, string>  $metadataRows
     */
    public function addCoverPage(string $title, string $subtitle, array $metadataRows): void
    {
        $this->startPage(isCover: true);

        // Top accent band
        $this->appendStream(sprintf("0.18 0.24 0.48 rg 0 %.2f %.2f 140 re f\n", self::PAGE_H - 140.0, self::PAGE_W));
        $this->appendStream("1 1 1 rg\n");
        $this->drawTextLine('JOURNALOS ARCHIVAL EDITION', self::MARGIN_L, self::PAGE_H - 54.0, 'F2', 10.0);

        $titleLines = $this->wrapText($title, 22.0, self::CONTENT_W, true);
        $ty = self::PAGE_H - 86.0;
        foreach (array_slice($titleLines, 0, 2) as $line) {
            $this->drawTextLine($line, self::MARGIN_L, $ty, 'F2', 22.0);
            $ty -= 26.0;
        }

        // Subtitle
        $this->appendStream("0.18 0.22 0.30 rg\n");
        $subY = self::PAGE_H - 180.0;
        foreach ($this->wrapText($subtitle, 12.0, self::CONTENT_W, false) as $line) {
            $this->drawTextLine($line, self::MARGIN_L, $subY, 'F3', 12.0);
            $subY -= 17.0;
        }

        // Divider
        $divY = $subY - 12.0;
        $this->appendStream(sprintf("0.82 0.85 0.90 RG 0.8 w %.2f %.2f m %.2f %.2f l S\n", self::MARGIN_L, $divY, self::PAGE_W - self::MARGIN_R, $divY));

        // Metadata card
        $boxTop = $divY - 24.0;
        $rowCount = count($metadataRows);
        $boxH = max(60.0, ($rowCount * 20.0) + 32.0);
        $this->appendStream(sprintf(
            "0.96 0.97 0.99 rg 0.84 0.87 0.92 RG 0.6 w %.2f %.2f %.2f %.2f re B\n",
            self::MARGIN_L,
            $boxTop - $boxH,
            self::CONTENT_W,
            $boxH,
        ));

        $my = $boxTop - 22.0;
        foreach ($metadataRows as $k => $v) {
            $this->appendStream("0.32 0.37 0.46 rg\n");
            $this->drawTextLine($k, self::MARGIN_L + 14.0, $my, 'F2', 9.5);
            $this->appendStream("0.10 0.13 0.19 rg\n");
            $valLines = $this->wrapText($v, 9.5, self::CONTENT_W - 180.0, false);
            $this->drawTextLine($valLines[0] ?? '', self::MARGIN_L + 165.0, $my, 'F1', 9.5);
            $my -= 20.0;
        }

        // Archival integrity footer on cover
        $this->appendStream("0.42 0.47 0.54 rg\n");
        $this->drawTextLine(
            'Evidence-backed Personal Intelligence Archive — Immutable & Reproducible Record',
            self::MARGIN_L,
            72.0,
            'F3',
            9.0,
        );
        $this->drawTextLine(
            'Observed, extracted, inferred, and calculated data are explicitly distinguished throughout this report.',
            self::MARGIN_L,
            58.0,
            'F1',
            8.5,
        );
    }

    public function reserveTableOfContentsPage(): void
    {
        $this->startPage();
        $this->tocPageIndex = $this->currentPage;
    }

    public function startNewSectionPage(string $title, ?string $subtitle = null): void
    {
        $this->startPage();
        $this->tocEntries[] = [
            'title' => $title,
            'page' => $this->currentPage,
        ];

        $this->appendStream(sprintf(
            "0.18 0.24 0.48 rg %.2f %.2f %.2f 26 re f\n",
            self::MARGIN_L,
            $this->y - 22.0,
            self::CONTENT_W,
        ));
        $this->appendStream("1 1 1 rg\n");
        $this->drawTextLine($title, self::MARGIN_L + 10.0, $this->y - 14.0, 'F2', 12.0);
        $this->y -= 34.0;

        if ($subtitle !== null && $subtitle !== '') {
            $this->addParagraph($subtitle, italic: true, fontSize: 9.0, colorRgb: [0.38, 0.43, 0.50]);
        }
    }

    public function addSubheading(string $text): void
    {
        $this->ensureSpace(24.0);
        $this->y -= 6.0;
        $this->appendStream("0.14 0.20 0.36 rg\n");
        $this->drawTextLine($text, self::MARGIN_L, $this->y - 11.0, 'F2', 10.5);
        $this->appendStream(sprintf("0.84 0.87 0.92 RG 0.5 w %.2f %.2f m %.2f %.2f l S\n", self::MARGIN_L, $this->y - 15.0, self::PAGE_W - self::MARGIN_R, $this->y - 15.0));
        $this->y -= 21.0;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $colorRgb
     */
    public function addParagraph(
        string $text,
        bool $bold = false,
        bool $italic = false,
        float $fontSize = 9.5,
        array $colorRgb = [0.14, 0.17, 0.23],
        float $indent = 0.0,
    ): void {
        $clean = mb_trim($text);
        if ($clean === '') {
            return;
        }

        $font = $bold ? 'F2' : ($italic ? 'F3' : 'F1');
        $lineHeight = $fontSize * 1.42;
        $lines = $this->wrapText($clean, $fontSize, self::CONTENT_W - $indent, $bold);

        foreach ($lines as $line) {
            $this->ensureSpace($lineHeight + 2.0);
            $this->appendStream(sprintf("%.3f %.3f %.3f rg\n", $colorRgb[0], $colorRgb[1], $colorRgb[2]));
            $this->drawTextLine($line, self::MARGIN_L + $indent, $this->y - $fontSize, $font, $fontSize);
            $this->y -= $lineHeight;
        }

        $this->y -= 4.0;
    }

    /**
     * @param  array<int, string>  $items
     */
    public function addBulletList(array $items, float $fontSize = 9.0): void
    {
        $lineHeight = $fontSize * 1.4;
        foreach ($items as $item) {
            $clean = mb_trim($item);
            if ($clean === '') {
                continue;
            }
            $lines = $this->wrapText($clean, $fontSize, self::CONTENT_W - 14.0, false);
            foreach ($lines as $idx => $line) {
                $this->ensureSpace($lineHeight + 2.0);
                $this->appendStream("0.15 0.18 0.24 rg\n");
                $prefix = $idx === 0 ? '- ' : '  ';
                $this->drawTextLine($prefix . $line, self::MARGIN_L + 4.0, $this->y - $fontSize, 'F1', $fontSize);
                $this->y -= $lineHeight;
            }
            $this->y -= 2.0;
        }
        $this->y -= 3.0;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $bgRgb
     * @param  array{0: float, 1: float, 2: float}  $borderRgb
     */
    public function addCalloutBox(
        string $title,
        string $body,
        array $bgRgb = [0.96, 0.97, 0.99],
        array $borderRgb = [0.68, 0.74, 0.86],
    ): void {
        $bodyLines = $this->wrapText($body, 9.0, self::CONTENT_W - 24.0, false);
        $boxH = 26.0 + (count($bodyLines) * 12.8) + 8.0;
        $this->ensureSpace($boxH + 8.0);

        $this->appendStream(sprintf(
            "%.3f %.3f %.3f rg %.3f %.3f %.3f RG 0.7 w %.2f %.2f %.2f %.2f re B\n",
            $bgRgb[0],
            $bgRgb[1],
            $bgRgb[2],
            $borderRgb[0],
            $borderRgb[1],
            $borderRgb[2],
            self::MARGIN_L,
            $this->y - $boxH,
            self::CONTENT_W,
            $boxH,
        ));

        $cy = $this->y - 16.0;
        $this->appendStream("0.15 0.20 0.35 rg\n");
        $this->drawTextLine($title, self::MARGIN_L + 10.0, $cy, 'F2', 9.5);
        $cy -= 14.0;
        $this->appendStream("0.22 0.26 0.32 rg\n");
        foreach ($bodyLines as $line) {
            $this->drawTextLine($line, self::MARGIN_L + 10.0, $cy, 'F1', 9.0);
            $cy -= 12.8;
        }

        $this->y -= ($boxH + 8.0);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     * @param  array<int, float>  $colWidths
     */
    public function addTable(array $headers, array $rows, array $colWidths): void
    {
        $headerH = 18.0;
        $rowH = 16.0;

        $drawHeader = function () use ($headers, $colWidths, $headerH, $rowH): void {
            $this->ensureSpace($headerH + $rowH + 4.0);
            $this->appendStream(sprintf(
                "0.91 0.93 0.97 rg %.2f %.2f %.2f %.2f re f\n",
                self::MARGIN_L,
                $this->y - $headerH,
                self::CONTENT_W,
                $headerH,
            ));
            $this->appendStream("0.14 0.19 0.31 rg\n");
            $x = self::MARGIN_L + 4.0;
            foreach ($headers as $idx => $h) {
                $w = $colWidths[$idx] ?? 80.0;
                $this->drawTextLine($this->truncateToWidth($h, 8.5, $w - 6.0, true), $x, $this->y - 12.0, 'F2', 8.5);
                $x += $w;
            }
            $this->y -= $headerH;
        };

        $drawHeader();

        foreach ($rows as $rowIndex => $row) {
            if ($this->y - $rowH < self::MARGIN_B) {
                $this->startPage();
                $drawHeader();
            }

            if ($rowIndex % 2 === 1) {
                $this->appendStream(sprintf(
                    "0.98 0.98 0.99 rg %.2f %.2f %.2f %.2f re f\n",
                    self::MARGIN_L,
                    $this->y - $rowH,
                    self::CONTENT_W,
                    $rowH,
                ));
            }

            $this->appendStream("0.18 0.21 0.27 rg\n");
            $x = self::MARGIN_L + 4.0;
            foreach ($colWidths as $idx => $w) {
                $cell = (string) ($row[$idx] ?? '');
                $this->drawTextLine($this->truncateToWidth($cell, 8.2, $w - 6.0, false), $x, $this->y - 11.2, 'F1', 8.2);
                $x += $w;
            }
            $this->appendStream(sprintf("0.90 0.92 0.95 RG 0.3 w %.2f %.2f m %.2f %.2f l S\n", self::MARGIN_L, $this->y - $rowH, self::PAGE_W - self::MARGIN_R, $this->y - $rowH));
            $this->y -= $rowH;
        }

        $this->y -= 8.0;
    }

    /**
     * Native vector bar chart rendered with PDF path commands.
     *
     * @param  array<int, array{label: string, value: float}>  $items
     */
    public function addVectorBarChart(string $title, array $items, float $height = 125.0): void
    {
        if ($items === []) {
            return;
        }

        $this->ensureSpace($height + 36.0);
        $this->appendStream("0.15 0.20 0.35 rg\n");
        $this->drawTextLine($title, self::MARGIN_L, $this->y - 10.0, 'F2', 9.5);
        $this->y -= 16.0;

        $chartTop = $this->y;
        $chartBottom = $chartTop - $height;
        $plotLeft = self::MARGIN_L + 36.0;
        $plotRight = self::PAGE_W - self::MARGIN_R - 8.0;
        $plotW = $plotRight - $plotLeft;
        $plotBottom = $chartBottom + 20.0;
        $plotTop = $chartTop - 10.0;
        $plotH = max(20.0, $plotTop - $plotBottom);

        // Background box
        $this->appendStream(sprintf("0.98 0.99 1.0 rg 0.86 0.89 0.93 RG 0.5 w %.2f %.2f %.2f %.2f re B\n", self::MARGIN_L, $chartBottom, self::CONTENT_W, $height));

        $maxVal = max(1.0, max(array_map(static fn(array $i): float => max(0.0, (float) $i['value']), $items)));

        // Horizontal grid lines (0, 50%, 100%)
        foreach ([0.0, 0.5, 1.0] as $frac) {
            $gy = $plotBottom + ($frac * $plotH);
            $this->appendStream(sprintf("0.88 0.90 0.94 RG 0.4 w %.2f %.2f m %.2f %.2f l S\n", $plotLeft, $gy, $plotRight, $gy));
            $this->appendStream("0.45 0.50 0.58 rg\n");
            $this->drawTextLine(number_format($maxVal * $frac, 1), self::MARGIN_L + 4.0, $gy - 2.5, 'F1', 7.2);
        }

        $count = count($items);
        $slotW = $plotW / max(1, $count);
        $barW = min(28.0, max(4.0, $slotW * 0.62));

        foreach ($items as $idx => $item) {
            $val = max(0.0, (float) $item['value']);
            $barH = ($val / $maxVal) * $plotH;
            $bx = $plotLeft + ($idx * $slotW) + (($slotW - $barW) / 2.0);
            $this->appendStream(sprintf("0.25 0.42 0.78 rg %.2f %.2f %.2f %.2f re f\n", $bx, $plotBottom, $barW, $barH));
            $this->appendStream("0.28 0.33 0.42 rg\n");
            $lbl = $this->truncateToWidth($item['label'], 6.8, max(16.0, $slotW - 2.0), false);
            $this->drawTextLine($lbl, $bx, $chartBottom + 7.0, 'F1', 6.8);
        }

        $this->y = $chartBottom - 10.0;
    }

    /**
     * Native vector line chart rendered with PDF polyline commands.
     *
     * @param  array<int, array{label: string, value: float}>  $points
     */
    public function addVectorLineChart(string $title, array $points, float $minY = 0.0, float $maxY = 5.0, float $height = 115.0): void
    {
        if (count($points) < 2) {
            return;
        }

        $this->ensureSpace($height + 34.0);
        $this->appendStream("0.15 0.20 0.35 rg\n");
        $this->drawTextLine($title, self::MARGIN_L, $this->y - 10.0, 'F2', 9.5);
        $this->y -= 16.0;

        $chartTop = $this->y;
        $chartBottom = $chartTop - $height;
        $plotLeft = self::MARGIN_L + 34.0;
        $plotRight = self::PAGE_W - self::MARGIN_R - 8.0;
        $plotW = $plotRight - $plotLeft;
        $plotBottom = $chartBottom + 18.0;
        $plotTop = $chartTop - 10.0;
        $plotH = max(20.0, $plotTop - $plotBottom);
        $spanY = max(0.001, $maxY - $minY);

        $this->appendStream(sprintf("0.98 0.99 1.0 rg 0.86 0.89 0.93 RG 0.5 w %.2f %.2f %.2f %.2f re B\n", self::MARGIN_L, $chartBottom, self::CONTENT_W, $height));

        foreach ([0.0, 0.5, 1.0] as $frac) {
            $gy = $plotBottom + ($frac * $plotH);
            $this->appendStream(sprintf("0.88 0.90 0.94 RG 0.4 w %.2f %.2f m %.2f %.2f l S\n", $plotLeft, $gy, $plotRight, $gy));
            $this->appendStream("0.45 0.50 0.58 rg\n");
            $this->drawTextLine(number_format($minY + ($frac * $spanY), 1), self::MARGIN_L + 4.0, $gy - 2.5, 'F1', 7.2);
        }

        $n = count($points);
        $stepX = $plotW / max(1, $n - 1);

        $this->appendStream("0.16 0.52 0.42 RG 1.4 w\n");
        $coords = [];
        foreach ($points as $idx => $pt) {
            $px = $plotLeft + ($idx * $stepX);
            $norm = max(0.0, min(1.0, (((float) $pt['value']) - $minY) / $spanY));
            $py = $plotBottom + ($norm * $plotH);
            $coords[] = [$px, $py, $pt['label']];
            $this->appendStream(sprintf("%.2f %.2f %s\n", $px, $py, $idx === 0 ? 'm' : 'l'));
        }
        $this->appendStream("S\n");

        // Dots & sparse x-axis labels
        $labelStep = max(1, (int) ceil($n / 8));
        foreach ($coords as $idx => [$px, $py, $lbl]) {
            $this->appendStream(sprintf("0.16 0.52 0.42 rg %.2f %.2f 3.2 3.2 re f\n", $px - 1.6, $py - 1.6));
            if ($idx % $labelStep === 0 || $idx === $n - 1) {
                $this->appendStream("0.32 0.37 0.45 rg\n");
                $this->drawTextLine($this->truncateToWidth($lbl, 6.8, 42.0, false), max($plotLeft, $px - 12.0), $chartBottom + 6.0, 'F1', 6.8);
            }
        }

        $this->y = $chartBottom - 10.0;
    }

    /**
     * Embeds a JPEG or 8-bit PNG binary image directly into the PDF without GD/Imagick.
     * Falls back cleanly to a metadata card for unsupported formats.
     */
    public function addImage(string $binary, string $mimeType, string $caption, float $maxW = 240.0, float $maxH = 170.0): void
    {
        $parsed = $this->parseImage($binary, $mimeType);
        if ($parsed === null) {
            $this->addCalloutBox('Attachment Reference', $caption . ' [' . $mimeType . ' — non-raster or unsupported inline format; original file preserved]');

            return;
        }

        $scale = min($maxW / max(1, $parsed['width']), $maxH / max(1, $parsed['height']), 1.0);
        $drawW = max(24.0, $parsed['width'] * $scale);
        $drawH = max(24.0, $parsed['height'] * $scale);

        $this->ensureSpace($drawH + 28.0);

        $imgIndex = count($this->images) + 1;
        $imgName = 'Im' . $imgIndex;
        $this->images[$imgIndex] = array_merge($parsed, ['name' => $imgName]);

        $imgY = $this->y - $drawH;
        $this->appendStream(sprintf(
            "q %.2f 0 0 %.2f %.2f %.2f cm /%s Do Q\n",
            $drawW,
            $drawH,
            self::MARGIN_L,
            $imgY,
            $imgName,
        ));
        $this->appendStream(sprintf("0.82 0.85 0.90 RG 0.5 w %.2f %.2f %.2f %.2f re S\n", self::MARGIN_L, $imgY, $drawW, $drawH));

        $this->y = $imgY - 12.0;
        $this->addParagraph($caption, italic: true, fontSize: 8.2, colorRgb: [0.35, 0.40, 0.48]);
    }

    public function output(): string
    {
        if ($this->pages === []) {
            $this->startPage();
        }

        $this->populateTableOfContents();
        $this->stampHeadersAndFooters();

        // Build PDF 1.4 object table
        $objects = [];
        $objId = 1;

        $catalogId = $objId++;
        $pagesId = $objId++;
        $font1Id = $objId++;
        $font2Id = $objId++;
        $font3Id = $objId++;

        $objects[$font1Id] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[$font2Id] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[$font3Id] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>';

        $imageXObjMap = [];
        foreach ($this->images as $img) {
            $id = $objId++;
            $imageXObjMap[$img['name']] = $id;
            $dict = sprintf(
                '<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /%s /BitsPerComponent %d /Filter /%s /Length %d >>',
                $img['width'],
                $img['height'],
                $img['color_space'],
                $img['bits'],
                $img['filter'],
                mb_strlen($img['data'], '8bit'),
            );
            $objects[$id] = $dict . "\nstream\n" . $img['data'] . "\nendstream";
        }

        $xObjEntries = [];
        foreach ($imageXObjMap as $name => $id) {
            $xObjEntries[] = sprintf('/%s %d 0 R', $name, $id);
        }
        $xObjDict = $xObjEntries !== [] ? ' /XObject << ' . implode(' ', $xObjEntries) . ' >>' : '';

        $pageIds = [];
        foreach ($this->pages as $pageStream) {
            $contentId = $objId++;
            $pageId = $objId++;
            $pageIds[] = $pageId;

            $compressed = gzcompress($pageStream, 6);
            if ($compressed !== false) {
                $objects[$contentId] = sprintf(
                    "<< /Filter /FlateDecode /Length %d >>\nstream\n%s\nendstream",
                    mb_strlen($compressed, '8bit'),
                    $compressed,
                );
            } else {
                $objects[$contentId] = sprintf(
                    "<< /Length %d >>\nstream\n%s\nendstream",
                    mb_strlen($pageStream, '8bit'),
                    $pageStream,
                );
            }

            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R /F3 %d 0 R >>%s >> /Contents %d 0 R >>',
                $pagesId,
                self::PAGE_W,
                self::PAGE_H,
                $font1Id,
                $font2Id,
                $font3Id,
                $xObjDict,
                $contentId,
            );
        }

        $kidsStr = implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $pageIds));
        $objects[$pagesId] = sprintf('<< /Type /Pages /Kids [ %s ] /Count %d >>', $kidsStr, count($pageIds));
        $objects[$catalogId] = sprintf('<< /Type /Catalog /Pages %d 0 R >>', $pagesId);

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];
        $maxId = max(array_keys($objects));

        for ($i = 1; $i <= $maxId; $i++) {
            $offsets[$i] = mb_strlen($pdf, '8bit');
            $pdf .= $i . " 0 obj\n" . $objects[$i] . "\nendobj\n";
        }

        $xrefOffset = mb_strlen($pdf, '8bit');
        $pdf .= sprintf("xref\n0 %d\n0000000000 65535 f \n", $maxId + 1);
        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= sprintf(
            "trailer\n<< /Size %d /Root %d 0 R >>\nstartxref\n%d\n%%%%EOF\n",
            $maxId + 1,
            $catalogId,
            $xrefOffset,
        );

        return $pdf;
    }

    private function startPage(bool $isCover = false): void
    {
        $this->currentPage = count($this->pages) + 1;
        $this->pages[$this->currentPage] = '';
        $this->coverPages[$this->currentPage] = $isCover;
        $this->y = self::PAGE_H - self::MARGIN_T;
    }

    private function ensureSpace(float $neededHeight): void
    {
        if ($this->currentPage === 0) {
            $this->startPage();
        }
        if ($this->y - $neededHeight < self::MARGIN_B) {
            $this->startPage();
        }
    }

    private function populateTableOfContents(): void
    {
        if ($this->tocPageIndex === null || !isset($this->pages[$this->tocPageIndex])) {
            return;
        }

        $savedPage = $this->currentPage;
        $savedY = $this->y;

        $this->currentPage = $this->tocPageIndex;
        $this->y = self::PAGE_H - self::MARGIN_T;

        $this->appendStream("0.18 0.24 0.48 rg\n");
        $this->drawTextLine('TABLE OF CONTENTS', self::MARGIN_L, $this->y - 16.0, 'F2', 15.0);
        $this->appendStream(sprintf("0.18 0.24 0.48 RG 1.2 w %.2f %.2f m %.2f %.2f l S\n", self::MARGIN_L, $this->y - 23.0, self::PAGE_W - self::MARGIN_R, $this->y - 23.0));
        $this->y -= 40.0;

        foreach ($this->tocEntries as $entry) {
            if ($this->y < self::MARGIN_B + 16.0) {
                break;
            }
            $this->appendStream("0.15 0.18 0.24 rg\n");
            $this->drawTextLine($this->truncateToWidth($entry['title'], 10.0, self::CONTENT_W - 44.0, false), self::MARGIN_L, $this->y, 'F1', 10.0);
            $this->appendStream("0.36 0.42 0.52 rg\n");
            $this->drawTextLine('p. ' . $entry['page'], self::PAGE_W - self::MARGIN_R - 32.0, $this->y, 'F2', 9.5);
            $this->appendStream(sprintf("0.90 0.92 0.95 RG 0.3 w %.2f %.2f m %.2f %.2f l S\n", self::MARGIN_L, $this->y - 5.0, self::PAGE_W - self::MARGIN_R, $this->y - 5.0));
            $this->y -= 21.0;
        }

        $this->currentPage = $savedPage;
        $this->y = $savedY;
    }

    private function stampHeadersAndFooters(): void
    {
        $total = count($this->pages);
        foreach ($this->pages as $pageNum => $stream) {
            if (($this->coverPages[$pageNum] ?? false) === true) {
                continue;
            }

            $chrome = '';
            // Running header
            $chrome .= "0.48 0.52 0.60 rg\n";
            $chrome .= $this->buildTextCmd($this->runningHeader, self::MARGIN_L, self::PAGE_H - 34.0, 'F3', 8.0);
            $chrome .= sprintf("0.88 0.90 0.94 RG 0.4 w %.2f %.2f m %.2f %.2f l S\n", self::MARGIN_L, self::PAGE_H - 40.0, self::PAGE_W - self::MARGIN_R, self::PAGE_H - 40.0);

            // Running footer + page number
            $chrome .= sprintf("0.88 0.90 0.94 RG 0.4 w %.2f %.2f m %.2f %.2f l S\n", self::MARGIN_L, 38.0, self::PAGE_W - self::MARGIN_R, 38.0);
            $chrome .= "0.45 0.50 0.58 rg\n";
            $chrome .= $this->buildTextCmd('JournalOS Evidence-Based Personal Archive', self::MARGIN_L, 25.0, 'F1', 7.8);
            $pageLabel = sprintf('Page %d of %d', $pageNum, $total);
            $chrome .= $this->buildTextCmd($pageLabel, self::PAGE_W - self::MARGIN_R - 56.0, 25.0, 'F2', 8.0);

            $this->pages[$pageNum] = $chrome . $stream;
        }
    }

    private function appendStream(string $cmd): void
    {
        $this->pages[$this->currentPage] .= $cmd;
    }

    private function drawTextLine(string $text, float $x, float $y, string $font, float $size): void
    {
        $this->appendStream($this->buildTextCmd($text, $x, $y, $font, $size));
    }

    private function buildTextCmd(string $text, float $x, float $y, string $font, float $size): string
    {
        $encoded = $this->encodePdfText($text);

        return sprintf("BT /%s %.2f Tf %.2f %.2f Td (%s) Tj ET\n", $font, $size, $x, $y, $encoded);
    }

    private function encodePdfText(string $text): string
    {
        $normalized = str_replace(
            ["\r\n", "\r", "\n", "\t", '—', '–', '•', '→', '↔', '…', '“', '”', '‘', '’'],
            [' ', ' ', ' ', ' ', '-', '-', '*', '->', '<->', '...', '"', '"', "'", "'"],
            $text,
        );
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $normalized);
        $raw = is_string($converted) ? $converted : preg_replace('/[^\x20-\x7E]/', '?', $normalized) ?? '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $raw);
    }

    /**
     * @return array<int, string>
     */
    private function wrapText(string $text, float $fontSize, float $maxWidth, bool $bold): array
    {
        $avgCharW = $fontSize * ($bold ? 0.56 : 0.52);
        $maxChars = max(12, (int) floor($maxWidth / max(1.0, $avgCharW)));

        $paragraphs = preg_split('/\r?\n/', $text) ?: [$text];
        $lines = [];
        foreach ($paragraphs as $para) {
            $words = preg_split('/\s+/u', mb_trim($para)) ?: [];
            $current = '';
            foreach ($words as $word) {
                if ($word === '') {
                    continue;
                }
                if ($current === '') {
                    $current = $word;
                } elseif (mb_strlen($current) + 1 + mb_strlen($word) <= $maxChars) {
                    $current .= ' ' . $word;
                } else {
                    $lines[] = $current;
                    $current = $word;
                }
            }
            if ($current !== '') {
                $lines[] = $current;
            }
        }

        return $lines !== [] ? $lines : [''];
    }

    private function truncateToWidth(string $text, float $fontSize, float $maxWidth, bool $bold): string
    {
        $avgCharW = $fontSize * ($bold ? 0.56 : 0.52);
        $maxChars = max(4, (int) floor($maxWidth / max(1.0, $avgCharW)));
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }

        return mb_substr($text, 0, max(1, $maxChars - 3)) . '...';
    }

    /**
     * Pure PHP parser for JPEG (/DCTDecode) and 8-bit PNG (/FlateDecode).
     *
     * @return array{width: int, height: int, bits: int, color_space: string, filter: string, data: string}|null
     */
    private function parseImage(string $binary, string $mimeType): ?array
    {
        $len = mb_strlen($binary, '8bit');
        if ($len < 16) {
            return null;
        }

        // JPEG magic bytes FF D8
        if (str_starts_with($binary, "\xFF\xD8")) {
            return $this->parseJpeg($binary);
        }

        // PNG magic bytes 89 50 4E 47 0D 0A 1A 0A
        if (str_starts_with($binary, "\x89PNG\r\n\x1A\n")) {
            return $this->parsePng($binary);
        }

        return null;
    }

    /**
     * @return array{width: int, height: int, bits: int, color_space: string, filter: string, data: string}|null
     */
    private function parseJpeg(string $binary): ?array
    {
        $len = mb_strlen($binary, '8bit');
        $offset = 2;
        while ($offset + 9 < $len) {
            if (ord($binary[$offset]) !== 0xFF) {
                $offset++;
                continue;
            }
            while ($offset < $len && ord($binary[$offset]) === 0xFF) {
                $offset++;
            }
            if ($offset >= $len) {
                break;
            }
            $marker = ord($binary[$offset++]);
            if ($marker === 0xD8 || $marker === 0xD9 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                continue;
            }
            if ($offset + 2 > $len) {
                break;
            }
            $segLen = (ord($binary[$offset]) << 8) | ord($binary[$offset + 1]);
            if ($segLen < 2 || $offset + $segLen > $len) {
                break;
            }
            // SOF0..SOF2
            if ($marker === 0xC0 || $marker === 0xC1 || $marker === 0xC2) {
                $bits = ord($binary[$offset + 2]);
                $height = (ord($binary[$offset + 3]) << 8) | ord($binary[$offset + 4]);
                $width = (ord($binary[$offset + 5]) << 8) | ord($binary[$offset + 6]);
                $components = ord($binary[$offset + 7]);
                $cs = match ($components) {
                    1 => 'DeviceGray',
                    4 => 'DeviceCMYK',
                    default => 'DeviceRGB',
                };
                if ($width > 0 && $height > 0) {
                    return [
                        'width' => $width,
                        'height' => $height,
                        'bits' => $bits,
                        'color_space' => $cs,
                        'filter' => 'DCTDecode',
                        'data' => $binary,
                    ];
                }
            }
            $offset += $segLen;
        }

        return null;
    }

    /**
     * @return array{width: int, height: int, bits: int, color_space: string, filter: string, data: string}|null
     */
    private function parsePng(string $binary): ?array
    {
        $len = mb_strlen($binary, '8bit');
        $pos = 8;
        $width = 0;
        $height = 0;
        $bitDepth = 0;
        $colorType = -1;
        $idat = '';

        while ($pos + 12 <= $len) {
            $chunkLen = unpack('N', mb_substr($binary, $pos, 4, '8bit'))[1] ?? 0;
            $chunkType = mb_substr($binary, $pos + 4, 4, '8bit');
            $chunkData = mb_substr($binary, $pos + 8, $chunkLen, '8bit');
            $pos += 12 + $chunkLen;

            if ($chunkType === 'IHDR' && mb_strlen($chunkData, '8bit') >= 13) {
                $ihdr = unpack('Nwidth/Nheight/Cbits/Ccolor/Ccomp/Cfilter/Cinterlace', $chunkData);
                if (!is_array($ihdr) || $ihdr['interlace'] !== 0) {
                    return null;
                }
                $width = (int) $ihdr['width'];
                $height = (int) $ihdr['height'];
                $bitDepth = (int) $ihdr['bits'];
                $colorType = (int) $ihdr['color'];
            } elseif ($chunkType === 'IDAT') {
                $idat .= $chunkData;
            } elseif ($chunkType === 'IEND') {
                break;
            }
        }

        if ($width <= 0 || $height <= 0 || $bitDepth !== 8 || !in_array($colorType, [0, 2, 6], true) || $idat === '') {
            return null;
        }

        $inflated = @gzuncompress($idat);
        if (!is_string($inflated)) {
            return null;
        }

        $bpp = match ($colorType) {
            0 => 1,
            2 => 3,
            6 => 4,
        };
        $stride = $width * $bpp;
        if (mb_strlen($inflated, '8bit') < $height * ($stride + 1)) {
            return null;
        }

        $prevRow = str_repeat("\x00", $stride);
        $rawOut = '';
        $offset = 0;

        for ($r = 0; $r < $height; $r++) {
            $filterType = ord($inflated[$offset++]);
            $scanline = mb_substr($inflated, $offset, $stride, '8bit');
            $offset += $stride;

            $recon = '';
            for ($i = 0; $i < $stride; $i++) {
                $x = ord($scanline[$i]);
                $a = $i >= $bpp ? ord($recon[$i - $bpp]) : 0;
                $b = ord($prevRow[$i]);
                $c = $i >= $bpp ? ord($prevRow[$i - $bpp]) : 0;

                $val = match ($filterType) {
                    0 => $x,
                    1 => ($x + $a) & 0xFF,
                    2 => ($x + $b) & 0xFF,
                    3 => ($x + intdiv($a + $b, 2)) & 0xFF,
                    4 => ($x + $this->paethPredictor($a, $b, $c)) & 0xFF,
                    default => $x,
                };
                $recon .= chr($val);
            }
            $prevRow = $recon;

            if ($colorType === 6) {
                // Strip alpha onto white background so PDF DeviceRGB stays clean
                for ($p = 0; $p < $stride; $p += 4) {
                    $alpha = ord($recon[$p + 3]) / 255.0;
                    $rCh = (int) round(ord($recon[$p]) * $alpha + 255.0 * (1.0 - $alpha));
                    $gCh = (int) round(ord($recon[$p + 1]) * $alpha + 255.0 * (1.0 - $alpha));
                    $bCh = (int) round(ord($recon[$p + 2]) * $alpha + 255.0 * (1.0 - $alpha));
                    $rawOut .= chr($rCh) . chr($gCh) . chr($bCh);
                }
            } else {
                $rawOut .= $recon;
            }
        }

        $compressed = gzcompress($rawOut, 6);
        if ($compressed === false) {
            return null;
        }

        return [
            'width' => $width,
            'height' => $height,
            'bits' => 8,
            'color_space' => $colorType === 0 ? 'DeviceGray' : 'DeviceRGB',
            'filter' => 'FlateDecode',
            'data' => $compressed,
        ];
    }

    private function paethPredictor(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);

        if ($pa <= $pb && $pa <= $pc) {
            return $a;
        }

        return $pb <= $pc ? $b : $c;
    }
}
