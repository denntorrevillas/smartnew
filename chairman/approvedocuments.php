<?php
include '../db.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

$faculty_id = $_SESSION['faculty_id'];

// Handle feedback update + SEND EMAIL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assigned_id'])) {
    $assigned_id = intval($_POST['assigned_id']);
    $feedback    = $conn->real_escape_string(trim($_POST['feedback'] ?? ''));
    $status      = $conn->real_escape_string($_POST['status']);

    // Fetch student info for email
    $info = $conn->query("
        SELECT s.email, s.firstname, s.lastname, d.documentName, ad.file_path
        FROM assigned_docs ad
        JOIN student s ON ad.student_id = s.student_id
        JOIN docs d ON ad.doc_id = d.doc_id
        WHERE ad.assigned_id = $assigned_id
    ")->fetch_assoc();

    // Set dates
    $dateApproved = $dateRejected = "NULL";
    if ($status === "Approved") $dateApproved = "'" . date('Y-m-d') . "'";
    if ($status === "Rejected") $dateRejected = "'" . date('Y-m-d') . "'";

    $update = "
        UPDATE assigned_docs 
        SET chairman_feedback = '$feedback', 
            status = '$status', 
             date_approved = $dateApproved,
            date_rejected = $dateRejected,
            chairman_id = $faculty_id
        WHERE assigned_id = $assigned_id
    ";
    $conn->query($update);

    // SEND EMAIL NOTIFICATION
    if ($info && !empty($info['email'])) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.hostinger.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'no-reply@smartdocumentor.site';           // CHANGE THIS
            $mail->Password   = 'SmartDocumentor_080704';              // CHANGE THIS (16-char)
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor');
            $mail->addAddress($info['email']);

            $mail->isHTML(true);
            $mail->Subject = "Document Final Decision: {$info['documentName']}";

            if ($status === 'Approved') {
                $color = '#28a745';
                $icon  = 'check-circle';
                $title = 'APPROVED';
                $msg   = "Congratulations! Your document has been <strong>APPROVED</strong> by the Chairman.";
            } else {
                $color = '#dc3545';
                $icon  = 'times-circle';
                $title = 'REJECTED';
                $msg   = "Your document was rejected by the Chairman.<br><br><strong>Chairman Feedback:</strong><br>" . 
                         nl2br(htmlspecialchars($feedback ?: 'No feedback provided.'));
            }

            $mail->Body = "
            <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 5px 20px rgba(0,0,0,0.1);'>
                <div style='background:#820000;color:white;padding:25px;text-align:center;'>
                    <h2>SmartDocumentor</h2>
                </div>
                <div style='padding:30px;text-align:center;'>
                    <i class='fas fa-$icon fa-4x' style='color:$color;margin-bottom:20px;'></i>
                    <h3 style='color:$color;'>Your Document is<br><strong>$title</strong></h3>
                    <hr style='border:1px dashed #ddd;margin:30px 0;'>
                    <p><strong>Document:</strong> {$info['documentName']}</p>
                    <div style='background:#f8f9fa;padding:15px;border-radius:8px;margin:20px 0;'>
                        $msg
                    </div>
                    <a href='https://yoursite.com/student/documents.php' 
                       style='background:#820000;color:white;padding:14px 32px;text-decoration:none;border-radius:8px;font-weight:bold;display:inline-block;'>
                       View My Documents
                    </a>
                </div>
                <div style='background:#f8f9fa;padding:20px;text-align:center;font-size:13px;color:#666;'>
                    © " . date('Y') . " SmartDocumentor – CTU Daanbantayan Campus
                </div>
            </div>";

            $mail->send();
        } catch (Exception $e) {
            error_log("Chairman email failed: " . $mail->ErrorInfo);
        }
    }

    // Success message
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'success',
            title: 'Success!',
            text: 'Document has been $status and student notified via email.',
            confirmButtonColor: '#820000',
            timer: 3000
        }).then(() => location.href='?page=approvedocuments');
    </script>";
    exit();
}

// Rest of your original code (100% unchanged)
$sql = "SELECT 
            ad.assigned_id,
            s.student_id,
            CONCAT(s.lastname, ', ', s.firstname) AS fullname,
            d.documentName,
            ad.status AS doc_status,
            b.batch_year,
            s.section,
            ad.date_submitted,
            ad.date_rejected,
            ad.date_reviewed,
            ad.date_approved,
            ad.status,
            ad.file_path,
            ad.chairman_feedback
        FROM assigned_docs ad
        INNER JOIN student s ON ad.student_id = s.student_id
        INNER JOIN docs d ON ad.doc_id = d.doc_id
        INNER JOIN batch b ON s.batch_id = b.batch_id
        WHERE b.status = 'Ongoing' 
          AND ad.status IN ('Reviewed', 'Approved', 'Rejected')
        ORDER BY fullname ASC";

$result = $conn->query($sql);

$stmtReview = $conn->prepare("SELECT COUNT(*) AS pending_review FROM assigned_docs ad
    INNER JOIN student s ON ad.student_id = s.student_id
    INNER JOIN batch b ON s.batch_id = b.batch_id
    WHERE b.status = 'Ongoing' AND ad.status = 'Assigned'");
$stmtReview->execute();
$reviewCount = $stmtReview->get_result()->fetch_assoc()['pending_review'];
$stmtReview->close();

$stmtApproval = $conn->prepare("SELECT COUNT(*) AS pending_approval FROM assigned_docs ad
    INNER JOIN student s ON ad.student_id = s.student_id
    INNER JOIN batch b ON s.batch_id = b.batch_id
    WHERE b.status = 'Ongoing' AND ad.status = 'Reviewed'");
$stmtApproval->execute();
$approvalCount = $stmtApproval->get_result()->fetch_assoc()['pending_approval'];
$stmtApproval->close();

$sectionRes = $conn->query("SELECT DISTINCT section FROM student ORDER BY section ASC");
$docRes     = $conn->query("SELECT DISTINCT documentName FROM docs ORDER BY documentName ASC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartDocumentor - Chairman Review</title>
    <link rel="stylesheet" href="../styles/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<h3>Reviewed Documents</h3>
<hr>

<!-- Search -->
<div class="row justify-content-end mb-4">
    <div class="col-lg-4 col-md-12">
        <input type="text" id="searchBox" class="form-control form-control-sm" placeholder="Search Student Name or ID">
    </div>
</div>

<!-- Filters -->
<div class="row g-2 mb-2">
    <div class="col-md-6">
        <label class="form-label form-label-sm mb-0">Document Type</label>
        <select id="filterDoc" class="form-select-sm form-select">
            <option value="">All Documents</option>
            <?php while($d = $docRes->fetch_assoc()): ?>
                <option value="<?= htmlspecialchars($d['documentName']) ?>"><?= htmlspecialchars($d['documentName']) ?></option>
            <?php endwhile; $docRes->data_seek(0); ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label form-label-sm mb-0">Section</label>
        <select id="filterSection" class="form-select-sm form-select">
            <option value="">All Sections</option>
            <?php while($s = $sectionRes->fetch_assoc()): ?>
                <option value="<?= htmlspecialchars($s['section']) ?>"><?= htmlspecialchars($s['section']) ?></option>
            <?php endwhile; ?>
        </select>
    </div>
</div>

<div class="row mb-4">
    <div class="col-md-6">
        <div class="card text-white bg-warning">
            <div class="card-body">
                <h5 class="card-title">Documents Pending Review</h5>
                <p class="card-text fs-3 fw-bold"><?= $reviewCount ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card text-white bg-info">
            <div class="card-body">
                <h5 class="card-title">Documents Pending Approval</h5>
                <p class="card-text fs-3 fw-bold"><?= $approvalCount ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Table -->
<div class="overflow-auto">
    <table class="table-sm table fw-semibold small align-middle table-bordered" id="docTable">
        <thead class="text-white" style="background-color:#820000;">
            <tr>
                <th>Student ID</th>
                <th>Fullname</th>
                <th>Document</th>
                <th>Section</th>
                <th>Submitted</th>
                <th>Reviewed</th>
                <th>Approved</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php while($row = $result->fetch_assoc()): ?>
            <tr data-section="<?= htmlspecialchars($row['section']) ?>" 
                data-doc="<?= htmlspecialchars($row['documentName']) ?>">
                <td><?= htmlspecialchars($row['student_id']) ?></td>
                <td><?= htmlspecialchars($row['fullname']) ?></td>
                <td><?= htmlspecialchars($row['documentName']) ?></td>
                <td><?= htmlspecialchars($row['section']) ?></td>
                <td><?= !empty($row['date_submitted']) ? date('M d, Y', strtotime($row['date_submitted'])) : '' ?></td>
                <td><?= !empty($row['date_reviewed']) ? date('M d, Y', strtotime($row['date_reviewed'])) : '' ?></td>
                <td><?= !empty($row['date_approved']) ? date('M d, Y', strtotime($row['date_approved'])) : '' ?></td>
                <td>
                    <?php
                        $badge = match($row['status']) {
                            'Approved' => 'success',
                            'Rejected' => 'danger',
                            'Reviewed' => 'primary',
                            default => 'secondary'
                        };
                    ?>
                    <span class="badge bg-<?= $badge ?>"><?= htmlspecialchars($row['status']) ?></span>
                </td>
                <td class="d-flex gap-1">
                    <?php if (!empty($row['file_path'])): ?>
                        <a href="../uploads/<?= htmlspecialchars($row['file_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="View File">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    <?php else: ?>
                        <button class="btn btn-sm btn-outline-secondary disabled" title="No File">
                            <i class="fa-solid fa-eye-slash"></i>
                        </button>
                    <?php endif; ?>

                    <button class="btn btn-sm btn-outline-dark editBtn"
                        data-id="<?= $row['assigned_id'] ?>"
                        data-status="<?= htmlspecialchars($row['status']) ?>"
                        data-feedback="<?= htmlspecialchars($row['chairman_feedback'] ?? '') ?>"
                        data-submitted="<?= !empty($row['date_submitted']) ? date('M d, Y', strtotime($row['date_submitted'])) : '—' ?>"
                        data-reviewed="<?= $row['date_reviewed'] ? date('M d, Y', strtotime($row['date_reviewed'])) : 'Not yet' ?>"
                        data-approved="<?= $row['date_approved'] ? date('M d, Y', strtotime($row['date_approved'])) : 'Not yet' ?>"
                        data-fullname="<?= htmlspecialchars($row['fullname']) ?>"
                        title="Give Feedback">
                        <i class="fa-solid fa-pen-to-square"></i>
                    </button>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

<!-- Feedback Modal (unchanged) -->
<div class="modal fade" id="feedback" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered modal-md">
    <div class="modal-content">
      <form method="POST">
        <div class="modal-header">
          <h5 class="modal-title">Feedback for <span id="modalFullname"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="assigned_id" id="assigned_id">
          <input type="hidden" name="status" id="statusField">

          <div class="mb-3">
            <label class="form-label">Chairman Feedback</label>
            <textarea name="feedback" id="feedbackText" class="form-control" rows="4" placeholder="Write your feedback here..."></textarea>
          </div>

          <div class="row text-muted small">
            <div class="col-6">Submitted: <strong id="date_submitted"></strong></div>
            <div class="col-6">Reviewed: <strong id="date_reviewed"></strong></div>
            <div class="col-6">Approved: <strong id="date_approved"></strong></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-danger btn-sm" 
                  onclick="document.getElementById('statusField').value='Rejected'">Reject</button>
          <button type="submit" class="btn btn-success btn-sm" 
                  onclick="document.getElementById('statusField').value='Approved'">Approve</button>
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// Your original scripts (100% unchanged)
document.getElementById('searchBox').addEventListener('keyup', function() {
    const term = this.value.toLowerCase();
    document.querySelectorAll('#docTable tbody tr').forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(term) ? '' : 'none';
    });
});

function applyFilter() {
    const section = document.getElementById('filterSection').value;
    const doc = document.getElementById('filterDoc').value;

    document.querySelectorAll('#docTable tbody tr').forEach(row => {
        let show = true;
        if (section && row.dataset.section !== section) show = false;
        if (doc && row.dataset.doc !== doc) show = false;
        row.style.display = show ? '' : 'none';
    });
}
document.getElementById('filterSection').addEventListener('change', applyFilter);
document.getElementById('filterDoc').addEventListener('change', applyFilter);

document.querySelectorAll('.editBtn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('assigned_id').value = btn.dataset.id;
        document.getElementById('feedbackText').value = btn.dataset.feedback;
        document.getElementById('statusField').value = btn.dataset.status;
        document.getElementById('date_submitted').textContent = btn.dataset.submitted;
        document.getElementById('date_reviewed').textContent = btn.dataset.reviewed;
        document.getElementById('date_approved').textContent = btn.dataset.approved;
        document.getElementById('modalFullname').textContent = btn.dataset.fullname;

        new bootstrap.Modal(document.getElementById('feedback')).show();
    });
});
</script>
</body>
</html>