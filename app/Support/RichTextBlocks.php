<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * HTML isi SOP (sudah disaring RichText) → blok terstruktur untuk aplikasi mobile, supaya aplikasi
 * tidak pernah menerima atau menampilkan HTML (tanpa WebView, tanpa skrip / gaya yang ikut terbawa).
 *
 * Blok:
 *   ['type' => 'heading',   'level' => 3|4, 'text' => string]
 *   ['type' => 'paragraph', 'align' => left|center|right|justify, 'runs' => Run[]]
 *   ['type' => 'list_item', 'ordered' => bool, 'number' => int|null, 'depth' => 0.., 'runs' => Run[]]
 *   ['type' => 'quote',     'runs' => Run[]]
 *   ['type' => 'table',     'rows' => [[['header' => bool, 'colspan' => int, 'runs' => Run[]], ...], ...]]
 * Run: ['text' => string, 'bold'?, 'italic'?, 'underline'?, 'strike'?, 'sup'?, 'sub'?, 'href'? (http/https/mailto)]
 * Baris baru di dalam paragraf dikirim sebagai "\n" di text.
 */
class RichTextBlocks
{
    private array $blocks = [];

    public static function convert(?string $html): array
    {
        $html = RichText::sanitize($html);
        if ($html === '') return [];

        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8"><div id="root">' . $html . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $root = $doc->getElementById('root');
        if (!$root) return [];

        $self = new self();
        $self->walk($root);

        return $self->blocks;
    }

    private function walk(DOMNode $parent): void
    {
        $loose = [];
        $flush = function () use (&$loose) {
            $runs = $this->trim($loose);
            if ($runs) $this->blocks[] = ['type' => 'paragraph', 'align' => 'left', 'runs' => $runs];
            $loose = [];
        };

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMText || ($node instanceof DOMElement && $this->isInline($node))) {
                array_push($loose, ...$this->runs($node, []));
                continue;
            }
            if (!$node instanceof DOMElement) continue;
            $flush();

            match (strtolower($node->nodeName)) {
                'h1', 'h2', 'h3' => $this->heading($node, 3),
                'h4', 'h5', 'h6' => $this->heading($node, 4),
                'p'              => $this->paragraph($node),
                'ul', 'ol'       => $this->list($node, 0),
                'blockquote'     => $this->quote($node),
                'table'          => $this->table($node),
                default          => $this->walk($node),
            };
        }
        $flush();
    }

    private function isInline(DOMElement $el): bool
    {
        return in_array(strtolower($el->nodeName), ['strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'a', 'br', 'span'], true);
    }

    private function heading(DOMElement $el, int $level): void
    {
        $text = $this->text($el);
        if ($text !== '') $this->blocks[] = ['type' => 'heading', 'level' => $level, 'text' => $text];
    }

    private function paragraph(DOMElement $el): void
    {
        $runs = $this->trim($this->runs($el, []));
        if (!$runs) return;
        preg_match('/text-align\s*:\s*(left|center|right|justify)/i', (string) $el->getAttribute('style'), $m);
        $this->blocks[] = ['type' => 'paragraph', 'align' => strtolower($m[1] ?? 'left'), 'runs' => $runs];
    }

    private function quote(DOMElement $el): void
    {
        $runs = $this->trim($this->runs($el, []));
        if ($runs) $this->blocks[] = ['type' => 'quote', 'runs' => $runs];
    }

    private function list(DOMElement $el, int $depth): void
    {
        $ordered = strtolower($el->nodeName) === 'ol';
        $n = max(1, (int) ($el->getAttribute('start') ?: 1));
        foreach ($el->childNodes as $li) {
            if (!$li instanceof DOMElement || strtolower($li->nodeName) !== 'li') continue;
            $own = [];
            $nested = [];
            foreach ($li->childNodes as $c) {
                if ($c instanceof DOMElement && in_array(strtolower($c->nodeName), ['ul', 'ol'], true)) $nested[] = $c;
                elseif ($c instanceof DOMElement && strtolower($c->nodeName) === 'p') { if ($own) $own[] = ['text' => "\n"]; array_push($own, ...$this->runs($c, [])); }
                else array_push($own, ...$this->runs($c, []));
            }
            $this->blocks[] = ['type' => 'list_item', 'ordered' => $ordered, 'number' => $ordered ? $n : null, 'depth' => min($depth, 4), 'runs' => $this->trim($own)];
            $n++;
            foreach ($nested as $sub) $this->list($sub, $depth + 1);
        }
    }

    private function table(DOMElement $el): void
    {
        $rows = [];
        foreach ($el->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if (!$cell instanceof DOMElement || !in_array(strtolower($cell->nodeName), ['td', 'th'], true)) continue;
                $runs = [];
                foreach ($cell->childNodes as $c) {
                    if ($runs && $c instanceof DOMElement && in_array(strtolower($c->nodeName), ['p', 'li', 'ul', 'ol'], true)) $runs[] = ['text' => "\n"];
                    array_push($runs, ...$this->runs($c, []));
                }
                $cells[] = [
                    'header'  => strtolower($cell->nodeName) === 'th',
                    'colspan' => max(1, min(20, (int) ($cell->getAttribute('colspan') ?: 1))),
                    'runs'    => $this->trim($runs),
                ];
            }
            if ($cells) $rows[] = $cells;
        }
        if ($rows) $this->blocks[] = ['type' => 'table', 'rows' => $rows];
    }

    /** Teks dengan format dari satu node (rekursif). */
    private function runs(DOMNode $node, array $marks): array
    {
        if ($node instanceof DOMText) {
            $text = preg_replace('/[ \t\r\n\x{00A0}]+/u', ' ', $node->nodeValue ?? '');
            return $text === '' ? [] : [['text' => $text] + $marks];
        }
        if (!$node instanceof DOMElement) return [];

        $name = strtolower($node->nodeName);
        if ($name === 'br') return [['text' => "\n"]];
        $marks += match ($name) {
            'strong', 'b' => ['bold' => true],
            'em', 'i'     => ['italic' => true],
            'u'           => ['underline' => true],
            's'           => ['strike' => true],
            'sup'         => ['sup' => true],
            'sub'         => ['sub' => true],
            default       => [],
        };
        if ($name === 'a') {
            $href = trim((string) $node->getAttribute('href'));
            if (preg_match('#^(https?://|mailto:)#i', $href)) $marks['href'] = mb_substr($href, 0, 500);
        }
        if (in_array($name, ['ul', 'ol', 'table'], true)) {
            // Struktur blok di dalam sel / kutipan: diratakan jadi teks per baris
            $out = [];
            foreach ($node->getElementsByTagName('li') as $li) { $out[] = ['text' => "\n• "]; array_push($out, ...$this->runs($li, $marks)); }
            return $out ?: [['text' => $this->text($node)] + $marks];
        }

        $out = [];
        foreach ($node->childNodes as $c) array_push($out, ...$this->runs($c, $marks));
        return $out;
    }

    /** Gabungkan run berformat sama dan buang spasi di awal / akhir. */
    private function trim(array $runs): array
    {
        $merged = [];
        foreach ($runs as $r) {
            if (($r['text'] ?? '') === '') continue;
            $last = array_key_last($merged);
            if ($last !== null && array_diff_key($merged[$last], ['text' => 1]) == array_diff_key($r, ['text' => 1])) {
                $merged[$last]['text'] .= $r['text'];
            } else {
                $merged[] = $r;
            }
        }
        if (!$merged) return [];
        $merged[0]['text'] = ltrim($merged[0]['text']);
        $end = array_key_last($merged);
        $merged[$end]['text'] = rtrim($merged[$end]['text']);
        $merged = array_values(array_filter($merged, fn($r) => $r['text'] !== ''));
        foreach ($merged as &$r) $r['text'] = preg_replace("/ *\n */", "\n", $r['text']);

        return $merged;
    }

    private function text(DOMNode $node): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $node->textContent ?? '')));
    }
}
