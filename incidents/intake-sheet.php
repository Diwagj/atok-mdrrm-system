<?php

require __DIR__ . '/access.php';
requireRole('staff');
require_once __DIR__ . '/../includes/report_pdf.php';

$pdf = startOfficeReport('Radio / phone incident intake worksheet');
$pdf->lineText(
    'Paper fallback for weak connectivity. This worksheet is not a system record; enter it into the system when an authorized staff member can reach the application.'
);
$pdf->section('Office receipt and source');
$pdf->fields([
    'Received date and time (Philippine time)' => '________________________________',
    'Received through' => 'Radio / Phone / SMS / Messenger / Walk-in'
]);
$pdf->fields([
    'Staff who received report' => '________________________________',
    'Staff entering the system later' => '________________________________'
]);
$pdf->section('Incident details');
$pdf->fields([
    'Incident occurred (date and time)' => '________________________________',
    'Incident type' => '________________________________'
]);
$pdf->fields([
    'Barangay' => '________________________________',
    'Severity (as reported / assessed)' => '________________________________'
]);
$pdf->lineText('Exact location, purok or landmark:');
$pdf->lineText('________________________________________________________________________________');
$pdf->fields([
    'Affected people (leave blank if unknown)' => '____________',
    'Injured people (leave blank if unknown)' => '____________'
]);
$pdf->lineText('Reporter name and contact number:');
$pdf->lineText('________________________________________________________________________________');
$pdf->lineText('Report narrative / radio message:');
for ($line = 0; $line < 4; $line++) {
    $pdf->lineText('________________________________________________________________________________');
}
$pdf->section('For later system entry');
$pdf->lineText('Enter the office-received time separately from the time the incident occurred. Leave unconfirmed figures blank; do not enter zero unless confirmed.');
$pdf->lineText('Map coordinates (optional; do not delay written intake): ______________________________');
$pdf->signatureBlock(['Received by', 'Entered by']);
$pdf->Output('I', 'radio-phone-intake-worksheet.pdf');
exit;
