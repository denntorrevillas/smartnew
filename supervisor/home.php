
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
        <h4><b>Supervisor</b></h4>
        <hr>

        <ul  class="list-unstyled px-2">

           

            <li class="mb-3">
               <i class="fa-solid fa-users"></i>
                <a class="text-decoration-none text-dark" href="?page=students">Monitor Student</a>
            </li>

            <li class="mb-3">
                 <i class="fa-solid fa-fingerprint"></i>
                <a class="text-decoration-none text-dark" href="?page=dutyOverview  ">Duty Overview</a>
            </li>

            <li class="mb-3">
                <i class="fa-solid fa-calendar"></i>
                <a class="text-decoration-none text-dark" href="?page=leave  ">Leave Requests</a>
            </li>



            <li class="mb-3">
                 <i class="fa-solid fa-message"></i>
                <a class="text-decoration-none text-dark" href="?page=sendMessage">Messages</a>
            </li>

            <li class="mb-3">
               <i class="fa-solid fa-money-check"></i>
                <a class="text-decoration-none text-dark" href="?page=assessment">Supervisor Assessment</a>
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
                <a class="text-decoration-none text-dark" href="../logout.php">Log Out</a>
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
