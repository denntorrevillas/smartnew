<?php
session_start();
if (!isset($_SESSION['student_id'])) { header('Location: login.php'); exit(); }

// Path to wkhtmltopdf (adjust if needed)
$wk = '"C:\Program Files\wkhtmltopdf\bin\wkhtmltopdf.exe"';

$htmlFile = __DIR__ . '/generate_pdf_html.php';
$pdfFile  = __DIR__ . '/temp_journal.pdf';

$cmd = "$wk \"$htmlFile\" \"$pdfFile\" 2>&1";
exec($cmd, $output, $return);

if ($return !== 0) {
    die("PDF generation failed: " . implode("\n", $output));
}

$filename = "Journal_Summary_" . date('Y-m-d') . ".pdf";
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
readfile($pdfFile);
unlink($pdfFile);   // clean up
exit();
?>