<?php
// session_start();

// Include PHPMailer
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

include '../db.php';

if (!isset($_SESSION['supervisor_id'])) {
    header("Location: login.php");
    exit();
}
$supervisor_id = $_SESSION['supervisor_id'];

// === Handle Save Decision ===
if (isset($_POST['save_decision'])) {

    $leave_id = (int)$_POST['leave_id'];
    $decision = $_POST['decision']; // 'Approved' or 'Rejected'
    $remarks  = trim($_POST['remarks'] ?? '');

    // Require remarks if rejected
    if ($decision === 'Rejected' && $remarks === '') {
        echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
              <script>Swal.fire('Error', 'Remarks are required when rejecting a request.', 'error');</script>";
    } else {
        // Fetch student email and details before updating
        $info_stmt = $conn->prepare("
            SELECT lr.type, lr.reason, lr.date_from, lr.date_to, lr.attachment,
                   s.firstname, s.lastname, s.email AS student_email
            FROM leave_requests lr
            JOIN student s ON lr.student_id = s.student_id
            WHERE lr.id = ?
        ");
        $info_stmt->bind_param("i", $leave_id);
        $info_stmt->execute();
        $info_result = $info_stmt->get_result();
        $info = $info_result->fetch_assoc();
        $info_stmt->close();

        $student_name  = trim($info['firstname'] . ' ' . $info['lastname']);
        $student_email = $info['student_email'];
        $leave_type    = $info['type'];

        // Update status
        $stmt = $conn->prepare("
            UPDATE leave_requests 
            SET status = ?, remarks = ?, approved_at = NOW()
            WHERE id = ? 
        ");
        $stmt->bind_param("ssi", $decision, $remarks, $leave_id);
        $stmt->execute();
        $stmt->close();

        // === SEND EMAIL NOTIFICATION TO STUDENT ===
        if (!empty($student_email) && filter_var($student_email, FILTER_VALIDATE_EMAIL)) {
            $mail = new PHPMailer(true);

            try {
                // SMTP Configuration (Hostinger)
                $mail->isSMTP();
                $mail->Host       = 'smtp.hostinger.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'no-reply@smartdocumentor.site';
                $mail->Password   = 'SmartDocumentor_080704';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor');
                $mail->addAddress($student_email, $student_name);
                $mail->addReplyTo('no-reply@smartdocumentor.site', 'No Reply');

                // Attach file if exists
                if (!empty($info['attachment'])) {
                    $file_path = "../uploads/leave/" . $info['attachment'];
                    if (file_exists($file_path)) {
                        $mail->addAttachment($file_path);
                    }
                }

                $mail->isHTML(true);
                $mail->Subject = "Your {$leave_type} Request Has Been {$decision}";

                if ($decision === 'Approved') {
                    $greeting = "Great news!";
                    $status_msg = "<strong style='color:green;'>APPROVED</strong>";
                } else {
                    $greeting = "Update on your request";
                    $status_msg = "<strong style='color:red;'>REJECTED</strong>";
                }

                $mail->Body = "
                    <h3>Hello {$student_name},</h3>
                    <p><strong>{$greeting}</strong></p>
                    <p>Your <strong>{$leave_type}</strong> request has been {$status_msg}.</p>
                    <table style='width:100%; border-collapse:collapse; margin:20px 0;'>
                        <tr><td style='padding:8px; border:1px solid #ddd; background:#f9f9f9;'><strong>Type</strong></td><td style='padding:8px; border:1px solid #ddd;'>{$info['type']}</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd; background:#f9f9f9;'><strong>From</strong></td><td style='padding:8px; border:1px solid #ddd;'>{$info['date_from']}</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd; background:#f9f9f9;'><strong>To</strong></td><td style='padding:8px; border:1px solid #ddd;'>{$info['date_to']}</td></tr>
                        <tr><td style='padding:8px; border:1px solid #ddd; background:#f9f9f9;'><strong>Reason</strong></td><td style='padding:8px; border:1px solid #ddd;'>" . nl2br(htmlspecialchars($info['reason'])) . "</td></tr>
                    </table>
                    " . (!empty($remarks) ? "<p><strong>Supervisor's Remarks:</strong><br>" . nl2br(htmlspecialchars($remarks)) . "</p>" : "") . "
                    <p>Thank you for your understanding.</p>
                    <br>
                    <p>Best regards,<br><strong>OJT Supervisor</strong><br>SmartDocumentor</p>
                ";

                $mail->send();
            } catch (Exception $e) {
                error_log("PHPMailer Error (Leave ID: $leave_id): " . $mail->ErrorInfo);
            }
        }

        echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Updated Successfully",
                text: "The request has been ' . $decision . '.' . ($student_email ? ' Student has been notified via email.' : '') . '",
                icon: "success"
            }).then(function() {
                window.location.href = "";
            });
            </script>
        ';
        exit();
    }
}

// === Fetch Leave Requests ===
$stmt = $conn->prepare("
    SELECT lr.id, lr.type, lr.reason, lr.status, lr.date_from, lr.date_to, lr.attachment, lr.filed_at, lr.remarks,
           s.firstname, s.lastname
    FROM leave_requests lr
    JOIN student s ON lr.student_id = s.student_id
    JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    WHERE cs.supervisor_id = ?
    ORDER BY lr.filed_at DESC
");
$stmt->bind_param("i", $supervisor_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Leave Approval</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6/css/all.min.css">

<style>
body { background: #f8f9fa; }
.container { max-width: 1300px; }
.table thead { background-color: #0d6efd; }
.badge-pending { background-color: #ffc107; color: #000; }
.badge-approved { background-color: #28a745; }
.badge-rejected { background-color: #dc3545; }
</style>
</head>

<body>

<div class="container">
<h4 class="mb-4">Leave Requests</h4>
<hr>

<?php if ($result->num_rows === 0): ?>
    <div class="text-center py-5">
        <i class="bi bi-inbox display-1 text-muted"></i>
        <h5 class="text-muted mt-3">No leave requests found</h5>
    </div>
<?php else: ?>

<div class="table-responsive">
<table class="table table-sm small table-bordered table-hover align-middle">
<thead class="text-white">
<tr>
    <th>Student</th>
    <th>Type</th>
    <th>Date From</th>
    <th>Date To</th>
    <th>Reason</th>
    <th>Filed</th>
    <th>Attachment</th>
    <th>Status</th>
    <th class="text-center">Action</th>
</tr>
</thead>
<tbody>

<?php while ($row = $result->fetch_assoc()):
    $statusClass = ($row['status']=="Approved"?"badge-approved":
                    ($row['status']=="Rejected"?"badge-rejected":"badge-pending"));
?>
<tr>
    <td><strong><?= htmlspecialchars($row['firstname']." ".$row['lastname']) ?></strong></td>

    <td><span class="badge bg-info"><?= htmlspecialchars($row['type']) ?></span></td>

    <td><?= date('M d, Y', strtotime($row['date_from'])) ?></td>

    <td><?= date('M d, Y', strtotime($row['date_to'])) ?></td>

    <td style="max-width:200px;" class="text-truncate"><?= htmlspecialchars($row['reason']) ?></td>

    <td><small><?= date('M d, Y g:i A', strtotime($row['filed_at'])) ?></small></td>

    <td class="text-center">
        <?php if ($row['attachment']): ?>
            <a href="../uploads/leave/<?= htmlspecialchars($row['attachment']) ?>" target="_blank">
                <i class="fa-solid fa-file"></i>
            </a>
        <?php else: ?>
            <span class="text-muted">None</span>
        <?php endif; ?>
    </td>

    <td><span class="badge <?= $statusClass ?>"><?= $row['status'] ?></span></td>

    <td class="text-center">
        <button 
            class="btn btn-info btn-sm"
            data-bs-toggle="modal"
            data-bs-target="#leaveModal"
            data-id="<?= $row['id'] ?>"
            data-student="<?= htmlspecialchars($row['firstname'] . ' ' . $row['lastname'], ENT_QUOTES) ?>"
            data-type="<?= htmlspecialchars($row['type']) ?>"
            data-from="<?= $row['date_from'] ?>"
            data-to="<?= $row['date_to'] ?>"
            data-reason="<?= htmlspecialchars($row['reason'], ENT_QUOTES) ?>"
            data-attach="<?= htmlspecialchars($row['attachment'] ?? '') ?>"
            data-status="<?= $row['status'] ?>"
        >
            <i class="fa-solid fa-pen-to-square"></i>
        </button>
    </td>
</tr>
<?php endwhile; ?>

</tbody>
</table>
</div>
<?php endif; ?>

<!-- ===================== MODAL ===================== -->
<div class="modal fade" id="leaveModal" tabindex="-1">
<div class="modal-dialog modal-lg">
<div class="modal-content">

<div class="modal-header bg-primary text-white">
    <h5 class="modal-title">Leave Request Details</h5>
    <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
</div>

<form method="POST">
<div class="modal-body">

    <input type="hidden" name="leave_id" id="leave_id">

    <div><strong>Student:</strong> <span id="m_student"></span></div>
    <div><strong>Type:</strong> <span id="m_type" class="badge bg-info"></span></div>

    <div class="mt-2">
        <strong>From:</strong> <span id="m_from" class="text-success"></span>
    </div>

    <div>
        <strong>To:</strong> <span id="m_to" class="text-danger"></span>
    </div>

    <div class="mt-3">
        <strong>Reason:</strong>
        <p id="m_reason" class="bg-light p-2 rounded"></p>
    </div>

    <div class="mt-2">
        <strong>Attachment:</strong>
        <div id="m_attach"></div>
    </div>

    <hr>

    <div id="action_area">
        <label class="fw-bold">Decision</label>
        <select class="form-select" name="decision" id="decision" required>
            <option value="">-- Choose --</option>
            <option value="Approved">Approved</option>
            <option value="Rejected">Rejected</option>
        </select>

        <div id="remarks_box" style="display:none" class="mt-2">
            <label>Remarks (required if rejected)</label>
            <textarea name="remarks" class="form-control" rows="3"></textarea>
        </div>
    </div>

    <div id="status_area" class="alert alert-success text-center" style="display:none;">
        Request already <strong id="m_status"></strong>
    </div>

</div>

<div class="modal-footer">
    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
    <button type="submit" name="save_decision" class="btn btn-primary" id="save_btn">Save Changes</button>
</div>

</form>

</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    var leaveModal = document.getElementById('leaveModal');
    leaveModal.addEventListener('show.bs.modal', function (event) {

        var btn = event.relatedTarget;

        document.getElementById('leave_id').value = btn.dataset.id;
        document.getElementById('m_student').textContent = btn.dataset.student;
        document.getElementById('m_type').textContent = btn.dataset.type;
        document.getElementById('m_from').textContent = new Date(btn.dataset.from).toDateString();
        document.getElementById('m_to').textContent = new Date(btn.dataset.to).toDateString();
        document.getElementById('m_reason').textContent = btn.dataset.reason;

        // Attachment
        document.getElementById('m_attach').innerHTML =
            btn.dataset.attach
                ? `<a href="../uploads/leave/${btn.dataset.attach}" target="_blank">View Attachment</a>`
                : `<span class="text-muted">None</span>`;

        // Status handling
        if (btn.dataset.status !== "Pending") {
            document.getElementById('action_area').style.display = "none";
            document.getElementById('save_btn').style.display = "none";
            document.getElementById('status_area').style.display = "block";
            document.getElementById('m_status').textContent = btn.dataset.status;
        } else {
            document.getElementById('action_area').style.display = "block";
            document.getElementById('save_btn').style.display = "inline-block";
            document.getElementById('status_area').style.display = "none";
        }
    });

    // Show remarks only when rejected
    document.getElementById('decision').addEventListener('change', function(){
        document.getElementById('remarks_box').style.display = 
            (this.value === 'Rejected') ? 'block' : 'none';
    });
</script>
</body>
</html>