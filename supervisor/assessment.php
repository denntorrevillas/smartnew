<?php

include '../db.php';

if (!isset($_SESSION['supervisor_id'])) {
    header("Location: login.php");
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];
$upload_dir = "../uploads/certificates/";
$message = "";

// Create upload directory if not exists
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// Handle PDF Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_certificate'])) {
    $student_id = (int)$_POST['student_id'];
    $file = $_FILES['certificate'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $message = "Upload error. Please try again.";
    } elseif ($file['size'] > 5 * 1024 * 1024) {
        $message = "File too large. Max 5MB.";
    } elseif (pathinfo($file['name'], PATHINFO_EXTENSION) !== 'pdf') {
        $message = "Only PDF files allowed.";
    } else {
        $fileName = $student_id . "_" . time() . ".pdf";
        $target_file = $upload_dir . $fileName;

        if (move_uploaded_file($file['tmp_name'], $target_file)) {
            $stmt = $conn->prepare("
                INSERT INTO certificates (student_id, supervisor_id, image, dateUploaded, status) 
                VALUES (?, ?, ?, NOW(), 'pending')
                ON DUPLICATE KEY UPDATE 
                    image = VALUES(image), 
                    dateUploaded = NOW(), 
                    status = 'pending'
            ");
            $stmt->bind_param("iis", $student_id, $supervisor_id, $fileName);
            $stmt->execute();
            $stmt->close();
            echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Certificate Uploaded",
                     
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 

        } else {
           echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Failed Uploading file",
                    
                      icon: "error"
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

// Fetch students assigned via company_supervisor + their certificate
$sql = "
    SELECT DISTINCT
        s.student_id, s.firstname, s.middlename, s.lastname, s.extension_name,
        s.section, s.profile_picture,
        c.image AS cert_image, c.dateUploaded, c.status AS cert_status
    FROM student s
    JOIN company_supervisor cs ON s.student_id = cs.student_id
    LEFT JOIN certificates c ON s.student_id = c.student_id
    WHERE cs.supervisor_id = ? AND cs.status = 'Approved'
    ORDER BY s.lastname, s.firstname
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
    <title>Certificate Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
       
        .profile-img {
            width: 90px; height: 90px; object-fit: cover;
        }
        .cert-badge {
            position: absolute; top: 10px; right: 10px; z-index: 10;
            font-size: 0.6rem;
        }
    
      
    </style>
</head>
<body>

<div>
    <h4>
        Assessment Management
    </h4>

    <hr>

    
    <a href="../assets/format.docx" download>
    <button type="button" class="btn btn-primary btn-sm mb-2">
         Download Assessment Format
    </button>
</a>

    <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-info alert-dismissible fade show text-center">
            <?= htmlspecialchars($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($result->num_rows === 0): ?>
        <div class="text-center py-5">
            <div class="alert alert-light border rounded shadow-sm">
                <i class="fas fa-info-circle fa-2x text-muted mb-3"></i>
                <h5>No students assigned yet</h5>
                <p class="text-muted">Students will appear here once approved by the Chairman.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 row-cols-xl-4 g-4">
            <?php while ($s = $result->fetch_assoc()): 
                $name = trim($s['firstname'] . ' ' . ($s['middlename'] ? $s['middlename'][0].'. ' : '') . $s['lastname'] . ' ' . $s['extension_name']);
                $pic = $s['profile_picture'] ?: 'default.png';
            ?>
                <div class="col">
                    <div class="card h-100 shadow-sm position-relative">
                        <?php if ($s['cert_image']): ?>
                            <span class="badge <?= $s['cert_status'] === 'pending' ? 'bg-warning text-dark' : 'bg-success' ?> cert-badge">
                                <?= ucfirst($s['cert_status']) ?>
                            </span>
                        <?php endif; ?>

                        <div class="card-body text-center pt-5">
                            <img src="../uploads/profile/<?= htmlspecialchars($pic) ?>" 
                                 class="rounded-circle profile-img mb-3 shadow-sm border border-1" alt="Profile">
                            <h6 class="card-title fw-bold"><?= htmlspecialchars($name) ?></h6>
                            <p class="text-muted small">Section <?= htmlspecialchars($s['section']) ?></p>

                            <?php if ($s['cert_image']): ?>
                                <a href="../uploads/certificates/<?= htmlspecialchars($s['cert_image']) ?>" 
                                   target="_blank" class="btn btn-primary btn-sm w-100">
                                    View Assessment
                                </a>
                            <?php else: ?>
                                <button class="btn btn-outline-primary btn-sm w-100" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#uploadModal<?= $s['student_id'] ?>">
                                    Upload Assessment
                                </button>
                            <?php endif; ?>
                        </div>

                        <div class="card-footer text-center small text-muted">
                            Uploaded: 
                            <?= $s['dateUploaded'] ? date('M j, Y', strtotime($s['dateUploaded'])) : 'Not yet' ?>
                        </div>
                    </div>
                </div>

                <!-- Upload Modal -->
                <div class="modal fade" id="uploadModal<?= $s['student_id'] ?>" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <form method="POST" enctype="multipart/form-data" class="modal-content">
                            <div class="modal-header bg-danger text-white">
                                <h5 class="modal-title">Upload Certificate</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="text-center mb-3">
                                    <img src="../uploads/profile/<?= htmlspecialchars($pic) ?>" 
                                         class="rounded-circle" width="80" height="80" alt="">
                                    <p class="mt-2 fw-bold"><?= htmlspecialchars($name) ?></p>
                                </div>
                                <input type="hidden" name="student_id" value="<?= $s['student_id'] ?>">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">PDF Certificate</label>
                                    <input type="file" name="certificate" class="form-control" accept=".pdf" required>
                                    <div class="form-text">Max 5MB • PDF only</div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="upload_certificate" class="btn btn-danger">
                                    Upload PDF
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
$stmt->close();
$conn->close();
?>