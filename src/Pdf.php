<?php
declare(strict_types=1);

/**
 * PDF-dokumentumok (Fázis 4) — mPDF, minden szöveg nyelvi kulcsból,
 * a munkamenet nyelvén. Koreai szöveghez Nanum Gothic betűtípus
 * (rendszer-csomag: fonts-nanum; a Noto Sans CJK CFF/TTC változata
 * mPDF-fel nem ágyazódik be helyesen, ezért nem azt használjuk).
 */
final class Pdf
{
    /** @return array{string,string} [fájlnév, PDF tartalom] */
    public static function shiftReport(PDO $db): array
    {
        global $fmt;
        $machines = Data::machines($db);
        $scrap = Data::scrapPareto($db);
        $downtime = Data::downtimeReasons($db);
        $entries = Data::recentProduction($db);
        $good = array_sum(array_column($entries, 'good'));
        $scrapTotal = array_sum(array_column($scrap, 'qty'));
        $downtimeTotal = array_sum(array_column($downtime, 'minutes'));

        $rows = '';
        foreach ($machines as $m) {
            $rows .= '<tr><td><strong>' . e($m['name']) . '</strong></td>'
                . '<td>' . t('common.status.' . $m['status']) . '</td>'
                . '<td>' . e($m['order_code'] ?? '—') . '</td>'
                . '<td>' . e($m['product_name'] ?? '—') . '</td>'
                . '<td class="num">' . $fmt->number((int)$m['shots_today']) . '</td>'
                . '<td class="num">' . $fmt->percent((float)$m['oee']) . '</td></tr>';
        }
        $scrapRows = '';
        foreach ($scrap as $row) {
            $scrapRows .= '<tr><td>' . t($row['reason_key']) . '</td>'
                . '<td class="num">' . $fmt->number((int)$row['qty']) . ' ' . t('common.unit.pcs') . '</td></tr>';
        }
        $downRows = '';
        foreach ($downtime as $row) {
            $downRows .= '<tr><td>' . t($row['reason_key']) . '</td>'
                . '<td class="num">' . $fmt->number((int)$row['minutes']) . ' ' . t('pdf.shift.summary.minutes') . '</td></tr>';
        }

        $html = '<h1>' . t('pdf.shift.title') . '</h1>'
            . '<p class="muted">' . t('pdf.shift.period', ['date' => $fmt->date(date('Y-m-d'))]) . '</p>'
            . '<h2>' . t('pdf.shift.machines') . '</h2>'
            . '<table><thead><tr>'
            . '<th>' . t('pdf.shift.col.machine') . '</th><th>' . t('pdf.shift.col.status') . '</th>'
            . '<th>' . t('pdf.shift.col.order') . '</th><th>' . t('pdf.shift.col.product') . '</th>'
            . '<th class="num">' . t('pdf.shift.col.shots') . '</th><th class="num">' . t('pdf.shift.col.oee') . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<h2>' . t('pdf.shift.summary') . '</h2>'
            . '<table><tbody>'
            . '<tr><td>' . t('pdf.shift.summary.good') . '</td><td class="num">' . $fmt->number((int)$good) . ' ' . t('common.unit.pcs') . '</td></tr>'
            . '<tr><td>' . t('pdf.shift.summary.scrap') . '</td><td class="num">' . $fmt->number((int)$scrapTotal) . ' ' . t('common.unit.pcs') . '</td></tr>'
            . '<tr><td>' . t('pdf.shift.summary.downtime') . '</td><td class="num">' . $fmt->number((int)$downtimeTotal) . ' ' . t('pdf.shift.summary.minutes') . '</td></tr>'
            . '</tbody></table>'
            . '<h2>' . t('pdf.shift.scrap.title') . '</h2>'
            . '<table><thead><tr><th>' . t('pdf.shift.col.reason') . '</th><th class="num">' . t('pdf.shift.col.qty') . '</th></tr></thead><tbody>'
            . $scrapRows . '</tbody></table>'
            . '<h2>' . t('pdf.shift.downtime.title') . '</h2>'
            . '<table><thead><tr><th>' . t('pdf.shift.col.reason') . '</th><th class="num">' . t('pdf.shift.col.qty') . '</th></tr></thead><tbody>'
            . $downRows . '</tbody></table>';

        return ['syntraiq-shift-report.pdf', self::render(t('pdf.shift.title'), $html)];
    }

    /** @return array{string,string} */
    public static function qualityCertificate(PDO $db): array
    {
        global $fmt;
        $measurements = Data::measurements($db);
        $products = Data::products($db);
        $orders = Data::orders($db);
        // A legtöbb méréssel rendelkező termék tanúsítványa.
        $counts = [];
        foreach ($measurements as $m) {
            $counts[$m['product_id']] = ($counts[$m['product_id']] ?? 0) + 1;
        }
        arsort($counts);
        $productId = $counts ? (int)array_key_first($counts) : (int)($products[0]['id'] ?? 0);
        $product = null;
        foreach ($products as $p) {
            if ((int)$p['id'] === $productId) {
                $product = $p;
                break;
            }
        }
        $order = null;
        foreach ($orders as $o) {
            if ((int)$o['product_id'] === $productId) {
                $order = $o;
                break;
            }
        }
        $own = array_values(array_filter($measurements, fn($m) => (int)$m['product_id'] === $productId));
        $pass = count(array_filter($own, fn($m) => $m['result'] === 'pass'));
        $passRate = $own ? $pass / count($own) * 100 : 100;

        $rows = '';
        foreach (array_slice($own, 0, 15) as $m) {
            $rows .= '<tr><td>' . $fmt->dateTime($m['measured_at']) . '</td>'
                . '<td>' . t('quality.char.' . $m['characteristic']) . '</td>'
                . '<td class="num">' . $fmt->number((float)$m['nominal'], 2) . ' ± ' . $fmt->number((float)$m['tolerance'], 2) . '</td>'
                . '<td class="num">' . $fmt->number((float)$m['measured'], 2) . '</td>'
                . '<td>' . t('quality.result.' . $m['result']) . '</td></tr>';
        }

        $html = '<h1>' . t('pdf.cert.title') . '</h1>'
            . '<table><tbody>'
            . '<tr><td><strong>' . t('pdf.cert.product') . '</strong></td><td>' . e($product['name'] ?? '—')
            . ' (' . e($product['code'] ?? '') . ')</td></tr>'
            . '<tr><td><strong>' . t('pdf.cert.order') . '</strong></td><td>' . e($order['code'] ?? '—') . '</td></tr>'
            . '<tr><td><strong>' . t('pdf.cert.material') . '</strong></td><td>' . e($product['material'] ?? '—') . '</td></tr>'
            . '</tbody></table>'
            . '<h2>' . t('pdf.cert.measurements') . '</h2>'
            . '<table><thead><tr>'
            . '<th>' . t('pdf.cert.col.time') . '</th><th>' . t('pdf.cert.col.characteristic') . '</th>'
            . '<th class="num">' . t('pdf.cert.col.nominal') . '</th><th class="num">' . t('pdf.cert.col.measured') . '</th>'
            . '<th>' . t('pdf.cert.col.result') . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<p>' . t('pdf.cert.pass_rate', ['rate' => $fmt->percent($passRate)]) . '</p>'
            . '<p><strong>' . t($passRate >= 95 ? 'pdf.cert.verdict.pass' : 'pdf.cert.verdict.fail') . '</strong></p>';

        return ['syntraiq-quality-certificate.pdf', self::render(t('pdf.cert.title'), $html)];
    }

    /** @return array{string,string} */
    public static function oeeReport(PDO $db): array
    {
        global $fmt;
        $machineOee = Data::machineOee($db);
        $history = Data::oeeHistory($db);
        $avg = $machineOee ? array_sum(array_column($machineOee, 'oee')) / count($machineOee) : 0;

        $rows = '';
        foreach ($machineOee as $row) {
            $rows .= '<tr><td><strong>' . e($row['name']) . '</strong></td>'
                . '<td class="num">' . $fmt->percent((float)$row['availability']) . '</td>'
                . '<td class="num">' . $fmt->percent((float)$row['performance']) . '</td>'
                . '<td class="num">' . $fmt->percent((float)$row['quality']) . '</td>'
                . '<td class="num"><strong>' . $fmt->percent((float)$row['oee']) . '</strong></td>'
                . '<td class="num">' . $fmt->number((int)$row['shots_today']) . '</td></tr>';
        }
        $trendRows = '';
        foreach ($history as $row) {
            $trendRows .= '<tr><td>' . $fmt->date($row['day']) . '</td>'
                . '<td class="num">' . $fmt->percent((float)$row['oee']) . '</td></tr>';
        }

        $html = '<h1>' . t('pdf.oee.title') . '</h1>'
            . '<p class="muted">' . t('pdf.oee.period') . '</p>'
            . '<table><thead><tr>'
            . '<th>' . t('pdf.oee.col.machine') . '</th><th class="num">' . t('pdf.oee.col.availability') . '</th>'
            . '<th class="num">' . t('pdf.oee.col.performance') . '</th><th class="num">' . t('pdf.oee.col.quality') . '</th>'
            . '<th class="num">' . t('pdf.oee.col.oee') . '</th><th class="num">' . t('pdf.oee.col.shots') . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<p>' . t('pdf.oee.average', ['value' => $fmt->percent($avg)]) . '</p>'
            . '<h2>' . t('pdf.oee.trend.title') . '</h2>'
            . '<table><thead><tr><th>' . t('pdf.oee.col.date') . '</th><th class="num">' . t('pdf.oee.col.oee') . '</th></tr></thead><tbody>'
            . $trendRows . '</tbody></table>';

        return ['syntraiq-oee-report.pdf', self::render(t('pdf.oee.title'), $html)];
    }


    /** VDA címke PDF-előnézet késztermék-sarzsból. @return array{string,string} */
    public static function vdaLabel(PDO $db, int $lotId): array
    {
        global $fmt;
        $lot = Industry::finishedLot($db, $lotId);
        if (!$lot) {
            return [null, null];
        }
        $field = fn(string $label, string $value): string =>
            '<tr><td style="width:38%"><strong>' . $label . '</strong></td><td>' . e($value) . '</td></tr>';
        $html = '<h1>' . t('automotive.label.title') . '</h1>'
            . '<p class="muted">' . t('automotive.label.help') . '</p>'
            . '<table style="border:2px solid #1d4ed8"><tbody>'
            . $field(t('automotive.col.customer'), (string)($lot['partner_name'] ?? '—')
                . ' (' . (string)($lot['partner_code'] ?? '') . ')')
            . $field(t('automotive.col.product'), (string)($lot['product_name'] ?? '—')
                . ' (' . (string)($lot['product_code'] ?? '') . ')')
            . $field(t('automotive.col.finished_lot'), (string)$lot['code'])
            . $field(t('automotive.col.label'), (string)$lot['label_code'])
            . $field(t('automotive.col.order'), (string)($lot['order_code'] ?? '—'))
            . $field(t('automotive.col.qty'), $fmt->number((int)$lot['qty']))
            . $field(t('automotive.col.asn'), t('automotive.asn.' . $lot['asn_status']))
            . $field(t('automotive.col.status'), t('automotive.status.' . $lot['status']))
            . $field(t('automotive.col.received'), $fmt->dateTime($lot['created_at']))
            . '</tbody></table>'
            . '<p style="font-size:22pt;letter-spacing:4px;text-align:center;border:1px dashed #64748b;padding:10px;">'
            . e($lot['label_code']) . '</p>';
        return ['vda-label-' . $lot['code'] . '.pdf', self::render(t('automotive.label.title'), $html)];
    }

    private static function render(string $title, string $bodyHtml): string
    {
        global $fmt, $lang, $db;
        $isLive = isset($db) && SystemMode::isLive($db);
        $autoload = APP_ROOT . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new RuntimeException('mPDF nincs telepítve (composer install szükséges).');
        }
        require_once $autoload;

        $fontDirs = (new Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'];
        $fontData = (new Mpdf\Config\FontVariables())->getDefaults()['fontdata'];
        // Koreai betűtípus a rendszerből (fonts-nanum csomag, TTF).
        $nanumDir = '/usr/share/fonts/truetype/nanum';
        if (is_file($nanumDir . '/NanumGothic.ttf')) {
            $fontDirs[] = $nanumDir;
            $fontData['nanumgothic'] = [
                'R' => 'NanumGothic.ttf',
                'B' => 'NanumGothicBold.ttf',
            ];
        }
        $fontFamily = $lang === 'ko' && isset($fontData['nanumgothic']) ? 'nanumgothic' : 'dejavusans';

        $mpdf = new Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'fontDir' => $fontDirs,
            'fontdata' => $fontData,
            'default_font' => $fontFamily,
            'tempDir' => APP_ROOT . '/storage/mpdf',
            'margin_top' => 18,
            'margin_bottom' => 18,
        ]);
        $mpdf->SetTitle($title . ' · ' . t('common.app.name'));
        $mpdf->SetHTMLHeader(
            '<div style="border-bottom:2px solid #2563eb;padding-bottom:6px;">'
            . '<strong style="color:#2563eb;font-size:14pt;">' . t('common.app.name') . '</strong> '
            . '<span style="color:#64748b;">' . t(View::taglineKey()) . '</span></div>'
        );
        $mpdf->SetHTMLFooter(
            '<div style="border-top:1px solid #cbd5e1;padding-top:6px;color:#64748b;font-size:8pt;">'
            . t($isLive ? 'pdf.common.live_note' : 'pdf.common.demo_note') . ' &nbsp;|&nbsp; '
            . t('pdf.common.page', ['page' => '{PAGENO}', 'pages' => '{nbpg}'])
            . '</div>'
        );

        $css = 'body{font-family:' . $fontFamily . ',dejavusans,sans-serif;color:#0f172a;font-size:10pt;}'
            . 'h1{font-size:18pt;color:#1d4ed8;margin:0 0 4px;}'
            . 'h2{font-size:12pt;color:#1e40af;margin:16px 0 6px;}'
            . '.muted{color:#64748b;}'
            . 'table{width:100%;border-collapse:collapse;margin:6px 0 10px;}'
            . 'th{background:#eff6ff;color:#1e3a8a;text-align:left;padding:6px 8px;border-bottom:2px solid #bfdbfe;}'
            . 'td{padding:5px 8px;border-bottom:1px solid #e2e8f0;}'
            . '.num{text-align:right;}';
        $generated = '<p class="muted">' . t('pdf.common.generated', ['datetime' => $fmt->dateTime(date('Y-m-d H:i:s'))]) . '</p>';

        $mpdf->WriteHTML($css, Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($bodyHtml . $generated, Mpdf\HTMLParserMode::HTML_BODY);
        return $mpdf->Output('', Mpdf\Output\Destination::STRING_RETURN);
    }
}
