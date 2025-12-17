<?php
session_start();
include '../db.php';

// Check if user is logged in
if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['student_id'];

// Fetch student info
$sql = "SELECT firstname FROM student WHERE student_id = '$student_id' LIMIT 1";
$result = $conn->query($sql);

$firstname = '';
if ($result && $result->num_rows === 1) {
    $student = $result->fetch_assoc();
    $firstname = $student['firstname'];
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
<body>

<?php include 'header.php'; ?>



<div class="content-div w-100 overflow-auto d-flex">
    <div class=" navigation vh-100 overflow-auto px-4">
        <h4><b>Student</b></h4>
        <hr>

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

    <div class="canvas vh-100">
        <div class="canvas-content overflow-auto p-lg-4  p-4">
            <?php
            if (isset($_GET['page'])) {
                $page = basename($_GET['page']); // sanitize input
                $file = $page . '.php';
                if (file_exists($file)) {
                    include $file;
                } else {
                    echo "Page not found.";
                }
            } else {
                include 'settings.php';
            }
            ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
