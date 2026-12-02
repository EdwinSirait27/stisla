<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Mengubah file Word .docx menjadi HTML sederhana supaya SOP hasil upload Word bisa dibaca di
 * viewer terproteksi (server tidak punya LibreOffice untuk mengubahnya ke PDF).
 *
 * Yang dibawa: paragraf, judul (Heading 1-2 → h3, Heading 3+ → h4), tebal / miring / garis bawah /
 * coret, rata teks, daftar berpoin / bernomor, tabel (termasuk colspan), dan baris baru.
 * Yang tidak: gambar, warna, font, header / footer, kotak teks. Hasilnya tetap disaring
 * RichText::sanitize sebelum disimpan. File .doc lama (format biner) tidak didukung.
 */
class DocxToHtml
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    /** Batas document.xml setelah diekstrak, untuk menolak "zip bomb". */
    private const MAX_XML_BYTES = 30 * 1024 * 1024;

    private DOMXPath $xp;
    /** numId → [ilvl => 'ul'|'ol'] dari numbering.xml */
    private array $numbering = [];

    public static function convert(string $path): string
    {
        return (new self())->run($path);
    }

    private function run(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File Word tidak bisa dibuka. Pastikan formatnya .docx.');
        }
        try {
            $stat = $zip->statName('word/document.xml');
            if (!$stat) throw new RuntimeException('Isi dokumen Word tidak ditemukan.');
            if ($stat['size'] > self::MAX_XML_BYTES) throw new RuntimeException('Dokumen Word terlalu besar untuk ditampilkan.');
            $xml = $zip->getFromName('word/document.xml');
            $numbering = $zip->getFromName('word/numbering.xml') ?: null;
        } finally {
            $zip->close();
        }

        if ($numbering) $this->readNumbering($numbering);

        $doc = $this->load($xml);
        $this->xp = new DOMXPath($doc);
        $this->xp->registerNamespace('w', self::W);

        $body = $this->xp->query('/w:document/w:body')->item(0);
        if (!$body) return '';

        return $this->blocks($body);
    }

    private function load(string $xml): DOMDocument
    {
        $doc = new DOMDocument();
        // LIBXML_NONET: tidak mengambil apa pun dari jaringan; tanpa LIBXML_NOENT supaya entitas luar tidak diproses
        if (!@$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new RuntimeException('Isi dokumen Word rusak.');
        }
        return $doc;
    }

    private function readNumbering(string $xml): void
    {
        $doc = $this->load($xml);
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('w', self::W);

        $abstract = [];
        foreach ($xp->query('//w:abstractNum') as $a) {
            $id = $a->getAttributeNS(self::W, 'abstractNumId');
            foreach ($xp->query('w:lvl', $a) as $lvl) {
                $fmt = $xp->query('w:numFmt', $lvl)->item(0)?->getAttributeNS(self::W, 'val');
                $abstract[$id][(int) $lvl->getAttributeNS(self::W, 'ilvl')] = $fmt === 'bullet' || $fmt === 'none' || !$fmt ? 'ul' : 'ol';
            }
        }
        foreach ($xp->query('//w:num') as $n) {
            $aid = $xp->query('w:abstractNumId', $n)->item(0)?->getAttributeNS(self::W, 'val');
            $this->numbering[$n->getAttributeNS(self::W, 'numId')] = $abstract[$aid] ?? [];
        }
    }

    /** Paragraf & tabel berurutan; paragraf daftar yang berurutan digabung jadi <ul>/<ol>. */
    private function blocks(DOMElement $parent): string
    {
        $html = '';
        $list = null; // ['tag' => 'ul', 'items' => []]
        $flush = function () use (&$html, &$list) {
            if ($list) {
                $html .= "<{$list['tag']}>" . implode('', array_map(fn($i) => "<li>{$i}</li>", $list['items'])) . "</{$list['tag']}>";
                $list = null;
            }
        };

        foreach ($parent->childNodes as $node) {
            if (!$node instanceof DOMElement || $node->namespaceURI !== self::W) continue;

            if ($node->localName === 'p') {
                [$tag, $inner, $align, $listTag] = $this->paragraph($node);
                if ($listTag) {
                    if ($list && $list['tag'] !== $listTag) $flush();
                    $list ??= ['tag' => $listTag, 'items' => []];
                    $list['items'][] = $inner;
                    continue;
                }
                $flush();
                if (trim(strip_tags($inner)) === '' && $tag === 'p') continue; // paragraf kosong (jarak)
                $style = $align ? " style=\"text-align:{$align}\"" : '';
                $html .= "<{$tag}{$style}>{$inner}</{$tag}>";
            } elseif ($node->localName === 'tbl') {
                $flush();
                $html .= $this->table($node);
            } elseif (in_array($node->localName, ['sdt', 'customXml'], true)) {
                // Konten dalam kontrol (mis. daftar isi): ambil isinya
                $content = $this->xp->query('w:sdtContent', $node)->item(0) ?? $node;
                $flush();
                $html .= $this->blocks($content);
            }
        }
        $flush();

        return $html;
    }

    /** @return array{0:string,1:string,2:?string,3:?string} [tag, isi, rata, tag daftar] */
    private function paragraph(DOMElement $p): array
    {
        $style = strtolower((string) $this->xp->query('w:pPr/w:pStyle', $p)->item(0)?->getAttributeNS(self::W, 'val'));
        $tag = 'p';
        if (preg_match('/^(heading|judul)\s*([0-9])$/', $style, $m) || preg_match('/^(heading|judul)([0-9])$/', $style, $m)) {
            $tag = (int) $m[2] <= 2 ? 'h3' : 'h4';
        } elseif ($style === 'title') {
            $tag = 'h3';
        }

        $jc = $this->xp->query('w:pPr/w:jc', $p)->item(0)?->getAttributeNS(self::W, 'val');
        $align = ['center' => 'center', 'right' => 'right', 'end' => 'right', 'both' => 'justify', 'distribute' => 'justify'][$jc] ?? null;

        $listTag = null;
        $numId = $this->xp->query('w:pPr/w:numPr/w:numId', $p)->item(0)?->getAttributeNS(self::W, 'val');
        if ($numId !== null && $numId !== '0' && $tag === 'p') {
            $lvl = (int) $this->xp->query('w:pPr/w:numPr/w:ilvl', $p)->item(0)?->getAttributeNS(self::W, 'val');
            $listTag = $this->numbering[$numId][$lvl] ?? 'ul';
        }

        $inner = '';
        foreach ($this->xp->query('w:r | w:hyperlink/w:r | w:ins/w:r | w:smartTag/w:r', $p) as $r) {
            $inner .= $this->run_($r);
        }

        return [$tag, $inner, $align, $listTag];
    }

    private function run_(DOMElement $r): string
    {
        $text = '';
        foreach ($r->childNodes as $c) {
            if (!$c instanceof DOMElement) continue;
            $text .= match ($c->localName) {
                't'          => htmlspecialchars($c->textContent, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'tab'        => ' ',
                'br', 'cr'   => '<br>',
                'noBreakHyphen' => '-',
                default      => '',
            };
        }
        if ($text === '') return '';

        $on = function (string $name) use ($r): bool {
            $el = $this->xp->query("w:rPr/w:{$name}", $r)->item(0);
            if (!$el) return false;
            $val = $el->getAttributeNS(self::W, 'val');
            return !in_array($val, ['0', 'false', 'none'], true);
        };
        if ($on('strike') || $on('dstrike')) $text = "<s>{$text}</s>";
        if ($on('u')) $text = "<u>{$text}</u>";
        if ($on('i')) $text = "<em>{$text}</em>";
        if ($on('b')) $text = "<strong>{$text}</strong>";
        $va = $this->xp->query('w:rPr/w:vertAlign', $r)->item(0)?->getAttributeNS(self::W, 'val');
        if ($va === 'superscript') $text = "<sup>{$text}</sup>";
        if ($va === 'subscript') $text = "<sub>{$text}</sub>";

        return $text;
    }

    private function table(DOMElement $tbl): string
    {
        $rows = '';
        foreach ($this->xp->query('w:tr', $tbl) as $tr) {
            $cells = '';
            foreach ($this->xp->query('w:tc', $tr) as $tc) {
                // Sel yang digabung vertikal (lanjutan) dilewati
                $vm = $this->xp->query('w:tcPr/w:vMerge', $tc)->item(0);
                if ($vm && $vm->getAttributeNS(self::W, 'val') !== 'restart') continue;
                $span = (int) $this->xp->query('w:tcPr/w:gridSpan', $tc)->item(0)?->getAttributeNS(self::W, 'val');
                $content = $this->blocks($tc);
                $cells .= '<td' . ($span > 1 ? " colspan=\"{$span}\"" : '') . '>' . ($content !== '' ? $content : '<br>') . '</td>';
            }
            $rows .= "<tr>{$cells}</tr>";
        }

        return $rows === '' ? '' : "<table border=\"1\" style=\"width:100%;border-collapse:collapse\"><tbody>{$rows}</tbody></table>";
    }
}
