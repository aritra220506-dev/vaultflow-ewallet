<?php
/**
 * Dependency-Free Pure PHP PDF 1.4 Statement Generator
 * Generates a valid binary PDF document using standard Helvetica / Helvetica-Bold fonts.
 */

function pdfEscapeText(string $text): string
{
    // Transliterate any UTF-8 symbols (e.g. ₹ -> Rs.) to safe ASCII/WinAnsi for core PDF fonts
    $text = str_replace(['₹', '·', '—', '•'], ['Rs. ', '-', '-', '*'], $text);
    $clean = preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
}

function buildTransactionPdfBinary(array $rows, string $title = 'TRANSACTION STATEMENT'): string
{
    $commands = [];
    // Navy Header Box
    $commands[] = '0.078 0.169 0.290 rg';
    $commands[] = '45 720 505 78 re f';

    // Header Title
    $commands[] = '1 1 1 rg';
    $commands[] = 'BT /F2 20 Tf 65 766 Td (' . pdfEscapeText('VaultFlow E-Wallet') . ') Tj ET';
    $commands[] = 'BT /F1 11 Tf 65 744 Td (' . pdfEscapeText($title . ' (SIMULATED)') . ') Tj ET';

    // Body border
    $commands[] = '0.88 0.91 0.94 RG 1 w';
    $commands[] = '45 140 505 565 re S';

    // Rows
    $y = 665;
    foreach ($rows as [$label, $value, $isHighlight]) {
        $commands[] = '0.39 0.45 0.55 rg';
        $commands[] = 'BT /F2 11 Tf 65 ' . $y . ' Td (' . pdfEscapeText($label) . ') Tj ET';

        if ($isHighlight) {
            $commands[] = '0.086 0.639 0.416 rg';
            $commands[] = 'BT /F2 14 Tf 230 ' . $y . ' Td (' . pdfEscapeText($value) . ') Tj ET';
        } else {
            $commands[] = '0.12 0.16 0.23 rg';
            $commands[] = 'BT /F1 11 Tf 230 ' . $y . ' Td (' . pdfEscapeText(mb_substr($value, 0, 52)) . ') Tj ET';
        }

        $lineY = $y - 14;
        $commands[] = '0.92 0.94 0.96 RG 0.8 w';
        $commands[] = '65 ' . $lineY . ' m 530 ' . $lineY . ' l S';
        $y -= 42;
        if ($y < 180) {
            break;
        }
    }

    // Footer
    $commands[] = '0.39 0.45 0.55 rg';
    $commands[] = 'BT /F1 9 Tf 65 158 Td (' . pdfEscapeText('Generated on ' . date('M d, Y h:i A') . ' | VaultFlow E-Wallet System') . ') Tj ET';

    $stream = implode("\n", $commands) . "\n";

    $objects = [];
    $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
    $objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
    $objects[3] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>";
    $objects[4] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
    $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
    $objects[6] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $num => $body) {
        $offsets[$num] = strlen($pdf);
        $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";

    return $pdf;
}
