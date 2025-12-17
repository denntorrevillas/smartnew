<?php
include '../db.php';
date_default_timezone_set('Asia/Manila');

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}
$student_id = $_SESSION['student_id'];

$stmt = $conn->prepare("
    SELECT s.firstname, s.lastname, s.profile_picture,
           c.company_name,
           sup.firstName AS sup_first, sup.lastName AS sup_last, sup.email AS sup_email
    FROM student s
    LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    LEFT JOIN company c ON c.company_id = cs.company_id
    LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
    WHERE s.student_id = ?
    LIMIT 1
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
$studentInfo = $result->fetch_assoc();
$stmt->close();

// === SEND EMAIL FUNCTION (unchanged) ===
function sendAttendanceEmail($conn, $student_id, $action, $time, $latitude, $longitude, $shift, $date) {
    $stmt = $conn->prepare("
        SELECT s.firstname AS student_firstname, s.lastname AS student_lastname,
               sup.email AS supervisor_email, sup.firstName AS sup_firstname, sup.lastName AS sup_lastname
        FROM student s
        LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
        LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
        WHERE s.student_id = ? LIMIT 1
    ");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $row = $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || empty($row['supervisor_email'])) return false;

    $studentName = $row['student_firstname'] . ' ' . $row['student_lastname'];
    $supervisorEmail = $row['supervisor_email'];
    $supervisorName = trim($row['sup_firstname'] . ' ' . $row['sup_lastname']);

    $actionText = str_replace(
        ['amIn','amOut','pmIn','pmOut','nightIn','nightOut'],
        ['AM Time In','AM Time Out','PM Time In','PM Time Out','Night Time In','Night Time Out'],
        $action
    );

    $mapLink = "https://www.google.com/maps?q={$latitude},{$longitude}";

    $html = "<div style='font-family: Arial; color: #333;'>
        <h2 style='color: #2c3e50;'>New Attendance Record</h2>
        <p>Dear <strong>$supervisorName</strong>,</p>
        <p>Your OJT student has just clocked in/out:</p><hr>
        <p><strong>Student:</strong> $studentName</p>
        <p><strong>Action:</strong> <span style='color: #27ae60; font-weight: bold;'>$actionText</span></p>
        <p><strong>Time:</strong> " . date('h:i A', strtotime($time)) . "</p>
        <p><strong>Date:</strong> " . date('F j, Y', strtotime($date)) . "</p>
        <p><strong>Location:</strong> <a href='$mapLink'>View on Google Maps</a></p>
        <hr><small>SmartDocumentor OJT System</small>
    </div>";

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.hostinger.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'no-reply@smartdocumentor.site';
        $mail->Password = 'SmartDocumentor_080704';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor OJT');
        $mail->addAddress($supervisorEmail);
        $mail->isHTML(true);
        $mail->Subject = "OJT Attendance: $studentName - $actionText";
        $mail->Body = $html;
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mail Error: " . $mail->ErrorInfo);
        return false;
    }
}

// === HANDLE ATTENDANCE ===
// === HANDLE ATTENDANCE WITH CROSS-MIDNIGHT NIGHT SHIFT (SAVED UNDER nightIn DATE) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action    = $_POST['action'];
    $latitude  = $_POST['latitude'] ?? null;
    $longitude = $_POST['longitude'] ?? null;

    $now       = new DateTime('now', new DateTimeZone('Asia/Manila'));
    $time      = $now->format('H:i:s');
    $today     = $now->format('Y-m-d');           // e.g., 2025-12-07
    $time24    = $now->format('H');                // 24-hour format for logic

    $validActions = ['amIn','amOut','pmIn','pmOut','nightIn','nightOut'];
    if (!in_array($action, $validActions) || $latitude === null || $longitude === null) {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Invalid request.'];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // ===================================================================
    // DETERMINE WHICH DATE THE RECORD BELONGS TO
    // ===================================================================
    $recordDate = $today; // default

    if ($action === 'nightIn') {
        // If clocking in after 6 PM → this night shift belongs to TODAY
        if ($time24 >= 18) {
            $recordDate = $today;
        }
        // If clocking in before 6 AM → belongs to YESTERDAY (still active shift)
        elseif ($time24 < 6) {
            $yesterday = $now->modify('-1 day')->format('Y-m-d');
            $recordDate = $yesterday;
            $now->modify('+1 day'); // reset
        }
    }
    elseif ($action === 'nightOut') {
        // For nightOut: find the most recent nightIn that has no nightOut yet
        // Usually from yesterday (if after midnight) or today
        $searchFrom = $now->modify('-1 day')->format('Y-m-d'); // start from yesterday
        $now->modify('+1 day'); // reset

        $stmt = $conn->prepare("
            SELECT * FROM daily_attendance 
            WHERE student_id = ? 
              AND date >= ? 
              AND nightIn IS NOT NULL 
              AND (nightOut IS NULL OR nightOut = '00:00:00')
            ORDER BY date DESC, nightIn DESC 
            LIMIT 1
        ");
        $stmt->bind_param("is", $student_id, $searchFrom);
        $stmt->execute();
        $result = $stmt->get_result();
        $activeNight = $result->fetch_assoc();
        $stmt->close();

        if (!$activeNight) {
            $_SESSION['alert'] = ['type' => 'warning', 'message' => 'No active Night Shift found. Please clock Night In first.'];
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        }

        $recordDate = $activeNight['date']; // Use the date from nightIn
        $todayRecord = $activeNight;        // We'll update this existing row
    }

    // ===================================================================
    // FETCH TODAY'S RECORD (or the correct dated record)
    // ===================================================================
    if ($action !== 'nightOut') {
        $stmt = $conn->prepare("SELECT * FROM daily_attendance WHERE student_id = ? AND date = ?");
        $stmt->bind_param("is", $student_id, $recordDate);
        $stmt->execute();
        $result = $stmt->get_result();
        $todayRecord = $result->fetch_assoc();
        $stmt->close();
    }

    // ===================================================================
    // VALIDATION
    // ===================================================================
    $error = '';
    if ($todayRecord) {
        if ($action === 'amOut' && empty($todayRecord['amIn'])) $error = "You must clock AM In first!";
        if ($action === 'pmIn' && empty($todayRecord['amOut'])) $error = "Complete AM shift first!";
        if ($action === 'pmOut' && empty($todayRecord['pmIn'])) $error = "You must clock PM In first!";
        if ($action === 'nightIn' && !empty($todayRecord['nightIn'])) $error = "Already clocked Night In today!";
        if ($action === 'nightOut' && empty($todayRecord['nightIn'])) $error = "You must clock Night In first!";
        if ($action === 'nightOut' && !empty($todayRecord['nightOut'])) $error = "Already clocked Night Out!";
        if (!empty($todayRecord[$action]) && $todayRecord[$action] !== '00:00:00') {
            $error = "Already clocked this action!";
        }
    }

    // Prevent mixing day & night shift on same date
    if ($todayRecord && in_array($action, ['nightIn','nightOut'])) {
        if (!empty($todayRecord['amIn']) || !empty($todayRecord['pmOut'])) {
            $error = "Cannot start Night Shift — Day shift already active!";
        }
    }
    if ($todayRecord && !in_array($action, ['nightIn','nightOut'])) {
        if (!empty($todayRecord['nightIn'])) {
            $error = "Cannot start Day shift — Night shift already active!";
        }
    }

    if ($error) {
        $_SESSION['alert'] = ['type' => 'warning', 'message' => $error];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // ===================================================================
    // INSERT OR UPDATE
    // ===================================================================
    if (!$todayRecord) {
        // New record
        $sql = "INSERT INTO daily_attendance (student_id, shift, date, latitude, longitude, `$action`) 
                VALUES (?, 'Day', ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isdds", $student_id, $recordDate, $latitude, $longitude, $time);
    } else {
        // Update existing row (especially important for nightOut after midnight)
        $sql = "UPDATE daily_attendance SET `$action` = ?, latitude = ?, longitude = ? 
                WHERE student_id = ? AND date = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sddis", $time, $latitude, $longitude, $student_id, $recordDate);
    }

    $success = $stmt->execute();
    $stmt->close();

    if ($success) {
        sendAttendanceEmail($conn, $student_id, $action, $time, $latitude, $longitude, 'Day', $recordDate);

        $niceAction = ucwords(str_replace(['am','pm','night'], [' AM ',' PM ',' Night '], $action));
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => "$niceAction recorded at " . $now->format('g:i A') . 
                         "<br><small>Date: " . date('M j, Y', strtotime($recordDate)) . "</small>" .
                         "<br><small class='text-success'>Supervisor notified</small>"
        ];
    } else {
        $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Failed to record attendance.'];
    }

    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// === FETCH DATA ===
$stmt = $conn->prepare("
    SELECT s.firstname, s.lastname, s.profile_picture,
           c.company_name,
           sup.firstName AS sup_first, sup.lastName AS sup_last,
           d.*,d.remarks
    FROM student s
    LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    LEFT JOIN company c ON c.company_id = cs.company_id
    LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
    LEFT JOIN daily_attendance d ON d.student_id = s.student_id
    WHERE s.student_id = ?
    ORDER BY d.date DESC
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
$attendances = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$studentName = $attendances[0]['firstname'] . ' ' . $attendances[0]['lastname'] ?? 'Student';
$companyName = $attendances[0]['company_name'] ?? 'Not Assigned';
$supervisorName = trim(($attendances[0]['sup_first'] ?? '') . ' ' . ($attendances[0]['sup_last'] ?? '')) ?: 'Not Assigned';

$todayRecord = null;
foreach ($attendances as $r) {
    if ($r['date'] === date('Y-m-d')) {
        $todayRecord = $r;
        break;
    }
}

function formatTime($t) {
    return $t && $t !== '00:00:00' ? date('g:i A', strtotime($t)) : '<span class="text-muted"></span>';
}

// Status check
$stmt = $conn->prepare("SELECT status FROM student WHERE student_id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$stmt->bind_result($status);
$stmt->fetch();
$stmt->close();

if ($status !== 'Ongoing') {
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({icon:'warning',title:'Access Denied',text:'Update your account in Settings first.',confirmButtonText:'OK'})
        .then(() => location.href = '?page=settings');
    </script>";
    exit();
}
$disableDayShift = false;
$disableNightShift = false;

if ($todayRecord) {
    // Disable Night Shift if any Day shift exists
    if (!empty($todayRecord['amIn']) || !empty($todayRecord['amOut']) ||
        !empty($todayRecord['pmIn']) || !empty($todayRecord['pmOut'])) {
        $disableNightShift = true;
    }

    // Disable Day Shift if any Night shift exists
    if (!empty($todayRecord['nightIn']) || !empty($todayRecord['nightOut'])) {
        $disableDayShift = true;
    }
}
$stmt = $conn->prepare("
    SELECT s.firstname, s.lastname, s.profile_picture,
           c.company_name,
           sup.firstName AS sup_first, sup.lastName AS sup_last, sup.email AS sup_email
    FROM student s
    LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    LEFT JOIN company c ON c.company_id = cs.company_id
    LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
    WHERE s.student_id = ?
    LIMIT 1
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
$studentInfo = $result->fetch_assoc();
$stmt->close();

$default_from = date('Y-m-d', strtotime('-30 days'));
$default_to   = date('Y-m-d');

$stmt = $conn->prepare("
    SELECT status 
    FROM company_supervisor 
    WHERE student_id = ? 
    ORDER BY date_requested DESC 
    LIMIT 1
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // No request submitted yet
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Access Denied!',
            html: '<strong>You have not submitted your OJT Company & Supervisor request yet.</strong><br><br>Please complete it first in OJT Management.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false,
            allowEscapeKey: false
        }).then(() => {
            window.location.href = '?page=ojtmanagement';
        });
    </script>
    ";
    exit();
}

$row = $result->fetch_assoc();
$status = strtoupper($row['status']);

if ($status === 'PENDING') {
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Access Denied!',
            html: '<strong>Your OJT request is still PENDING approval.</strong><br><br>Please wait for the Chairman to approve it.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false,
            allowEscapeKey: false
        }).then(() => {
            window.location.href = '?page=ojtmanagement';
        });
    </script>
    ";
    exit();
}

if ($status === 'REJECTED') {
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'error',
            title: 'Access Denied!',
            html: '<strong>Your OJT request was REJECTED.</strong><br><br>Please submit a new company & supervisor request.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false,
            allowEscapeKey: false
        }).then(() => {
            window.location.href = '?page=ojtmanagement';
        });
    </script>
    ";
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance - SMART OJT</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.6.0/css/all.min.css">
    <style>
        .table-maroon { background-color: #820000; }
        .text-maroon { color: #820000; }
        .btn-disabled { opacity: 0.6; pointer-events: none; }
    </style>
</head>
<body class="bg-light">

<div >
    <h4>Attendance Log</h4>
    <hr>

    <div style="margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px;">
    <h3>Export Attendance to PDF</h3>
    <form method="post" action="student_attendance_pdf.php?id=<?php echo $student_id; ?>" target="_blank">
        <label>From: 
            <input class="form-control form-control-sm" type="date" name="from_date" value="<?php echo $_POST['from_date'] ?? $default_from; ?>" required>
        </label>
        <label>To: 
            <input class="form-control form-control-sm" type="date" name="to_date" value="<?php echo $_POST['to_date'] ?? $default_to; ?>" required>
        </label>
        <button type="submit" name="export_pdf"  class="btn btn-sm btn-primary">
            Download PDF
        </button>
    </form>
</div>

    <!-- Alert -->
    <?php if (isset($_SESSION['alert'])): ?>
    <div class="alert alert-<?= $_SESSION['alert']['type'] ?> alert-dismissible fade show">
        <?= $_SESSION['alert']['message'] ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['alert']); endif; ?>

    <!-- Shift Buttons -->
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="accordion" id="shiftAccordion">
<!-- Day Shift -->
         <!-- Day Shift -->
<div class="accordion-item">
    <h2 class="accordion-header">
        <button class="accordion-button <?= $disableDayShift ? 'btn-disabled collapsed' : '' ?>" 
                type="button" 
                data-bs-toggle="collapse" 
                data-bs-target="#dayShift"
                <?= $disableDayShift ? 'disabled' : '' ?>>
            Day Shift
        </button>
    </h2>
    <div id="dayShift" class="accordion-collapse collapse <?= !$disableDayShift ? 'show' : '' ?>">
        <div class="accordion-body d-flex flex-wrap gap-2">
            <button class="btn btn-primary shift-btn" data-action="amIn" data-shift="Day" <?= $disableDayShift ? 'disabled' : '' ?>>AM In</button>
            <button class="btn btn-secondary shift-btn" data-action="amOut" data-shift="Day" <?= $disableDayShift ? 'disabled' : '' ?>>AM Out</button>
            <button class="btn btn-success shift-btn" data-action="pmIn" data-shift="Day" <?= $disableDayShift ? 'disabled' : '' ?>>PM In</button>
            <button class="btn btn-danger shift-btn" data-action="pmOut" data-shift="Day" <?= $disableDayShift ? 'disabled' : '' ?>>PM Out</button>
        </div>
    </div>
</div>

<!-- Night Shift -->
<div class="accordion-item">
    <h2 class="accordion-header">
        <button class="accordion-button collapsed <?= $disableNightShift ? 'btn-disabled' : '' ?>" 
                type="button" 
                data-bs-toggle="collapse" 
                data-bs-target="#nightShift"
                <?= $disableNightShift ? 'disabled' : '' ?>>
            Night Shift
        </button>
    </h2>
    <div id="nightShift" class="accordion-collapse collapse">
        <div class="accordion-body d-flex flex-wrap gap-2">
            <button class="btn btn-warning shift-btn" data-action="nightIn" data-shift="Night" <?= $disableNightShift ? 'disabled' : '' ?>>Night In</button>
            <button class="btn btn-dark text-white shift-btn" data-action="nightOut" data-shift="Night" <?= $disableNightShift ? 'disabled' : '' ?>>Night Out</button>
        </div>
    </div>
</div>


            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <!-- <div class="col-md-3"><input type="date" id="startDate" class="form-control form-control-sm" value="<?= date('Y-m-01') ?>"></div>
        <div class="col-md-3"><input type="date" id="endDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-md-3"><button id="exportPdf" class="btn btn-primary w-100">Export to PDF</button></div> -->
        <div class="col-md-3"><button class="btn btn-info w-100" data-bs-toggle="modal" data-bs-target="#locationModal">My Location</button></div>
    </div>

    <div class="table-responsive">
        <table class="table table-sm small table-bordered table-hover" id="attendanceTable">
            <thead class="table-maroon text-white">
                <tr>
                    <th>Date</th>
                    <th>Shift</th><th>AM In</th><th>AM Out</th><th>PM In</th><th>PM Out</th><th>Night In</th><th>Night Out</th><th>Hours</th><th>Remarks</th>
                    <th>OT Hour/s</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($attendances as $a): if(!$a['date']) continue; ?>
                <tr>
                    <td><?= date('M d, Y', strtotime($a['date'])) ?></td>
                    <td><?= htmlspecialchars($a['shift'] ?? '') ?></td>
                    <td><?= $a['amIn'] ? date('h:i ', strtotime(datetime: $a['amIn'])) : '' ?></td>
                   <td><?= $a['amOut'] ? date('h:i ', strtotime(datetime: $a['amOut'])) : '' ?></td>
                    <td><?= $a['pmIn'] ? date('h:i ', strtotime($a['pmIn'])) : '' ?></td>
                    <td><?= $a['pmOut'] ? date('h:i ', strtotime($a['pmOut'])) : '' ?></td>
                    <td><?= $a['nightIn'] ? date('h:i ', strtotime($a['nightIn'])) : '' ?></td>
                    <td><?= $a['nightOut'] ? date('h:i ', strtotime($a['nightOut'])) : '' ?></td>

                   <td><strong><?= substr($a['hoursRendered'] ?? '', 0, 5) ?></strong></td>
                    <td class="text-center">
                            <?php 
                                $remark = $a['remarks'] ?? '';

                                if ($remark === 'Overtime') {
                                    echo '<span class="badge bg-success">Overtime</span>';
                                } 
                                elseif ($remark === 'Late') {
                                    echo '<span class="badge bg-danger">Late</span>';
                                } 
                                else {
                                    echo '<strong>' . htmlspecialchars($remark) . '</strong>';
                                }
                            ?>
                        </td>

                   <td><strong><?= substr($a['overtime_hours'] ?? '', 0, 5) ?></strong></td>

                </tr>
                <?php endforeach; ?>
                <?php if(empty($attendances) || !array_filter(array_column($attendances, 'date'))): ?>
                <tr><td colspan="9" class="text-center text-muted">No records yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal & Scripts -->
<!-- Location Modal -->
<div class="modal fade" id="locationModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-maroon text-white">
        <h5 class="modal-title">My Current Location</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-0">
        <div id="map" style="height: 400px; width: 100%;"></div>
        <p class="text-center mt-2 mb-0"><small id="coords">Lat: --- | Lng: ---</small></p>
      </div>
    </div>
  </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.5.28/dist/jspdf.plugin.autotable.min.js"></script>

<script>
    const attendanceData = <?= json_encode($attendances) ?>;

    // Location Modal Map (unchanged)
    let map;
    document.getElementById('locationModal').addEventListener('shown.bs.modal', () => {
        setTimeout(() => {
            navigator.geolocation.getCurrentPosition(pos => {
                const lat = pos.coords.latitude.toFixed(6);
                const lng = pos.coords.longitude.toFixed(6);
                document.getElementById('coords').textContent = `Lat: ${lat} | Lng: ${lng}`;
                if (map) map.remove();
                map = L.map('map').setView([lat, lng], 16);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(map);
                L.marker([lat, lng]).addTo(map).bindPopup("You are here").openPopup();
            });
        }, 300);
    });

    // Clock In/Out
    document.querySelectorAll('.shift-btn:not([disabled])').forEach(btn => {
        btn.addEventListener('click', () => {
            if (!navigator.geolocation) return Swal.fire('Error', 'Geolocation not supported', 'error');

            Swal.fire({ title: 'Getting location...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

            navigator.geolocation.getCurrentPosition(pos => {
                const form = new FormData();
                form.append('action', btn.dataset.action);
                form.append('shift', btn.dataset.shift);
                form.append('latitude', pos.coords.latitude);
                form.append('longitude', pos.coords.longitude);

                fetch('', { method: 'POST', body: form })
                    .then(() => location.reload());
            }, () => Swal.fire('Error', 'Location access denied', 'error'));
        });
    });

    // PDF Export (unchanged)
   document.getElementById('exportPdf').addEventListener('click', () => {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('l', 'mm', 'a4');

    // Add title
    doc.setFontSize(16);
    doc.text(`Attendance Log - <?= $studentName ?>`, 14, 20);
    doc.setFontSize(10);
    doc.text(`Company: <?= $companyName ?>`, 14, 28);
    doc.text(`Date: <?= date('F Y') ?>`, 14, 34);

    // Prepare table
    const tableData = attendanceData.map(a => [
        a.date ? new Date(a.date).toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' }) : '',
        a.shift ?? '',
        a.amIn ? formatTime(a.amIn) : '',
        a.amOut ? formatTime(a.amOut) : '',
        a.pmIn ? formatTime(a.pmIn) : '',
        a.pmOut ? formatTime(a.pmOut) : '',
        a.nightIn ? formatTime(a.nightIn) : '',
        a.nightOut ? formatTime(a.nightOut) : '',
        a.hoursRendered ?? '00:00:00'
    ]);

    doc.autoTable({
        head: [['Date','Shift','AM In','AM Out','PM In','PM Out','Night In','Night Out','Hours']],
        body: tableData,
        startY: 40,
        theme: 'grid',
        headStyles: { fillColor: [130, 0, 0], textColor: 255 },
        styles: { fontSize: 8 }
    });

    doc.save(`Attendance_<?= $student_id ?>_<?= date('Y-m') ?>.pdf`);
});


    function formatTime(t) {
        if (!t || t === '00:00:00') return '';
        const [h, m] = t.split(':');
        const hour = parseInt(h);
        const ampm = hour >= 12 ? 'PM' : 'AM';
        const h12 = hour % 12 || 12;
        return `${h12}:${m} ${ampm}`;
    }
</script>
</body>
</html>