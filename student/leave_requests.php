<?php
// session_start();

// Include PHPMailer at the top
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

include '../db.php';

// Redirect if not logged in
if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['student_id'];

// Get student info + approved supervisor (including email)
$stmt = $conn->prepare("
    SELECT 
        s.student_id, 
        s.firstname, 
        s.lastname,
        cs.supervisor_id,
        sup.firstName AS sup_firstname,
        sup.lastName AS sup_lastname,
        sup.email AS supervisor_email
    FROM student s
    LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
    WHERE s.student_id = ?
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student_result = $stmt->get_result();
$student = $student_result->fetch_assoc();
$stmt->close();

$student_name = trim($student['firstname'] . ' ' . $student['lastname']);
$supervisor_id = $student['supervisor_id'] ?? null;
$supervisor_name = $supervisor_id 
    ? trim($student['sup_firstname'] . ' ' . $student['sup_lastname'])
    : 'No Supervisor Assigned';
$supervisor_email = $student['supervisor_email'] ?? null;

// Handle form submission
if (isset($_POST['action']) && $_POST['action'] === 'file_leave') {
    $type      = $_POST['type'];
    $reason    = trim($_POST['reason']);
    $date_from = $_POST['date_from'];
    $date_to   = $_POST['date_to'];

    // Basic validation
    if (empty($reason) || empty($date_from) || empty($date_to)) {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>Swal.fire("Error", "All fields are required.", "error");</script>';
    } else {
        // Handle attachment upload
        $attachment = null;
        if (!empty($_FILES['attachment']['name'])) {
            $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
            $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
            if (in_array($ext, $allowed) && $_FILES['attachment']['size'] <= 5 * 1024 * 1024) { // 5MB max
                $filename = "leave_" . $student_id . "_" . time() . "." . $ext;
                $path = "../uploads/leave/" . $filename;
                if (move_uploaded_file($_FILES['attachment']['tmp_name'], $path)) {
                    $attachment = $filename;
                }
            }
        }

        // Insert leave request into database
        $stmt = $conn->prepare("
            INSERT INTO leave_requests 
            (student_id, supervisor_id, type, reason, date_from, date_to, attachment) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("iisssss", $student_id, $supervisor_id, $type, $reason, $date_from, $date_to, $attachment);

        if ($stmt->execute()) {
            $leave_id = $stmt->insert_id;
            $stmt->close();

            // === SEND EMAIL NOTIFICATION TO SUPERVISOR ===
            if ($supervisor_id && !empty($supervisor_email)) {
                $mail = new PHPMailer(true);

                try {
                    // SMTP Configuration - UPDATE THESE WITH YOUR CREDENTIALS
                    $mail->isSMTP();
                       $mail->Host = 'smtp.hostinger.com';
                        $mail->SMTPAuth = true;
                        $mail->Username = 'no-reply@smartdocumentor.site';
                        $mail->Password = 'SmartDocumentor_080704';
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port = 587;

                    // Recipients
                    $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor');
                    $mail->addAddress($supervisor_email, $supervisor_name);
                    $mail->addReplyTo('no-reply@smartdocumentor.site', 'No Reply');

                    // Attach file if uploaded
                    if ($attachment) {
                        $mail->addAttachment("../uploads/leave/" . $attachment);
                    }

                    // Email content
                    $mail->isHTML(true);
                    $mail->Subject = "New $type Request - $student_name (Student ID: $student_id)";
                    $mail->Body    = "
                        <h3>Dear $supervisor_name,</h3>
                        <p>A new <strong>$type</strong> request has been filed by your OJT student:</p>
                        <table style='border-collapse: collapse; width: 100%; max-width: 600px;'>
                            <tr><td style='padding: 8px; border: 1px solid #ddd; background: #f9f9f9;'><strong>Student Name</strong></td><td style='padding: 8px; border: 1px solid #ddd;'>$student_name</td></tr>
                            <tr><td style='padding: 8px; border: 1px solid #ddd; background: #f9f9f9;'><strong>Student ID</strong></td><td style='padding: 8px; border: 1px solid #ddd;'>$student_id</td></tr>
                            <tr><td style='padding: 8px; border: 1px solid #ddd; background: #f9f9f9;'><strong>Type</strong></td><td style='padding: 8px; border: 1px solid #ddd;'>$type</td></tr>
                            <tr><td style='padding: 8px; border: 1px solid #ddd; background: #f9f9f9;'><strong>Reason</strong></td><td style='padding: 8px; border: 1px solid #ddd;'>" . nl2br(htmlspecialchars($reason)) . "</td></tr>
                            <tr><td style='padding: 8px; border: 1px solid #ddd; background: #f9f9f9;'><strong>From Date</strong></td><td style='padding: 8px; border: 1px solid #ddd;'>$date_from</td></tr>
                            <tr><td style='padding: 8px; border: 1px solid #ddd; background: #f9f9f9;'><strong>To Date</strong></td><td style='padding: 8px; border: 1px solid #ddd;'>$date_to</td></tr>
                        </table>
                        <br>
                        " . ($attachment ? "<p><strong>Attachment:</strong> A supporting document is attached.</p>" : "") . "
                        <p>Please log in to the OJT system to review and approve or reject this request.</p>
                        <p>Thank you.</p>
                    ";

                    $mail->send();
                } catch (Exception $e) {
                    error_log("PHPMailer Error (Leave Request ID: $leave_id): " . $mail->ErrorInfo);
                }
            }

            // Success message
            echo '
                <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                <script>
                Swal.fire({
                    title: "Success!",
                    text: "Your ' . htmlspecialchars($type) . ' request has been submitted.' . ($supervisor_id ? ' Your supervisor has been notified via email.' : '') . '",
                    icon: "success"
                }).then(() => {
                    window.location.href="";
                });
                </script>
            ';
            exit();
        } else {
            echo '
                <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                <script>
                Swal.fire("Error", "Failed to submit your request. Please try again.", "error");
                </script>
            ';
        }
    }
}

// === Check if student has approved company/supervisor ===
$stmt = $conn->prepare("
    SELECT status 
    FROM company_supervisor 
    WHERE student_id = ? 
    ORDER BY date_requested DESC 
    LIMIT 1
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$status_result = $stmt->get_result();

if ($status_result->num_rows === 0) {
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Access Denied',
            html: '<strong>You have not submitted your OJT Company & Supervisor request yet.</strong><br><br>Please complete it first.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false
        }).then(() => {
            window.location.href = '';
        });
    </script>
    ";
    exit();
}

$row = $status_result->fetch_assoc();
$status = strtoupper($row['status']);
$stmt->close();

if ($status === 'PENDING') {
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Pending Approval',
            html: '<strong>Your OJT company/supervisor request is still pending.</strong><br><br>Please wait for approval.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false
        }).then(() => {
            window.location.href = '';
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
            title: 'Request Rejected',
            html: '<strong>Your OJT request was rejected.</strong><br><br>Please submit a new request.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false
        }).then(() => {
            window.location.href = '?page=ojtmanagement';
        });
    </script>
    ";
    exit();
}

// === Fetch Leave/Absent History (Fixed Query) ===
$leave_stmt = $conn->prepare("
    SELECT 
        lr.type, 
        lr.reason, 
        lr.date_from, 
        lr.date_to, 
        lr.remarks,
        lr.status,
        CONCAT(COALESCE(sup.firstName, ''), ' ', COALESCE(sup.lastName, '')) AS supervisor_name
    FROM leave_requests lr
    LEFT JOIN supervisor sup ON sup.supervisor_id = lr.supervisor_id
    WHERE lr.student_id = ?
    ORDER BY lr.filed_at DESC
");
$leave_stmt->bind_param("i", $student_id);
$leave_stmt->execute();
$leave_result = $leave_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave / Absent Request</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
       
        th { background-color: #820000 !important; color: white; }
    </style>
</head>
<body >

<h4 class="text-maroon mb-3">Request Leave / Absent</h4>
<hr>

<div class="text-end mb-3">
    <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#modalId">
        <i class="fas fa-plus"></i> File Leave / Absent
    </button>
</div>

<div class="table-responsive">
    <table class="table text-nowrap table-sm table-bordered table-hover small">
        <thead class="text-white text-center">
            <tr>
                <th>Type</th>
                <th>Reason</th>
                <th>From</th>
                <th>To</th>
                <th>Supervisor</th>
                <!-- <th>Remarks</th> -->
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($r = $leave_result->fetch_assoc()): ?>
            <tr class="align-middle">
                <td class="text-center"><?= htmlspecialchars($r['type']) ?></td>
                <td><?= htmlspecialchars(substr($r['reason'], 0, 50)) . (strlen($r['reason']) > 50 ? '...' : '') ?></td>
                <td class="text-center"><?= date('M j', strtotime($r['date_from'])) ?></td>
                <td class="text-center"><?= date('M j', strtotime($r['date_to'])) ?></td>
                <td><?= htmlspecialchars($r['supervisor_name'] ?: '-') ?></td>
                <td class="text-center">
                    <?php if ($r['status'] == 'Approved'): ?>
                        <span class="badge bg-success">Approved</span>
                    <?php elseif ($r['status'] == 'Rejected'): ?>
                        <span class="badge bg-danger">Rejected</span>
                    <?php else: ?>
                        <span class="badge bg-warning text-dark">Pending</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endwhile; ?>
            <?php if ($leave_result->num_rows == 0): ?>
            <tr><td colspan="7" class="text-center text-muted py-3">No requests yet</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Modal -->
<div class="modal fade" id="modalId" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">Apply for Leave / Absent</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="file_leave">

                    <div class="mb-3">
                        <label class="form-label">Type</label>
                        <select name="type" class="form-select form-select-sm" required>
                            <!-- <option value="Absent">Absent (No prior notice)</option> -->
                            <option value="Leave">Leave (With application)</option>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label">From</label>
                            <input type="date" name="date_from" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">To</label>
                            <input type="date" name="date_to" class="form-control form-control-sm" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Reason</label>
                        <textarea name="reason" class="form-control form-control-sm" rows="3" required></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Attachment <br> <small class="text-danger" >Letter of Approval, MOA, Endorsement Letter, Certificate of Completion</small> </label>
                        <input type="file" name="attachment" class="form-control form-control-sm" accept=".pdf">
                        <small class="text-muted">Optional • Max 5MB</small>
                    </div>

                    <?php if ($supervisor_name !== 'No Supervisor Assigned'): ?>
                    <div class="alert alert-info small">
                        <strong>Supervisor:</strong> <?= htmlspecialchars($supervisor_name) ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Submit Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>