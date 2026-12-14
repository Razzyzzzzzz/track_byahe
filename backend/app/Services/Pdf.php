<?php
declare(strict_types=1);
namespace App\Services;

/** Minimal dependency-free PDF table writer (A4 landscape, Helvetica) for admin exports. */
final class Pdf
{
    private static function esc(string $s): string
    {
        $s = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $s) ?: $s;
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $s);
    }
    public static function table(string $title, array $headers, array $rows): string
    {
        $W = 842; $H = 595; $m = 36; $lineH = 13;
        $perPage = (int) floor(($H - 2 * $m - 40) / $lineH);
        $colW = ($W - 2 * $m) / max(1, count($headers));
        $maxChars = max(6, (int) floor($colW / 4.2));
        $pages = array_chunk($rows ?: [[]], $perPage);
        $objs = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', 4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>'];
        $kids = [];
        foreach ($pages as $i => $chunk) {
            $pid = 5 + $i * 2; $cid = $pid + 1; $kids[] = "$pid 0 R";
            $s = "BT /F2 14 Tf 1 0 0 1 $m " . ($H - $m) . " Tm (" . self::esc($title) . ") Tj ET\n";
            $y = $H - $m - 28;
            foreach ($headers as $c => $h) $s .= "BT /F2 8 Tf 1 0 0 1 " . ($m + $c * $colW) . " $y Tm (" . self::esc(mb_substr((string) $h, 0, $maxChars)) . ") Tj ET\n";
            $y -= $lineH;
            foreach ($chunk as $row) {
                foreach (array_values($row) as $c => $v) {
                    $s .= "BT /F1 8 Tf 1 0 0 1 " . ($m + $c * $colW) . " $y Tm (" . self::esc(mb_substr((string) $v, 0, $maxChars)) . ") Tj ET\n";
                }
                $y -= $lineH;
            }
            $s .= "BT /F1 7 Tf 1 0 0 1 $m 18 Tm (BiyaheTrack - page " . ($i + 1) . " of " . count($pages) . " - " . date('Y-m-d H:i') . ") Tj ET\n";
            $objs[$pid] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $W $H] /Contents $cid 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> >>";
            $objs[$cid] = "<< /Length " . strlen($s) . " >>\nstream\n$s" . "endstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);
        $out = "%PDF-1.4\n"; $off = [];
        foreach ($objs as $n => $body) { $off[$n] = strlen($out); $out .= "$n 0 obj\n$body\nendobj\n"; }
        $x = strlen($out); $max = max(array_keys($objs));
        $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($n = 1; $n <= $max; $n++) $out .= sprintf("%010d 00000 n \n", $off[$n] ?? 0);
        return $out . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
    }
}
