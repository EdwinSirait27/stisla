<?php

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Teks berformat dari editor TinyMCE (mis. uraian berita acara).
 *
 * - sanitize(): HTML dari browser dibersihkan dengan HTMLPurifier sebelum disimpan. Hanya tag format
 *   dokumen yang lolos (paragraf, tebal/miring/garis bawah, daftar, tabel, tautan, rata teks); script,
 *   atribut event, iframe, gambar, dan style lain dibuang. Hasilnya aman ditampilkan dengan {!! !!}.
 * - toHtml(): isi lama berupa teks biasa (sebelum memakai editor) diubah jadi paragraf, baris baru tetap.
 */
class RichText
{
    private const ALLOWED = 'p[style],br,strong,b,em,i,u,s,sub,sup,blockquote,h3,h4,'
        . 'ul,ol[start],li,a[href|title],'
        . 'table[style|border|cellpadding|cellspacing],thead,tbody,tfoot,tr,th[style|colspan|rowspan],td[style|colspan|rowspan]';

    private static ?HTMLPurifier $purifier = null;

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier) return self::$purifier;

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', self::ALLOWED);
        $config->set('CSS.AllowedProperties', 'text-align,width,border-collapse');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('HTML.TargetBlank', true);
        $config->set('AutoFormat.RemoveEmpty', true);
        $config->set('Core.Encoding', 'UTF-8');
        $dir = storage_path('framework/cache/htmlpurifier');
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        is_writable($dir) ? $config->set('Cache.SerializerPath', $dir) : $config->set('Cache.DefinitionImpl', null);

        return self::$purifier = new HTMLPurifier($config);
    }

    /** HTML dari editor → HTML bersih yang aman disimpan dan ditampilkan. */
    public static function sanitize(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') return '';
        if (!self::isHtml($html)) $html = self::fromPlain($html);

        return trim(self::purifier()->purify($html));
    }

    /** Isi untuk ditampilkan: HTML lama/baru dibersihkan ulang; teks biasa lama jadi paragraf. */
    public static function toHtml(?string $body): string
    {
        return self::sanitize($body);
    }

    /** Teks tanpa tag (untuk cek kosong, hitung panjang, ringkasan). */
    public static function plain(?string $html): string
    {
        $text = html_entity_decode(strip_tags(preg_replace(['/<(br|\/p|\/li|\/tr|\/h[1-6]|\/blockquote)\b[^>]*>/i', '/<\/(td|th)>/i'], ["\n", ' '], (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        return trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{3,}/", "\n\n", $text)));
    }

    /**
     * Isi dari TinyMCE selalu diawali tag blok (<p>, <ul>, <table>, ...). Isi lama dari textarea biasa tidak,
     * jadi teks seperti "Paragraf <b>kedua</b>" dari isi lama tetap tampil apa adanya (di-escape).
     */
    public static function isHtml(string $value): bool
    {
        return (bool) preg_match('/^\s*<(p|ul|ol|table|h[1-6]|blockquote|div)\b/i', $value);
    }

    private static function fromPlain(string $text): string
    {
        $paragraphs = preg_split("/\R{2,}/u", str_replace("\r\n", "\n", $text));
        return collect($paragraphs)->map(fn($p) => '<p>' . nl2br(e(trim($p)), false) . '</p>')->implode('');
    }
}
