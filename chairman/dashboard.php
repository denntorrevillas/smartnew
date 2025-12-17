
<?php
include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

// Get current ongoing batch
$batch = $conn->query("SELECT * FROM batch WHERE status='Ongoing' ORDER BY batch_id DESC LIMIT 1")->fetch_assoc();
if (!$batch) die("<div class='text-center py-5'><h3 class='text-danger'>No Ongoing Batch Found</h3></div>");

$batch_id   = $batch['batch_id'];
$batch_year = $batch['batch_year'];

// STUDENT STATUS COUNTS (Fixed Ambiguity)
$status_counts = $conn->query("
    SELECT 
        s.status AS student_status,
        COUNT(*) AS count 
    FROM student s 
    WHERE s.batch_id = $batch_id 
    GROUP BY s.status
")->fetch_all(MYSQLI_ASSOC);

$pending_students = $ongoing_students = $completed_students = 0;
foreach ($status_counts as $row) {
    switch ($row['student_status']) {
        case 'Pending':   $pending_students = $row['count']; break;
        case 'Ongoing':   $ongoing_students = $row['count']; break;
        case 'Completed': $completed_students = $row['count']; break;
    }
}
$total_students = $pending_students + $ongoing_students + $completed_students;

// DOCUMENT STATUS SUMMARY (Fixed Ambiguity Here Too!)
$doc_summary = $conn->query("
    SELECT 
        d.documentName,
        d.docsType,
        d.deadline,
        COUNT(ad.assigned_id) AS total_assigned,
        SUM(ad.status = 'Submitted')  AS submitted,
        SUM(ad.status = 'Assigned')  AS assigned,
        SUM(ad.status = 'Reviewed')  AS reviewed,
        SUM(ad.status = 'Approved')  AS approved,
        SUM(ad.status = 'Rejected')  AS rejected
    FROM docs d
    LEFT JOIN assigned_docs ad ON d.doc_id = ad.doc_id 
        AND ad.student_id IN (SELECT student_id FROM student WHERE batch_id = $batch_id)
    WHERE d.batch_id = $batch_id
    GROUP BY d.doc_id, d.documentName, d.docsType, d.deadline
    ORDER BY d.deadline ASC
");

// OVERALL DOCUMENT STATUS FOR CHART (Fixed Ambiguity)
$overall_docs = $conn->query("
    SELECT 
         SUM(ad.status = 'Submitted')  AS submitted,
        SUM(ad.status = 'Assigned')  AS assigned,
        SUM(ad.status = 'Reviewed')  AS reviewed,
        SUM(ad.status = 'Approved')  AS approved,
        SUM(ad.status = 'Rejected')  AS rejected
    FROM assigned_docs ad
    INNER JOIN student s ON ad.student_id = s.student_id
    WHERE s.batch_id = $batch_id
")->fetch_assoc() ?: ['submitted'=>0,'assigned'=>0, 'reviewed'=>0, 'approved'=>0, 'rejected'=>0];

// SECTION DISTRIBUTION
$sections = $conn->query("
    SELECT section, COUNT(*) AS cnt 
    FROM student 
    WHERE batch_id = $batch_id 
      AND section IS NOT NULL 
      AND section != ''
    GROUP BY section 
    ORDER BY cnt DESC
")->fetch_all(MYSQLI_ASSOC);

// TOP 15 PERFORMING STUDENTS (Fully Fixed & Optimized)
$top_students = $conn->query("
    SELECT 
        s.student_id,
        CONCAT(TRIM(CONCAT(s.firstname, ' ', COALESCE(s.middlename,''), ' ', s.lastname, ' ', COALESCE(s.extension_name,'')))) AS name,
        COALESCE(s.section, 'No Section') AS section,
        SEC_TO_TIME(COALESCE(SUM(TIME_TO_SEC(da.hoursRendered)), 0)) AS time_formatted,
        ROUND(COALESCE(SUM(TIME_TO_SEC(da.hoursRendered)), 0) / 3600, 2) AS hours_decimal,
        COALESCE(doc.approved_docs, 0) AS approved_docs,
        COALESCE(journal.journals, 0) AS journals
    FROM student s
    LEFT JOIN daily_attendance da ON s.student_id = da.student_id
    LEFT JOIN (
        SELECT student_id, COUNT(*) AS approved_docs 
        FROM assigned_docs 
        WHERE status = 'Approved' 
        GROUP BY student_id
    ) doc ON s.student_id = doc.student_id
    LEFT JOIN (
        SELECT student_id, COUNT(*) AS journals 
        FROM weeklyjournal 
        GROUP BY student_id
    ) journal ON s.student_id = journal.student_id
    WHERE s.batch_id = $batch_id
    GROUP BY s.student_id, s.firstname, s.middlename, s.lastname, s.extension_name, s.section
    ORDER BY hours_decimal DESC, approved_docs DESC, journals DESC
    LIMIT 15
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chairman Analytics Dashboard | SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.6.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
       
        .card { border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.08); border: none; }
        .stat-card { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            color: white; 
            border-radius: 15px; 
            padding: 25px; 
            text-align: center;
            transition: transform 0.3s;
        }
        .stat-card:hover { transform: translateY(-8px); }
        .badge-rank-1 { background: gold; color: #333; }
        .badge-rank-2 { background: silver; color: #333; }
        .badge-rank-3 { background: #cd7f32; color: white; }
    </style>
</head>
<body>

<div >

    <div class="d-flex justify-content-between align-items-center ">
        <div>
            <h4 class="fw-bold text-dark mb-1">Staff Analytics Dashboard</h4>
            <small class="text-muted ">Batch <?= htmlspecialchars($batch_year) ?> • Ongoing Internship</small>
        </div>
        <span class="badge bg-primary ">BATCH <?= $batch_year ?></span>
    </div>
    <hr>

    <!-- Student Status Cards -->
    <div class="row g-4 mb-5">
        <div class="col-md-3">
            <div class="stat-card text-white">
                <h1 class="display-5 fw-bold"><?= $total_students ?></h1>
                <p class="mb-0 opacity-90">Total Students</p>
            </div>
        </div>
         <div class="col-md-3">
            <div class="stat-card text-white" style="background: linear-gradient(135deg, #ff6b6b);">
                <h1 class="display-5 fw-bold"><?= $pending_students ?></h1>
                <p class="mb-0 opacity-90">Pending Update</p>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card text-white" style="background: linear-gradient(135deg, #11998e, #38ef7d);">
                <h1 class="display-5 fw-bold"><?= $ongoing_students ?></h1>
                <p class="mb-0 opacity-90">Ongoing</p>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card text-white" style="background: linear-gradient(135deg, #11998e, #38ef7d);">
                <h1 class="display-5 fw-bold"><?= $completed_students ?></h1>
                <p class="mb-0 opacity-90">Completed</p>
            </div>
        </div>
       
    </div>

    <div class="row g-4">

        <!-- Document Status Doughnut Chart -->
        <div class="col-lg-6 ">
            <div class="card h-100 border border-1">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-file-alt me-2"></i> Document Submission Status</h5>
                </div>
                <div class="card-body">
                    <canvas id="docChart" height="280"></canvas>
                </div>
            </div>
        </div>

        <!-- Section Distribution Pie Chart -->
        <div class="col-lg-6">
            <div class="card h-100 border border-1">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-users me-2"></i> Students per Section</h5>
                </div>
                <div class="card-body">
                    <canvas id="sectionChart" height="280"></canvas>
                </div>
            </div>
        </div>

        <!-- Document Details Table -->
       <div class="col-12 my-4">
    <div class="card">
        <div class="card-header bg-dark text-white">
            <h5><i class="fas fa-clipboard-list me-2"></i> Document Submission Details</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table text-nowrap table-sm small table-hover mb-0">
                    <thead class="bg-primary text-white">
                        <tr>
                            <th>Document</th>
                            <th>Type</th>
                            <th>Deadline</th>
                            <th class="text-center">Assigned</th>
                            <th class="text-center">Submitted</th>
                            <th class="text-center">Reviewed</th>
                            <th class="text-center">Approved</th>
                            <th class="text-center">Rejected</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($d = $doc_summary->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($d['documentName']) ?></strong></td>

                            <td>
                                <span class="badge bg-secondary">
                                    <?= htmlspecialchars($d['docsType'] ?? 'General') ?>
                                </span>
                            </td>

                            <td>
                                <?= $d['deadline'] ? date('M d, Y', strtotime($d['deadline'])) : '<em>No deadline</em>' ?>
                            </td>

                            <td class="text-center fw-bold"><?= $d['assigned'] ?? 0 ?></td>

                            <td class="text-center fw-bold text-warning">
                                <?= $d['submitted'] ?? 0 ?>
                            </td>

                            <td class="text-center fw-bold text-info">
                                <?= $d['reviewed'] ?? 0 ?>
                            </td>

                            <td class="text-center fw-bold text-success">
                                <?= $d['approved'] ?? 0 ?>
                            </td>

                            <td class="text-center fw-bold text-danger">
                                <?= $d['rejected'] ?? 0 ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>


        <!-- Top Performing Students -->
        <div class="col-12 ">
           
                <div class="card-header p-2 rounded text-white" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                    <h5 class="mb-0"><i class="fas fa-trophy me-2"></i> Top 15 Performing Students</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table text-nowrap table-sm small table-striped align-middle">
                            <thead class="bg-primary text-white">
                                <tr>
                                    <th width="80">Rank</th>
                                    <th>Student Name</th>
                                    <th>Section</th>
                                    <th>Hours Rendered</th>
                                    <th>Approved Docs</th>
                                    <th>Journals</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $rank = 1; while ($t = $top_students->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <span class="badge px-2 py-1 
                                            <?= $rank==1 ? 'badge-rank-1' : ($rank==2 ? 'badge-rank-2' : ($rank==3 ? 'badge-rank-3' : 'bg-secondary')) ?>">
                                            #<?= $rank++ ?>
                                        </span>
                                    </td>
                                    <td class="fw-bold"><?= htmlspecialchars($t['name']) ?></td>
                                    <td><span class="badge bg-light text-dark"><?= $t['section'] ?></span></td>
                                    <td class="text-primary fw-bold"><?= $t['time_formatted'] ?></td>
                                    <td class="text-success text-center fw-bold"><?= $t['approved_docs'] ?></td>
                                    <td class="text-warning text-center fw-bold"><?= $t['journals'] ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
         
        </div>

    </div>
</div>

<!-- Charts -->
<script>
const docData = <?= json_encode(array_values($overall_docs)) ?>;
new Chart(document.getElementById('docChart'), {
    type: 'doughnut',
    data: {
    labels: ['Submitted','Assigned', 'Reviewed',  'Approved', 'Rejected'],
    datasets: [{
        data: docData,
        backgroundColor: [
            
            '#28a745', // Submitted - Greens
            '#ffc107', // Assigned - Yellow
            '#87CEEB', // Reviewed - Blue
            '#0d6efd', // Approved - Blue
            '#dc3545'  // Rejected - Red
        ],
        borderWidth: 3,
        borderColor: '#fff'
    }]
},


    options: {
        responsive: true,
        plugins: {
            legend: { position: 'bottom' },
            title: { display: true, text: 'Overall Document Status', font: {size: 16} }
        }
    }
});

new Chart(document.getElementById('sectionChart'), {
    type: 'pie',
    data: {
        labels: [<?= implode(',', array_map(fn($s) => "'".addslashes($s['section'])."'", $sections)) ?>],
        datasets: [{
            data: [<?= implode(',', array_column($sections, 'cnt')) ?>],
            backgroundColor: ['#ff6384','#36a2eb','#ffce56','#4bc0c0','#9966ff','#ff9f40','#c9cbcf']
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { position: 'right' } }
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>