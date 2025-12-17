<?php
// student_attendance_pdf.php
include '../db.php';

$student_id = $_GET['id'] ?? 0;
if (!$student_id || !is_numeric($student_id)) die("Invalid student ID");

// Fetch student info
$stmt_info = $conn->prepare("
    SELECT s.firstname, s.lastname,
           c.company_name,
           sup.firstName AS sup_first, sup.lastName AS sup_last
    FROM student s
    LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    LEFT JOIN company c ON c.company_id = cs.company_id
    LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
    WHERE s.student_id = ? LIMIT 1
");
$stmt_info->bind_param("i", $student_id);
$stmt_info->execute();
$info = $stmt_info->get_result()->fetch_assoc();
if (!$info) die("Student not found");

// Date range
$from_date = $_POST['from_date'] ?? date('Y-m-d', strtotime('-30 days'));
$to_date   = $_POST['to_date'] ?? date('Y-m-d');

if (isset($_POST['export_pdf'])) {
    if ($from_date > $to_date) die("Invalid date range");

    // Fetch attendance
    $stmt_att = $conn->prepare("
        SELECT shift, date, amIn, amOut, pmIn, pmOut, nightIn, nightOut, hoursRendered
        FROM daily_attendance
        WHERE student_id = ? AND date BETWEEN ? AND ?
        ORDER BY date DESC
    ");
    $stmt_att->bind_param("iss", $student_id, $from_date, $to_date);
    $stmt_att->execute();
    $attendances = $stmt_att->get_result()->fetch_all(MYSQLI_ASSOC);

    // Calculate Total Hours
   // Best and simplest version – works perfectly if hoursRendered is TIME or DECIMAL
    // 2. Calculate total hours accurately using SQL (clean & reliable)
    $stmt_total = $conn->prepare("
        SELECT 
            ROUND(SUM(TIME_TO_SEC(COALESCE(hoursRendered, '00:00:00')) / 3600), 2) AS total_hours_decimal
        FROM daily_attendance
        WHERE student_id = ? AND date BETWEEN ? AND ?
    ");
    $stmt_total->bind_param("iss", $student_id, $from_date, $to_date);
    $stmt_total->execute();
    $total_result = $stmt_total->get_result()->fetch_assoc();
    $total_hours = $total_result['total_hours_decimal'] ?? '0.00';

$stmt_total->bind_param("iss", $student_id, $from_date, $to_date);
$stmt_total->execute();
$total_result = $stmt_total->get_result()->fetch_assoc();

$total_hours = $total_result['total_hours_decimal'];  // e.g., 168.50
$total_time_formatted = $total_result['total_time'] ?? '00:00:00'; // e.g., 168:30:00

    

    require_once('../tcpdf/tcpdf.php');

    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetMargins(10, 10, 10);
    $pdf->SetAutoPageBreak(true, 10);
    $pdf->AddPage();
    
    $html = '
    <h2 style="text-align:center; ">Daily Attendance Report</h2>
    <hr>
    
    <table border="0" cellpadding="2" style="font-size:10pt;">
        <tr>
            <td width="50%"><strong>Student:</strong> ' . htmlspecialchars($info['firstname'] . ' ' . $info['lastname']) . '</td>
            <td width="50%"><strong>Period:</strong> ' . date('F d, Y', strtotime($from_date)) . ' to ' . date('F d, Y', strtotime($to_date)) . '</td>
        </tr>
        ' . ($info['company_name'] ? '<tr><td colspan="2"><strong>Company:</strong> ' . htmlspecialchars($info['company_name']) . '</td></tr>' : '') . '
        ' . ($info['sup_first'] ? '<tr><td colspan="2"><strong>Supervisor:</strong> ' . htmlspecialchars($info['sup_first'] . ' ' . $info['sup_last']) . '</td></tr>' : '') . '
    </table>
    <br><br>

    <table border="1" cellpadding="2" cellspacing="0" style="font-size:9pt; text-align:center;">
        <thead >
            <tr style="background-color:#f0f0f0;">
                <th><strong>Date</strong></th>
                <th><strong>Shift</strong></th>
                <th><strong>AM In</strong></th>
                <th><strong>AM Out</strong></th>
                <th><strong>PM In</strong></th>
                <th><strong>PM Out</strong></th>
                <th><strong>Night In</strong></th>
                <th><strong>Night Out</strong></th>
                <th><strong>Hours</strong></th>
            </tr>
        </thead>
        <tbody>';

    if (empty($attendances)) {
        $html .= '<tr><td colspan="9">No records found.</td></tr>';
    } else {
        foreach ($attendances as $row) {
            $html .= '<tr>
                <td>' . ($row['date'] ? date('F d, Y', strtotime($row['date'])) : '-') . '</td>
                <td>' . htmlspecialchars($row['shift'] ?? '-') . '</td>
                <td>' . (!empty($row['amIn']) && $row['amIn'] !== '00:00:00' ? ltrim(date('g:i A', strtotime($row['amIn'])), '0') : '-') . '</td>
                <td>' . (!empty($row['amOut']) && $row['amOut'] !== '00:00:00' ? ltrim(date('g:i A', strtotime($row['amOut'])), '0') : '-') . '</td>
                <td>' . (!empty($row['pmIn']) && $row['pmIn'] !== '00:00:00' ? ltrim(date('g:i A', strtotime($row['pmIn'])), '0') : '-') . '</td>
                <td>' . (!empty($row['pmOut']) && $row['pmOut'] !== '00:00:00' ? ltrim(date('g:i A', strtotime($row['pmOut'])), '0') : '-') . '</td>
                <td>' . (!empty($row['nightIn']) && $row['nightIn'] !== '00:00:00' ? ltrim(date('g:i A', strtotime($row['nightIn'])), '0') : '-') . '</td>
                <td>' . (!empty($row['nightOut']) && $row['nightOut'] !== '00:00:00' ? ltrim(date('g:i A', strtotime($row['nightOut'])), '0') : '-') . '</td>
                <td>' . htmlspecialchars($row['hoursRendered'] ?? '-') . '</td>
            </tr>';
        }
    }

    // === TOTAL HOURS ROW (this is the new part) ===
    $html .= '
        <tr style="background-color:#e0e0e0; font-weight:bold; font-size:10pt;">
            <td colspan="8" style="text-align:right; padding-right:10px;">TOTAL HOURS RENDERED:</td>
            <td style="text-align:center;">' . number_format($total_hours, 2) . '</td>
        </tr>';

    $html .= '</tbody></table><br><br><br>

    <!-- Signatory Section -->
    <table border="0" style="font-size:10pt; margin-top:30px;">
        <tr style="display:flex;">
         <td width="50%" style="text-align:center;">
             <small>
            I certify on my honor that the above is a true and correct report of the hours of work performed, 
            record of which was made daily at the time of 
            arrival and departure from office.</small>
         </td> 

         <td width="50%" style="text-align:center;">
             <small>
                            
                VERIFIED as to the prescribed office hours:
                </small>
         </td> 
         </tr>
        <tr>
            <td width="50%" style="text-align:center;"> <br>
           
            <div style="position:absolute; top:10px; left:0; right:0; font-weight:bold;">
                    ' . htmlspecialchars($info['firstname'] . ' ' . $info['lastname']) . '
                </div>
                <strong>_______________________________</strong><br>
                <strong>Student Signature</strong>
            </td>
            <td width="50%" style="text-align:center;">

                
                    <div style="position:absolute; top:10px; left:0; right:0; font-weight:bold;">
                    ' . ($info['sup_first'] ? htmlspecialchars($info['sup_first'] . ' ' . $info['sup_last']) : '_______________________') . '
                </div>
                <strong >_______________________________</strong><br>
                <strong>Supervisor Signature</strong><br>
                
            </td>
        </tr>
    </table>

    <br><br>
    <div style="text-align:right; font-size:8pt; margin-top:20px;">Generated on ' . date('F d, Y \a\t g:i A') . '</div>';

    $pdf->writeHTML($html, true, false, true, false, '');
    $pdf->Output("Attendance_{$student_id}_{$from_date}_to_{$to_date}.pdf", 'D');
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Export PDF</title>
    <style>
        body{font-family:Arial,sans-serif;padding:20px;background:#f9f9f9;}
        .box{max-width:600px;margin:auto;background:white;padding:25px;border-radius:8px;box-shadow:0 0 10px rgba(0,0,0,0.1);}
        input[type=date],button{padding:10px;margin:5px;}
        button{background:#007cba;color:white;border:none;border-radius:5px;cursor:pointer;}
    </style>
</head>
<body>
<div class="box">
    <h2>Export Attendance to PDF</h2>
    <p><strong>Student:</strong> <?php echo htmlspecialchars($info['firstname'].' '.$info['lastname']); ?></p>
    <form method="post">
        <label>From: <input type="date" name="from_date" value="<?php echo $from_date; ?>" required></label>
        <label>To: <input type="date" name="to_date" value="<?php echo $to_date; ?>" required></label>
        <br><br>
        <button type="submit" name="export_pdf">Download PDF</button>
    </form>
</div>
</body>
</html>