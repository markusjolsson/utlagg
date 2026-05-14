<?php
// submit.php – Biocafé Tellus Utläggsapp
// Kräver: composer require tecnickcom/tcpdf phpmailer/phpmailer

require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

// ── SMTP-konfiguration (separat fil) ──
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/people.php';

header('Content-Type: application/json; charset=utf-8');

try {
    // ── Läs POST-data ──
    $datum      = $_POST['datum']      ?? date('Y-m-d');
    $namn       = $_POST['namn']       ?? '';
    $epost      = $_POST['epost']      ?? '';
    $kvitton    = json_decode($_POST['kvitton'] ?? '[]', true);

    if (!$namn || empty($kvitton)) {
        throw new Exception('Namn och minst ett kvitto krävs.');
    }

    // ── Slå upp bankuppgifter ──
    // Om personen finns i registret används de riktiga uppgifterna,
    // annars används de manuellt inskickade.
    $person = findPerson($namn);
    if ($person) {
        $bank       = $person['bank'];
        $clearingnr = $person['clearingnr'];
        $kontonr    = $person['kontonr'];
    } else {
        $bank       = $_POST['bank']       ?? '';
        $clearingnr = $_POST['clearingnr'] ?? '';
        $kontonr    = $_POST['kontonr']    ?? '';
    }

    // ── Hantera kvittobilder ──
    $images = [];
    if (isset($_FILES['kvittobilder'])) {
        $fileCount = count($_FILES['kvittobilder']['name']);
        for ($f = 0; $f < $fileCount; $f++) {
            if ($_FILES['kvittobilder']['error'][$f] === UPLOAD_ERR_OK) {
                $tmpName = $_FILES['kvittobilder']['tmp_name'][$f];
                $imgType = strtolower(pathinfo($_FILES['kvittobilder']['name'][$f], PATHINFO_EXTENSION));
                if (!in_array($imgType, ['jpg', 'jpeg', 'png', 'gif'])) {
                    throw new Exception('Ogiltigt bildformat. Använd JPG, PNG eller GIF.');
                }
                $images[] = ['path' => $tmpName, 'type' => $imgType];
            }
        }
    }

    // ── Beräkna summa ──
    $summa = 0;
    foreach ($kvitton as $k) {
        $summa += floatval($k['belopp'] ?? 0);
    }
    $summaStr = number_format($summa, 0, ',', ' ') . ' kr';

    // ── Generera PDF med TCPDF ──
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
    $pdf->SetCreator('Biocafé Tellus – Utläggsapp');
    $pdf->SetAuthor($namn);
    $pdf->SetTitle("Utläggsrapport – {$namn} – {$datum}");
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(20, 20, 20);
    $pdf->SetAutoPageBreak(true, 20);

    // ── Sida 1: Utläggsrapport ──
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 22);
    $pdf->Cell(0, 12, 'Utläggsrapport', 0, 1, 'L');
    $pdf->Ln(2);

    $pdf->SetFont('helvetica', '', 11);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(0, 7, "Datum: {$datum}", 0, 1);
    $pdf->Cell(0, 7, "Namn: {$namn}", 0, 1);
    if ($epost) $pdf->Cell(0, 7, "E-post: {$epost}", 0, 1);
    $pdf->Ln(2);

    // Bankuppgifter
    if ($bank) {
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 8, 'Bankuppgifter', 0, 1);
        $pdf->SetFont('helvetica', '', 11);
        $pdf->Cell(0, 7, "Bank: {$bank}", 0, 1);
        if ($clearingnr) $pdf->Cell(0, 7, "Clearingnr: {$clearingnr}", 0, 1);
        if ($kontonr)    $pdf->Cell(0, 7, "Kontonr: {$kontonr}", 0, 1);
        $pdf->Ln(4);
    }

    // Kvittotabell
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 8, 'Kvitton', 0, 1);
    $pdf->Ln(2);

    // Tabellhuvud
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetFillColor(0, 122, 255);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(10, 8, '#', 1, 0, 'C', true);
    $pdf->Cell(60, 8, 'Vad', 1, 0, 'L', true);
    $pdf->Cell(60, 8, 'Varför', 1, 0, 'L', true);
    $pdf->Cell(40, 8, 'Belopp', 1, 1, 'R', true);

    // Tabellrader
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(0, 0, 0);
    $i = 1;
    foreach ($kvitton as $k) {
        $vad    = $k['vad'] ?? '';
        $varfor = $k['varfor'] ?? '';
        $belopp = number_format(floatval($k['belopp'] ?? 0), 2, ',', ' ');
        $fill = ($i % 2 === 0);
        if ($fill) $pdf->SetFillColor(245, 245, 250);
        $pdf->Cell(10, 7, $i, 1, 0, 'C', $fill);
        $pdf->Cell(60, 7, $vad, 1, 0, 'L', $fill);
        $pdf->Cell(60, 7, $varfor, 1, 0, 'L', $fill);
        $pdf->Cell(40, 7, "{$belopp} kr", 1, 1, 'R', $fill);
        $i++;
    }

    // Summa
    $pdf->Ln(2);
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->SetTextColor(0, 122, 255);
    $pdf->Cell(0, 10, "Summa att ersätta: {$summaStr}", 0, 1, 'R');

    // ── Kvittobilder ──
    foreach ($images as $idx => $img) {
        $pdf->AddPage();
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', 'B', 14);
        $label = count($images) > 1 ? 'Kvittobild ' . ($idx + 1) : 'Kvittobild';
        $pdf->Cell(0, 10, $label, 0, 1, 'L');
        $pdf->Ln(4);

        // Skala bilden till A4-bredd (170mm med marginaler)
        $imgWidth = 170;
        $imgExt = strtoupper($img['type'] === 'jpg' ? 'JPEG' : $img['type']);
        $pdf->Image($img['path'], 20, $pdf->GetY(), $imgWidth, 0, $imgExt);
    }

    // Spara PDF till temporär fil
    $pdfPath = tempnam(sys_get_temp_dir(), 'utlagg_') . '.pdf';
    $pdf->Output($pdfPath, 'F');

    // ── Skicka e-post ──
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = SMTP_SECURE;
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';

    $mail->setFrom(MAIL_FROM, MAIL_NAME);
    $mail->addAddress(MAIL_TO);
    if ($epost && filter_var($epost, FILTER_VALIDATE_EMAIL)) {
        $mail->addCC($epost);
    }

    $mail->isHTML(true);
    $mail->Subject = "Utlägg: {$namn} – {$datum} – {$summaStr}";

    // HTML-body
    $kvittoHTML = '';
    $i = 1;
    foreach ($kvitton as $k) {
        $belopp = number_format(floatval($k['belopp'] ?? 0), 2, ',', ' ');
        $kvittoHTML .= "<tr><td>{$i}</td><td>{$k['vad']}</td><td>{$k['varfor']}</td><td style='text-align:right'>{$belopp} kr</td></tr>";
        $i++;
    }

    $mail->Body = "
    <div style='font-family:Arial,sans-serif;max-width:600px'>
        <h2 style='color:#007AFF'>Nytt utlägg</h2>
        <p><strong>Datum:</strong> {$datum}<br>
        <strong>Namn:</strong> {$namn}</p>
        " . ($bank ? "<p><strong>Bank:</strong> {$bank}<br><strong>Clearing:</strong> {$clearingnr}<br><strong>Kontonr:</strong> {$kontonr}</p>" : "") . "
        <table border='1' cellpadding='6' cellspacing='0' style='border-collapse:collapse;width:100%'>
            <tr style='background:#007AFF;color:#fff'>
                <th>#</th><th>Vad</th><th>Varför</th><th>Belopp</th>
            </tr>
            {$kvittoHTML}
        </table>
        <h3 style='color:#007AFF;text-align:right'>Summa: {$summaStr}</h3>
        <hr>
        <p style='color:#999;font-size:12px'>Skickat via Biocafé Tellus – Utläggsapp</p>
    </div>";

    $mail->AltBody = "Utlägg från {$namn}, {$datum}. Summa: {$summaStr}. Se bifogad PDF.";

    // Bifoga PDF
    $mail->addAttachment($pdfPath, "Utlagg_{$namn}_{$datum}.pdf");

    $mail->send();

    // Städa upp
    @unlink($pdfPath);

    echo json_encode(['success' => true]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
