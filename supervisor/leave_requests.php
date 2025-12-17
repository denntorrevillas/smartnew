<?php

// Include PHPMailer at the top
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

// Handle status update (Approve / Reject)
if (isset($_POST['update_status'])) {
    $request_id = (int)$_POST['request_id'];
    $new_status = $_POST['status']; // 'approved' or 'rejected'
    $remarks    = trim($_POST['remarks']);

    // Normalize status for database (capitalized)
    $status_db = ucfirst($new_status);

    // Get student details and request info for email
    $info_stmt = $conn->prepare("
        SELECT lr.type, lr.reason, lr.date_from, lr.date_to, lr.attachment,
               s.firstname, s.lastname, s.email AS student_email
        FROM leave_requests lr
        JOIN student s ON lr.student_id = s.student_id
        WHERE lr.id = ?
    ");
    $info_stmt->bind_param("i", $request_id);
    $info_stmt->execute();
    $info_result = $info_stmt->get_result();
    $request_info = $info_result->fetch_assoc();
    $info_stmt->close();

    $student_name  = trim($request_info['firstname'] . ' ' . $request_info['lastname']);
    $student_email = $request_info['student_email'];
    $leave_type    = $request_info['type'];

    // Update status in database
    $update_stmt = $conn->prepare("
        UPDATE leave_requests 
        SET status = ?, remarks = ?, approved_at = NOW() 
        WHERE id = ?
    ");
    $update_stmt->bind_param("ssi", $status_db, $remarks, $request_id);
    $update_stmt->execute();
    $update_stmt->close();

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

            // Recipients
            $mail->setFrom('no-reply@smartdocumentor.site', 'OJT Management System');
            $mail->addAddress($student_email, $student_name);
            $mail->addReplyTo('no-reply@smartdocumentor.site', 'No Reply');

            // Attachment
            if (!empty($request_info['attachment'])) {
                $file_path = "../uploads/leave/" . $request_info['attachment'];
                if (file_exists($file_path)) {
                    $mail->addAttachment($file_path);
                }
            }

            // Email Content
            $mail->isHTML(true);
            $mail->Subject = "Your {$leave_type} Request Has Been " . ucfirst($new_status);

            if ($new_status === 'approved') {
                $greeting = "Great news!";
                $message  = "Your <strong>{$leave_type}</strong> request has been <strong style='color:green;'>APPROVED</strong>.";
                $color    = "#198754";
            } else {
                $greeting = "Update on your request";
                $message  = "Your <strong>{$leave_type}</strong> request has been <strong style='color:red;'>REJECTED</strong>.";
                $color    = "#dc3545";
            }

            $mail->Body = "
                <h3 style='color: #333;'>Hello {$student_name},</h3>
                <p><strong>{$greeting}</strong></p>
                <p>{$message}</p>
                <div style='background:#f8f9fa; padding:20px; border-radius:12px; border-left:5px solid {$color}; margin:20px 0;'>
                    <table style='width:100%;'>
                        <tr><td style='padding:8px;'><strong>Type:</strong></td><td>{$request_info['type']}</td></tr>
                        <tr><td style='padding:8px;'><strong>Dates:</strong></td><td>{$request_info['date_from']} to {$request_info['date_to']}</td></tr>
                        <tr><td style='padding:8px;'><strong>Reason:</strong></td><td>" . nl2br(htmlspecialchars($request_info['reason'])) . "</td></tr>
                    </table>
                </div>
                " . (!empty($remarks) ? "<p><strong>Supervisor's Remarks:</strong><br><em>" . nl2br(htmlspecialchars($remarks)) . "</em></p>" : "") . "
                <p>You can view the full details in your OJT dashboard.</p>
                <br>
                <p>Best regards,<br><strong>OJT Supervisor</strong><br>OJT Management System</p>
            ";

            $mail->send();
        } catch (Exception $e) {
            error_log("PHPMailer Error (Request ID: $request_id): " . $mail->ErrorInfo);
        }
    }

    header("Location: leave_requests.php?success=1");
    exit();
}

// Fetch leave requests
$sql = "
    SELECT lr.*,
           s.firstname, s.middlename, s.lastname, s.extension_name,
           CONCAT(s.firstname, ' ', COALESCE(s.middlename, ''), ' ', s.lastname, ' ', COALESCE(s.extension_name, '')) AS full_name
    FROM leave_requests lr
    JOIN student s ON lr.student_id = s.student_id
    JOIN company_supervisor cs ON s.student_id = cs.student_id
    WHERE cs.supervisor_id = ? AND cs.status = 'Approved'
    ORDER BY lr.filed_at DESC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $supervisor_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Requests</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { background: #f8f9fa; padding: 20px; font-family: 'Segoe UI', sans-serif; }
        .container-fluid { max-width: 1400px; margin: 0 auto; }
        .card { border: none; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .table th { background: #820000; color: white; font-weight: 600; position: sticky; top: 0; z-index: 10; }
        .table td { vertical-align: middle; }
        .badge-pending { background: #ffc107; color: #000; }
        .badge-approved { background: #198754; }
        .badge-rejected { background: #dc3545; }
        .btn-action {
            width: 42px; height: 42px; border-radius: 50%; padding: 0;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.1rem; transition: all 0.2s;
        }
        .btn-action:hover { background: #820000; color: white !important; transform: scale(1.1); }
        .modal-header { background: #820000; color: white; border-bottom: none; }
        .detail-box { background: #f8f9fa; border-radius: 12px; padding: 14px; border-left: 4px solid #820000; }
        .text-danger { color: #820000 !important; }
    </style>
</head>
<body>

<div class="container-fluid">
    <div class="card bg-white">
        <div class="card-body p-4">
            <h4 class="text-danger fw-bold mb-4">
                <i class="fas fa-calendar-alt me-2"></i> Leave / Absent Requests
            </h4>
            <hr class="border-danger opacity-75">

            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show rounded-3">
                    <i class="fas fa-check-circle me-2"></i>
                    <strong>Success!</strong> Leave request status has been updated and student notified.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($result->num_rows == 0): ?>
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-inbox fa-5x mb-4 opacity-50"></i>
                    <h5>No leave requests submitted yet.</h5>
                    <p>Your OJT students haven't filed any leave or absent requests.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive rounded-3 shadow-sm">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date Filed</th>
                                <th>Student</th>
                                <th>Type</th>
                                <th>Dates</th>
                                <th>Reason</th>
                                <th>Attachment</th>
                                <th>Status</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($r = $result->fetch_assoc()): 
                                $name = trim($r['firstname'] . ' ' . ($r['middlename'] ? $r['middlename'][0].'. ' : '') . $r['lastname'] . ' ' . ($r['extension_name'] ?? ''));
                                $from = date("M j", strtotime($r['date_from']));
                                $to = date("M j, Y", strtotime($r['date_to']));
                                $filed = date("M j, Y", strtotime($r['filed_at']));
                                $status_lower = strtolower($r['status']);
                            ?>
                                <tr>
                                    <td class="small text-muted"><?= $filed ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($name) ?></td>
                                    <td><span class="badge bg-primary"><?= htmlspecialchars($r['type']) ?></span></td>
                                    <td class="small"><?= $from ?> – <?= $to ?></td>
                                    <td class="text-muted small" style="max-width:200px;">
                                        <?= htmlspecialchars(strlen($r['reason']) > 60 ? substr($r['reason'],0,60).'...' : $r['reason']) ?>
                                    </td>
                                    <td>
                                        <?php if ($r['attachment']): ?>
                                            <a href="../uploads/leave/<?= htmlspecialchars($r['attachment']) ?>" 
                                               target="_blank" class="btn btn-sm btn-outline-secondary">
                                                <i class="fas fa-paperclip"></i> View
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $status_lower == 'pending' ? 'badge-pending' : ($status_lower == 'approved' ? 'badge-approved' : 'badge-rejected') ?> px-3 py-2">
                                            <?= ucfirst($r['status']) ?>
                                        </span>
                                        <?php if ($r['remarks']): ?>
                                            <br><small class="text-muted d-block mt-1"><?= htmlspecialchars($r['remarks']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($r['status'] === 'Pending'): ?>
                                            <button class="btn btn-danger btn-action" data-bs-toggle="modal" data-bs-target="#modal<?= $r['id'] ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small">Processed</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>

                                <!-- Unified Review Modal -->
                                <?php if ($r['status'] === 'Pending'): ?>
                                <div class="modal fade" id="modal<?= $r['id'] ?>" tabindex="-1">
                                    <div class="modal-dialog modal-dialog-centered modal-lg">
                                        <form method="POST" class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title fw-bold text-white">
                                                    <i class="fas fa-file-alt me-2"></i> Review Leave Request
                                                </h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body p-4">
                                                <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                                                
                                                <div class="text-center mb-4">
                                                    <div class="bg-danger text-white rounded-circle d-inline-flex align-items-center justify-content-center" 
                                                         style="width:70px; height:70px; font-size:2rem;">
                                                        <i class="fas fa-calendar-check"></i>
                                                    </div>
                                                    <h5 class="mt-3 fw-bold"><?= htmlspecialchars($name) ?></h5>
                                                </div>

                                                <div class="row g-4">
                                                    <div class="col-md-6">
                                                        <div class="detail-box">
                                                            <small class="text-muted text-uppercase">Leave Type</small>
                                                            <p class="fw-bold mb-0 fs-5"><?= htmlspecialchars($r['type']) ?></p>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="detail-box">
                                                            <small class="text-muted text-uppercase">Duration</small>
                                                            <p class="fw-bold mb-0 fs-5"><?= $from ?> – <?= $to ?></p>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="detail-box">
                                                            <small class="text-muted text-uppercase">Reason</small>
                                                            <p class="mb-0 lh-lg"><?= nl2br(htmlspecialchars($r['reason'])) ?></p>
                                                        </div>
                                                    </div>
                                                    <?php if ($r['attachment']): ?>
                                                    <div class="col-12 text-center">
                                                        <a href="../uploads/leave/<?= htmlspecialchars($r['attachment']) ?>" 
                                                           target="_blank" class="btn btn-outline-danger btn-lg px-4">
                                                            <i class="fas fa-eye me-2"></i> View Attachment
                                                        </a>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>

                                                <hr class="my-5 border-secondary">

                                                <div class="row g-3">
                                                    <div class="col-12">
                                                        <label class="form-label fw-bold fs-5">Decision</label>
                                                        <select name="status" class="form-select form-select-lg" required>
                                                            <option value="approved">Approve Leave Request</option>
                                                            <option value="rejected">Reject Leave Request</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-12">
                                                        <label class="form-label">Remarks <small class="text-muted">(Optional for approval, required for rejection)</small></label>
                                                        <textarea name="remarks" class="form-control" rows="4" 
                                                                  placeholder="Add a message for the student..."></textarea>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer bg-light">
                                                <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" name="update_status" class="btn btn-success px-5 py-2 fs-5">
                                                    <i class="fas fa-paper-plane me-2"></i> Update Status
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                <?php endif; ?>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
$stmt->close();
$conn->close();
?>