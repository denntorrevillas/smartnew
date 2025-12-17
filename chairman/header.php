<?php


if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

$timeout_minutes = 15;          // 0.33 minutes ≈ 20 seconds
$timeout_seconds = $timeout_minutes * 60;  // 20 seconds

// Check timeout BEFORE checking login
if (isset($_SESSION['last_activity'])) {
    if (time() - $_SESSION['last_activity'] > $timeout_seconds) {

        session_unset();
        session_destroy();

        // Redirect with expired message
        header("Location: index.php?session=expired");
        exit();
    }
}

// Update last activity
$_SESSION['last_activity'] = time();

$sql = "SELECT profile_picture FROM faculty WHERE faculty_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $faculty_id);
$stmt->execute();
$stmt->bind_result($profile_picture);
$stmt->fetch();
$stmt->close();

// Set default image if none found
if (empty($profile_picture)) {
    $profile_picture = "default.png"; // make sure this file exists in uploads/profile/
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SmartDocumentor Welcome</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="./styles/style.css?v=<?php echo time(); ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>


<div class="top top-sticky d-flex align-items-center justify-content-between px-3">
   <div class="d-flex align-items-center gap-2" >
         <i id="bar" class="fa-solid fa-bars fa-xl" data-bs-toggle="offcanvas" href="#navbar" role="button" aria-controls="navbar" style="color: #ffffff;"></i>
         <img class="img-fluid col-lg-2 col-7" src="../assets/logo.png" alt="">
   </div>

   <div class="d-flex align-items-center gap-2">
        <div class="dropdown-center bg-transparent">
               <div class="profile d-flex align-items-center profile rounded-circle overflow-hidden" data-bs-toggle="dropdown" aria-expanded="false">
                     <img class="img-fluid w-100 h-100 object-fit-cover dropdown-toggle" src="../uploads/profile/<?php echo $profile_picture; ?>" alt="">      
                </div>
            <ul class="dropdown-menu">
                <li class="gap-4"><a class="dropdown-item" href="../logout.php">
                  <i class="fa-solid fa-power-off"></i> Log Out</a></li>
            </ul>
        </div>
   </div>
</div>

<div class="offcanvas offcanvas-start" tabindex="-1" id="navbar" aria-labelledby="offcanvasExampleLabel">
    <div class="offcanvas-header">
        <h2 class="text-dark text-center">SmartDocumentor</h2>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
   <div class="links px-4 overflow-auto">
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

            <div class="nav-link mb-3 hover">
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
            <div class="nav-link mt-3 mb-3">
              <i class="fa-solid fa-user-pen"></i>
                <a href="?page=usermanagement">Active Students</a>
            </div> 

            <div class="nav-link mt-3 mb-2">
               <i class="fa-solid fa-user-check"></i>
                <a href="?page=overallStatus">Overall Status</a>
            </div> 

         <div class="nav-link ">
    <div class="accordion accordion-flush" id="accordionArchivesMain">
        <div class="accordion-item">
            <h2 class="accordion-header" id="headingArchives">
                <button class="accordion-button collapsed px-0 py-2" type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#collapseArchives"
                        aria-expanded="false"
                        aria-controls="collapseArchives">
                    <i class="fa-solid fa-circle-user me-2"></i> Archives
                </button>
            </h2>
            <div id="collapseArchives" class="accordion-collapse collapse" aria-labelledby="headingArchives" data-bs-parent="#accordionArchivesMain">
                <div class="accordion-body ps-0">
                    <?php if ($allBatches->num_rows > 0): ?>
                        <?php while ($batch = $allBatches->fetch_assoc()): 
                            $batchYear = htmlspecialchars($batch['batch_year']);
                            $innerAccordionId = "accordionBatch" . $batchYear;
                        ?>
                            <div class="accordion accordion-flush mb-2" id="<?= $innerAccordionId ?>">
                                <div class="accordion-item">
                                    <h2 class="accordion-header" id="headingBatch<?= $batchYear ?>">
                                        <button class="accordion-button collapsed px-0 py-2" type="button"
                                                data-bs-toggle="collapse"
                                                data-bs-target="#collapseBatch<?= $batchYear ?>"
                                                aria-expanded="false"
                                                aria-controls="collapseBatch<?= $batchYear ?>">
                                           Batch <?= $batchYear ?>
                                        </button>
                                    </h2>
                                    <div id="collapseBatch<?= $batchYear ?>" class="accordion-collapse collapse" aria-labelledby="headingBatch<?= $batchYear ?>" data-bs-parent="#<?= $innerAccordionId ?>">
                                        <div class="accordion-body ps-3">
                                            <a href="?page=archivedBatch&batch_year=<?= $batchYear ?>" class="d-block mb-1 text-dark text-decoration-none">Students</a>
                                            <a href="?page=archivedDashboard&batch_year=<?= $batchYear ?>" class="d-block mb-1 text-dark text-decoration-none">Dashboards</a>
                                            <a href="?page=archivedDocs&batch_year=<?= $batchYear ?>" class="d-block mb-1 text-dark text-decoration-none">Documents</a>
                                            <a href="?page=archivedJournals&batch_year=<?= $batchYear ?>" class="d-block mb-1 text-dark text-decoration-none">Journals</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="text-muted ps-3">No batch records found.</div>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
