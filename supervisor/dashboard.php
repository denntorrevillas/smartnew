<?php

include '../db.php';

if (!isset($_SESSION['supervisor_id'])) {
    header("Location: login.php");
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];

// Fetch supervisor details (original way)
$sql_sup =  "SELECT firstName, middleName, lastName, email, contact_number FROM supervisor WHERE supervisor_id = ?";
$stmt_sup = $conn->prepare($sql_sup);
$stmt_sup->bind_param("i", $supervisor_id);
$stmt_sup->execute();
$result_sup = $stmt_sup->get_result();
$supervisor = $result_sup->fetch_assoc();
$stmt_sup->close();

$supervisor_name = trim($supervisor['firstName'] . ' ' . $supervisor['middleName'] . ' ' . $supervisor['lastName']);

// ===================================================================
// FIXED: Get students from company_supervisor table (this is the real link!)
// ===================================================================
$sql_students = "
    SELECT DISTINCT st.student_id, st.firstname, st.middlename, st.lastname, st.extension_name,
           st.section, st.batch_id, st.profile_picture
    FROM student st
    INNER JOIN company_supervisor cs ON st.student_id = cs.student_id
    WHERE cs.supervisor_id = ? AND cs.status = 'Approved'
    ORDER BY st.lastname, st.firstname
";

$stmt_students = $conn->prepare($sql_students);
$stmt_students->bind_param("i", $supervisor_id);
$stmt_students->execute();
$result_students = $stmt_students->get_result();

// Original array structure — unchanged
$students_data = [];

while ($student = $result_students->fetch_assoc()) {
    $student_id = $student['student_id'];
    $full_name = trim($student['firstname'] . ' ' . $student['middlename'] . ' ' . $student['lastname'] . ' ' . $student['extension_name']);
    $section = $student['section'];
    $batch_id = $student['batch_id'];

    // TOTAL HOURS (original query — kept exactly)
    $sql_total = "SELECT SEC_TO_TIME(SUM(TIME_TO_SEC(hoursRendered))) AS total_time,
                         SUM(TIME_TO_SEC(hoursRendered)) AS total_seconds
                  FROM daily_attendance WHERE student_id = ?";
    $stmt_total = $conn->prepare($sql_total);
    $stmt_total->bind_param("i", $student_id);
    $stmt_total->execute();
    $res_total = $stmt_total->get_result();
    $total_row = $res_total->fetch_assoc();
    $total_hours_time = $total_row['total_time'] ?? '00:00:00';
    $total_hours_seconds = $total_row['total_seconds'] ?? 0;
    $stmt_total->close();

    // REQUIRED HOURS FROM BATCH (original)
    $sql_required = "SELECT required_hours FROM batch WHERE batch_id = ? LIMIT 1";
    $stmt_req = $conn->prepare($sql_required);
    $stmt_req->bind_param("i", $batch_id);
    $stmt_req->execute();
    $res_req = $stmt_req->get_result();
    $req_row = $res_req->fetch_assoc();
    $required_hours = $req_row['required_hours'] ?? 480;
    $stmt_req->close();
    $required_seconds = $required_hours * 3600;
    $progress = $required_seconds > 0 ? min(100, ($total_hours_seconds / $required_seconds) * 100) : 0;

    // LAST 7 ATTENDANCE RECORDS (original logic)
    $sql_att = "SELECT duty_id, date, shift, amIn, amOut, pmIn, pmOut, nightIn, nightOut, hoursRendered 
                FROM daily_attendance WHERE student_id = ? 
                ORDER BY date DESC LIMIT 7";
    $stmt_att = $conn->prepare($sql_att);
    $stmt_att->bind_param("i", $student_id);
    $stmt_att->execute();
    $res_att = $stmt_att->get_result();
    $attendance = [];
    while ($att = $res_att->fetch_assoc()) {
        $attendance[] = $att;
    }
    $stmt_att->close();

    // DOCUMENTS (original query)
    $sql_docs = "SELECT a.doc_id, d.documentName, d.deadline, a.status, a.date_submitted, a.date_approved, a.date_rejected
                 FROM assigned_docs a
                 JOIN docs d ON a.doc_id = d.doc_id
                 WHERE a.student_id = ? ORDER BY d.deadline ASC";
    $stmt_docs = $conn->prepare($sql_docs);
    $stmt_docs->bind_param("i", $student_id);
    $stmt_docs->execute();
    $res_docs = $stmt_docs->get_result();
    $documents = [];
    while ($doc = $res_docs->fetch_assoc()) {
        $status_class = match(strtolower($doc['status'] ?? '')) {
            'approved' => 'status-approved',
            'rejected' => 'status-rejected',
            'submitted' => 'status-submitted',
            default => 'status-pending'
        };
        $documents[] = [
            'documentName' => $doc['documentName'],
            'status' => ucfirst($doc['status'] ?? 'Not Started'),
            'status_class' => $status_class,
            'date_submitted' => $doc['date_submitted'],
            'date_approved' => $doc['date_approved'],
            'date_rejected' => $doc['date_rejected'],
            'deadline' => $doc['deadline']
        ];
    }
    $stmt_docs->close();

    // WEEKLY JOURNAL (original)
    $sql_journals = "SELECT weekNo, dateStarted, dateEnded, journal, image, days_rendered, feedback
                     FROM weeklyjournal WHERE student_id = ? ORDER BY weekNo ASC";
    $stmt_journals = $conn->prepare($sql_journals);
    $stmt_journals->bind_param("i", $student_id);
    $stmt_journals->execute();
    $res_journals = $stmt_journals->get_result();
    $journals = [];
    while ($journal = $res_journals->fetch_assoc()) {
        $journals[] = $journal;
    }
    $stmt_journals->close();

    // Original array push — 100% unchanged structure
    $students_data[] = [
        'full_name' => $full_name,
        'section' => $section,
        'total_hours_time' => $total_hours_time,
        'progress' => $progress,
        'required_hours' => $required_hours,
        'attendance' => $attendance,
        'documents' => $documents,
        'journals' => $journals,
        'profile_picture' => $student['profile_picture']
    ];
}

$stmt_students->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supervisor Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <!-- Your original inline styles preserved -->
    <style>
        .status-approved { background-color: #28a745; color: white; }
        .status-rejected { background-color: #dc3545; color: white; }
        .status-submitted { background-color: #ffc107; color: black; }
        .status-pending { background-color: #6c757d; color: white; }
    </style>
</head>
<body class="bg-light">

<div>
    <h4></i> Welcome, <?= htmlspecialchars($supervisor_name) ?></h4>
    <hr>

    <?php if (empty($students_data)): ?>
        <div class="alert alert-warning text-center">
            <h5>No assigned students yet.</h5>
            <p>Students will appear here once approved by the Chairman.</p>
        </div>
    <?php else: ?>
        <?php foreach ($students_data as $student): ?>
        <div class="card mb-4 shadow-sm">
            <div class="card-header bg-danger text-white d-flex align-items-center">
                <img src="../uploads/profile/<?= $student['profile_picture'] ?: 'default.png' ?>" 
                     class="rounded-circle me-3 shadow-sm border border-1" alt="" style="width: 100px; height: 100px; object-fit: cover;">
                <div>
                    <h5 class="mb-0"><?= htmlspecialchars($student['full_name']) ?></h5>
                    <small>Section <?= $student['section'] ?> • Required: <?= $student['required_hours'] ?> hrs</small>
                </div>
            </div>
            <div class="card-body">
                <!-- Hours Progress -->
                <div class="mb-3">
                    <strong>Total Hours Rendered:</strong> <?= $student['total_hours_time'] ?>
                    <div class="progress mt-2" style="height: 25px;">
                        <div class="progress-bar bg-success" style="width: <?= $student['progress'] ?>%">
                            <?= number_format($student['progress'], 1) ?>%
                        </div>
                    </div>
                </div>

                <!-- Recent Attendance -->
                <h6>Recent Attendance</h6>
                <table class="table table-sm table-bordered">
                    <thead><tr><th>Date</th><th>Shift</th><th>Hours</th></tr></thead>
                    <tbody>
                        <?php foreach ($student['attendance'] as $att): ?>
                        <tr>
                            <td><?= date("M j, Y", strtotime($att['date'])) ?></td>
                            <td><?= $att['shift'] ?></td>
                            <td><?= $att['hoursRendered'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Documents -->
                <h6 class="mt-4">Document Status</h6>
                <div class="row">
                    <?php foreach ($student['documents'] as $doc): ?>
                    <div class="col-md-6 mb-2">
                        <span class="badge <?= $doc['status_class'] ?> p-2">
                            <?= $doc['documentName'] ?>: <?= $doc['status'] ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Journals Preview -->
                <h6 class="mt-4">Recent Journals</h6>
                <?php if (!empty($student['journals'])): ?>
                    <?php foreach (array_slice($student['journals'], -3) as $j): ?>
                    <div class="border-start border-danger ps-3 mb-3">
                        <strong>Week <?= $j['weekNo'] ?></strong>
                        <small>(<?= date("M j", strtotime($j['dateStarted'])) ?> - <?= date("M j", strtotime($j['dateEnded'])) ?>)</small>
                        <p class="small"><?= strlen($j['journal']) > 120 ? substr(htmlspecialchars($j['journal']), 0, 120).'...' : htmlspecialchars($j['journal']) ?></p>
                        <?php if ($j['image']): ?>
                            <img src="../uploads/journals/<?= $j['image'] ?>" class="img-thumbnail" style="max-height:80px;">
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted">No journals submitted yet.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>