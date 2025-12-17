<?php
ob_start();
session_start();

if (!isset($_SESSION['student_id'])) {
    die("Access denied.");
}
date_default_timezone_set('Asia/Manila');

require_once '../db.php';

// Load TCPDF
if (file_exists('../vendor/autoload.php')) {
    require_once '../vendor/autoload.php';
} elseif (file_exists('../tcpdf/tcpdf.php')) {
    require_once '../tcpdf/tcpdf.php';
} else {
    die("TCPDF not found!");
}

$student_id = $_SESSION['student_id'];

// Fetch student info
$stmt = $conn->prepare("SELECT firstname, lastname, student_id FROM student WHERE student_id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

$studentName = $student['firstname'] . ' ' . $student['lastname'];
$studentID   = $student['student_id'];

// Fetch journals
$stmt = $conn->prepare("SELECT weekNo, journal, dateStarted, dateEnded, feedback, status, image 
                        FROM weeklyjournal 
                        WHERE student_id = ? ORDER BY weekNo ASC");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("No journals found.");
}

// Initialize PDF
$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(18, 25, 18);
$pdf->SetAutoPageBreak(true, 25); // TURN OFF automatic split
$pdf->SetFont('helvetica', '', 11);

// Title Page
$pdf->AddPage();
$html = '
<h1 style="text-align:center;font-size:28pt;color:#2c3e50;">WEEKLY JOURNAL REPORT</h1>
<h3 style="text-align:center;color:#555;margin-top:-10px;">On-the-Job Training (OJT)</h3>
<br><br>
<table border="0" cellpadding="8" style="font-size:12pt;">
<tr><td width="160"><strong>Student Name:</strong></td><td>' . htmlspecialchars($studentName) . '</td></tr>
<tr><td><strong>Student ID:</strong></td><td>' . $studentID . '</td></tr>
<tr><td><strong>Generated On:</strong></td><td>' . date('F j, Y g:i A') . '</td></tr>
<tr><td><strong>Total Entries:</strong></td><td>' . $result->num_rows . ' weeks</td></tr>
</table>';
$pdf->writeHTML($html, true, false, true, false, '');

// --- LOOP PER WEEK (One page per week) ---
while ($row = $result->fetch_assoc()) {

    // New page per week
   $pdf->AddPage();

// WEEK HEADER (always on top)
$pdf->SetFont('helvetica', 'B', 16);
$pdf->SetY(12);
$pdf->Cell(0, 10, 'WEEK ' . $row['weekNo'], 0, 1, 'C');
$pdf->Ln(4); // small space

$pdf->SetFont('helvetica', '', 11);

   $pdf->SetFont('helvetica', 'B', 16);
$pdf->SetY(12);
$pdf->Cell(0, 10, 'WEEK ' . (string)$row['weekNo'], 0, 1, 'C');

// Date formatting (string-safe)
$from = isset($row['dateStarted']) && $row['dateStarted'] !== ''
    ? date('F j, Y', strtotime((string)$row['dateStarted']))
    : 'N/A';

$to = isset($row['dateEnded']) && $row['dateEnded'] !== ''
    ? date('F j, Y', strtotime((string)$row['dateEnded']))
    : 'N/A';

// Date line
$pdf->SetFont('helvetica', '', 11);
$pdf->Cell(0, 6, $from . ' - ' . $to, 0, 1, 'C');

$pdf->Ln(4);
$journal = nl2br(htmlspecialchars((string)($row['journal'] ?? ''), ENT_QUOTES, 'UTF-8'));
$feedback = nl2br(htmlspecialchars((string)($row['feedback'] ?? ''), ENT_QUOTES, 'UTF-8'));

    $statusColor = $row['status'] === 'approved' ? "#27ae60" :
                   ($row['status'] === 'rejected' ? "#e74c3c" : "#f39c12");

    // IMAGE
$imageHtml = "";
if (!empty($row['image'])) {
    $imgPath = "../uploads/journals/" . (string)$row['image'];
    if (file_exists($imgPath)) {
        $imageHtml = '
        <div style="text-align:center;margin:0;padding:0;">
          
            <img src="' . $imgPath . '" width="250"
                 style="border:2px solid #ccc;border-radius:8px;display:block;margin:0 auto;" />
        </div>';
    }
}

    // PAGE CONTENT
   $content = '
<style>
    .week-header {
        background:#3498db;
        color:white;
        padding:14px;
        font-size:16pt;
        border-radius:6px;
    }
    .status-pill {
        float:right;
        padding:6px 14px;
        border-radius:18px;
        font-size:11pt;
    }
    .section-title {
        font-weight:bold;
        font-size:12pt;
        margin-bottom:4px;
    }
    .entry-table td {
        padding:10px 5px;
        vertical-align:top;
    }
</style>

<table border="0" cellpadding="0" cellspacing="0" width="100%">
    <tr>
        <td class="week-header">
            <strong>Week ' . $row['weekNo'] . '</strong>
            <span class="status-pill" style="background:' . $statusColor . ';">' . ucfirst($row['status']) . '</span>
            <br>
            <span style="font-size:10pt;">' . $from . ' - ' . $to . '</span>
        </td>
    </tr>
</table>

<br><br>

' . $imageHtml . '

<table border="0" cellpadding="10" cellspacing="0" width="100%" class="entry-table" style="font-size:11pt;">
    <tr>
        <td width="140" valign="top">
            <span class="section-title">Journal Entry:</span>
        </td>
        <td width="*">
            <div style="text-align:justify; line-height:1.5;">
                ' . ($journal ? $journal : "<em>No journal submitted.</em>") . '
            </div>
        </td>
    </tr>
</table>

<br><br>
';

    $pdf->writeHTML($content, true, false, true, false, '');
}

// FINAL FOOTER
$pdf->AddPage();
$pdf->SetY(40);
$pdf->SetFont('helvetica', 'I', 14);
$pdf->writeHTML('<div style="text-align:center;color:#555;">End of Weekly Journal Report</div>', true, false, true, false, '');
$pdf->Ln(10);
$pdf->SetFont('helvetica', '', 10);
$pdf->writeHTML('<div style="text-align:center;">SmartDocumentor OJT System<br>Generated on ' . date('F j, Y g:i A') . '</div>', true, false, true, false, '');

ob_end_clean();
$filename = "Weekly_Journals_" . $studentID . "_" . date('Ymd') . ".pdf";
$pdf->Output($filename, 'D');
exit();
?>
