<?php
include '../db.php';
session_start();
// Assuming you store faculty_id in session after login
$faculty_id = $_SESSION['faculty_id'] ?? null;

$fullname = '';
if ($faculty_id) {
    $sql = "SELECT CONCAT(firstname, ' ', middlename, ' ', lastname) AS fullname 
            FROM faculty 
            WHERE faculty_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $faculty_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $fullname = $row['fullname'];
    }
    $stmt->close();
}
$result = $conn->query("SELECT * FROM batch ORDER BY batch_id DESC");
$allBatchesDashboard= $conn->query("SELECT * FROM batch where status='Archived'");
$allBatches= $conn->query("SELECT * FROM batch where status='Archived'");
$allBatchesDocuments= $conn->query("SELECT * FROM batch where status='Archived'");
$allBatchesJournals= $conn->query("SELECT * FROM batch where status='Archived'");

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
    <div class="navigation vh-100 overflow-auto px-4">
        <div class="">
            <h4 class="mb-0"><b>Chairman</b></h4>
            <p class="text-muted"><?= htmlspecialchars($fullname) ?></p>
        </div>
        <hr>
        <div class="links">
            <div class="nav-link mb-3 hover">
                <i class="fa-solid fa-square-poll-horizontal"></i>
                <a href="?page=dashboard">Dashboard</a>
            </div>

            <div class="nav-link mb-3 hover">
                <i class="fa-solid fa-robot"></i>
                <a href="?page=ai">AI Assistant</a>
            </div>


            <div class="nav-link mb-3 hover">
               <i class="fa-solid fa-circle-check"></i>
                <a href="?page=approvedocuments">Reviewed Documents
                    <?php if($for_approval_count > 0): ?>
                <sup class="badge bg-warning text-dark float-end"><?= $for_approval_count ?></sup>
            <?php endif; ?>
                </a>
            </div>

            <div class="nav-link mt-3 mb-3">
              <i class="fa-solid fa-user-pen"></i>
                <a href="?page=usermanagement">Active Students</a>
            </div> 

            <div class="nav-link mt-3 mb-3">
               <i class="fa-solid fa-user-check"></i>
                <a href="?page=overallStatus">Overall Status</a>
            </div> 

            <div class="nav-link mb-3 ">
              <i class="fa-solid fa-calendar"></i>
                <a href="?page=weeklyjournal">Weekly Journal</a>
            </div>

            <div class="nav-link mb-3 mt-3">
                <i class="fa-solid fa-map-location-dot"></i>
                <a href="?page=livetracking">Live Tracking</a>
            </div> 

            <div class="nav-link mb-3 mt-3">
                <i class="fa-solid fa-table-list"></i>
                <a href="?page=dtr">Daily Time Record</a>
            </div> 

            <div class="nav-link mb-3 mt-3">
                <i class="fa-solid fa-table-list"></i>
                <a href="?page=assessments">Assessments</a>
            </div> 
            

            <!-- ARCHIVED BATCHES – FULLY FIXED & GUARANTEED TO SHOW & WORK -->
<div class="nav-link mb-3">
    <div class="accordion accordion-flush" id="archivesMainAccordion">
        <div class="accordion-item border-0">
            <h2 class="accordion-header">
                <button class="accordion-button collapsed px-0 py-2 " 
                        type="button" 
                        data-bs-toggle="collapse" 
                        data-bs-target="#archivesCollapse" 
                        aria-expanded="false">
                    <i class="fa-solid fa-archive me-2"></i> Archives
                </button>
            </h2>

            <div id="archivesCollapse" 
                 class="accordion-collapse collapse" 
                 data-bs-parent="#archivesMainAccordion">
                 
                <div class="accordion-body p-0">
                    <?php 
                    $allBatches->data_seek(0); // Reset pointer if used before
                    if ($allBatches->num_rows > 0): 
                        while ($batch = $allBatches->fetch_assoc()): 
                            $year = htmlspecialchars($batch['batch_year']);
                            $uniqueId = 'batch' . preg_replace('/[^0-9]/', '', $year); // Safe unique ID
                    ?>
                        <div class="accordion accordion-flush mb-2">
                            <div class="accordion-item border-0 bg-transparent">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed py-2 px-3 text-dark fs-6" 
                                            type="button" 
                                            data-bs-toggle="collapse" 
                                            data-bs-target="#collapse<?= $uniqueId ?>" 
                                            aria-expanded="false">
                                        Batch <?= $year ?>
                                    </button>
                                </h2>

                                <div id="collapse<?= $uniqueId ?>" 
                                     class="accordion-collapse collapse">
                                    <div class="accordion-body py-2 ps-4 bg-light rounded">
                                        <a href="?page=archivedBatch&batch_year=<?= $year ?>" 
                                           class="d-block text-decoration-none text-secondary hover-primary small py-1">
                                           Students
                                        </a>
                                        <a href="?page=archivedDashboard&batch_year=<?= $year ?>" 
                                           class="d-block text-decoration-none text-secondary hover-primary small py-1">
                                           Dashboard
                                        </a>
                                        <a href="?page=archivedDocs&batch_year=<?= $year ?>" 
                                           class="d-block text-decoration-none text-secondary hover-primary small py-1">
                                           Documents
                                        </a>
                                        <a href="?page=archivedJournals&batch_year=<?= $year ?>" 
                                           class="d-block text-decoration-none text-secondary hover-primary small py-1">
                                           Journals
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php 
                        endwhile; 
                    else: 
                    ?>
                        <div class="text-muted small ps-4 py-2">No archived batches</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>


            <div class="nav-link mb-3 mt-2">
               <i class="fa-solid fa-users"></i>
                <a href="?page=facultyaccounts">Staff Management</a>
            </div> 

            <div class="nav-link mb-3">
              <i class="fa-solid fa-file-lines"></i>
                <a href="?page=traceability">Traceability</a>
            </div> 


            <div class="nav-link mb-3">
              <i class="fa-solid fa-message"></i>
                <a href="?page=messages">Messages</a>
            </div> 

            <div class="nav-link mb-3">
             <i class="fa-solid fa-magnifying-glass"></i>
                <a href="?page=studentlook">Student Lookup</a>
            </div> 

            
           
            <div class="nav-link mb-3">
                <i class="fa-solid fa-pen-to-square"></i>
                <a href="?page=postupdates">Post Updates</a>
            </div> 
            
            <div class="nav-link mb-3">
               <i class="fa-solid fa-bullhorn"></i>
                <a href="?page=announcement">Announcements</a>
            </div> 

           
            <div class="nav-link mb-3">
                <i class="fa-solid fa-users-line"></i>
                <a href="?page=managebatch">Manage Batch</a>
            </div> 

            <div class="nav-link mb-3 hover">
                <i class="fa-solid fa-user-gear"></i>
                <a href="?page=settings">Account Settings</a>
            </div>

          

            <div class="nav-link mb-3">
                  <i class="fa-solid fa-power-off"></i>
                <a href="../logout.php">Logout</a>
            </div> 
        </div>
    </div>

    <div class="canvas vh-100">
        <div class="canvas-content overflow-auto p-4">
            <?php
            // Include requested page safely
            if (isset($_GET['page'])) {
                $page = basename($_GET['page']); // sanitize input
                $file = $page . '.php';
                if (file_exists($file)) {
                    include $file;
                } else {
                    echo "<div class='alert alert-warning'>Page not found.</div>";
                }
            } else {
                include 'dashboard.php'; 
            }
            ?>    
        </div>
    </div>
</div>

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
