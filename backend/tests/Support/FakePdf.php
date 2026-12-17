<?php

namespace Tests\Support;

/**
 * Pembuat PDF minimal satu halaman berisi teks (tanpa kompresi) untuk pengujian
 * ekstraksi regulation_chunks — tidak butuh berkas fixture di disk.
 */
class FakePdf
{
    public static function make(string $text): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = 'BT /F1 12 Tf 72 720 Td ('.$escaped.') Tj ET';

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }

    /** Teks panjang (> 200 karakter) supaya menghasilkan setidaknya satu potongan. */
    public static function text(): string
    {
        return 'Perizinan berusaha berbasis risiko mengatur persyaratan pendirian badan usaha, '
            .'kewajiban laporan berkala, serta sanksi administratif bagi pelaku usaha mikro, kecil, dan menengah di Indonesia. '
            .'Setiap pelaku usaha wajib memenuhi ketentuan lokasi, lingkungan, dan ketenagakerjaan sebelum memperoleh Nomor Induk Berusaha.';
    }
}
