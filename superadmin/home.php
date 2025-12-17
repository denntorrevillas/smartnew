<?php
include '../db.php';
session_start();

// Assuming you store faculty_id in session after login
$faculty_id = $_SESSION['faculty_id'] ?? null;

$fullname = '';
if ($faculty_id) {
    $sql = "SELECT CONCAT(firstname, ' ', middlename, ' ', lastname) AS fullname 
            FROM admin 
            WHERE admin_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $faculty_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $fullname = $row['fullname'];
    }
    $stmt->close();
}

$pending = $conn->query("
    SELECT 
        SUM(CASE WHEN ad.status = 'Submitted' THEN 1 ELSE 0 END) AS submitted,
        SUM(CASE WHEN ad.status = 'Reviewed' THEN 1 ELSE 0 END) AS reviewed_pending_approval
    FROM assigned_docs ad
    JOIN student s ON ad.student_id = s.student_id
    JOIN batch b ON s.batch_id = b.batch_id
    WHERE b.status = 'Ongoing'
")->fetch_assoc();

$submitted_count   = $pending['submitted'] ?? 0;
$for_approval_count = $pending['reviewed_pending_approval'] ?? 0;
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
<body>

<?php include 'header.php'; ?>

<div class="content-div w-100 d-flex">
    <!-- Sidebar -->
    <div class="navigation vh-100 overflow-auto px-4">
        <div class="">
            <h4 class="mb-0">Super Admin</h4>
            <p class="text-muted"><?= htmlspecialchars($fullname) ?></p>
        </div>
        <hr>
       <div class="links">
    <div class="nav-link mb-3">
        <i class="fa-solid fa-square-poll-horizontal"></i>
        <a href="?page=security">Security Threat</a>
    </div>

    <div class="nav-link mb-3">
        <i class="fa-solid fa-user-gear"></i>
        <a href="?page=students">Students</a>
    </div>

    <div class="nav-link mb-3">
        <i class="fa-solid fa-user-gear"></i>
        <a href="?page=faculties">Faculties</a>
    </div>

    <div class="nav-link mb-3">
        <i class="fa-solid fa-user-gear"></i>
        <a href="?page=companies">Companies</a>
    </div>

    <div class="nav-link mb-3">
        <i class="fa-solid fa-user-gear"></i>
        <a href="?page=supervisor">Supervisosr</a>
    </div>

    <div class="nav-link mb-3">
        <i class="fa-solid fa-user-gear"></i>
        <a href="?page=attempts">Login attempts</a>
    </div>

    

    <!-- Account / Logout -->
    <div class="nav-link mb-3">
        <i class="fa-solid fa-user-gear"></i>
        <a href="?page=settings">Account Settings</a>
    </div>
    <div class="nav-link mb-3">
        <i class="fa-solid fa-right-from-bracket"></i>
        <a href="../logout.php">Logout</a>
    </div>
</div>
    
    </div>

    <!-- Main Canvas -->
    <div class="canvas vh-100">
        <div class="canvas-content overflow-auto p-4">
            <?php
            if (isset($_GET['page'])) {
                $page = basename($_GET['page']); // sanitize input
                $file = $page . '.php';
                if (file_exists($file)) {
                    include $file;
                } else {
                    include 'dashboard.php'; 
                }
            } else {
 include 'dashboard.php';             }
            ?>    
        </div>
    </div>
</div>

<!-- Offcanvas -->
<div class="offcanvas offcanvas-start" tabindex="-1" id="navbar" aria-labelledby="offcanvasExampleLabel">
    <div class="offcanvas-header">
        <h2 class="text-dark text-center">SmartDocumentor</h2>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
