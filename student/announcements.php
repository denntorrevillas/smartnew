<?php
include '../db.php';

if (!isset($_SESSION['student_id']) ) {
    header("Location: login.php");
    exit();
}



// Fetch announcements for display
$announcements = $conn->query("
    SELECT a.*, f.firstname, f.lastname 
    FROM announcements a 
    JOIN faculty f ON a.faculty_id = f.faculty_id 
    ORDER BY a.date_posted DESC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcement • SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="bg-light">

<div>
    <h4 class="fw-bold">Previous Announcements</h4>
    <hr>

   

    <!-- Announcements List of Past Announcements -->
    <div class="mt-2">
        
        <?php while ($a = $announcements->fetch_assoc()): ?>
            <div class="card mb-3 shadow-sm border border-1 ">
                <div class="card-body">
                    <h4 class="fw-bold text-danger mb-2">
                        <?= htmlspecialchars($a['title'] ?: 'General Announcement') ?>
                    </h4>
                    <hr>
                    <p class="mb-2"><?= nl2br(htmlspecialchars($a['content'])) ?></p>
                    <small class="text-muted">
                        By <strong><?= htmlspecialchars($a['firstname'] . ' ' . $a['lastname']) ?></strong>
                        • <?= date('M d, Y \a\t g:i A', strtotime($a['date_posted'])) ?>
                    </small>
                </div>
            </div>
        <?php endwhile; ?>

        <?php if ($announcements->num_rows === 0): ?>
            <p class="text-center text-muted py-4">No announcements yet.</p>
        <?php endif; ?>
    </div>
</div>

</body>
</html>