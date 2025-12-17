<?php

// Redirect if not logged in
if(!isset($_SESSION['student_id'])){
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['student_id'];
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




// Example: Fetch user info from database
include '../db.php';
$sql = "SELECT profile_picture FROM student WHERE student_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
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
                <img 
    class="img-fluid w-100 h-100 object-fit-cover dropdown-toggle" 
    src="../uploads/profile/<?php echo htmlspecialchars($profile_picture); ?>" 
    alt="Profile Picture">        
            </div>
            <ul class="dropdown-menu">
                <li class="gap-4"><a class="dropdown-item" href="../logout.php">
                  <i class="fa-solid fa-power-off"></i> Log Out</a></li>
            </ul>
        </div>
   </div>
</div>

<div class="offcanvas offcanvas-start" tabindex="-1" id="navbar" aria-labelledby="offcanvasExampleLabel">
    <div class="offcanvas-header mb-0">
        <h2 class="text-dark text-center">SmartDocumentor</h2>
        <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <hr>
    <div class="offcanvas-body">
           <ul  class="list-unstyled px-2">

            <li class="mb-3">
                 <i class="fa-solid fa-chart-pie"></i>
                <a class="text-decoration-none text-dark" href="?page=dashboard">Dashboard</a>
            </li>

            <li class="mb-3">
                 <i class="fa-solid fa-bullhorn"></i>
                <a class="text-decoration-none text-dark" href="?page=announcements">Announcements</a>
            </li>

            <li class="mb-3">
                 <i class="fa-solid fa-user-clock"></i>
                <a class="text-decoration-none text-dark" href="?page=dailyattendance">Daily Attendance</a>
            </li>

            <li class="mb-3">
                 <i class="fa-solid fa-check-to-slot"></i>
                <a class="text-decoration-none text-dark" href="?page=weeklyjournal">Weekly Journal</a>
            </li>

            <li class="mb-3">
                 <i class="fa-solid fa-cloud-arrow-up"></i>
                <a class="text-decoration-none text-dark" href="?page=uploaddocs">Upload Requirements</a>
            </li>

            <li class="mb-3">
                <i class="fa-solid fa-calendar"></i>
                <a class="text-decoration-none text-dark" href="?page=leave_requests">Request Leave</a>
            </li>

            <li class="mb-3">
                <i class="fa-solid fa-building"></i>
                <a class="text-decoration-none text-dark" href="?page=ojtmanagement">OJT Management</a>
            </li>

            <li class="mb-3">
                <i class="fa-solid fa-box-archive"></i>
                <a class="text-decoration-none text-dark" href="?page=archivedDocs">Archived Docs</a>
            </li>

            <li class="mb-3">
                  <i class="fa-solid fa-user-gear"></i>
                <a  class="text-decoration-none text-dark" href="?page=settings">Account Settings</a>
            </li>

           
        </ul>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
