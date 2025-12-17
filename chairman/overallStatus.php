<?php
include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

use PHPMailer\PHPMailer\PHPMailer;
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

/* ===== FUNCTION TO SEND COMPLETION EMAIL (USED FOR BOTH AUTO & MANUAL) ===== */
function sendCompletionEmail($student_id, $email, $firstname, $lastname, $required_hours) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.hostinger.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'no-reply@smartdocumentor.site';
        $mail->Password   = 'SmartDocumentor_080704';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );

        $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor');
        $mail->addAddress($email);
        $mail->isHTML(true);
        $mail->Subject = "Congratulations! Your OJT is Officially COMPLETED";

        $mail->Body = "
        <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 5px 20px rgba(0,0,0,0.1);'>
            <div style='background:#820000;color:white;padding:30px;text-align:center;'>
                <h2>Congratulations, {$firstname} {$lastname}!</h2>
            </div>
            <div style='padding:40px;text-align:center;'>
                <h3 style='color:#28a745;'>Your OJT is Now COMPLETED</h3>
                <p>You have successfully fulfilled all requirements:</p>
                <ul style='text-align:left;display:inline-block;margin:20px 0;font-size:17px;'>
                    <li>All documents approved</li>
                    <li>Rendered ≥ {$required_hours} hours of duty</li>
                </ul>
                <p>Your status is now officially <strong>COMPLETED</strong>.</p>
                <p>You may now download your Certificate of Completion.</p>
                <br>
                <a href='https://smartdocumentor.site/student/dashboard.php' 
                   style='background:#820000;color:white;padding:14px 35px;text-decoration:none;border-radius:8px;font-weight:bold;'>
                   Go to Dashboard
                </a>
            </div>
            <div style='background:#f8f9fa;padding:20px;text-align:center;font-size:13px;color:#666;'>
                © 2025 SmartDocumentor – CTU Daanbantayan Campus
            </div>
        </div>";

        $mail->send();
        error_log("Completion email sent to: $email");
    } catch (Exception $e) {
        error_log("Email failed for $email: " . $mail->ErrorInfo);
    }
}

/* ===== ONGOING BATCH ===== */
$batch = $conn->query("SELECT * FROM batch WHERE status='Ongoing' LIMIT 1")->fetch_assoc();
if (!$batch) die("<h4>No ongoing batch found.</h4>");

$batch_id = $batch['batch_id'];
$required_hours = $batch['required_hours'];

/* ===== 1. AUTO COMPLETION (docs + hours met) ===== */
$auto = $conn->query("
    SELECT s.student_id, s.email, s.firstname, s.lastname
    FROM student s
    LEFT JOIN assigned_docs ad ON ad.student_id = s.student_id
    LEFT JOIN daily_attendance da ON da.student_id = s.student_id
    WHERE s.batch_id = $batch_id AND s.status != 'Completed'
    GROUP BY s.student_id
    HAVING COUNT(ad.assigned_id) = SUM(ad.status = 'Approved')
       AND COALESCE(TIME_TO_SEC(SUM(da.hoursRendered)), 0) / 3600 >= $required_hours
");

while ($row = $auto->fetch_assoc()) {
    $sid = $row['student_id'];
    $conn->query("UPDATE student SET status = 'Completed' WHERE student_id = $sid");
    sendCompletionEmail($sid, $row['email'], $row['firstname'], $row['lastname'], $required_hours);
}

/* ===== 2. MANUAL STATUS UPDATE (WITH EMAIL ON COMPLETED) ===== */
if (isset($_POST['update_status'])) {
    $id = (int)$_POST['student_id'];
    $new_status = $conn->real_escape_string($_POST['status']);

    // Get current status first
    $current = $conn->query("SELECT status, email, firstname, lastname FROM student WHERE student_id = $id")->fetch_assoc();

    // Only send email if status CHANGES TO "Completed"
    if ($current && $current['status'] !== 'Completed' && $new_status === 'Completed') {
        $conn->query("UPDATE student SET status = '$new_status' WHERE student_id = $id");
        sendCompletionEmail($id, $current['email'], $current['firstname'], $current['lastname'], $required_hours);
    } else {
        // Normal update (no email if not becoming Completed)
        $conn->query("UPDATE student SET status = '$new_status' WHERE student_id = $id");
    }

    echo "OK";
    exit();
}

/* ===== FETCH STUDENTS FOR DISPLAY ===== */

$students = $conn->query("
    SELECT 
        s.profile_picture,
        s.student_id,
        s.firstname,
        s.middlename,
        s.lastname,
        s.section,
        s.status,
        
        -- Documents
        COUNT(ad.assigned_id) AS docs_assigned,
        SUM(ad.status = 'Approved') AS docs_approved,
        
        -- Hours
        COALESCE(SUM(TIME_TO_SEC(da.hoursRendered)), 0) / 3600 AS rendered_hours,
        COALESCE(
            CONCAT(
                FLOOR(total_sec / 3600), 'h ',
                LPAD(MOD(FLOOR(total_sec / 60), 60), 2, '0'), 'm'
            ),
            '0h 00m'
        ) AS total_hours_str,

        -- PERCENTAGES
        ROUND(
            (SUM(ad.status = 'Approved') / NULLIF(COUNT(ad.assigned_id), 0)) * 100
        , 1) AS docs_percentage,

        ROUND(
            (COALESCE(SUM(TIME_TO_SEC(da.hoursRendered)), 0) / 3600 / $required_hours) * 100
        , 1) AS hours_percentage,

        -- Overall Progress (average of docs + hours)
        ROUND(
            (
                (SUM(ad.status = 'Approved') / NULLIF(COUNT(ad.assigned_id), 0)) +
                (COALESCE(SUM(TIME_TO_SEC(da.hoursRendered)), 0) / 3600 / $required_hours)
            ) / 2 * 100
        , 1) AS overall_percentage

    FROM student s
    LEFT JOIN assigned_docs ad ON ad.student_id = s.student_id
    LEFT JOIN daily_attendance da ON da.student_id = s.student_id
    LEFT JOIN (
        SELECT student_id, SUM(TIME_TO_SEC(hoursRendered)) AS total_sec
        FROM daily_attendance GROUP BY student_id
    ) totals ON totals.student_id = s.student_id

    WHERE s.batch_id = $batch_id
    GROUP BY s.student_id
    ORDER BY s.lastname, s.firstname
");
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Student Progress - Chairman</title>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
      
       
    </style>
</head>
<body>
<div>
    <h4>Student Progress Overview</h4>
    <p class="text-muted mb-3">
        Batch: <strong><?= htmlspecialchars($batch['batch_year']) ?></strong> | 
        Required Hours: <strong><?= $required_hours ?></strong>
    </p>
    <hr>

    <div class="col-md-4 mb-2">
    <input type="text" id="searchStudent" class="form-control form-control-sm" placeholder="Search Student...">
</div>

    <div class="overflow-auto">
            <table id="studentProgress" class="table text-nowrap fw-semibold small table-bordered table-sm align-middle">
        <thead class="text-white" style="background-color: #820000;">
            <tr>
                <th></th>
                <th>Student ID</th>
                <th>Student Name</th>
                <th>Section</th>
                <th>Documents</th>
                <th>Journals</th>
                <th>Hours</th>
                <th>Status</th>
                <th>Progress %</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($s = $students->fetch_assoc()): 
                $journals = $conn->query("SELECT COUNT(*) FROM weeklyjournal WHERE student_id = {$s['student_id']}")->fetch_row()[0];
            ?>
            <tr>
                <td class="text-center"><img class="shadow-sm rounded-circle" src="../uploads/profile/<?= htmlspecialchars($s['profile_picture']) ?>" alt=""
                        style="height: 24px; width: 24px; object-fit: cover;"></td>
                    <td><?= htmlspecialchars($s['student_id'] ?? '-') ?></td>
                <td><?= htmlspecialchars($s['lastname'] . ', ' . $s['firstname']) ?></td>
                <td><?= htmlspecialchars($s['section'] ?? '-') ?></td>
                <td class="text-center"><?= $s['docs_approved'] ?>/<?= $s['docs_assigned'] ?></td>
                <td class="text-center"><?= $journals ?></td>
                <td class="text-center"><?= $s['total_hours_str'] ?> / <?= $required_hours ?></td>
                <td class="text-center">
                    <span class="badge <?= 
                        match(strtolower($s['status'] ?? 'pending')) {
                            'completed' => 'bg-success',
                            'ongoing'   => 'bg-primary',
                            default     => 'bg-secondary'
                        }
                    ?> text-white">
                        <?= ucfirst($s['status'] ?? 'Pending') ?>
                    </span>
                </td>
               <td class="text-center fw-bold">
                        <?php 
                        $overall = $s['overall_percentage'] ?? 0;
                        $color = $overall >= 100 ? 'text-success' : ($overall >= 75 ? 'text-warning' : 'text-danger');
                        ?>
                        <span class="<?= $color ?>"><?= $overall ?>%</span>
                        <br>
                        <small class="text-muted">
                            Docs: <?= $s['docs_percentage'] ?? 0 ?>% |
                            Hours: <?= $s['hours_percentage'] ?? 0 ?>%
                        </small>
                    </td>
                <td class="text-center">
                    <button class="btn btn-sm bg-primary text-white" 
                            data-bs-toggle="modal" data-bs-target="#statusModal"
                            onclick="setModal(<?= $s['student_id'] ?>, '<?= addslashes($s['lastname'].', '.$s['firstname']) ?>', '<?= $s['status'] ?>')">
                        <i class="fa-solid fa-pen-to-square"></i>
                    </button>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    </div>

</div>

<!-- Modal -->
<div class="modal fade" id="statusModal">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Update Status - <span id="modalName"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="statusForm">
                <div class="modal-body">
                    <input type="hidden" id="modalId">
                    <select id="modalStatus" class="form-select form-select-sm">
                        <!--<option value="Pending">Pending</option>-->
                        <option value="Ongoing">Ongoing</option>
                        <option value="Completed">Completed</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>

    
document.getElementById("searchStudent").addEventListener("keyup", function () {
    let filter = this.value.toLowerCase();
    let table = document.getElementById("studentProgress");
    let rows = table.getElementsByTagName("tr");

    for (let i = 1; i < rows.length; i++) { // skip header
        let text = rows[i].innerText.toLowerCase();
        rows[i].style.display = text.includes(filter) ? "" : "none";
    }
});


function setModal(id, name, status) {
    document.getElementById('modalId').value = id;
    document.getElementById('modalName').textContent = name;
    document.getElementById('modalStatus').value = status || 'Pending';
}

document.getElementById('statusForm').onsubmit = function(e) {
    e.preventDefault();
    const status = document.getElementById('modalStatus').value;
    fetch('', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'update_status=1&student_id='+document.getElementById('modalId').value+'&status='+status
    }).then(() => {
        Swal.fire({
            icon: 'success',
            title: 'Updated!',
            text: status === 'Completed' ? 'Email sent to student!' : 'Status updated',
            timer: 2000
        }).then(() => location.reload());
    });
};
</script>
</body>
</html>