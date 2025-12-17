<?php

include '../db.php';

if (!isset($_SESSION['supervisor_id'])) {
    header("Location: login.php");
    exit();
}
$supervisor_id = $_SESSION['supervisor_id'];

// Correct query using company_supervisor table
$query = "
    SELECT DISTINCT
        s.student_id, s.firstname, s.middlename, s.lastname, s.extension_name,
        s.email, s.contact_number, s.birthdate, s.age, s.status, s.profile_picture,
        s.province, s.municipality, s.barangay, s.purok,
        c.company_name, c.barangay AS c_barangay, c.municipality AS c_municipality,
        c.province AS c_province, c.landmark
    FROM student s
    JOIN company_supervisor cs ON s.student_id = cs.student_id
    LEFT JOIN company c ON cs.company_id = c.company_id
    WHERE cs.supervisor_id = ? AND cs.status = 'Approved'
    ORDER BY s.lastname, s.firstname
";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $supervisor_id);
$stmt->execute();
$result = $stmt->get_result();
$students = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Students</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .profile-img { width: 80px; height: 80px; object-fit: cover; }
        body { background:#f9f9f9; }
    </style>
</head>
<body>

<div class="container">
    <h4>Students Assigned</h4>
    <hr class="border-danger">

    <?php if (empty($students)): ?>
        <div class="text-center py-5">
            <p class="text-muted fs-5">No students assigned yet.</p>
        </div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
            <?php foreach ($students as $s): 
                $name = trim($s['firstname'] . ' ' . ($s['middlename']?:'') . ' ' . $s['lastname'] . ' ' . $s['extension_name']);
                $pic  = $s['profile_picture'] ?: 'default.png';
            ?>
                <div class="col">
                    <div class="card border-1 h-100 text-center" 
                         data-bs-toggle="modal" 
                         data-bs-target="#modal<?= $s['student_id'] ?>">
                        <div class="card-body">
                            <img src="../uploads/profile/<?= htmlspecialchars($pic) ?>" 
                                 class="rounded-circle  border-1 border shadow-sm profile-img mb-3" alt="" >
                            <h6 class="card-title mb-1"><?= htmlspecialchars($name) ?></h6>
                            <small class="text-muted">ID: <?= $s['student_id'] ?></small><br>
                            <small class="text-primary"><?= htmlspecialchars($s['company_name'] ?: 'No Company') ?></small>
                        </div>
                    </div>
                </div>

                <!-- Modal -->
                <div class="modal fade" id="modal<?= $s['student_id'] ?>" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header bg-danger text-white">
                                <h5 class="modal-title"><?= htmlspecialchars($name) ?></h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body text-start">
                                <div class="text-center mb-3">
                                    <img src="../uploads/profile/<?= htmlspecialchars($pic) ?>" 
                                         class="rounded-circle shadow-sm border-1 border" alt="" style="width:120px; height:120px; object-fit:cover;">
                                </div>
                                <p class="mb-0"><strong>ID:</strong> <?= $s['student_id'] ?></p>
                                <p class="mb-0"><strong>Email:</strong> <?= htmlspecialchars($s['email']) ?></p>
                                <p class="mb-0"><strong>Contact:</strong> <?= htmlspecialchars($s['contact_number'] ?: '—') ?></p>
                                <p class="mb-0"><strong>Birthdate:</strong> <?= $s['birthdate'] ? date("M j, Y", strtotime($s['birthdate'])) : '—' ?> (Age <?= $s['age'] ?>)</p>
                                <p class="mb-0"><strong>Address:</strong>
                                    <small><?= htmlspecialchars(trim($s['purok'].' '.$s['barangay'].', '.$s['municipality'].', '.$s['province'], ' ,')) ?></small>
                                </p>
                                <?php if ($s['company_name']): ?>
                                <p class="mb-0"><strong>Company:</strong> <?= htmlspecialchars($s['company_name']) ?>
                                    <small><?= htmlspecialchars(trim($s['landmark'].' '.$s['c_barangay'].', '.$s['c_municipality'].', '.$s['c_province'], ' ,')) ?></small>
                                </p>
                                <?php endif; ?>
                                <p class="mt-3 text-center">
                                    <span class="badge bg-success">Status: <?= htmlspecialchars($s['status']) ?></span>
                                </p>
                            </div>
                            <div class="modal-footer">
                                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>