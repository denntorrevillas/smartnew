<?php

include '../db.php';

// Example: student logs in and session is set
// $_SESSION['student_id'] = 1; // For testing only

if (!isset($_SESSION['student_id'])) {
    die("Access denied. Please login.");
}

$student_id = $_SESSION['student_id'];

// Handle file upload
if (isset($_POST['upload']) && isset($_FILES['file'])) {

    $assigned_id = $_POST['assigned_id'];
    $maxSize = 5 * 1024 * 1024; // 5MB in bytes

    // Get current status of the assigned document
    $stmtCheck = $conn->prepare("SELECT status FROM assigned_docs WHERE assigned_id = ? AND student_id = ?");
    $stmtCheck->bind_param("ii", $assigned_id, $student_id);
    $stmtCheck->execute();
    $result = $stmtCheck->get_result();
    $row = $result->fetch_assoc();
    $stmtCheck->close();

    if (!$row) {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>
              Swal.fire({title:"Invalid Document!", text:"Document not found.", icon:"error"})
              .then(()=>window.location.href="");
              </script>';
        exit();
    }

    $currentStatus = $row['status'];

    // Allow upload only if status is Resubmit or Assigned
    if ($currentStatus !== 'Resubmit' && $currentStatus !== 'Assigned' && $currentStatus !== 'Rejected') {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>
              Swal.fire({title:"Cannot Reupload!", text:"You can only upload if status is Resubmit, Assigned, Re4jected.", icon:"warning"})
              .then(()=>window.location.href="");
              </script>';
        exit();
    }

    // Check file size
    if ($_FILES['file']['size'] > $maxSize) {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>
              Swal.fire({title:"File is too large!", text:"More than 5MB", icon:"error"})
              .then(()=>window.location.href="");
              </script>';
        exit(); 
    }

    // Check file type (PDF only)
    $allowedMime = 'application/pdf';
    $fileMime = mime_content_type($_FILES['file']['tmp_name']);
    $fileExt = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));

    if ($fileMime !== $allowedMime || $fileExt !== 'pdf') {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>
              Swal.fire({title:"Invalid file type!", text:"Only PDF files are allowed", icon:"error"})
              .then(()=>window.location.href="");
              </script>';
        exit();
    }

    // Upload file
    $targetDir = "../uploads/";
    if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);

    $fileName = time() . "_" . basename($_FILES['file']['name']);
    $targetFilePath = $targetDir . $fileName;

    if (move_uploaded_file($_FILES['file']['tmp_name'], $targetFilePath)) {
        $sql = "UPDATE assigned_docs 
                SET file_path = ?, 
                    status = 'Submitted', 
                    date_submitted = CURDATE() 
                WHERE assigned_id = ? AND student_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sii", $fileName, $assigned_id, $student_id);
        $stmt->execute();

        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>
              Swal.fire({title:"Document Uploaded!", text:"Waiting for Review and Approval", icon:"success"})
              .then(()=>window.location.href="");
              </script>';
        exit();
    } else {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>
              Swal.fire({title:"Upload Failed!", text:"There was an error uploading the file.", icon:"error"});
              </script>';
    }
}



// ✅ FIXED QUERY (added missing comma + corrected date_assigned source)
$sql = "SELECT ad.assigned_id, ad.status, ad.staff_feedback, ad.chairman_feedback,
               ad.date_submitted, ad.date_reviewed, ad.date_approved, 
               ad.file_path,
               d.documentName, d.docsType, d.deadline, d.date_assigned,
               CONCAT(f1.firstname, ' ', f1.lastname) AS staff_name,
               CONCAT(f2.firstname, ' ', f2.lastname) AS chairman_name,
               DATEDIFF(d.deadline, CURDATE()) AS days_remaining
        FROM assigned_docs ad
        JOIN docs d ON ad.doc_id = d.doc_id
        LEFT JOIN faculty f1 ON ad.staff_id = f1.faculty_id   -- staff reviewer
        LEFT JOIN faculty f2 ON ad.chairman_id = f2.faculty_id -- chairman approver
        WHERE ad.student_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

$stmt = $conn->prepare("SELECT status FROM student WHERE student_id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$stmt->bind_result($status);
$stmt->fetch();
$stmt->close();

// Restrict access if status is not 'Ongoing'
if ($status !== 'Ongoing') {
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Access Denied',
            text: 'Update your Account Information first in the Settings.',
            confirmButtonText: 'OK'
        }).then(() => {
            window.location.href = '?page=settings';
        });
    </script>
    ";
    exit();
}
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
</head>
<body class="bg-light">

<h3>Submit Documents</h3>
<hr>

<div class="row g-3">
    <?php while ($row = $result->fetch_assoc()): ?>
        <div class="col-md-6 border-1  bg-white" data-bs-toggle="modal"
             data-bs-target="#docs<?= $row['assigned_id'] ?>">
             
           <div class="card  overflow-hidden  card-clickable" data-status="<?= htmlspecialchars($row['status']) ?>" style="background:#fdfdfd;">
    <div class="card-header bg-gradient bg-primary text-white border-0" 
        >
        <h5 class="mb-0 fw-semibold"><?= htmlspecialchars($row['documentName']) ?></h5>
    </div>

    <div class="card-body p-3">
        <div class="d-flex justify-content-between">
            <div>
                <p class="mb-1 text-secondary small">
                    <i class="bi bi-calendar-event"></i> Date Assigned:
                    <span class="fw-medium"><?= $row['date_assigned'] ?></span>
                </p>

                <p class="mb-1 text-secondary small">
                    <i class="bi bi-hourglass-split"></i> Deadline:
                    <span class="fw-medium"><?= $row['deadline'] ?></span>
                </p>

                <p class="mb-1 text-secondary small">
                    <i class="bi bi-clock-history"></i> Days Remaining:
                    <span class="fw-medium"><?= $row['days_remaining'] ?></span>
                </p>
            </div>

            <div class="text-end">
           <span class="status-badge badge px-3 py-2 rounded-pill 
    <?= ($row['status']=='Submitted') ? 'bg-warning' :
       (($row['status']=='Reviewed') ? 'bg-success' :
       (($row['status']=='Approved'||$row['status']=='Reviewed') ? 'bg-primary' :
       (($row['status']=='Assigned'||$row['status']=='Rejected') ? 'bg-danger' : 'bg-secondary'))) ?>">
    <?= htmlspecialchars($row['status']) ?>
</span>

            </div>
        </div>
    </div>
</div>

        </div>

        <!-- Modal -->
        <div class="modal fade" id="docs<?= $row['assigned_id'] ?>" tabindex="-1"
             aria-hidden="true">
            <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered modal-md">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Upload - <?= htmlspecialchars($row['documentName']) ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="assigned_id" value="<?= $row['assigned_id'] ?>">
                            <div class="mb-2">
                                <label class="form-label mb-0">Attach File:</label>
                                <input id="file" type="file" name="file" class="form-control form-control-sm" accept=".pdf" required>
                            </div>

                            <div class="text-end">
                                <?php if ($row['file_path']): ?>
                                    <p class="mt-2 mb-0">
                                        <a class="btn btn-sm btn-warning" href="../uploads/<?= htmlspecialchars($row['file_path']) ?>" target="_blank">
                                           View File
                                        </a>
                                    </p>
                                <?php endif; ?>

                            </div>
                            <div class="mb-2">
                                <label class="form-label mb-0">Staff Feedback</label>
                                <textarea class="form-control" readonly><?= htmlspecialchars($row['staff_feedback']) ?></textarea>
                               <p class="mt-0 mb-0 text-muted">
                               <i>Reviewed by:</i> <?= !empty($row['staff_name']) ? htmlspecialchars($row['staff_name']) : 'N/A' ?>
                                </p>

                            </div>
                            <div class="mb-2">
                                <label class="form-label mb-0">Chairman Feedback</label>
                                <textarea class="form-control" readonly><?= htmlspecialchars($row['chairman_feedback']) ?></textarea>
                                <p class="mt-0 mb-0 text-muted">
                                <i>Approved by:</i> <?= !empty($row['staff_name']) ? htmlspecialchars($row['chairman_name']) : 'N/A' ?>

                                </p>

                            </div>

                           <p class="mb-0 small text-muted">Date Assigned: 
                                <?= (!empty($row['date_assigned']) && $row['date_assigned'] != "0000-00-00") 
                                    ? date("F d, Y", strtotime($row['date_assigned'])) 
                                    : "—" ?>
                            </p>

                            <p class="mb-0 small text-muted">Date Submitted: 
                                <?= (!empty($row['date_submitted']) && $row['date_submitted'] != "0000-00-00") 
                                    ? date("F d, Y", strtotime($row['date_submitted'])) 
                                    : "—" ?>
                            </p>

                            <p class="mb-0 small text-muted">Date Reviewed: 
                                <?= (!empty($row['date_reviewed']) && $row['date_reviewed'] != "0000-00-00") 
                                    ? date("F d, Y", strtotime($row['date_reviewed'])) 
                                    : "—" ?>
                            </p>

                            <p class="mb-0 small text-muted">Date Approved: 
                                <?= (!empty($row['date_approved']) && $row['date_approved'] != "0000-00-00") 
                                    ? date("F d, Y", strtotime($row['date_approved'])) 
                                    : "—" ?>
                            </p>

                           

                           

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                                <button type="submit" name="upload" class="submit-btn btn btn-primary btn-sm">Upload</button>

                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endwhile; ?>
</div>
<script>
    document.addEventListener("DOMContentLoaded", function() {
    document.querySelectorAll(".status-text b").forEach(function(el) {
        let status = el.textContent.trim();

        switch (status) {
            case "Assigned":
                el.style.color = "red";
                break;
            case "Submitted":
                el.style.color = "blue";
                break;
            case "Reviewed":
                el.style.color = "orange";
                break;
            case "Approved":
                el.style.color = "green";
                break;
            default:
                el.style.color = "black";
        }
    });
});


document.addEventListener("DOMContentLoaded", function() {
    const status = document.getElementById("status").textContent.trim();
    const submitBtn = document.getElementById("submit");

    if (status === "Approved") {
        submitBtn.disabled = true; // disables the button
        submitBtn.classList.add("btn-secondary"); // optional: change style to indicate disabled
    }
});

const modal = document.getElementById('uploadModal'); // your modal ID
const submitBtn = modal.querySelector('.submit-btn');

document.querySelectorAll('.card-clickable').forEach(card => {
    card.addEventListener('click', () => {
        const status = card.dataset.status; // get status from data attribute
        
        // Show/hide the button based on status
        if (status !== 'Resubmit' && status !== 'Assigned') {
            submitBtn.style.display = 'none';
        } else {
            submitBtn.style.display = 'inline-block';
        }

        // Open the modal
        const bsModal = new bootstrap.Modal(modal);
        bsModal.show();
    });
});

</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
