<?php

include '../db.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['student_id'];

// === 1. Get Student + Batch Info ===
$stmt = $conn->prepare("
    SELECT 
        s.student_id, s.firstname, s.lastname, s.batch_id,
        b.batch_year, b.required_hours
    FROM student s 
    LEFT JOIN batch b ON s.batch_id = b.batch_id 
    WHERE s.student_id = ? 
    LIMIT 1
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

$student_id = $student['student_id'];
$student_name = $student['firstname'] . ' ' . $student['lastname'];
$batch_id = $student['batch_id'];
$batch_year = $student['batch_year'];
$required_hours = $student['required_hours'] ?? 729;

// === 2. TOTAL HOURS RENDERED (TIME → DECIMAL) ===
$stmt = $conn->prepare("
    SELECT SEC_TO_TIME(SUM(TIME_TO_SEC(hoursRendered))) AS total_time 
    FROM daily_attendance 
    WHERE student_id = ? AND hoursRendered IS NOT NULL
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$total_time_str = $stmt->get_result()->fetch_assoc()['total_time'] ?? '00:00:00';
$stmt->close();

function time_to_decimal($time) {
    if (!$time || $time === '00:00:00') return 0.0;
    list($h, $m, $s) = array_map('intval', explode(':', $time));
    return $h + ($m / 60) + ($s / 3600);
}
$total_hours_decimal = time_to_decimal($total_time_str);
$progress_percent = $required_hours > 0 ? min(100, ($total_hours_decimal / $required_hours) * 100) : 0;

// === 3. WEEKLY HOURS (Last 10 Weeks) - DECIMAL + ROUND(2) ===
$weekly_hours_data = [];
$weekly_labels = [];

for ($i = 9; $i >= 0; $i--) {
    $date = new DateTime();
    $date->setISODate(date('Y'), date('W') - $i);
    $year = $date->format('Y');
    $week = $date->format('W');
    if ($i > 0 && $week > date('W')) $year--;

    $stmt = $conn->prepare("
        SELECT SEC_TO_TIME(SUM(TIME_TO_SEC(hoursRendered))) AS week_time
        FROM daily_attendance
        WHERE student_id = ? 
          AND YEAR(date) = ? 
          AND WEEK(date, 1) = ?
          AND hoursRendered IS NOT NULL
    ");
    $stmt->bind_param("iii", $student_id, $year, $week);
    $stmt->execute();
    $week_time = $stmt->get_result()->fetch_assoc()['week_time'] ?? '00:00:00';
    $weekly_hours_data[] = round(time_to_decimal($week_time), 2);
    $stmt->close();

    $label = $i == 0 ? 'This Week' : ($i == 1 ? 'Last Week' : "$i Wk Ago");
    $weekly_labels[] = $label;
}
$weekly_hours_data = array_reverse($weekly_hours_data);
$weekly_labels = array_reverse($weekly_labels);

// === 4. MONTHLY HOURS (Last 6 Months) ===
$monthly_hours = [];
$monthly_labels = [];

for ($m = 5; $m >= 0; $m--) {
    $date = date('Y-m-01', strtotime("-$m month"));
    $year = date('Y', strtotime($date));
    $month = date('m', strtotime($date));

    $stmt = $conn->prepare("
        SELECT SEC_TO_TIME(SUM(TIME_TO_SEC(hoursRendered))) AS month_time
        FROM daily_attendance
        WHERE student_id = ? 
          AND YEAR(date) = ? 
          AND MONTH(date) = ?
          AND hoursRendered IS NOT NULL
    ");
    $stmt->bind_param("iii", $student_id, $year, $month);
    $stmt->execute();
    $month_time = $stmt->get_result()->fetch_assoc()['month_time'] ?? '00:00:00';
    $monthly_hours[] = round(time_to_decimal($month_time), 2);
    $stmt->close();

    $monthly_labels[] = date('M', strtotime("-$m month"));
}

// === 5. JOURNALS, DOCS, PENDING ===
$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM weeklyjournal WHERE student_id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$weekly_journal = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM docs WHERE batch = ?");
$stmt->bind_param("i", $batch_year);
$stmt->execute();
$total_requirements = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$stmt = $conn->prepare("
    SELECT COUNT(*) AS submitted 
    FROM assigned_docs ad 
    JOIN docs d ON ad.doc_id = d.doc_id 
    WHERE ad.student_id = ? AND ad.status IN ('Approved', 'Reviewed', 'Rejected')
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$requirements_submitted = $stmt->get_result()->fetch_assoc()['submitted'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) AS pending FROM assigned_docs WHERE student_id = ? AND status = 'Assigned'");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$pending_documents = $stmt->get_result()->fetch_assoc()['pending'];
$stmt->close();

// === 6. DOCUMENT STATUS: Assigned, Reviewed, Approved, Rejected ===
$doc_status = ['Assigned' => 0, 'Reviewed' => 0, 'Approved' => 0, 'Rejected' => 0];
$stmt = $conn->prepare("
    SELECT status, COUNT(*) AS count 
    FROM assigned_docs 
    WHERE student_id = ? 
    GROUP BY status
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    if (isset($doc_status[$row['status']])) {
        $doc_status[$row['status']] = (int)$row['count'];
    }
}
$stmt->close();

// === 7. SHIFT ATTENDANCE ===
$shifts = ['AM' => 0, 'PM' => 0, 'Night' => 0];
$stmt = $conn->prepare("
    SELECT 
        SUM(CASE WHEN amIn IS NOT NULL OR amOut IS NOT NULL THEN 1 ELSE 0 END) AS AM,
        SUM(CASE WHEN pmIn IS NOT NULL OR pmOut IS NOT NULL THEN 1 ELSE 0 END) AS PM,
        SUM(CASE WHEN nightIn IS NOT NULL OR nightOut IS NOT NULL THEN 1 ELSE 0 END) AS Night
    FROM daily_attendance WHERE student_id = ?
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$shift_data = $stmt->get_result()->fetch_assoc();
$shifts['AM'] = (int)$shift_data['AM'];
$shifts['PM'] = (int)$shift_data['PM'];
$shifts['Night'] = (int)$shift_data['Night'];
$stmt->close();

// === 8. RECENT DAILY ATTENDANCE (Last 5) ===
$recent_attendance = [];
$stmt = $conn->prepare("
    SELECT date, hoursRendered, shift
    FROM daily_attendance 
    WHERE student_id = ? AND hoursRendered > '00:00:00'
    ORDER BY date DESC LIMIT 5
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $recent_attendance[] = $row;
}
$stmt->close();

// === 9. RECENT WEEKLY JOURNALS (Last 5) ===
$recent_journals = [];
$stmt = $conn->prepare("
    SELECT weekNo, dateStarted, journal, dateEnded
    FROM weeklyjournal 
    WHERE student_id = ?
    ORDER BY dateStarted DESC LIMIT 5
");


$stmt->bind_param("i", $student_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $recent_journals[] = $row;
}
$stmt->close();

$stmt = $conn->prepare("SELECT status FROM student WHERE student_id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$stmt->bind_result($status);
$stmt->fetch();
$stmt->close();

if ($status !== 'Ongoing') {
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        Swal.fire({icon:'warning',title:'Access Denied',text:'Update your account in Settings first.',confirmButtonText:'OK'})
        .then(() => location.href = '?page=settings');
    </script>";
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($student_name) ?> - OJT Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* .card:hover { transform: translateY(-5px); } */
        .stat-card h3 { font-family: 'Courier New', monospace; }
        .chart-container { height: 280px; }
        .time-display { font-weight: bold; color: #fff; }
        .badge-shift { font-size: 0.65rem; }
    </style>
</head>
<body>
<!-- 
<nav class="navbar navbar-dark bg-primary shadow-sm">
    <div class="container-fluid">
        <span class="navbar-brand mb-0 h1"><i class="fas fa-graduation-cap"></i> OJT Portal</span>
        <div class="text-white"><i class="fas fa-user"></i> <?= htmlspecialchars($student_name) ?> (Batch <?= $batch_year ?>)</div>
    </div>
</nav> -->

<div class="d-flex row justify-content-between align-items-center">
    <h4 class="col-md-6">Your Dashboard</h4>
    <div class="text-lg-end text-start col-md-6 text-muted"><i class="fas fa-user"></i> <?= htmlspecialchars($student_name) ?>
    <br></div>

</div><hr>

<div>


    <!-- Stats Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-1 opacity-75">Total Hours</h6>
                        <h3 class="mb-0 time-display"><?= $total_time_str ?></h3>
                        <small>of <?= $required_hours ?>:00:00</small>
                    </div>
                    <i class="fas fa-clock fa-2x opacity-75"></i>
                </div>
                <!-- <div class="progress mt-2">
                    <div class="progress-bar bg-white" style="width: <?= round($progress_percent, 1) ?>%"></div>
                </div> -->
            </div>
        </div>

        <div class="col-md-3">
            <div class="card bg-success text-white p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-1 opacity-75">Journals</h6>
                        <h3 class="mb-0"><?= $weekly_journal ?></h3>
                        <small>submitted</small>
                    </div>
                    <i class="fas fa-book fa-2x opacity-75"></i>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card bg-warning text-dark p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-1 opacity-75">Requirements</h6>
                        <h3 class="mb-0"><?= $requirements_submitted ?> / <?= $total_requirements ?></h3>
                        <small>completed</small>
                    </div>
                    <i class="fas fa-file-check fa-2x opacity-75"></i>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card bg-secondary text-white p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-1 opacity-75">Assigned</h6>
                        <h3 class="mb-0"><?= $doc_status['Assigned'] ?></h3>
                        <small>documents</small>
                    </div>
                    <i class="fas fa-clipboard-list fa-2x opacity-75"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="row mt-4 mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body text-center">
                    <h5><i class="fas fa-tasks text-success"></i> OJT Progress</h5>
                    <div class="progress mb-3" style="height: 32px; border-radius: 16px;">
                        <div class="progress-bar bg-success text-white fw-bold" style="width: <?= round($progress_percent, 1) ?>%">
                            <?= number_format($total_hours_decimal, 2) ?> / <?= $required_hours ?> hrs (<?= round($progress_percent, 1) ?>%)
                        </div>
                    </div>
                    <p class="mb-0">
                        <strong><?= number_format($required_hours - $total_hours_decimal, 2) ?></strong> hours remaining
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Weekly Hours Chart -->
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header bg-white border-0 pb-0">
                    <h5><i class="fas fa-chart-line text-primary"></i> Weekly Hours Trend</h5>
                </div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="weeklyChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Document Status Chart -->
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header bg-white border-0 pb-0">
                    <h5><i class="fas fa-pie-chart text-success"></i> Document Status</h5>
                </div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="docStatusChart"></canvas>
                    </div>
                    <div class="mt-3 text-center small">
                        <span class="badge bg-secondary me-2">Assigned: <?= $doc_status['Assigned'] ?></span>
                        <span class="badge bg-info me-2">Reviewed: <?= $doc_status['Reviewed'] ?></span>
                        <span class="badge bg-success me-2">Approved: <?= $doc_status['Approved'] ?></span>
                        <span class="badge bg-danger">Rejected: <?= $doc_status['Rejected'] ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Monthly & Shift -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-white border-0 pb-0">
                    <h5><i class="fas fa-chart-bar text-info"></i> Monthly Hours</h5>
                </div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="monthlyChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-white border-0 pb-0">
                    <h5><i class="fas fa-calendar-check text-purple"></i> Shift Attendance</h5>
                </div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="shiftChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activities -->
    <div class="row mt-4 g-4">
        <!-- Recent Daily Attendance -->
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header bg-white">
                    <h5><i class="fas fa-clock text-primary"></i> Recent Daily Attendance</h5>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <?php foreach ($recent_attendance as $att): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge badge-shift bg-<?= $att['shift']=='Day'?'success':($att['shift']=='Night'?'dark':'info') ?> me-2">
                                        <?= substr($att['shift'], 0, 1) ?>
                                    </span>
                                    <strong><?= $att['hoursRendered'] ?></strong> hrs
                                </div>
                                <small class="text-muted"><?= date('M j, Y', strtotime($att['date'])) ?></small>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($recent_attendance)): ?>
                            <div class="list-group-item text-center text-muted">No attendance yet</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Weekly Journals -->
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header bg-white">
                    <h5><i class="fas fa-book text-success"></i> Recent Weekly Journals</h5>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <?php foreach ($recent_journals as $jr): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <strong>Week <?= $jr['weekNo'] ?></strong>
                                    <small class="text-muted d-block">
                                        <?= date('M j', strtotime($jr['dateStarted'])) ?> - <?= date('M j', strtotime($jr['dateEnded'])) ?>
                                    </small>
                                </div>
                             
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($recent_journals)): ?>
                            <div class="list-group-item text-center text-muted">No journals yet</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Progress Summary -->
    
</div>

<!-- Charts -->
<script>
// Weekly Hours Chart with Tooltip in Xh Ym
new Chart(document.getElementById('weeklyChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode($weekly_labels) ?>,
        datasets: [{
            label: 'Hours Rendered',
            data: <?= json_encode($weekly_hours_data) ?>,
            borderColor: '#0d6efd',
            backgroundColor: 'rgba(13, 110, 253, 0.1)',
            fill: true,
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: { 
            y: { 
                beginAtZero: true,
                title: { display: true, text: 'Hours (decimal)' }
            } 
        },
        plugins: {
            tooltip: {
                callbacks: {
                    label: function(context) {
                        let hours = context.parsed.y;
                        let h = Math.floor(hours);
                        let m = Math.round((hours - h) * 60);
                        return `${h}h ${m}m rendered`;
                    }
                }
            },
            legend: { position: 'bottom' }
        }
    }
});

// Document Status Chart
new Chart(document.getElementById('docStatusChart'), {
    type: 'doughnut',
    data: {
        labels: ['Assigned', 'Reviewed', 'Approved', 'Rejected'],
        datasets: [{
            data: [
                <?= $doc_status['Assigned'] ?>,
                <?= $doc_status['Reviewed'] ?>,
                <?= $doc_status['Approved'] ?>,
                <?= $doc_status['Rejected'] ?>
            ],
            backgroundColor: ['#6c757d', '#0dcaf0', '#198754', '#dc3545'],
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } }
    }
});

// Monthly Hours
new Chart(document.getElementById('monthlyChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($monthly_labels) ?>,
        datasets: [{
            label: 'Hours',
            data: <?= json_encode($monthly_hours) ?>,
            backgroundColor: '#198754'
        }]
    },
    options: { 
        responsive: true, 
        maintainAspectRatio: false,
        plugins: { tooltip: { callbacks: { label: ctx => `${ctx.parsed.y}h rendered` } } }
    }
});

// Shift Attendance
new Chart(document.getElementById('shiftChart'), {
    type: 'bar',
    data: {
        labels: ['Morning', 'Afternoon', 'Night'],
        datasets: [{
            label: 'Days',
            data: [<?= $shifts['AM'] ?>, <?= $shifts['PM'] ?>, <?= $shifts['Night'] ?>],
            backgroundColor: ['#0d6efd', '#198754', '#6f42c1']
        }]
    },
    options: { responsive: true, maintainAspectRatio: false }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>