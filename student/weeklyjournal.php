<?php

include '../db.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['student_id'];

// Verify student exists and get status
$stmt = $conn->prepare("SELECT status FROM student WHERE student_id = ? LIMIT 1");
$stmt->bind_param("s", $student_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    session_destroy();
    header("Location: login.php");
    exit();
}
$student = $result->fetch_assoc();
$stmt->close();

// Block if account not Ongoing
if ($student['status'] !== 'Ongoing') {
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Access Restricted',
            text: 'Please update your account information in Settings first.',
            confirmButtonText: 'Go to Settings',
            allowOutsideClick: false
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = '?page=settings';
            }
        });
    </script>";
    exit();
}

// Get next week number
$week_query = $conn->prepare("SELECT COALESCE(MAX(weekNo), 0) + 1 AS nextWeek FROM weeklyjournal WHERE student_id = ?");
$week_query->bind_param("s", $student_id);
$week_query->execute();
$week_result = $week_query->get_result();
$nextWeek = $week_result->fetch_assoc()['nextWeek'];
$week_query->close();

// Success/Error flag
$alert_type = '';
$alert_message = '';

// ADD JOURNAL
if (isset($_POST['add_journal'])) {
    $journal = trim($_POST['journal']);
    $dateStarted = $_POST['dateStarted'];
    $dateEnded = $_POST['dateEnded'];
    $image = null;

    // Validate required fields
    if (empty($journal) || empty($dateStarted) || empty($dateEnded)) {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({
            title: "All fields are required!",
            icon: "error"
        }).then(() => { window.location.href=""; });
        </script>';
        exit();
    }

    // Validate date order
    if (strtotime($dateEnded) < strtotime($dateStarted)) {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({
            title: "End date cannot be earlier than start date!",
            icon: "error"
        }).then(() => { window.location.href=""; });
        </script>';
        exit();
    }

    // Validate date range ≤ 7 days
    $diffDays = (strtotime($dateEnded) - strtotime($dateStarted)) / (60 * 60 * 24) + 1;
    if ($diffDays > 7) {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({
            title: "Date range cannot exceed 7 days!",
            icon: "error"
        }).then(() => { window.location.href=""; });
        </script>';
        exit();
    }

    // Determine next week number (last week + 1)
    $stmt = $conn->prepare("SELECT MAX(weekNo) AS lastWeek FROM weeklyjournal WHERE student_id = ?");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $lastWeek = $res['lastWeek'] ?? 0;
    $nextWeek = $lastWeek + 1;

    // Handle image upload (optional)
    if (!empty($_FILES['journalImage']['name'])) {
        $file = $_FILES['journalImage'];
        $allowed = ['jpg', 'jpeg'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($file['error'] !== 0) {
            echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({ title: "File upload error!", icon: "error" })
            .then(() => { window.location.href=""; });
            </script>';
            exit();
        }

        if ($file['size'] > 5 * 1024 * 1024) {
            echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({ title: "Image must be less than 5MB!", icon: "error" })
            .then(() => { window.location.href=""; });
            </script>';
            exit();
        }

        if (!in_array($ext, $allowed)) {
            echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({ title: "Only JPG and JPEG images are allowed!", icon: "error" })
            .then(() => { window.location.href=""; });
            </script>';
            exit();
        }

        // Save file
        $folder = "../uploads/journals/";
        if (!is_dir($folder)) mkdir($folder, 0777, true);

        $filename = $student_id . "_week" . $nextWeek . "_" . time() . "." . $ext;
        $target = $folder . $filename;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({ title: "Failed to upload image!", icon: "error" })
            .then(() => { window.location.href=""; });
            </script>';
            exit();
        }

        $image = $filename;
    }

    // Insert new journal
    $stmt = $conn->prepare("INSERT INTO weeklyjournal (student_id, weekNo, journal, dateStarted, dateEnded, image) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iissss", $student_id, $nextWeek, $journal, $dateStarted, $dateEnded, $image);

    if ($stmt->execute()) {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({ title: "Journal Added!", icon: "success" })
        .then(() => { window.location.href=""; });
        </script>';
        exit();
    } else {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({ title: "Error adding journal!", icon: "error" })
        .then(() => { window.location.href=""; });
        </script>';
        exit();
    }
}

// EDIT JOURNAL (text only)
if (isset($_POST['edit_journal'])) {
    $journal_id = (int)$_POST['journal_id'];
    $journal = trim($_POST['journal']);

    if (empty($journal)) {
        $alert_type = 'error';
        $alert_message = 'Journal content is required.';
    } else {
        $stmt = $conn->prepare("UPDATE weeklyjournal SET journal = ? WHERE journal_id = ? AND student_id = ?");
        $stmt->bind_param("sis", $journal, $journal_id, $student_id);
        $success = $stmt->execute();
        $stmt->close();

        echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Student Account Created",
                      text: " Journal Updated!",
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
$stmt = $conn->prepare("
    SELECT status 
    FROM company_supervisor 
    WHERE student_id = ? 
    ORDER BY date_requested DESC 
    LIMIT 1
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // No request submitted yet
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Access Denied!',
            html: '<strong>You have not submitted your OJT Company & Supervisor request yet.</strong><br><br>Please complete it first in OJT Management.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false,
            allowEscapeKey: false
        }).then(() => {
            window.location.href = '?page=ojtmanagement';
        });
    </script>
    ";
    exit();
}

$row = $result->fetch_assoc();
$status = strtoupper($row['status']);

if ($status === 'PENDING') {
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'warning',
            title: 'Access Denied!',
            html: '<strong>Your OJT request is still PENDING approval.</strong><br><br>Please wait for the Chairman to approve it.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false,
            allowEscapeKey: false
        }).then(() => {
            window.location.href = '?page=ojtmanagement';
        });
    </script>
    ";
    exit();
}

if ($status === 'REJECTED') {
    echo "
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({
            icon: 'error',
            title: 'Access Denied!',
            html: '<strong>Your OJT request was REJECTED.</strong><br><br>Please submit a new company & supervisor request.',
            confirmButtonText: 'Go to OJT Management',
            allowOutsideClick: false,
            allowEscapeKey: false
        }).then(() => {
            window.location.href = '?page=ojtmanagement';
        });
    </script>
    ";
    exit();
}
// Fetch all journals
$journals = $conn->query("SELECT * FROM weeklyjournal WHERE student_id = '$student_id' ORDER BY weekNo ASC");


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Weekly Journal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .table th { background-color: #820000 !important; color: white; }
        .img-thumbnail { max-height: 80px; object-fit: cover; }
    </style>
</head>
<body class="bg-light">

<div>
    <h4>Weekly Journal</h4>
   <hr>

    <!-- SweetAlert Trigger -->
    <?php if ($alert_type): ?>
    <script>
        Swal.fire({
            icon: '<?= $alert_type ?>',
            title: '<?= $alert_type === "success" ? "Success!" : "Error!" ?>',
            text: '<?= addslashes($alert_message) ?>',
            timer: <?= $alert_type === "success" ? "3000" : "5000" ?>,
            showConfirmButton: <?= $alert_type === "error" ? "true" : "false" ?>
        });
    </script>
    <?php endif; ?>

     <div class="d-flex justify-content-between mt-3 mb-3">

     <!-- Add this button anywhere on your weekly journals page -->

        <button class="btn btn-info btn-sm" data-bs-toggle="modal" data-bs-target="#journalSummary">
            <i class="fas fa-eye"></i> View Summary
        </button>
        <button class="btn btn-danger btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#addJournal">
            <i class="fas fa-plus"></i> Add Week <?= $nextWeek ?>
        </button>
    </div>

    <div class="text-center mb-2">
    <a href="download_journals_pdf.php" target="_blank" class="btn btn-success btn-sm">
        <i class="fas fa-file-pdf"></i> Download All Weekly Journals (PDF)
    </a>
</div>

    <div class="table-responsive">
        <table class="table small fw-semibold  text-nowrap table-bordered table-sm align-middle">
            <thead>
                <tr>
                    <th>Week</th>
                    <th>Date Started</th>
                    <th>Date Ended</th>
                    <th>Days Rendered</th>
                    <th>Status</th>
                    <th width="100">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($journals && $journals->num_rows > 0): ?>
                    <?php while ($row = $journals->fetch_assoc()): ?>
                    <tr>
                        <td><strong>Week <?= $row['weekNo'] ?></strong></td>
                        <td><?= date("M j, Y", strtotime($row['dateStarted'])) ?></td>
                        <td><?= date("M j, Y", strtotime($row['dateEnded'])) ?></td>
                        <td><?= htmlspecialchars($row['days_rendered'] ?? 'N/A') ?></td>
                        <td><span class="badge bg-<?= $row['status'] === 'Approved' ? 'success' : ($row['status'] === 'Pending' ? 'warning' : 'secondary') ?>">
                            <?= $row['status'] ?? 'Pending' ?>
                        </span></td>
                        <td class="text-center">
                            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#edit<?= $row['journal_id'] ?>">
                                <i class="fas fa-edit"></i>
                            </button>
                        </td>
                    </tr>

                    <!-- Edit Modal -->
                    <div class="modal fade" id="edit<?= $row['journal_id'] ?>">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <form method="POST">
                                    <div class="modal-header bg-primary text-white">
                                        <h5>Edit Week <?= $row['weekNo'] ?> Journal</h5>
                                    </div>
                                    <div class="modal-body">
                                        <input type="hidden" name="journal_id" value="<?= $row['journal_id'] ?>">
                                        <?php if ($row['image']): ?>
                                            <img src="../uploads/journals/<?= $row['image'] ?>" class="img-fluid rounded mb-3" style="max-height:300px;">
                                        <?php endif; ?>
                                        <label class="form-label">Journal Entry</label>
                                        <textarea name="journal" class="form-control" rows="10" required><?= htmlspecialchars($row['journal']) ?></textarea>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                        <button type="submit" name="edit_journal" class="btn btn-success">Save Changes</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No journal entries yet. Click "Add Weekly Journal" to start.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

   
</div>

<!-- Add Journal Modal -->
<div class="modal fade" id="addJournal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header bg-danger text-white">
                    <h5>Add Journal – Week <?= $nextWeek ?></h5>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Journal Entry</label>
                        <textarea name="journal" class="form-control" rows="8" required placeholder="What did you accomplish this week?"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Date Started</label>
                            <input type="date" name="dateStarted" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Date Ended</label>
                            <input type="date" name="dateEnded" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label>Upload Proof (Max 5MB)</label>
                        <input type="file" name="journalImage" class="form-control" accept="image/*">
                        <small class="text-muted">JPG and JPEG is only allowed</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_journal" class="btn btn-danger">Save Journal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Journal Summary Modal -->
<div class="modal fade" id="journalSummary">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5>Full Journal Summary</h5>
            </div>
            <div class="modal-body">
                <?php
                $sum = $conn->query("SELECT * FROM weeklyjournal WHERE student_id = '$student_id' ORDER BY weekNo ASC");
                if ($sum && $sum->num_rows > 0):
                    while ($j = $sum->fetch_assoc()):
                ?>
                <div class="border-start border-danger border-4 ps-3 mb-4">
                    <h6 class="fw-bold text-danger">Week <?= $j['weekNo'] ?> 
                        <small class="text-muted">(<?= date("M j", strtotime($j['dateStarted'])) ?> – <?= date("M j, Y", strtotime($j['dateEnded'])) ?>)</small>
                    </h6>
                    <p class="mb-2"><?= nl2br(htmlspecialchars($j['journal'])) ?></p>
                    <?php if ($j['image']): ?>
                        <img src="../uploads/journals/<?= $j['image'] ?>" class="img-fluid rounded shadow-sm" style="max-height:400px;">
                    <?php endif; ?>
                </div>
                <hr>
                <?php endwhile; else: ?>
                    <p class="text-center text-muted">No journals submitted yet.</p>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>