<?php
require_once '../db.php';

$student = null;
$docs = $attendance = $journals = $leaves = $certs = [];
$found = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['student_id'])) {
    $sid = trim($_POST['student_id']);

    // Student Profile
    $q = "SELECT s.*, b.batch_year, b.required_hours, co.company_name, co.municipality, co.province
          FROM student s
          LEFT JOIN batch b ON s.batch_id = b.batch_id
          LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status='Approved'
          LEFT JOIN company co ON cs.company_id = co.company_id
          WHERE s.student_id = ?";
    $stmt = $conn->prepare($q);
    $stmt->bind_param("s", $sid);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();

    if ($student) {
        $found = true;

        // Documents
        $q = "SELECT ad.*, d.documentName, d.docsType, d.deadline, ad.status AS doc_status
              FROM assigned_docs ad
              JOIN docs d ON ad.doc_id = d.doc_id
              WHERE ad.student_id = ? ORDER BY d.deadline DESC";
        $stmt = $conn->prepare($q);
        $stmt->bind_param("s", $sid);
        $stmt->execute();
        $docs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        // Attendance (last 10)
        $q = "SELECT * FROM daily_attendance WHERE student_id = ? ORDER BY date DESC LIMIT 10";
        $stmt = $conn->prepare($q);
        $stmt->bind_param("s", $sid);
        $stmt->execute();
        $attendance = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        // Weekly Journals
        $q = "SELECT * FROM weeklyjournal WHERE student_id = ? ORDER BY weekNo asc";
        $stmt = $conn->prepare($q);
        $stmt->bind_param("s", $sid);
        $stmt->execute();
        $journals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Student Lookup</title>
    <style>
       
        .profile-img { width:110px; height:110px; object-fit:cover; }
    </style>
</head>
<body>

<div class="container">

    <h4 class="">Student Lookup</h4>
    <hr>

    
        <form method="POST" class="d-flex justify-content-center col-12 g-2 mb-4">
            <div class="col-md-6">
                <input type="text" name="student_id" class="form-control form-control-sm" placeholder="Enter Student ID" required
                    value="<?= $_POST['student_id'] ?? '' ?>">
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Search</button>
            </div>
        </form>


    <?php if ($_SERVER['REQUEST_METHOD']==='POST' && !$found): ?>
        <div class="alert alert-danger">Student ID <strong><?= htmlspecialchars($_POST['student_id']) ?></strong> not found.</div>
    <?php endif; ?>

    <?php if ($found): ?>
        
        <!-- Profile -->
        <div class="card mb-4">
            <div class="card-body text-center">
                <img src="../uploads/profile/<?= $student['profile_picture'] ?: 'default.png' ?>" 
                     class="rounded-circle profile-img mb-3" alt="Profile">
                <h5><?= htmlspecialchars($student['firstname'].' '.($student['middlename']?substr($student['middlename'],0,1).'. ':'').$student['lastname']) ?></h5>
                <p class="text-muted">ID: <strong><?= $student['student_id'] ?></strong> | Batch: <?= $student['batch_year'] ?? '' ?> | Status: <span class="badge bg-<?= $student['status']=='Active'?'success':'secondary' ?>"><?= $student['status'] ?></span></p>
                <?php if ($student['company_name']): ?>
                    <p class="mb-0"><strong>OJT:</strong> <?= htmlspecialchars($student['company_name']) ?>, <?= $student['municipality'] ?></p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Documents -->
        <h6 class="text-primary mt-4">Submitted Documents</h6>
        <div class="table-responsive mb-4">
            <table class="table table-sm small table-bordered table-hover">
                <thead class="bg-primary text-white"><tr><th>Document</th><th>Deadline</th><th>Status</th><th>File</th></tr></thead>
                <tbody>
                    <?php foreach ($docs as $d): ?>
                    <tr>
                        <td><?= htmlspecialchars($d['documentName']) ?></td>
                        <td><?= $d['deadline'] ?></td>
                        <td>
                            <span class="badge bg-<?= $d['doc_status']=='Approved'?'success':($d['doc_status']=='Pending'?'warning':'danger') ?>">
                                <?= $d['doc_status'] ?: 'Assigned' ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($d['file_path'] && file_exists("../uploads/".$d['file_path'])): ?>
                                <a href="../uploads/<?= $d['file_path'] ?>" target="_blank" class="text-primary">View</a>
                            <?php else: ?>
                                
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Weekly Journals -->
        <h6 class="text-primary mt-4">Weekly Journals</h6>
        <div class="table-responsive mb-4">
            <table class="table table-sm small table-bordered table-hover">
                <thead class="bg-primary text-white"><tr><th>Week</th><th>Date</th><th>Days</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($journals as $j): ?>
                    <tr>
                        <td><strong>Week <?= $j['weekNo'] ?></strong></td>
                        <td><?= date('M j', strtotime($j['dateStarted'])) ?> - <?= date('M j', strtotime($j['dateEnded'])) ?></td>
                        <td><?= $j['days_rendered'] ?></td>
                        <td>
                            <span class="badge bg-<?= $j['status']=='Approved'?'success':($j['status']=='Pending'?'warning':'danger') ?>">
                                <?= $j['status'] ?>
                            </span>
                        </td>
                       
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Attendance -->
        <h6 class="text-primary mt-4">Recent Attendance</h6>
        <div class="table-responsive">
    <table class="table table-sm small table-bordered table-hover">
        <thead class="bg-primary text-white">
            <tr>
                <th>Date</th>
                <th>Shift</th>
                <th>AM In</th>
                <th>AM Out</th>
                <th>PM In</th>
                <th>PM Out</th>
                <th>Hours</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($attendance as $a): ?>
            <tr>
                <td><?= date('M j', strtotime($a['date'])) ?></td>
                <td><?= ucfirst($a['shift']) ?></td>
                
                <!-- AM In -->
                <td>
                    <?= $a['amIn'] ? date('g:i A', strtotime($a['amIn'])) : '' ?>
                </td>
                
                <!-- AM Out -->
                <td>
                    <?= $a['amOut'] ? date('g:i A', strtotime($a['amOut'])) : '' ?>
                </td>
                
                <!-- PM In -->
                <td>
                    <?= $a['pmIn'] ? date('g:i A', strtotime($a['pmIn'])) : '' ?>
                </td>
                
                <!-- PM Out -->
                <td>
                    <?= $a['pmOut'] ? date('g:i A', strtotime($a['pmOut'])) : '' ?>
                </td>
                
                <!-- Total Hours -->
                <td><strong><?= $a['hoursRendered'] ?: '' ?></strong></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
    <?php endif; ?>
</div>

</body>
</html>