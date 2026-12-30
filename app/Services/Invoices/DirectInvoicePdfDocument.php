<?php

namespace App\Services\Invoices;

/**
 * Draws the proforma invoice with the same layout as the admin preview, without
 * an external converter. Takes plain data only: callers resolve records, money
 * formatting and local image bytes.
 */
final class DirectInvoicePdfDocument
{
    private const WIDTH = 595.28;

    private const HEIGHT = 841.89;

    private const LEFT = 48.0;

    private const RIGHT = 547.28;

    private const BOTTOM = 52.0;

    private const NAVY = '051e44';

    private const BODY = '26364b';

    private const MUTED = '52637a';

    private const CODE = '355f91';

    private const LINE = 'e2e7ed';

    private const HEADER_FILL = 'f7f9fb';

    private const PILLS = [
        'paid' => ['e7f3eb', '236d4c'], 'awaiting' => ['fff1df', '8b5419'], 'processing' => ['eaf0fb', '355f91'],
        'failed' => ['fcece9', 'a33e32'], 'neutral' => ['edf1f5', '5a6c7f'],
    ];

    /** Helvetica and Helvetica-Bold advance widths for characters 32-126. */
    private const WIDTHS = [
        'F1' => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015,
            667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333,
            556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        'F2' => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975,
            722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333,
            556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];

    /** @var list<string> */
    private array $pages = [];

    private string $stream = '';

    private float $y = 0;

    /** @var array<string,array{data:string,width:int,height:int}> */
    private array $images = [];

    /**
     * @param array{
     *   title:string, number:string, status:string, tone:string, logo:?string, brand:string,
     *   billTo:list<string>, meta:list<array{0:string,1:string}>, delivery:string,
     *   items:list<array{name:string,code:string,details:list<string>,quantity:string,unit:string,total:string,image:?string}>,
     *   totals:list<array{0:string,1:string}>, total:array{0:string,1:string}, after:list<array{0:string,1:string}>,
     *   terms:string, footer:string
     * } $data
     */
    public function render(array $data): string
    {
        $this->pages = [];
        $this->images = [];
        $this->startPage();
        $this->header($data);
        $this->parties($data);
        $this->items($data['items']);
        $this->totals($data);
        $this->terms($data);
        $this->pages[] = $this->stream;

        return $this->assemble($data['title']);
    }

    private function header(array $data): void
    {
        $top = self::HEIGHT - 48;
        $logo = $data['logo'] !== null ? $this->image($data['logo']) : null;
        if ($logo !== null) {
            $this->drawImage($logo, self::LEFT, $top - 46, 132, 42);
        } else {
            $this->text(self::LEFT, $top - 30, $data['brand'], 16, 'F2', self::NAVY);
        }
        $this->textRight(self::RIGHT, $top - 10, 'PROFORMA INVOICE', 13, 'F2', self::NAVY);
        $this->textRight(self::RIGHT, $top - 26, $data['number'], 10, 'F2', self::BODY);
        [$fill, $ink] = self::PILLS[$data['tone']] ?? self::PILLS['neutral'];
        $width = $this->width($data['status'], 7.5, 'F2') + 14;
        $this->rect(self::RIGHT - $width, $top - 47, $width, 14, $fill);
        $this->text(self::RIGHT - $width + 7, $top - 42.5, $data['status'], 7.5, 'F2', $ink);
        $this->rule($top - 58);
        $this->y = $top - 80;
    }

    private function parties(array $data): void
    {
        $start = $this->y;
        $this->text(self::LEFT, $this->y, 'BILL TO', 7.5, 'F2', self::MUTED);
        $this->y -= 14;
        foreach ($data['billTo'] as $index => $value) {
            foreach ($this->wrap($value, 290, 9, $index === 0 ? 'F2' : 'F1') as $line) {
                $this->ensure(13);
                $this->text(self::LEFT, $this->y, $line, 9, $index === 0 ? 'F2' : 'F1', self::BODY);
                $this->y -= 13;
            }
        }
        $left = $this->y;
        $right = $start;
        foreach ($data['meta'] as [$label, $value]) {
            $this->textRight(self::RIGHT, $right, $label, 7.5, 'F1', self::MUTED);
            $right -= 12;
            foreach ($this->wrap($value, 190, 9, 'F1') as $line) {
                $this->textRight(self::RIGHT, $right, $line, 9, 'F1', self::BODY);
                $right -= 12;
            }
            $right -= 6;
        }
        // A long address may already have moved on to a new page.
        $this->y = $this->pages === [] ? min($left, $right) - 10 : $left - 10;
        if ($data['delivery'] !== '') {
            foreach ($this->wrap('Delivery address: '.$data['delivery'], self::RIGHT - self::LEFT, 8, 'F1') as $line) {
                $this->ensure(12);
                $this->text(self::LEFT, $this->y, $line, 8, 'F1', self::MUTED);
                $this->y -= 12;
            }
            $this->y -= 8;
        }
    }

    private function tableHeader(): void
    {
        $this->rect(self::LEFT, $this->y - 22, self::RIGHT - self::LEFT, 22, self::HEADER_FILL);
        $baseline = $this->y - 14;
        $this->text(self::LEFT + 10, $baseline, 'Item / NPS product code', 8, 'F2', self::MUTED);
        $this->textRight(392, $baseline, 'Qty', 8, 'F2', self::MUTED);
        $this->textRight(468, $baseline, 'Unit price', 8, 'F2', self::MUTED);
        $this->textRight(self::RIGHT - 10, $baseline, 'Total', 8, 'F2', self::MUTED);
        $this->y -= 22;
    }

    private function items(array $items): void
    {
        $this->ensure(90);
        $this->tableHeader();
        foreach ($items as $item) {
            $image = $item['image'] !== null ? $this->image($item['image']) : null;
            $textX = self::LEFT + ($image !== null ? 62 : 10);
            $width = 376 - $textX;
            $lines = [];
            foreach ($this->wrap($item['name'], $width, 9, 'F2') as $line) {
                $lines[] = [$line, 9, 'F2', self::NAVY];
            }
            foreach ($item['code'] !== '' ? $this->wrap($item['code'], $width, 8, 'F1') : [] as $line) {
                $lines[] = [$line, 8, 'F1', self::CODE];
            }
            foreach ($item['details'] as $detail) {
                foreach ($this->wrap($detail, $width, 8, 'F1') as $line) {
                    $lines[] = [$line, 8, 'F1', self::MUTED];
                }
            }
            $height = max(count($lines) * 12, $image !== null ? 46 : 12) + 14;
            if ($this->y - min($height, 600) < self::BOTTOM) {
                $this->newPage();
                $this->tableHeader();
            }
            $middle = $this->y - min($height, 74) / 2 - 3;
            $this->textRight(392, $middle, $item['quantity'], 9, 'F1', self::BODY);
            $this->textRight(468, $middle, $item['unit'], 9, 'F1', self::BODY);
            $this->textRight(self::RIGHT - 10, $middle, $item['total'], 9, 'F1', self::BODY);
            if ($image !== null) {
                $this->drawImage($image, self::LEFT + 10, $this->y - 53, 44, 44);
            }
            $top = $this->y;
            $this->y -= 16;
            foreach ($lines as [$line, $size, $font, $color]) {
                // A specification taller than the page continues on the next one.
                if ($this->y < self::BOTTOM) {
                    $this->newPage();
                    $top = $this->y;
                    $this->y -= 16;
                }
                $this->text($textX, $this->y, $line, $size, $font, $color);
                $this->y -= 12;
            }
            $this->y = min($this->y + 4, $image !== null ? $top - 60 : $this->y + 4);
            $this->rule($this->y);
        }
        $this->y -= 20;
    }

    private function totals(array $data): void
    {
        $this->ensure((count($data['totals']) + count($data['after'])) * 18 + 40);
        $left = 332;
        foreach ($data['totals'] as [$label, $value]) {
            $this->text($left, $this->y, $label, 9, 'F1', self::MUTED);
            $this->textRight(self::RIGHT, $this->y, $value, 9, 'F2', self::NAVY);
            $this->y -= 18;
        }
        $this->rule($this->y + 6, $left);
        $this->y -= 14;
        $this->text($left, $this->y, $data['total'][0], 12, 'F2', self::NAVY);
        $this->textRight(self::RIGHT, $this->y, $data['total'][1], 12, 'F2', self::NAVY);
        $this->y -= 20;
        foreach ($data['after'] as [$label, $value]) {
            $this->text($left, $this->y, $label, 9, 'F1', self::BODY);
            $this->textRight(self::RIGHT, $this->y, $value, 9, 'F2', self::NAVY);
            $this->y -= 18;
        }
        $this->y -= 4;
    }

    private function terms(array $data): void
    {
        $this->ensure(70);
        $this->rule($this->y);
        $this->y -= 22;
        $this->text(self::LEFT, $this->y, 'Payment terms', 10, 'F2', self::NAVY);
        $this->y -= 18;
        foreach ($this->wrap($data['terms'], self::RIGHT - self::LEFT, 9, 'F1') as $line) {
            $this->ensure(13);
            $this->text(self::LEFT, $this->y, $line, 9, 'F1', self::BODY);
            $this->y -= 13;
        }
        $this->ensure(24);
        $this->y -= 12;
        $this->text(self::LEFT, $this->y, $data['footer'], 8, 'F1', self::MUTED);
    }

    private function startPage(): void
    {
        $this->stream = '';
        // The card's navy top border.
        $this->rect(24, self::HEIGHT - 29, self::WIDTH - 48, 5, self::NAVY);
        $this->y = self::HEIGHT - 58;
    }

    private function newPage(): void
    {
        $this->pages[] = $this->stream;
        $this->startPage();
    }

    private function ensure(float $height): void
    {
        if ($this->y - $height < self::BOTTOM) {
            $this->newPage();
        }
    }

    private function encode(string $value): string
    {
        $value = str_replace(["\u{2212}", "\t"], ['-', ' '], $value);
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);

        return preg_replace('/[\x00-\x1F\x7F]/', ' ', $encoded === false ? preg_replace('/[^\x20-\x7E]/', '?', $value) : $encoded);
    }

    private function width(string $value, float $size, string $font): float
    {
        $units = 0;
        foreach (str_split($this->encode($value)) as $character) {
            $code = ord($character);
            $units += match (true) {
                $code >= 32 && $code <= 126 => self::WIDTHS[$font][$code - 32],
                $code === 0x97 => 1000,
                $code === 0xB7 => 278,
                default => 600,
            };
        }

        return $units * $size / 1000;
    }

    /** @return list<string> */
    private function wrap(string $value, float $width, float $size, string $font): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $value) ?: [$value] as $paragraph) {
            $line = '';
            foreach (preg_split('/ +/', trim($paragraph)) as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if ($this->width($candidate, $size, $font) <= $width) {
                    $line = $candidate;

                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
                $line = '';
                foreach (mb_str_split($word) as $character) {
                    if ($line !== '' && $this->width($line.$character, $size, $font) > $width) {
                        $lines[] = $line;
                        $line = '';
                    }
                    $line .= $character;
                }
            }
            $lines[] = $line;
        }

        return $lines;
    }

    private function color(string $hex): string
    {
        return implode(' ', array_map(static fn (string $pair): string => sprintf('%.3F', hexdec($pair) / 255), str_split($hex, 2)));
    }

    private function text(float $x, float $y, string $value, float $size, string $font, string $color): void
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->encode($value));
        $this->stream .= sprintf("BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $font, $size, $this->color($color), $x, $y, $escaped);
    }

    private function textRight(float $right, float $y, string $value, float $size, string $font, string $color): void
    {
        $this->text($right - $this->width($value, $size, $font), $y, $value, $size, $font, $color);
    }

    private function rect(float $x, float $y, float $width, float $height, string $color): void
    {
        $this->stream .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $this->color($color), $x, $y, $width, $height);
    }

    private function rule(float $y, float $from = self::LEFT): void
    {
        $this->rect($from, $y, self::RIGHT - $from, 0.75, self::LINE);
    }

    /** Re-encode any supported image onto white as a JPEG the PDF can embed directly. */
    private function image(string $bytes): ?string
    {
        $key = 'I'.substr(hash('sha256', $bytes), 0, 12);
        if (isset($this->images[$key])) {
            return $key;
        }
        $size = function_exists('imagecreatefromstring') ? @getimagesizefromstring($bytes) : false;
        if (! $size || $size[0] * $size[1] > 25_000_000 || ! ($source = @imagecreatefromstring($bytes))) {
            return null;
        }
        $scale = min(1, 600 / max($size[0], $size[1]));
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
        ob_start();
        imagejpeg($canvas, null, 88);
        $this->images[$key] = ['data' => (string) ob_get_clean(), 'width' => $width, 'height' => $height];

        return $key;
    }

    /** Fit inside the box without distortion; aligned left, centred vertically. */
    private function drawImage(string $key, float $x, float $y, float $boxWidth, float $boxHeight): void
    {
        $scale = min($boxWidth / $this->images[$key]['width'], $boxHeight / $this->images[$key]['height']);
        $width = $this->images[$key]['width'] * $scale;
        $height = $this->images[$key]['height'] * $scale;
        $this->stream .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n", $width, $height, $x, $y + ($boxHeight - $height) / 2, $key);
    }

    private function assemble(string $title): string
    {
        $font = static fn (string $name): string => "<< /Type /Font /Subtype /Type1 /BaseFont /{$name} /Encoding /WinAnsiEncoding >>";
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '', 3 => $font('Helvetica'), 4 => $font('Helvetica-Bold')];
        $xobjects = '';
        foreach ($this->images as $key => $image) {
            $id = count($objects) + 1;
            $xobjects .= "/{$key} {$id} 0 R ";
            $objects[$id] = "<< /Type /XObject /Subtype /Image /Width {$image['width']} /Height {$image['height']} /ColorSpace /DeviceRGB "
                .'/BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($image['data'])." >>\nstream\n{$image['data']}\nendstream";
        }
        $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >>'.($xobjects !== '' ? " /XObject << {$xobjects}>>" : '').' >>';
        $kids = [];
        foreach ($this->pages as $stream) {
            $id = count($objects) + 1;
            $kids[] = "{$id} 0 R";
            $objects[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::WIDTH.' '.self::HEIGHT."] /Resources {$resources} /Contents ".($id + 1).' 0 R >>';
            $objects[$id + 1] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        $info = count($objects) + 1;
        $title = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->encode($title));
        $objects[$info] = "<< /Title ({$title}) /Producer (NextPlay Commerce) >>";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".($info + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= $info; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        return $pdf.'trailer << /Size '.($info + 1)." /Root 1 0 R /Info {$info} 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }
}
