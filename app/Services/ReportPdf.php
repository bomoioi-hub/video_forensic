<?php

namespace App\Services;

use App\Models\ForensicReport;
use App\Models\ReportVersion;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;

class ReportPdf
{
    public static function verificationUrl(ForensicReport $report): string
    {
        $base = rtrim(setting('verification_url') ?: config('app.url'), '/');

        return "$base/verify/{$report->verification_token}";
    }

    public function render(ReportVersion $version): string
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);
        $report = $version->report;
        $s = $version->snapshot;
        $options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'dpi' => 110,
            'isFontSubsettingEnabled' => true, 'fontCache' => $this->cache(), 'tempDir' => $this->cache(), 'chroot' => [base_path()]]);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('reports.pdf', ['v' => $version, 'r' => $report, 's' => $s, 'qr' => $this->qr(self::verificationUrl($report)), 'url' => self::verificationUrl($report),
            'image' => fn (?string $file, int $width = 900) => $this->image($file ? $s['analysis']['dir'].'/'.$file : null, $width),
            'logo' => $this->image($s['identity']['logo_path'] ?: null, 400)])->render(), 'UTF-8');
        $pdf->render();
        $pdf->addInfo('Title', "Laporan {$report->report_number}");
        $pdf->addInfo('Author', $s['examiner']['name']);
        $pdf->addInfo('Creator', $s['identity']['app_name'].' '.config('vfa.version'));
        $this->decorate($pdf, $report, $version, $s['identity']);

        return $pdf->output();
    }

    /** Header, footer, nomor halaman, dan watermark digambar langsung pada kanvas setiap halaman. */
    private function decorate(Dompdf $pdf, ForensicReport $report, ReportVersion $version, array $id): void
    {
        $header = $id['report_header'] ?: trim(($id['institution_name'] ? $id['institution_name'].' – ' : '').$id['lab_name']);
        $state = $version->kind === 'final' ? 'FINAL' : 'DRAFT – BELUM DISETUJUI';
        $pdf->getCanvas()->page_script(function (int $page, int $pages, Canvas $c, FontMetrics $fonts) use ($header, $report, $version, $id, $state) {
            $font = $fonts->getFont('DejaVu Sans');
            $bold = $fonts->getFont('DejaVu Sans', 'bold');
            [$w, $h] = [$c->get_width(), $c->get_height()];
            $gray = [0.4, 0.44, 0.5];
            if ($mark = trim($id['report_watermark'])) {
                $size = min(70, 560 / max(1, mb_strlen($mark)) * 1.25);
                $length = $fonts->getTextWidth($mark, $bold, $size);
                $c->save();
                $c->set_opacity(0.07);
                $c->rotate(-45, $w / 2, $h / 2);
                $c->text(($w - $length) / 2, $h / 2 - $size / 2, $mark, $bold, $size, [0.55, 0.1, 0.1]);
                $c->restore();
                $c->set_opacity(1.0);
            }
            $right = fn (string $text, float $y, float $size, $f) => $c->text($w - 45 - $fonts->getTextWidth($text, $f, $size), $y, $text, $f, $size, $gray);
            if ($page > 1) {
                $c->text(45, 24, mb_strimwidth($header, 0, 75, '…'), $bold, 7, [0.07, 0.19, 0.35]);
                $right($report->report_number, 24, 7, $font);
                $c->line(45, 37, $w - 45, 37, [0.75, 0.79, 0.85], 0.6);
            }
            $c->line(45, $h - 42, $w - 45, $h - 42, [0.75, 0.79, 0.85], 0.6);
            $c->text(45, $h - 37, mb_strimwidth($id['report_footer'], 0, 110, '…'), $font, 6, $gray);
            $c->text(45, $h - 27, "Versi {$version->version} · $state · dibuat ".now()->format('d-m-Y H:i'), $font, 6, $gray);
            $right("Halaman $page dari $pages", $h - 32, 7, $font);
        });
    }

    private function qr(string $url): string
    {
        return 'data:image/png;base64,'.base64_encode((new Writer(new GDLibRenderer(300, 1)))->writeString($url));
    }

    /** Muat gambar privat sebagai data URI, diperkecil agar ukuran PDF wajar. */
    private function image(?string $path, int $width): ?string
    {
        if (! $path || ! Storage::exists($path)) {
            return null;
        }
        $source = @imagecreatefromstring(Storage::get($path));
        if (! $source) {
            return null;
        }
        if (imagesx($source) > $width) {
            $source = imagescale($source, $width);
        }
        ob_start();
        if (str_ends_with($path, '.png')) {
            imagesavealpha($source, true);
            imagepng($source, null, 7);
            $mime = 'png';
        } else {
            imagejpeg($source, null, 82);
            $mime = 'jpeg';
        }

        return "data:image/$mime;base64,".base64_encode(ob_get_clean());
    }

    private function cache(): string
    {
        $dir = storage_path('framework/dompdf');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }
}
