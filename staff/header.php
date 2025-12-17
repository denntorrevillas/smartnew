<?php


if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Staff') {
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


$faculty_id = intval($_SESSION['faculty_id']);

$query = "SELECT profile_picture FROM faculty WHERE faculty_id = $faculty_id";
$result = $conn->query($query);

if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $profile_pic = $row['profile_picture'];
} else {
    $profile_pic = "default.png"; // fallback image
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartDocumentor Welcome</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="./styles/style.css?v=<?php echo time(); ?>">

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
                     <img class="img-fluid w-100 h-100 object-fit-cover dropdown-toggle" src="../uploads/profile/<?php echo $profile_pic; ?>" alt="">      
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
         <div class="links px-4">
            <div class="nav-link mb-3">
                <i class="fa-solid fa-square-poll-horizontal"></i>
                <a href="?page=dashboard">Dashboard</a>
            </div>
            <div class="nav-link mb-3">
                <i class="fa-solid fa-file-pdf"></i>
                <a href="?page=reviewdocuments">Review Documents
                    <?php if($submitted_count > 0): ?>
                    <span class="badge bg-danger float-end"><?= $submitted_count ?></span>
                <?php endif; ?>
                </a>
            </div>
            <div class="nav-link mb-3">
                <i class="fa-solid fa-file-pdf"></i>
                <a href="?page=assigndocuments">Assign Documents</a>
            </div>
            <div class="nav-link mb-3">
                <i class="fa-solid fa-chart-line"></i>
                <a href="?page=journalApprroval">Journal Approval</a>
            </div>
            <div class="nav-link mb-3">
                <i class="fa-solid fa-map-location-dot"></i>
                <a href="?page=livetracking">Live Tracking</a>
            </div>
            <div class="nav-link mb-3">
                <i class="fa-solid fa-user-pen"></i>
                <a href="?page=usermanagement">User Management</a>
            </div>
            
              <div class="nav-link mb-3">
                <div class="accordion accordion-flush" id="accordionFlushExample">
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="flush-headingOne">
                            <button
                                class="accordion-button collapsed py-0 px-0"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#flush-collapseOne"
                                aria-expanded="true"
                                aria-controls="flush-collapseOne"
                            >
                                <i class="fa-solid fa-users-line me-1"></i>
                               OJT Management
                            </button>
                        </h2>
                        <div
                            id="flush-collapseOne"
                            class="accordion-collapse collapse"
                            aria-labelledby="flush-headingOne"
                            data-bs-parent="#accordionFlushExample"
                        >
                            <div class="accordion-body d-grid">
                                <a class="mb-2" href="?page=company">Company Management</a>
                                <a class="mb-2"  href="?page=supervisor">Supervisor Management</a>
                                <a class="mb-2"  href="?page=approval">Asssignment Approval</a>
                                <a class="mb-2"  href="?page=transferrequests">Transfer Requests</a>
                            </div>
                        </div>
                    </div>
                    
                </div>
                
              </div>
            



            

            <div class="nav-link mb-3">
                <i class="fa-solid fa-users-line"></i>
                <a href="?page=settings">Account Settings</a>
            </div> 

            <!-- <div class="nav-link mb-3">
                <i class="fa-solid fa-bullhorn"></i>
                <a href="?page=postannouncement">Post Announcements</a>
            </div> -->
            <div class="nav-link mb-3">
                <i class="fa-solid fa-pen-to-square"></i>
                <a href="?page=postupdates">Post Updates</a>
            </div>
        </div>  
        </div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4" crossorigin="anonymous"></script>

    
</body>
</html>