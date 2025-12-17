<?php
session_start();
include '../db.php';

// ===============================
// SESSION TIMEOUT SETTINGS
// ===============================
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

// ===============================
// LOGIN CHECK
// ===============================
if (!isset($_SESSION['supervisor_id'])) {
    header("Location: index.php");
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];

// ===============================
// PROFILE PICTURE FETCH
// ===============================
$default_image = "../assets/default.png"; 
$profile_picture_path = $default_image;

// Fetch profile picture safely
$sql = "SELECT profile_picture FROM supervisor WHERE supervisor_id = ?";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $supervisor_id);
    $stmt->execute();
    $stmt->bind_result($db_profile_picture);
    
    if ($stmt->fetch() && !empty($db_profile_picture)) {
        $uploaded_path = "../uploads/profile/" . basename($db_profile_picture);
        if (file_exists($uploaded_path)) {
            $profile_picture_path = $uploaded_path;
        }
    }
    $stmt->close();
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
                    <img class="img-fluid w-100 h-100 object-fit-cover dropdown-toggle"
     src= "<?= htmlspecialchars($profile_picture_path, ENT_QUOTES) ?>"
     alt="Supervisor Profile"
     onerror="this.src='<?= $default_image ?>'; this.onerror=null;">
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
    <ul  class="list-unstyled px-2 px-4">

            <li class="mb-3">
                 <i class="fa-solid fa-chart-pie"></i>
                <a class="text-decoration-none text-dark" href="?page=dashboard">Dashboard</a>
            </li>

            <li class="mb-3">
               <i class="fa-solid fa-users"></i>
                <a class="text-decoration-none text-dark" href="?page=students">Monitor Student</a>
            </li>

            <li class="mb-3">
                 <i class="fa-solid fa-fingerprint"></i>
                <a class="text-decoration-none text-dark" href="?page=dutyOverview  ">Duty Overview</a>
            </li>



            <li class="mb-3">
                 <i class="fa-solid fa-message"></i>
                <a class="text-decoration-none text-dark" href="?page=sendMessage">Messages</a>
            </li>

            <li class="mb-3">
               <i class="fa-solid fa-money-check"></i>
                <a class="text-decoration-none text-dark" href="?page=certificate">Completion Certificates</a>
            </li>

            <!-- <li class="mb-3">
               <i class="fa-solid fa-money-check"></i>
                <a class="text-decoration-none text-dark" href="?page=leave_requests">Leave Requests</a>
            </li> -->


            <li class="mb-3">
                  <i class="fa-solid fa-user-gear"></i>
                <a  class="text-decoration-none text-dark" href="?page=settings">Account Settings</a>
            </li>

              <li class="mb-3">
                 <i class="fa-solid fa-right-from-bracket"></i>
                <a class="text-decoration-none text-dark" href="?page=sendMessage">Log Out</a>
            </li>

           
        </ul>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
