<?php

include '../db.php';
date_default_timezone_set('Asia/Manila');

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['faculty_id'])) {
    header("Location: ../login.php");
    exit();
}
$faculty_id = $_SESSION['faculty_id'];

// Handle Save Decision (from modal)
if (isset($_POST['save_id']) && isset($_POST['decision'])) {
    $id = intval($_POST['save_id']);
    $decision = $_POST['decision'];

    // Fetch request details
    $stmt = $conn->prepare("
        SELECT ctr.*, s.email, s.firstName, s.lastName, c_new.company_name AS new_c
        FROM company_transfer_request ctr
        JOIN student s ON ctr.student_id = s.student_id
        JOIN company c_new ON ctr.requested_company_id = c_new.company_id
        WHERE ctr.id = ? AND ctr.status = 'Pending'
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $req = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$req) {
        echo '
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({
            title: "Already Processed",
            icon: "info"
        }).then(function() {
            window.location.href = "";
        });
        </script>';
        exit();
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.hostinger.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'no-reply@smartdocumentor.site';
        $mail->Password   = 'SmartDocumentor_080704';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor OJT');
        $mail->addAddress($req['email']);
        $mail->isHTML(true);

        $conn->autocommit(false);

if ($decision === 'Approved') {

    // 0. Fetch current supervisor before updating
    $curSupStmt = $conn->prepare("
        SELECT s.supervisor_id, sp.email, sp.firstName, sp.lastName
        FROM company_supervisor s
        JOIN supervisor sp ON s.supervisor_id = sp.supervisor_id
        WHERE s.student_id = ?
    ");
    $curSupStmt->bind_param("i", $req['student_id']);
    $curSupStmt->execute();
    $curSupervisor = $curSupStmt->get_result()->fetch_assoc();
    $curSupStmt->close();

    // 1. Archive assigned_docs
    $archive = $conn->prepare("
    INSERT INTO assigned_docs_archive
        (assigned_id, doc_id, file_path, date_submitted, date_reviewed,
         date_approved, date_rejected, student_id, status, staff_id,
         staff_feedback, chairman_id, chairman_feedback)
    SELECT 
        assigned_id,
        doc_id,
        file_path,
        date_submitted,
        date_reviewed,
        date_approved,
        date_rejected,
        student_id,
        'Archived' AS status,
        staff_id,
        staff_feedback,
        chairman_id,
        chairman_feedback
    FROM assigned_docs
    WHERE student_id = ?
");
$archive->bind_param("i", $req['student_id']);
$archive->execute();
$archive->close();


    // 2. Reset assigned_docs for resubmission
    $updDocs = $conn->prepare("
    UPDATE assigned_docs
    SET status = 'Resubmit',
        file_path = NULL,
        date_submitted = NULL,
        date_reviewed = NULL,
        date_approved = NULL,
        date_rejected = NULL,
        staff_id = NULL,
        staff_feedback = NULL,
        chairman_id = NULL,
        chairman_feedback = NULL
    WHERE student_id = ?
");
$updDocs->bind_param("i", $req['student_id']);
$updDocs->execute();
$updDocs->close();


    // 3. Update company_supervisor
    $upd = $conn->prepare("
        UPDATE company_supervisor
        SET 
            company_id = ?, 
            supervisor_id = NULL, 
            status = 'Transferred',
            date_requested = NOW(), 
            date_approved = NULL
        WHERE student_id = ?
    ");
    $upd->bind_param("ii", $req['requested_company_id'], $req['student_id']);
    $upd->execute();
    $upd->close();

    // 4. Update transfer request
    $save = $conn->prepare("
        UPDATE company_transfer_request 
        SET status = 'Approved', date_approved = NOW(), approved_by = ? 
        WHERE id = ?
    ");
    $save->bind_param("ii", $faculty_id, $id);
    $save->execute();
    $save->close();

    $conn->commit();

    // 5. Send approval email to student
    $mail->Subject = "Company Transfer APPROVED";
    $mail->Body = "
        <h3 style='color:#27ae60'>Congratulations!</h3>
        <p>Dear <strong>{$req['firstName']}</strong>,</p>
        <p>Your request to transfer to <strong>{$req['new_c']}</strong> has been <strong>APPROVED</strong>.</p>
        <p>You can now select a supervisor from your new company.</p>
        <hr><small>SmartDocumentor OJT System</small>
    ";
    $mail->send();

    // 6. Notify the new company supervisor
    $supStmt = $conn->prepare("
        SELECT supervisor_id, email, firstName, lastName 
        FROM supervisor 
        WHERE company_id = ? LIMIT 1
    ");
    $supStmt->bind_param("i", $req['requested_company_id']);
    $supStmt->execute();
    $supervisor = $supStmt->get_result()->fetch_assoc();
    $supStmt->close();

    if ($supervisor && !empty($supervisor['email'])) {
        $mail->clearAddresses();
        $mail->addAddress($supervisor['email']);
        $mail->Subject = "New Student Transfer Assigned";
        $mail->Body = "
            <h3 style='color:#2980b9'>New Student Assigned</h3>
            <p>Dear <strong>{$supervisor['firstName']} {$supervisor['lastName']}</strong>,</p>
            <p>A student, <strong>{$req['firstName']} {$req['lastName']}</strong> (ID: {$req['student_id']}), has been transferred to your company.</p>
            <p>Please coordinate and assign a supervisor for their OJT tasks.</p>
            <hr><small>SmartDocumentor OJT System</small>
        ";
        $mail->send();
    }

    // 7. Notify the current supervisor
    if ($curSupervisor && !empty($curSupervisor['email'])) {
        $mail->clearAddresses();
        $mail->addAddress($curSupervisor['email']);
        $mail->Subject = "Student Transfer Notice";
        $mail->Body = "
            <h3 style='color:#e67e22'>Student Transferred</h3>
            <p>Dear <strong>{$curSupervisor['firstName']} {$curSupervisor['lastName']}</strong>,</p>
            <p>The student <strong>{$req['firstName']} {$req['lastName']}</strong> (ID: {$req['student_id']}) has been approved to transfer to another company.</p>
            <p>Please note that they are no longer under your supervision.</p>
            <hr><small>SmartDocumentor OJT System</small>
        ";
        $mail->send();
    }

    echo '
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    Swal.fire({
        title: "Transfer Approved",
        text: "Emails sent to student, current and new supervisors",
        icon: "success"
    }).then(() => { window.location.href = ""; });
    </script>';
    exit();
}


    } catch (Exception $e) {
        $conn->rollback();
        echo '
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({
            title: "Action Failed",
            text: "'.$e->getMessage().'",
            icon: "error"
        }).then(() => { window.location.href = ""; });
        </script>';
        exit();
    }

  
}


 $result = $conn->query("
                SELECT ctr.*, s.firstName, s.lastName,
                       c_old.company_name AS old_c, c_new.company_name AS new_c
                FROM company_transfer_request ctr
                JOIN student s ON ctr.student_id = s.student_id
                LEFT JOIN company c_old ON ctr.current_company_id = c_old.company_id
                JOIN company c_new ON ctr.requested_company_id = c_new.company_id
                ORDER BY ctr.id  DESC
            ");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transfer Requests</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .badge-approved { background:#198754 !important; color:white !important; }
        .badge-rejected { background:#dc3545 !important; color:white !important; }
        .badge-pending  { background:#ffc107 !important; color:#000 !important; }
        .modal-header { background:#820000; color:white; }
        .btn-close-white { filter: invert(1); }
    </style>
</head>
<body class="bg-light">

<h4 class="ms-3 mt-3">Transfer Requests</h4>
<hr class="mx-3">

<div class="overflow-auto mx-3">
    <table class="table-sm align-middle table-bordered table small table-hover">
        <thead class="text-white" style="background-color: #820000;">
            <tr>
                <th>Student Name</th>
                <th>From</th>
                <th>To</th>
                <th>Reason</th>
                <th>Date</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php
           
            while ($r = $result->fetch_assoc()):
                $attachment_path = $r['attachment'] ? '../uploads/transfer_requests/' . $r['attachment'] : '';
            ?>
            <tr>
                <td><strong><?= htmlspecialchars($r['firstName'].' '.$r['lastName']) ?></strong></td>
                <td><?= $r['old_c'] ?: '<em>None</em>' ?></td>
                <td><strong class="text-primary"><?= htmlspecialchars($r['new_c']) ?></strong></td>
                <td><?= substr(htmlspecialchars($r['reason']),0,35) ?>...</td>
                <td><?= date('M d, Y', strtotime($r['date_requested'])) ?></td>
                <td>
    <?php
        $status = $r['status'];
        
        // Determine badge class
        $badgeClass = match($status) {
            'Approved'           => 'badge-approved',
            'Rejected'           => 'badge-rejected',
            'Transferred'        => 'badge-transferred',
            'Pending' => 'badge-pending',
            default              => 'badge-secondary'
        };
    ?>
    <span class="badge <?= $badgeClass ?>">
        <?= $status === 'Pending Supervisor' ? 'Pending Supervisor' : ucfirst($status) ?>
    </span>
</td>

                <td>
                    <!-- View File -->
                    <?php if ($r['attachment']): ?>
                        <a href="<?= $attachment_path ?>" target="_blank" class="btn btn-sm btn-info">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    <?php else: ?>
                        <span class="text-muted small">— No file —</span>
                    <?php endif; ?>

                    <!-- Update Button - Only for Pending -->
                    <?php if ($r['status'] === 'Pending'): ?>
                        <button class="btn btn-sm btn-primary ms-1" 
                                data-bs-toggle="modal" 
                                data-bs-target="#modalId"
                                data-id="<?= $r['id'] ?>"
                                data-name="<?= htmlspecialchars($r['firstName'].' '.$r['lastName']) ?>"
                                data-reason="<?= htmlspecialchars($r['reason']) ?>"
                                data-from="<?= $r['old_c'] ?: 'None' ?>"
                                data-to="<?= htmlspecialchars($r['new_c']) ?>"
                                data-date="<?= date('F d, Y - h:i A', strtotime($r['date_requested'])) ?>"
                                data-file="<?= $attachment_path ?>">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

<!-- Modal -->
<div class="modal fade" id="modalId" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered modal-md">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Transfer Request Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1"><strong>Student:</strong> <span id="modalName"></span></p>
                <p class="mb-1"><strong>Reason:</strong></p>
                <div class="bg-light p-3 rounded border mb-3" style="max-height:180px; overflow-y:auto;" id="modalReason"></div>
                <p class="mb-1"><strong>From:</strong> <span id="modalFrom"></span></p>
                <p class="mb-1"><strong>To:</strong> <span id="modalTo"></span></p>
                <p class="mb-1"><strong>Date:</strong> <span id="modalDate"></span></p>
                <hr>
                <strong>Attachment:</strong><br>
                <div id="modalPreview" class="mt-2"></div>

                <form method="POST" class="mt-4">
                    <input type="hidden" name="save_id" id="modalIdInput">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Decision</label>
                        <select name="decision" class="form-select form-select-sm">
                            <option value="Approved">Approved</option>
                            <option value="Rejected">Rejected</option>
                        </select>
                    </div>
                    <div class="text-end">
                        <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Fill modal with data-*
const modal = document.getElementById('modalId');
modal.addEventListener('show.bs.modal', function (event) {
    const btn = event.relatedTarget;
    document.getElementById('modalName').textContent = btn.dataset.name;
    document.getElementById('modalReason').innerHTML = btn.dataset.reason.replace(/\n/g, '<br>');
    document.getElementById('modalFrom').textContent = btn.dataset.from;
    document.getElementById('modalTo').textContent = btn.dataset.to;
    document.getElementById('modalDate').textContent = btn.dataset.date;
    document.getElementById('modalIdInput').value = btn.dataset.id;

    const file = btn.dataset.file;
    const preview = file ?
        (file.endsWith('.pdf') ?
            `<iframe src="${file}" width="100%" height="400" style="border:none;"></iframe>` :
            `<img src="${file}" class="img-fluid rounded shadow-sm" style="max-height:400px;">`
        ) : '<p class="text-muted fst-italic">No attachment uploaded.</p>';
    document.getElementById('modalPreview').innerHTML = preview;
});
</script>

</body>
</html>