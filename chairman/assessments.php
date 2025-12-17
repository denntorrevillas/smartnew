<?php
include '../db.php'; // MySQLi connection ($conn)
if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

// Variables for SweetAlert
$swal_title = '';
$swal_text = '';
$swal_icon = '';
$show_swal = false;

// Handle status update (Approve or Reject)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_cert_id']) && isset($_POST['new_status'])) {
    $cert_id = intval($_POST['update_cert_id']);
    $new_status = $_POST['new_status']; // 'Approved' or 'Rejected'

    if (!in_array($new_status, ['Approved', 'Rejected'])) {
        $new_status = 'Not Yet'; // safety
    }

    try {
        // Update status
        $stmt = $conn->prepare("UPDATE certificates SET status = ? WHERE cert_id = ?");
        $stmt->bind_param("si", $new_status, $cert_id);
        $stmt->execute();
        $stmt->close();

        $email_sent = false;
        $email_message = '';

        // Only send email if Approved
        if ($new_status === 'Approved') {
            // Fetch details for email
            $stmt = $conn->prepare("
                SELECT 
                    s.email AS student_email,
                    CONCAT(s.firstName, ' ', COALESCE(s.middleName, ''), ' ', s.lastName) AS student_name,
                    sup.email AS supervisor_email,
                    CONCAT(sup.firstName, ' ', COALESCE(sup.middleName, ''), ' ', sup.lastName) AS supervisor_name
                FROM certificates c
                JOIN student s ON c.student_id = s.student_id
                JOIN supervisor sup ON c.supervisor_id = sup.supervisor_id
                WHERE c.cert_id = ?
            ");
            $stmt->bind_param("i", $cert_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stmt->close();

            if ($row && !empty($row['student_email'])) {
                $mail = new PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.hostinger.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'no-reply@smartdocumentor.site';
                    $mail->Password   = 'SmartDocumentor_080704';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    $mail->setFrom('no-reply@smartdocumentor.site', 'SMART Documentor System');
                    $mail->addAddress($row['student_email'], $row['student_name']);
                    if (!empty($row['supervisor_email'])) {
                        $mail->addCC($row['supervisor_email'], $row['supervisor_name']);
                    }

                    $mail->isHTML(true);
                    $mail->Subject = 'Your OJT Certificate Has Been Approved';
                    $mail->Body    = "
                        <h3>Congratulations, {$row['student_name']}!</h3>
                        <p>Your On-the-Job Training (OJT) Certificate has been successfully <strong>approved</strong>.</p>
                        <p><strong>Certificate ID:</strong> {$cert_id}</p>
                        <p>You can now view or download your approved certificate from the system.</p>
                        <br>
                        <p>Thank you for completing your training!</p>
                        <p><em>Automated message from SMART Documentor System.</em></p>
                    ";
                    $mail->AltBody = "Congratulations {$row['student_name']}! Your OJT Certificate (ID: {$cert_id}) has been approved.";

                    $mail->send();
                    $email_sent = true;
                } catch (Exception $e) {
                    $email_message = ' (Email failed: ' . $mail->ErrorInfo . ')';
                }
            }
        }

        // Success message
        $swal_title = 'Success!';
        $swal_text  = "Certificate status updated to <strong>{$new_status}</strong>." . ($new_status === 'Approved' && $email_sent ? ' Notification email sent!' : $email_message);
        $swal_icon  = 'success';
        $show_swal  = true;

    } catch (Exception $e) {
        $swal_title = 'Error';
        $swal_text  = 'Update failed: ' . $e->getMessage();
        $swal_icon  = 'error';
        $show_swal  = true;
    }
}

// Fetch all certificates
$certificates = [];
try {
   $stmt = $conn->prepare("
        SELECT 
            COALESCE(c.cert_id, 0) AS cert_id,
            c.dateUploaded,
            c.image,
            s.student_id,
            COALESCE(c.status, 'Not Yet') AS status,
            CONCAT(s.firstName, ' ', COALESCE(s.middleName, ''), ' ', s.lastName) AS student_name,
            CONCAT(sup.firstName, ' ', COALESCE(sup.middleName, ''), ' ', sup.lastName) AS supervisor_name
        FROM student s
        INNER JOIN batch b ON s.batch_id = b.batch_id
        LEFT JOIN certificates c ON s.student_id = c.student_id
        LEFT JOIN company_supervisor cs ON s.student_id = cs.student_id AND cs.status = 'Approved'
        LEFT JOIN supervisor sup ON cs.supervisor_id = sup.supervisor_id
        WHERE b.status = 'Ongoing'
        ORDER BY c.dateUploaded DESC, s.lastName ASC
    ");
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $certificates[] = $row;
    }
    $stmt->close();
} catch (Exception $e) {
    $certificates = [];
    $swal_title = 'Error';
    $swal_text  = 'Failed to load certificates: ' . $e->getMessage();
    $swal_icon  = 'error';
    $show_swal  = true;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
</head>
<body >
    
<h4>Assessment Approval</h4>
<hr>

<div class="input-group w-50 mb-2">
        <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search by student name, supervisor, or status..." autocomplete="off">
    </div>

           
                <div class="table-responsive">
                    <table id="studentsTable" class="table small  table-sm table-hover table-bordered align-middle">
                        <thead class="text-white" style="background-color: #820000;">
                            <tr>
                                <th>Student ID</th>
                                <th>Student Name</th>
                                <th>Supervisor Name</th>
                                <th>Date Uploaded</th>
                                <th>Assessment</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($certificates)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4">No certificates uploaded yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($certificates as $cert): ?>
                                    <tr>
                                          <td><?= htmlspecialchars($cert['student_id']) ?></td>                                      
                                        <td><?= htmlspecialchars($cert['student_name']) ?></td>
                                        <td><?= htmlspecialchars($cert['supervisor_name']) ?></td>
                                        <td>
                                            <?= $cert['dateUploaded'] ? date('M d, Y', strtotime($cert['dateUploaded'])) : '<em class="text-muted">Not uploaded</em>' ?>
                                        </td>
                                        <td>
                                            <?php if ($cert['image']): ?>
                                                <a href="../uploads/certificates/<?= htmlspecialchars($cert['image']) ?>" 
                                                   target="_blank" class="btn btn-sm btn-outline-info">View</a>
                                            <?php else: ?>
                                                <span class="text-muted">No file</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?= $cert['status'] === 'Approved' ? 'bg-success' : ($cert['status'] === 'Rejected' ? 'bg-danger' : 'bg-warning text-dark') ?>">
                                                <?= htmlspecialchars($cert['status']) ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#statusModal"
                                                    data-cert-id="<?= $cert['cert_id'] ?>"
                                                    data-current-status="<?= htmlspecialchars($cert['status']) ?>"
                                                    data-student-name="<?= htmlspecialchars($cert['student_name']) ?>">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
    

    <!-- Status Change Modal -->
    <div class="modal fade" id="statusModal" tabindex="-1" aria-labelledby="statusModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="statusModalLabel">Update Certificate Status</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Change status for: <strong id="modalStudentName"></strong></p>
                        <input type="hidden" name="update_cert_id" id="modalCertId">
                        
                        <label for="statusSelect" class="form-label">New Status</label>
                        <select class="form-select" name="new_status" id="statusSelect" required>
                            <option value="Not Yet">Not Yet</option>
                            <option value="Approved">Approved</option>
                            <option value="Rejected">Rejected</option>
                        </select>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Populate Modal Data -->
    <script>
        const statusModal = document.getElementById('statusModal');
        statusModal.addEventListener('show.bs.modal', event => {
            const button = event.relatedTarget;
            const certId = button.getAttribute('data-cert-id');
            const currentStatus = button.getAttribute('data-current-status');
            const studentName = button.getAttribute('data-student-name');

            document.getElementById('modalCertId').value = certId;
            document.getElementById('modalStudentName').textContent = studentName;
            document.getElementById('statusSelect').value = currentStatus;
        });

 
    // Live search functionality
    document.getElementById('searchInput').addEventListener('keyup', function() {
        let filter = this.value.toLowerCase();
        let table = document.getElementById('studentsTable');
        let tr = table.getElementsByTagName('tr');

        // Loop through all table rows (skip header row)
        for (let i = 1; i < tr.length; i++) {
            let row = tr[i];
            let found = false;
            let td = row.getElementsByTagName('td');

            // Search in relevant columns: Student Name, Supervisor Name, Status
            for (let j = 0; j <= 5; j++) { // columns 1=Student, 2=Supervisor, 5=Status
                if (td[j]) {
                    let txtValue = td[j].textContent || td[j].innerText;
                    if (txtValue.toLowerCase().indexOf(filter) > -1) {
                        found = true;
                        break;
                    }
                }
            }

            // Show/hide row
            row.style.display = found ? '' : 'none';
        }
    });

    </script>

    <?php if ($show_swal): ?>
    <script>
        Swal.fire({
            icon: '<?= $swal_icon ?>',
            title: '<?= addslashes($swal_title) ?>',
            html: '<?= addslashes($swal_text) ?>',
            timer: <?= $swal_icon === 'success' ? '4000' : '6000' ?>,
            showConfirmButton: <?= $swal_icon === 'success' ? 'false' : 'true' ?>
        }).then(() => {
            if (history.length > 1) {
                history.back();
            } else {
                location.reload(); // fallback: refresh current page
            }
        });
    </script>
    <?php endif; ?>
</body>
</html>