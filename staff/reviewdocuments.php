<?php
include '../db.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Staff') {
    header("Location: login.php");
    exit();
}

$faculty_id = $_SESSION['faculty_id'];

// Handle feedback update + SEND EMAIL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assigned_id'])) {
    $assigned_id = intval($_POST['assigned_id']);
    $feedback    = $conn->real_escape_string(trim($_POST['feedback'] ?? ''));
    $status      = $conn->real_escape_string($_POST['status']);

    // Allowed statuses (only "Reviewed")
    $allowedStatuses = ['Reviewed','Rejected'];

    if (!in_array($status, $allowedStatuses)) {
        echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Invalid Status!',
                text: 'You are not allowed to set this status. Only \"Reviewed\" is permitted.',
                confirmButtonColor: '#820000'
            }).then(() => window.history.back());
        </script>";
        exit();
    }
    
    $current = $conn->query("
    SELECT status 
    FROM assigned_docs 
    WHERE assigned_id = $assigned_id
")->fetch_assoc();

if (!$current) {
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'error',
            title: 'Not Found!',
            text: 'Record does not exist.',
            confirmButtonColor: '#820000'
        }).then(() => window.history.back());
    </script>";
    exit();
}

// Prevent review if still assigned
if ($current['status'] === 'Assigned') {
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Cannot Review!',
            text: 'This document is still Assigned and cannot be marked as Reviewed or Rejected.',
            confirmButtonColor: '#820000'
        }).then(() => window.history.back());
    </script>";
    exit();
}

    // Fetch student & document details for email
    $info = $conn->query("
        SELECT s.email, s.firstname, s.lastname, d.documentName, ad.file_path
        FROM assigned_docs ad
        JOIN student s ON ad.student_id = s.student_id
        JOIN docs d ON ad.doc_id = d.doc_id
        WHERE ad.assigned_id = $assigned_id
    ")->fetch_assoc();

    $dateReviewed = "'" . date('Y-m-d') . "'";
    $dateApproved = $dateRejected = "NULL";

    // Update assigned_docs
    $update = "
        UPDATE assigned_docs 
        SET staff_feedback='$feedback', 
            status='$status', 
            date_reviewed=$dateReviewed,
            date_approved=$dateApproved,
            date_rejected=$dateRejected,
            staff_id=$faculty_id
        WHERE assigned_id=$assigned_id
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
            $mail->Subject = "Document {$status}: {$info['documentName']}";

            if ($status === 'Reviewed') {
                $color = '#ffc107';
                $title = 'Reviewed with Feedback';
                $msg   = "Your document has been reviewed.<br><br><strong>Staff Feedback:</strong><br>" . nl2br(htmlspecialchars($feedback));
            } else { // Rejected
                $color = '#dc3545';
                $title = 'Rejected';
                $msg   = "Your document was rejected.<br><br><strong>Reason:</strong><br>" . nl2br(htmlspecialchars($feedback ?: 'No reason provided'));
            }

            $mail->Body = "
            <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;background:#fff;border:1px solid #ddd;border-radius:10px;overflow:hidden;'>
                <div style='background:#820000;color:white;padding:20px;text-align:center;'>
                    <h2>SmartDocumentor</h2>
                </div>
                <div style='padding:25px;text-align:center;'>
                    <h3 style='color:$color;'>Document $title</h3>
                    <p>Hi <strong>{$info['firstname']}</strong>,</p>
                    <p><strong>Document:</strong> {$info['documentName']}</p>
                    <div style='background:#f8f9fa;padding:15px;border-radius:8px;margin:20px 0;'>
                        $msg
                    </div>
                    <a href='https://yoursite.com/student/documents.php' 
                       style='background:#820000;color:white;padding:12px 30px;text-decoration:none;border-radius:6px;display:inline-block;margin-top:15px;'>
                       View My Documents
                    </a>
                </div>
                <div style='background:#f1f1f1;padding:15px;text-align:center;font-size:12px;color:#666;'>
                    © " . date('Y') . " SmartDocumentor – CTU Daanbantayan
                </div>
            </div>";

            $mail->send();
        } catch (Exception $e) {
            error_log("Email failed: " . $mail->ErrorInfo);
        }
    }

    // Success message
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'success',
            title: 'Saved!',
            text: 'Feedback updated and email sent to student.',
            confirmButtonColor: '#820000'
        }).then(() => 
            window.location.href = '?page=reviewdocuments'
        );
    </script>";
    exit();
}

// Rest of your original code (100% unchanged below)
$sql = "
SELECT 
    ad.assigned_id,
    s.student_id,
    CONCAT(s.lastname, ', ', s.firstname, ' ', COALESCE(s.extension_name,'')) AS fullname,
    d.documentName,
    b.batch_year,
    s.section,
    ad.date_submitted,
    ad.date_rejected,
    ad.date_reviewed,
    ad.date_approved,
    ad.status,
    ad.file_path,
    ad.staff_feedback
FROM assigned_docs ad
INNER JOIN student s ON ad.student_id = s.student_id
INNER JOIN docs d ON ad.doc_id = d.doc_id
INNER JOIN batch b ON s.batch_id = b.batch_id 
WHERE b.status = 'Ongoing'
  AND ad.status IN ('Assigned', 'Submitted')   -- Only these two statuses
ORDER BY fullname ASC
";

$result = $conn->query($sql);

$stats = $conn->query("
    SELECT 
        SUM(CASE WHEN ad.status = 'Assigned' THEN 1 ELSE 0 END) AS assigned,
        SUM(CASE WHEN ad.status = 'Submitted' THEN 1 ELSE 0 END) AS submitted
    FROM assigned_docs ad
    JOIN student s ON ad.student_id = s.student_id
    JOIN batch b ON s.batch_id = b.batch_id
    WHERE b.status = 'Ongoing'
")->fetch_assoc();

$assigned  = $stats['assigned'] ?? 0;
$submitted = $stats['submitted'] ?? 0;


$batchRes   = $conn->query("SELECT * FROM batch WHERE status='Ongoing' ORDER BY batch_year ASC");
$sectionRes = $conn->query("SELECT DISTINCT section FROM student ORDER BY section ASC");
$docRes     = $conn->query("SELECT DISTINCT documentName FROM docs ORDER BY documentName ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../styles/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<div class="container">
<h3>Review Documents</h3>
<hr>

<!-- Search -->
<div class="row justify-content-end mb-4">
    <div class="col-lg-4 col-md-12">
        <input type="text" id="searchBox" class="form-control form-control-sm" placeholder="Search Student">
    </div>
</div>



<!-- Filters -->
<div class="row g-2 mb-2">
    <div class="col-md-4">
        <label class="form-label form-label-sm mb-0">Select Document</label>
        <select id="filterDoc" class="form-select-sm form-select">
            <option value="">Document Type</option>
            <?php while($d = $docRes->fetch_assoc()): ?>
                <option value="<?= htmlspecialchars($d['documentName']) ?>"><?= htmlspecialchars($d['documentName']) ?></option>
            <?php endwhile; ?>
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label form-label-sm mb-0">Batch:</label>
        <select id="filterBatch" class="form-select-sm form-select">
            <option value="">Batch</option>
            <?php while($b = $batchRes->fetch_assoc()): ?>
                <option value="<?= htmlspecialchars($b['batch_year']) ?>"><?= htmlspecialchars($b['batch_year']) ?></option>
            <?php endwhile; ?>
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label form-label-sm mb-0">Section:</label>
        <select id="filterSection" class="form-select-sm form-select">
            <option value="">Section</option>
            <?php while($s = $sectionRes->fetch_assoc()): ?>
                <option value="<?= htmlspecialchars($s['section']) ?>"><?= htmlspecialchars($s['section']) ?></option>
            <?php endwhile; ?>
        </select>
    </div>
</div>

<div class="row g-2 mb-2">
    <!-- Assigned Documents -->
    <div class="col-md-6">
        <div class="card text-white bg-primary shadow-sm">
            <div class="card-body text-center ">
                <h5 class="card-title mb-2 fw-bold">Assigned Documents</h5>
                <h2 class=""><?= number_format($assigned) ?></h2>
            </div>
        </div>
    </div>

    <!-- Submitted Documents -->
    <div class="col-md-6">
        <div class="card text-white bg-success shadow-sm">
            <div class="card-body text-center ">
                <h5 class="card-title mb-2 fw-bold">Submitted Documents</h5>
                <h2 class=""><?= number_format($submitted) ?></h2>
            </div>
        </div>
    </div>
</div>

<!-- Table -->
<div class="overflow-auto">
    <table class="table-sm table table-bordered small fw-semibold text-nowrap align-middle" id="docTable">
        <thead class="text-white text-nowrap  align-midde" style="background-color:#820000;">
            <tr>
                <th>Student ID</th>
                <th>Fullname</th>
                <th>Document</th>
                <th>Section</th>
                <th>Submitted</th>
                <th>Rejected</th>
                <th>Reviewed</th>
                <th>Approved</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php while($row = $result->fetch_assoc()): ?>
            <tr 
                data-batch="<?= htmlspecialchars($row['batch_year']) ?>" 
                data-section="<?= htmlspecialchars($row['section']) ?>" 
                data-doc="<?= htmlspecialchars($row['documentName']) ?>">
                <td><?= htmlspecialchars($row['student_id']) ?></td>
                <td><?= htmlspecialchars($row['fullname']) ?></td>
                <td><?= htmlspecialchars($row['documentName']) ?></td>
                <td><?= htmlspecialchars($row['section']) ?></td>
               <td><?= $row['date_submitted'] ? date("F d, Y", strtotime($row['date_submitted'])) : '' ?></td>
<td><?= $row['date_rejected'] ? date("F d, Y", strtotime($row['date_rejected'])) : '' ?></td>
<td><?= $row['date_reviewed'] ? date("F d, Y", strtotime($row['date_reviewed'])) : '' ?></td>
<td><?= $row['date_approved'] ? date("F d, Y", strtotime($row['date_approved'])) : '' ?></td>

                <td>
                    <?php
                        $badgeClass = "secondary";
                        if ($row['status'] == "Reviewed") $badgeClass = "primary";
                        if ($row['status'] == "Approved") $badgeClass = "success";
                        if ($row['status'] == "Rejected") $badgeClass = "danger";
                        if ($row['status'] == "Assigned") $badgeClass = "warning";
                    ?>
                    <span class="badge bg-<?= $badgeClass ?>"><?= htmlspecialchars($row['status']) ?></span>
                </td>
                <td class="d-flex justify-content-center align-items-center gap-2">
                    <?php if (!empty($row['file_path'])): ?>
                        <a href="../uploads/<?= htmlspecialchars($row['file_path']) ?>" target="_blank" class="btn btn-sm" title="View File">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    <?php else: ?>
                        <button class="btn btn-sm disabled" title="No File">
                            <i class="fa-solid fa-eye-slash"></i>
                        </button>
                    <?php endif; ?>

                    <button class="btn btn-sm editBtn"
                            data-id="<?= $row['assigned_id'] ?>"
                            data-status="<?= htmlspecialchars($row['status']) ?>"
                            data-feedback="<?= htmlspecialchars($row['staff_feedback']) ?>"
                            data-submitted="<?= htmlspecialchars($row['date_submitted']) ?>"
                            data-rejected="<?= htmlspecialchars($row['date_rejected']) ?>"
                            data-reviewed="<?= htmlspecialchars($row['date_reviewed']) ?>"
                            data-approved="<?= htmlspecialchars($row['date_approved']) ?>"
                            data-fullname="<?= htmlspecialchars($row['fullname']) ?>"
                            title="Edit Feedback">
                        <i class="fa-solid fa-pen-to-square"></i>
                    </button>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>
</div>

<!-- Modal (unchanged) -->
<div class="modal fade" id="feedback" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered modal-md">
    <div class="modal-content">
      <form method="POST">
        <div class="modal-header">
          <h5 class="modal-title">Feedback</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="assigned_id" id="assigned_id">
          <div class="mb-2">
            <label class="form-label-sm form-label mb-0">Staff Feedback</label>
            <textarea name="feedback" id="feedbackText" class="form-control"></textarea>
          </div>
          <p class="text-muted mb-0">Date Submitted: <span id="date_submitted"></span></p>
          <p class="text-muted mb-0">Date Reviewed: <span id="date_reviewed"></span></p>
          <p class="text-muted mb-0">Date Approved: <span id="date_approved"></span></p>

          <input type="hidden" name="status" id="statusField">
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-danger btn-sm"
                  onclick="document.getElementById('statusField').value='Rejected'">Reject</button>
          <button type="submit" class="btn btn-success btn-sm"
                  onclick="document.getElementById('statusField').value='Reviewed'">Mark as Reviewed</button>
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Your original scripts (100% unchanged)
document.getElementById('searchBox').addEventListener('keyup', function() {
    let search = this.value.toLowerCase();
    document.querySelectorAll('#docTable tbody tr').forEach(row => {
        let name = row.cells[1].textContent.toLowerCase();
        let id   = row.cells[0].textContent.toLowerCase();
        row.style.display = (name.includes(search) || id.includes(search)) ? '' : 'none';
    });
});

function applyFilter() {
    const batch = document.getElementById('filterBatch').value;
    const section = document.getElementById('filterSection').value;
    const doc = document.getElementById('filterDoc').value;

    document.querySelectorAll('#docTable tbody tr').forEach(row => {
        let show = true;
        if (batch && row.dataset.batch !== batch) show = false;
        if (section && row.dataset.section !== section) show = false;
        if (doc && row.dataset.doc !== doc) show = false;
        row.style.display = show ? '' : 'none';
    });
}
document.querySelectorAll('#filterBatch, #filterSection, #filterDoc').forEach(el => {
    el.addEventListener('change', applyFilter);
});

document.querySelectorAll('.editBtn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('assigned_id').value = btn.dataset.id;
        document.getElementById('feedbackText').value = btn.dataset.feedback;
        document.getElementById('statusField').value = btn.dataset.status;
        document.getElementById('date_submitted').innerText = btn.dataset.submitted;
        document.getElementById('date_reviewed').innerText = btn.dataset.reviewed;
        document.getElementById('date_approved').innerText = btn.dataset.approved;
        new bootstrap.Modal(document.getElementById('feedback')).show();
    });
});
</script>
</body>
</html>