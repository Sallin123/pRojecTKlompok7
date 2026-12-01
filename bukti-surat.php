<?php
require_once __DIR__ . '/masyarakat_auth.php';
require_once __DIR__ . '/surat_bukti_access.php';
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/vendor/autoload.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

function bukti_surat_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$rawId = $_GET['id'] ?? '';
$submissionId = is_string($rawId) && ctype_digit($rawId) ? (int) $rawId : 0;
$downloadType = $_GET['download'] ?? '';
if ($submissionId < 1 || ($downloadType !== '' && $downloadType !== 'pdf')) {
    http_response_code(404);
    exit('Bukti pengajuan tidak ditemukan.');
}

try {
    $account = masyarakat_is_authenticated()
        ? masyarakat_current_account($koneksi)
        : null;
    $submission = null;

    if ($account !== null) {
        $statement = $koneksi->prepare(
            'SELECT id, submission_token, jenis_surat, nama, tanggal
            FROM surat
            WHERE id = ? AND akun_masyarakat_id = ?
            LIMIT 1'
        );
        if (!$statement) {
            throw new RuntimeException('Owned surat proof query could not be prepared.');
        }
        $statement->bind_param('ii', $submissionId, $account['id']);
        if (!$statement->execute()) {
            $statement->close();
            throw new RuntimeException('Owned surat proof query could not be executed.');
        }
        $result = $statement->get_result();
        $submission = $result ? $result->fetch_assoc() : null;
        $statement->close();
    }

    if ($submission === null) {
        $guestToken = surat_bukti_guest_access_token($submissionId);
        if ($guestToken !== null) {
            $statement = $koneksi->prepare(
                'SELECT id, submission_token, jenis_surat, nama, tanggal
                FROM surat
                WHERE id = ? AND akun_masyarakat_id IS NULL AND submission_token = ?
                LIMIT 1'
            );
            if (!$statement) {
                throw new RuntimeException('Guest surat proof query could not be prepared.');
            }
            $statement->bind_param('is', $submissionId, $guestToken);
            if (!$statement->execute()) {
                $statement->close();
                throw new RuntimeException('Guest surat proof query could not be executed.');
            }
            $result = $statement->get_result();
            $submission = $result ? $result->fetch_assoc() : null;
            $statement->close();
        }
    }
} catch (Throwable $exception) {
    error_log('Surat proof could not be loaded: ' . $exception->getMessage());
    http_response_code(503);
    exit('Bukti pengajuan tidak dapat dimuat saat ini. Silakan coba kembali.');
}

if (!is_array($submission)) {
    http_response_code(404);
    exit('Bukti pengajuan tidak ditemukan.');
}

$ticketNumber = sprintf('PMY-SRT-%06d', (int) $submission['id']);
$submissionToken = $submission['submission_token'] ?? null;
if (is_string($submissionToken) && preg_match('/\A[a-f0-9]{64}\z/', $submissionToken) === 1) {
    $qrPayload = 'PEMAYAHAN-SURAT:' . $submissionToken;
} elseif ($account !== null) {
    $qrPayload = 'PEMAYAHAN-SURAT:' . $ticketNumber;
} else {
    http_response_code(404);
    exit('Bukti pengajuan tidak ditemukan.');
}
$rawDate = (string) ($submission['tanggal'] ?? '');
$timestamp = strtotime($rawDate);
$submissionDate = $timestamp !== false
    ? date('d-m-Y H:i', $timestamp)
    : $rawDate;

try {
    $qrCode = new QRCode(new QROptions([
        'outputBase64' => true,
        'svgAddXmlHeader' => false,
    ]));
    $qrImage = $qrCode->render($qrPayload);
    $qrMarkup = is_string($qrImage)
        ? base64_decode(substr($qrImage, strlen('data:image/svg+xml;base64,')), true)
        : false;
    if (!is_string($qrImage)
        || strpos($qrImage, 'data:image/svg+xml;base64,') !== 0
        || !is_string($qrMarkup)
        || strpos($qrMarkup, '<svg') === false) {
        throw new RuntimeException('Surat proof QR output is invalid.');
    }
} catch (Throwable $exception) {
    error_log('Surat proof QR could not be generated: ' . $exception->getMessage());
    http_response_code(503);
    exit('QR bukti pengajuan tidak dapat dibuat saat ini. Silakan coba kembali.');
}

$downloadPdf = $downloadType === 'pdf';
ob_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Pengajuan Surat - <?php echo bukti_surat_escape($ticketNumber); ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: #172033; font-family: Arial, sans-serif; }
        .page { width: 100%; max-width: 760px; margin: 40px auto; padding: 0 20px; }
        .actions { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 16px; }
        .actions a, .actions button { border: 0; border-radius: 8px; padding: 12px 16px; color: #fff; background: #172033; font-weight: 700; text-decoration: none; cursor: pointer; }
        .actions .download { background: #d97706; color: #111827; }
        .ticket { border: 1px solid #dbe2ea; border-top: 6px solid #f59e0b; border-radius: 14px; background: #fff; padding: 34px; }
        .identity { display: flex; align-items: center; gap: 14px; padding-bottom: 22px; border-bottom: 1px solid #e2e8f0; }
        .logo { display: flex; width: 52px; height: 52px; flex: 0 0 52px; align-items: center; justify-content: center; border-radius: 12px; background: #f59e0b; color: #111827; font-size: 26px; font-weight: 900; }
        .village { font-size: 18px; font-weight: 900; letter-spacing: .03em; }
        .subtitle { margin-top: 4px; color: #64748b; font-size: 11px; font-weight: 700; letter-spacing: .1em; }
        h1 { margin: 26px 0 6px; text-align: center; font-size: 22px; letter-spacing: .04em; }
        .intro { margin: 0; text-align: center; color: #64748b; font-size: 12px; }
        .number { margin: 22px 0; border: 1px dashed #d97706; border-radius: 10px; background: #fffbeb; padding: 14px; text-align: center; }
        .number-label { display: block; color: #92400e; font-size: 10px; font-weight: 800; letter-spacing: .12em; }
        .number-value { display: block; margin-top: 5px; color: #111827; font-family: monospace; font-size: 23px; font-weight: 900; }
        .details { width: 100%; border-collapse: collapse; }
        .details th, .details td { padding: 12px 4px; border-bottom: 1px solid #edf0f4; text-align: left; vertical-align: top; font-size: 13px; }
        .details th { width: 34%; color: #64748b; font-size: 10px; letter-spacing: .06em; text-transform: uppercase; }
        .qr-area { display: flex; align-items: center; gap: 20px; margin-top: 22px; padding: 16px; border-radius: 10px; background: #f8fafc; }
        .qr-code { width: 116px; height: 116px; flex: 0 0 116px; }
        .qr-code img { display: block; width: 100%; height: 100%; }
        .qr-copy { color: #475569; font-size: 11px; line-height: 1.6; }
        .warning { margin-top: 20px; border-left: 4px solid #f59e0b; background: #fffbeb; padding: 13px 15px; color: #78350f; font-size: 12px; font-weight: 700; line-height: 1.6; }
        .footer { margin-top: 20px; color: #64748b; font-size: 10px; line-height: 1.6; text-align: center; }
        @media print { body { background: #fff; } .page { max-width: none; margin: 0; padding: 0; } .ticket { border-color: #cbd5e1; box-shadow: none; } .actions { display: none; } }
        @page { margin: 18mm; }
    </style>
</head>
<body>
    <main class="page">
        <?php if (!$downloadPdf): ?>
            <div class="actions">
                <a class="download" href="bukti-surat.php?id=<?php echo (int) $submissionId; ?>&amp;download=pdf">Unduh Bukti (PDF)</a>
                <button type="button" onclick="window.print()">Cetak Bukti</button>
            </div>
        <?php endif; ?>
        <article class="ticket">
            <header class="identity">
                <div class="logo" aria-hidden="true">P</div>
                <div>
                    <div class="village">DESA PEMAYAHAN</div>
                    <div class="subtitle">PEMERINTAH DESA PEMAYAHAN</div>
                </div>
            </header>
            <h1>BUKTI PENGAJUAN SURAT</h1>
            <p class="intro">Simpan bukti ini sebagai tanda pengajuan layanan surat.</p>
            <div class="number">
                <span class="number-label">NOMOR PENGAJUAN</span>
                <span class="number-value"><?php echo bukti_surat_escape($ticketNumber); ?></span>
            </div>
            <table class="details">
                <tbody>
                    <tr><th>Nama pemohon</th><td><?php echo bukti_surat_escape((string) $submission['nama']); ?></td></tr>
                    <tr><th>Jenis surat</th><td><?php echo bukti_surat_escape((string) $submission['jenis_surat']); ?></td></tr>
                    <tr><th>Tanggal pengajuan</th><td><?php echo bukti_surat_escape($submissionDate); ?></td></tr>
                </tbody>
            </table>
            <div class="qr-area">
                <div class="qr-code"><img src="<?php echo bukti_surat_escape($qrImage); ?>" alt="QR Code identitas pengajuan"></div>
                <div class="qr-copy">QR Code ini memuat token acak sebagai identitas pengajuan. QR Code bukan alat untuk melihat status surat.</div>
            </div>
            <div class="warning">Bukti ini harap dibawa saat pengambilan surat di kantor Desa Pemayahan.</div>
            <?php if ($account !== null): ?>
                <div class="footer">Perkembangan dan status surat tetap disampaikan melalui Notifikasi yang tersedia.</div>
            <?php endif; ?>
        </article>
    </main>
</body>
</html>
<?php
$proofHtml = ob_get_clean();

if ($downloadPdf) {
    try {
        $pdfOptions = new Options();
        $pdfOptions->set('isRemoteEnabled', false);
        $pdf = new Dompdf($pdfOptions);
        $pdf->loadHtml($proofHtml, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();
        $pdf->stream($ticketNumber . '.pdf', ['Attachment' => true]);
        exit;
    } catch (Throwable $exception) {
        error_log('Surat proof PDF could not be generated: ' . $exception->getMessage());
        http_response_code(503);
        exit('PDF bukti pengajuan tidak dapat dibuat saat ini. Silakan coba kembali.');
    }
}

echo $proofHtml;
