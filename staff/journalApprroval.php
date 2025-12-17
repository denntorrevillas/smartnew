<?php

include '../db.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

date_default_timezone_set('Asia/Manila');

if (!isset($_SESSION['faculty_id'])) {
    header("Location: login.php");
    exit();
}

// ==================== APPROVE ALL PENDING JOURNALS ====================
if (isset($_POST['approve_all'])) {
    $student_id = (int)$_POST['student_id'];

    // Get student + batch info
    $q = $conn->query("
        SELECT s.firstname, s.lastname, s.email, 
               CONCAT(s.firstname, ' ', s.lastname) AS fullname,
               b.batch_year
        FROM student s
        JOIN batch b ON s.batch_id = b.batch_id
        WHERE s.student_id = $student_id AND b.status = 'Ongoing'
        LIMIT 1
    ");

    if ($q->num_rows == 0) {
        die("<script>alert('Student not found or batch not ongoing.'); history.back();</script>");
    }

    $student = $q->fetch_assoc();

    // Approve all pending journals
    $update = $conn->prepare("
        UPDATE weeklyjournal 
        SET status = 'Approved', 
            feedback = CONCAT('Approved by faculty on ', DATE_FORMAT(NOW(), '%M %d, %Y at %l:%i %p')),
            date_reviewed = NOW()
        WHERE student_id = ? AND status = 'Pending'
    ");
    $update->bind_param("i", $student_id);
    $update->execute();
    $approved_count = $update->affected_rows;
    $update->close();

    if ($approved_count > 0) {
        // === SEND BEAUTIFUL EMAIL (Your Exact Style) ===
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.hostinger.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'no-reply@smartdocumentor.site';
            $mail->Password   = 'SmartDocumentor_080704';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ];

            $mail->setFrom('no-reply@smartdocumentor.site', 'Smart Documentor');
            $mail->addAddress($student['email'], $student['fullname']);
            $mail->isHTML(true);
            $mail->Subject = "Weekly Journal(s) Approved - Batch {$student['batch_year']}";

            $mail->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 15px; background: #f9f9f9;'>
                    <div style='text-align: center; padding: 20px; background: #820000; color: white; border-radius: 12px 12px 0 0;'>
                        <h2>Smart Documentor</h2>
                    </div>
                    <div style='padding: 30px; text-align: center;'>
                        <i class='fas fa-check-circle' style='font-size: 70px; color: #28a745; margin-bottom: 20px;'></i>
                        <h3 style='color: #28a745;'>Congratulations, {$student['firstname']}!</h3>
                        <p style='font-size: 18px;'>Your <strong>$approved_count weekly journal(s)</strong> have been</p>
                        <div style='font-size: 36px; font-weight: bold; color: #28a745; margin: 30px 0; letter-spacing: 3px;'>
                            APPROVED
                        </div>
                        <p>Great job on your OJT progress!</p>
                        <div style='background: #f0f8ff; padding: 15px; border-radius: 10px; margin: 20px 0;'>
                            <p><strong>Batch:</strong> {$student['batch_year']}<br>
                               <strong>Approved on:</strong> " . date('F d, Y \a\t g:i A') . "</p>
                        </div>
                    </div>
                    <div style='text-align: center; padding: 20px; background: #f1f1f1; border-radius: 0 0 12px 12px; color: #666; font-size: 13px;'>
                        © 2025 Smart Documentor • OJT Monitoring System<br>
                        This is an automated message. Do not reply.
                    </div>
                </div>
            ";

            $mail->send();

            echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
                  <script>
                  Swal.fire({
                      icon: 'success',
                      title: 'Success!',
                      html: '<strong>$approved_count journal(s) approved!</strong><br>Email sent to <u>{$student['email']}</u>',
                      timer: 3500,
                      showConfirmButton: false
                  }).then(() =>history.back());
                  </script>";
        } catch (Exception $e) {
            echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
                  <script>
                  Swal.fire('Approved', 'Journals approved but email failed.<br><small>{$mail->ErrorInfo}</small>', 'warning')
                  .then(() =>history.back());
                  </script>";
        }
    } else {
        echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
              <script>Swal.fire('No Action', 'No pending journals found for this student.', 'info');
              history.back();   
              </script>";
    }
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly Journal Approval - Smart Documentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
     
    
        .badge-pending { background: #ffc107; color: black; }
        .btn-approve { background: #28a745; border: none; }
        .btn-approve:hover { background: #218838; }
    </style>
</head>
<body>


            <h4>Weekly Journal Approval</h4>


            <div class="table-responsive">
                <table class="table table-sm table-bordered small table-hover align-middle" >
                    <thead class="text-white" style="background-color: #820000;">
                        <tr >
                            <th>#</th>
                            <th>Student ID</th>
                            <th>Student Name</th>
                           
                            <th>Total Journals</th>
                            <th>Pending</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $sql = "
                            SELECT 
                                s.student_id,
                                CONCAT(s.firstname, ' ', COALESCE(s.middlename,''), ' ', s.lastname) AS fullname,
                                b.batch_year,
                                COUNT(w.journal_id) AS total_journals,
                                SUM(CASE WHEN w.status = 'Pending' THEN 1 ELSE 0 END) AS pending_count
                            FROM student s
                            JOIN batch b ON s.batch_id = b.batch_id
                            LEFT JOIN weeklyjournal w ON s.student_id = w.student_id
                            WHERE b.status = 'Ongoing'
                            GROUP BY s.student_id
                            HAVING total_journals > 0
                            ORDER BY pending_count DESC, fullname ASC
                        ";

                        $result = $conn->query($sql);
                        $no = 1;

                        if ($result->num_rows > 0):
                            while ($row = $result->fetch_assoc()):
                        ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong><?= $row['student_id'] ?></strong></td>
                            <td><?= htmlspecialchars($row['fullname']) ?></td>
                            <td><span class="badge bg-primary"><?= $row['total_journals'] ?></span></td>
                            <td>
                                <?php if ($row['pending_count'] > 0): ?>
                                    <span class="badge badge-pending"><?= $row['pending_count'] ?> Pending</span>
                                <?php else: ?>
                                    <span class="text-success"><i class="fas fa-check"></i> All Approved</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn <?= $row['pending_count'] > 0 ? 'btn-success' : 'btn-secondary' ?> btn-sm px-4 shadow-sm" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#modal<?= $row['student_id'] ?>">
                                    <i class="fas <?= $row['pending_count'] > 0 ? 'fa-check-circle' : 'fa-eye' ?>"></i>
                                    <?= $row['pending_count'] > 0 ? 'Approve All' : 'View' ?>
                                </button>
                            </td>
                        </tr>

                        <!-- Approval Confirmation Modal -->
                        <div class="modal fade" id="modal<?= $row['student_id'] ?>">
                            <div class="modal-dialog modal-dialog-centered">
                                <form method="POST">
                                    <input type="hidden" name="student_id" value="<?= $row['student_id'] ?>">
                                    <div class="modal-content border-0 shadow-lg">
                                        <div class="modal-header ">
                                            <h5 class="modal-title"> Confirm Approval</h5>
                                            <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body text-center py-3">
                                            <i class="fas fa-check-circle text-success fa-5x mb-4"></i>
                                            <h4>Approve all pending journals?</h4>
                                            <p class="mb-0><strong><?= htmlspecialchars($row['fullname']) ?></strong></p>
                                            <p class="text-muted"><?= $row['pending_count'] ?> journal(s) will be marked as <strong>Approved</strong></p>
                                        </div>
                                        <div class="modal-footer justify-content-center">
                                            <button type="button" class="btn-sm btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="approve_all" class="btn btn-sm btn-success px-5">
                                                Yes, Approve All
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                        <?php endwhile; else: ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="fas fa-inbox fa-3x mb-3"></i><br>
                                No weekly journals submitted yet in ongoing batches.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

  

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php $conn->close(); ?>