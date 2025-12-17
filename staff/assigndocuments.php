<?php
include "../db.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

$msg = "";

// GET CURRENT ONGOING BATCH
$ongoingBatchQuery = $conn->query("SELECT batch_id, batch_year FROM batch WHERE status = 'Ongoing' LIMIT 1");
if ($ongoingBatchQuery->num_rows == 0) {
    die("No ongoing batch found. Please set a batch as 'Ongoing' in the system.");
}
$ongoingBatch = $ongoingBatchQuery->fetch_assoc();
$ongoing_batch_id   = $ongoingBatch['batch_id'];
$ongoing_batch_year = $ongoingBatch['batch_year'];

// POST ACTIONS
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    if (isset($_POST["addDoc"])) {
        $name     = trim($_POST["docName"]);
        $type     = trim($_POST["docType"]);
        $deadline = $_POST["deadline"];

        $conn->begin_transaction();

        try {
            // 1. Insert into docs
            $stmt = $conn->prepare("INSERT INTO docs (documentName, docsType, deadline, batch, batch_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssi", $name, $type, $deadline, $ongoing_batch_year, $ongoing_batch_id);
            $stmt->execute();
            $doc_id = $conn->insert_id;
            $stmt->close();

            // 2. Get ALL students in the ongoing batch (no status check)
            $studentQuery = $conn->prepare("SELECT student_id, firstname, lastname, email FROM student WHERE batch_id = ?");
            $studentQuery->bind_param("i", $ongoing_batch_id);
            $studentQuery->execute();
            $students = $studentQuery->get_result();

            // Prepare assignment statement
            $assignStmt = $conn->prepare("INSERT IGNORE INTO assigned_docs (doc_id, student_id, file_path, status) VALUES (?, ?, '', 'Assigned')");

            // Email setup
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = 'smtp.hostinger.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'no-reply@smartdocumentor.site';
            $mail->Password   = 'SmartDocumentor_080704';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor');
            $mail->isHTML(true);
            $mail->Subject = "New Document Assigned — {$name}";

            $emailBody = "
            <html>
            <body style='font-family: Arial; background:#f8f8f8; padding:20px;'>
              <div style='background:#fff; border-radius:10px; padding:25px; max-width:600px; margin:auto; box-shadow:0 3px 10px rgba(0,0,0,0.1);'>
                <div style='text-align:center;'>
                  <img src='https://smartdocumentor.site/assets/maroonlogo.png' style='height:60px; margin-bottom:10px;'>
                  <h2 style='color:#820000;'>New Document Assigned</h2>
                </div>
                <p>Dear <strong>{NAME}</strong>, a new document has been assigned to your batch.</p>
                <table cellpadding='6' style='width:100%; border:1px solid #eee; border-radius:8px; margin:15px 0;'>
                  <tr><td><b>Document:</b></td><td>{$name}</td></tr>
                  <tr><td><b>Type:</b></td><td>{$type}</td></tr>
                
                  <tr><td><b>Deadline:</b></td><td>" . date("F j, Y", strtotime($deadline)) . "</td></tr>
                </table>
                <p style='margin-top:20px;'>Please log in to submit the required document before the deadline.</p>
                <div style='text-align:center; margin-top:25px;'>
                  <a href='https://smartdocumentor.site/student/login.php' style='background:#820000; color:#fff; padding:12px 30px; border-radius:6px; text-decoration:none; font-weight:bold;'>SmartDocumentor</a>
                </div>
                <p style='font-size:13px; color:#777; text-align:center; margin-top:30px;'>© " . date('Y') . " SmartDocumentor — CTU Daanbantayan Campus</p>
              </div>
            </body>
            </html>";

            while ($student = $students->fetch_assoc()) {
                $student_id = $student['student_id'];

                // Assign document
                $assignStmt->bind_param("ii", $doc_id, $student_id);
                $assignStmt->execute();

                // Send email
                $personalBody = str_replace("{NAME}", $student['firstname'], $emailBody);
                $mail->addAddress($student['email']);
                $mail->Body = $personalBody;
                $mail->AltBody = "New document assigned: {$name} | Deadline: " . date("F j, Y", strtotime($deadline));

                try {
                    $mail->send();
                } catch (Exception $e) {
                    error_log("Email failed to {$student['email']}: " . $mail->ErrorInfo);
                }
                $mail->clearAddresses();
            }

            $assignStmt->close();
            $studentQuery->close();
            $conn->commit();

            $msg = "added";

            echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
            <script>
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: 'Document assigned to ALL students in Batch {$ongoing_batch_year}!',
                    showConfirmButton: false
                }).then(() => location.href='');
            </script>";
            exit();

            

        } catch (Exception $e) {
            $conn->rollback();
            echo "<script>Swal.fire('Error', 
            'Failed to assign document.', 'error');</script>";
        }
    }

    // Edit Deadline
    if (isset($_POST["editDoc"])) {
        $id = $_POST["editId"];
        $deadline = $_POST["editDeadline"];
        $stmt = $conn->prepare("UPDATE docs SET deadline = ? WHERE doc_id = ?");
        $stmt->bind_param("si", $deadline, $id);
        $stmt->execute();
        $stmt->close();
        $msg = "updated";
    }
}

// Fetch documents
$docs = $conn->query("SELECT * FROM docs WHERE batch_id = $ongoing_batch_id ORDER BY doc_id DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SmartDocumentor - Assign Documents</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="bg-light">

<div class="container py-4">
    <h3>Assign Documents <small class="text-muted">— Current Batch: <strong class="text-danger"><?= htmlspecialchars($ongoing_batch_year) ?></strong></small></h3>
    <hr>

    <div class="text-end mb-3">
        <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#assignDocs">
            <i class="fas fa-plus"></i> Assign New Document
        </button>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered small align-middle table-sm align-middle">
            <thead style="background-color:#820000;" class="text-white">
                <tr>
                    <th>Document Name</th>
                    <th>Date Assigned</th>
                    <th>Deadline</th>
                    <th>Days Remaining</th>
                    <th>Type</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($docs->num_rows > 0): ?>
                    <?php while ($row = $docs->fetch_assoc()): 
                        $daysLeft = floor((strtotime($row["deadline"]) - time()) / 86400);
                        $daysText = $daysLeft > 0 ? "$daysLeft days" : ($daysLeft == 0 ? "Today" : "Overdue");
                        $badge = $daysLeft <= 3 ? "bg-danger" : ($daysLeft <= 7 ? "bg-warning" : "bg-success");
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($row["documentName"]) ?></td>
                        <td><?= date("M j, Y", strtotime($row["date_assigned"] ?? "now")) ?></td>
                        <td><?= date("M j, Y", strtotime($row["deadline"])) ?></td>
                        <td><span class="badge <?= $badge ?>"><?= $daysText ?></span></td>
                        <td><?= htmlspecialchars($row["docsType"]) ?></td>
                        <td class="text-center">
                            <i class="fa-solid fa-pen-to-square text-primary" style="cursor:pointer" 
                               data-bs-toggle="modal" data-bs-target="#editDocs<?= $row['doc_id'] ?>"></i>
                        </td>
                    </tr>

                    <div class="modal fade" id="editDocs<?= $row['doc_id'] ?>">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <form method="post">
                                    <input type="hidden" name="editId" value="<?= $row['doc_id'] ?>">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit Deadline</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <label>New Deadline</label>
                                        <input type="date" name="editDeadline" class="form-control" value="<?= $row['deadline'] ?>" required>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                                        <button type="submit" name="editDoc" class="btn btn-primary btn-sm">Save</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No documents assigned yet for this batch.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Assign Modal -->
<div class="modal fade" id="assignDocs">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5 class="modal-title">Assign New Document</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        This document will be assigned to <strong>ALL students</strong> in the current ongoing batch: 
                        <strong><?= htmlspecialchars($ongoing_batch_year) ?></strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Document Name</label>
                        <input type="text" name="docName" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Document Type</label>
                        <select name="docType" class="form-select">
                            <option>Requirements</option>
                            <option>Others</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Deadline</label>
                        <input type="date" name="deadline" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="addDoc" class="btn btn-primary btn-sm">Assign Document</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
<?php if ($msg == "added"): ?>
    Swal.fire("Success!", "Document assigned to all students in Batch <?= $ongoing_batch_year ?>!", "success");
<?php elseif ($msg == "updated"): ?>
    Swal.fire("Updated!", "Deadline updated successfully.", "success");
<?php endif; ?>
</script>
</body>
</html>