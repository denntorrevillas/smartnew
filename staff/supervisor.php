<?php
include '../db.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

$msg = '';
$msgType = 'success';

if (isset($_POST['update_supervisor'])) {
    $id = (int)$_POST['supervisor_id'];
    $position = trim($_POST['position']);
    $department = trim($_POST['department']);
    $status = $_POST['status'];

    // Fetch current supervisor data
    $stmt = $conn->prepare("SELECT firstName, middleName, lastName, email, status AS current_status, password FROM supervisor WHERE supervisor_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $sup = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$sup) {
        $msg = "Supervisor not found.";
        $msgType = 'error';
    } else {
        $fullName = trim("{$sup['firstName']} {$sup['middleName']} {$sup['lastName']}");

        if ($status === 'Approved' && $sup['current_status'] !== 'Approved' && empty($sup['password'])) {
            // First time approval → generate password and send email
            $currentYear = date('Y');
           function generateTempPassword($length = 8) {
                    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
                    $password = '';
                    $maxIndex = strlen($characters) - 1;
                    
                    for ($i = 0; $i < $length; $i++) {
                        $password .= $characters[rand(0, $maxIndex)];
                    }
                    
                    return $password;
                }

                // Generate password
                $tempPassword = generateTempPassword();
            $passwordHash = password_hash($tempPassword, PASSWORD_DEFAULT);

            $updateStmt = $conn->prepare("UPDATE supervisor SET position=?, department=?, status=?, password=? WHERE supervisor_id=?");
            $updateStmt->bind_param("ssssi", $position, $department, $status, $passwordHash, $id);
            $success = $updateStmt->execute();
            $updateStmt->close();

            if ($success) {
                try {
                    $mail = new PHPMailer(true);
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.hostinger.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'no-reply@smartdocumentor.site';
                    $mail->Password   = 'SmartDocumentor_080704';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor OJT');
                    $mail->addAddress($sup['email'], $fullName);
                    $mail->isHTML(true);
                    $mail->Subject = 'Your Supervisor Account is Now Active!';

                    $mail->Body = "
                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>
                        <h2 style='color: #820000;'>Welcome to SmartDocumentor!</h2>
                        <p>Dear <strong>{$fullName}</strong>,</p>
                        <p>Congratulations! Your supervisor account has been <strong style='color: green;'>APPROVED</strong>.</p>
                        <p>You can now log in using the credentials below:</p>
                        <div style='background: #f0f0f0; padding: 15px; border-radius: 8px; text-align: center; margin: 20px 0;'>
                            <p><strong>Email:</strong> {$sup['email']}</p>
                            <p><strong>Temporary Password:</strong> <code style='font-size: 1.2em; color: #d32f2f;'>{$tempPassword}</code></p>
                        </div>
                        <p><a href='https://smartdocumentor.site/supervisor/login.php' style='color: #820000; font-weight: bold;'>Click here to log in</a></p>
                        <p><strong>Please change your password immediately after logging in.</strong></p>
                        <hr>
                        <small>SmartDocumentor OJT System — CTU Daanbantayan Campus</small>
                    </div>";

                    $mail->send();
                    $msg = "Supervisor approved successfully!<br>Temporary password: <strong>{$tempPassword}</strong><br>Email sent to {$sup['email']}";
                    $msgType = 'success';
                } catch (Exception $e) {
                    $msg = "Approved successfully, but email failed.<br>Temporary Password: <strong>{$tempPassword}</strong>";
                    $msgType = 'warning';
                    echo "<script>
                         window.location.href = '';
                    </script>";
                }
            }
        } else {
            // Regular update (status change or info update)
            $stmt = $conn->prepare("UPDATE supervisor SET position=?, department=?, status=? WHERE supervisor_id=?");
            $stmt->bind_param("sssi", $position, $department, $status, $id);
            $stmt->execute();
            $stmt->close();

            echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Supvervisor update success!",
                        text:"Email Sent",
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
        }
    }
}

// === CORRECTED QUERY: Get supervisors + accurate student count via company_supervisor ===
$result = $conn->query("
    SELECT 
        s.supervisor_id,
        s.firstName,
        s.middleName,
        s.lastName,
        s.position,
        s.department,
        s.contact_number,
        s.email,
        s.status,
        c.company_name,
        COALESCE(sc.student_count, 0) AS student_count
    FROM supervisor s
    LEFT JOIN company c ON s.company_id = c.company_id
    LEFT JOIN (
        SELECT 
            cs.supervisor_id,
            COUNT(cs.student_id) AS student_count
        FROM company_supervisor cs
        WHERE cs.status = 'Approved'
        GROUP BY cs.supervisor_id
    ) sc ON sc.supervisor_id = s.supervisor_id
    ORDER BY s.firstName ASC
");

$supervisors = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supervisor Management</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { background: #f8f9fa; }
        .table thead { background-color: #820000; }
        .badge-approved { background: #28a745; }
        .badge-pending { background: #ffc107; color: #212529; }
        .badge-reject { background: #dc3545; }
        .badge-inactive { background: #6c757d; }
        .card { border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
    </style>
</head>
<body>

            <h4>Supvervisor Management</h4>
            <hr>
            <div class="table-responsive">
                <table class="table  table-hover small text-nowrap fw-semibold table-bordered table-sm align-middle">
                    <thead class="text-white align-middle">
                        <tr>
                            <th>Company</th>
                            <th>Full Name</th>
                            <th>No. of Students</th>
                            <th>Position</th>
                            <th>Department</th>
                            <th>Email</th>
                            <th>Contact</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($supervisors as $sup): 
                            $status = $sup['status'] ?? 'Pending';
                            $badge = match($status) {
                                'Approved' => 'bg-success',
                                'Pending' => 'bg-warning text-dark',
                                'Reject' => 'bg-danger',
                                'Inactive' => 'bg-secondary',
                                default => 'bg-info'
                            };
                        ?>
                        <tr data-supervisor='<?= json_encode($sup, JSON_HEX_QUOT | JSON_HEX_APOS) ?>'>
                            <td><?= htmlspecialchars($sup['company_name'] ?? 'Not Assigned') ?></td>
                            <td><?= htmlspecialchars(trim("{$sup['firstName']} {$sup['middleName']} {$sup['lastName']}")) ?></td>
                            <td class="text-center fw-bold text-primary"><?= $sup['student_count'] ?></td>
                            <td><?= htmlspecialchars($sup['position'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($sup['department'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($sup['email']) ?></td>
                            <td><?= htmlspecialchars($sup['contact_number'] ?? '-') ?></td>
                            <td><span class="badge <?= $badge ?> py-2"><?= ucfirst($status) ?></span></td>
                            <td class="text-center">
                                <button class="btn btn-sm btn-outline-primary editSupBtn" title="Edit Supervisor">
                                    <i class="fas fa-edit"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>


<!-- Edit Modal -->
<div class="modal fade" id="editSupervisorModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="supervisor_id" id="modalSupervisorId">
                <div class="modal-header">
                    <h5 class="modal-title">Update Supervisor</h5>
                    <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label form-label-sm mb-0">Company</label>
                            <input type="text" class="form-control form-control-sm" id="modalCompanyName" disabled>
                        </div>
                        <div class="col-12">
                            <label class="form-label form-label-sm mb-0">Full Name</label>
                            <input type="text" class="form-control form-control-sm" id="modalFullName" disabled>
                        </div>
                        <div class="col-12">
                            <label class="form-label form-label-sm mb-0">Position</label>
                            <input type="text" name="position" class="form-control form-control-sm" id="modalPosition" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label form-label-sm mb-0">Department</label>
                            <input type="text" name="department" class="form-control form-control-sm" id="modalDepartment">
                        </div>
                        <div class="col-12">
                            <label class="form-label form-label-sm mb-0">Status</label>
                            <select name="status" class="form-select form-select-sm" id="modalStatus" required>
                                <option value="Pending">Pending</option>
                                <option value="Approved">Approved</option>
                                <option value="Inactive">Inactive</option>
                                <option value="Reject">Reject</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_supervisor" class="btn btn-sm btn-primary">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const modal = new bootstrap.Modal('#editSupervisorModal');

    document.querySelectorAll('.editSupBtn').forEach(btn => {
        btn.addEventListener('click', function() {
            const data = JSON.parse(this.closest('tr').dataset.supervisor);

            document.getElementById('modalSupervisorId').value = data.supervisor_id;
            document.getElementById('modalCompanyName').value = data.company_name || 'Not Assigned';
            document.getElementById('modalFullName').value = `${data.firstName} ${data.middleName || ''} ${data.lastName}`.trim();
            document.getElementById('modalPosition').value = data.position || '';
            document.getElementById('modalDepartment').value = data.department || '';
            document.getElementById('modalStatus').value = data.status || 'Pending';

            modal.show();
        });
    });

    <?php if (!empty($msg)): ?>
    Swal.fire({
        icon: '<?= $msgType ?>',
        title: '<?= $msgType === 'success' ? 'Success!' : ($msgType === 'warning' ? 'Notice' : 'Error') ?>',
        html: '<?= addslashes(nl2br($msg)) ?>',
        confirmButtonColor: '#820000'
    });
    <?php endif; ?>
});
</script>
</body>
</html>