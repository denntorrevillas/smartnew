<?php

include '../db.php';

if (!isset($_SESSION['supervisor_id'])) {
    header("Location: index.php");
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];

// FIXED: Get students assigned via company_supervisor table
$student_query = "
    SELECT DISTINCT s.student_id, s.firstname, s.middlename, s.lastname, s.extension_name
    FROM student s
    JOIN company_supervisor cs ON s.student_id = cs.student_id
    WHERE cs.supervisor_id = ? AND cs.status = 'Approved'
    ORDER BY s.lastname, s.firstname
";
$student_stmt = $conn->prepare($student_query);
$student_stmt->bind_param("i", $supervisor_id);
$student_stmt->execute();
$student_result = $student_stmt->get_result();
$students = $student_result->fetch_all(MYSQLI_ASSOC);
$student_stmt->close();

// FIXED: Get attendance from students assigned via company_supervisor
$attendance_query = "
    SELECT 
        da.duty_id, da.student_id, da.shift, da.date, da.hoursRendered,
        da.amIn, da.amOut, da.pmIn, da.pmOut, da.nightIn, da.nightOut,
        s.firstname, s.middlename, s.lastname, s.extension_name
    FROM daily_attendance da
    JOIN student s ON da.student_id = s.student_id
    JOIN company_supervisor cs ON s.student_id = cs.student_id
    WHERE cs.supervisor_id = ? AND cs.status = 'Approved'
    ORDER BY da.date DESC, s.lastname
";
$stmt = $conn->prepare($attendance_query);
$stmt->bind_param("i", $supervisor_id);
$stmt->execute();
$result = $stmt->get_result();
$attendance_records = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Format time helper
function formatTime($time) {
    if (!$time || $time === '00:00:00') return '—';
    return date('h:i A', strtotime($time));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Students Duty Overview</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        
        .table th {
            background-color: #820000;
            color: white;
            font-weight: 600;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .table-sm th, .table-sm td {
            font-size: 0.875rem;
            padding: 0.5rem;
        }
   
    </style>
</head>
<body>

<div >
    <h4>
        Students Duty Overview
    </h4>
    <hr>

    <!-- Filters -->
    <div class="row g-3 mb-4 align-items-end">
        <div class="col-md-4 col-lg-3">
            <label for="student_id" class="form-label form-label-sm">Select Student</label>
            <select id="student_id" class="form-select form-select-sm">
                <option value="">All Students</option>
                <?php foreach ($students as $s): ?>
                    <?php $name = trim($s['firstname'] . ' ' . ($s['middlename']?:'') . ' ' . $s['lastname'] . ' ' . $s['extension_name']); ?>
                    <option value="<?= $s['student_id'] ?>"><?= htmlspecialchars($name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 col-lg-2">
            <label for="start_date" class="form-label form-label-sm">From</label>
            <input type="date" id="start_date" class="form-control form-control-sm">
        </div>
        <div class="col-md-3 col-lg-2">
            <label for="end_date" class="form-label form-label-sm">To</label>
            <input type="date" id="end_date" class="form-control form-control-sm">
        </div>
    </div>

    <!-- Attendance Table -->
    <div class="table-responsive" style="max-height: 70vh;">
        <table class="table table-sm table-bordered table-hover align-middle" id="attendanceTable">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Student ID</th>
                    <th>Shift</th>
                    <th>Full Name</th>
                    <th>AM In</th>
                    <th>AM Out</th>
                    <th>PM In</th>
                    <th>PM Out</th>
                    <th>Night In</th>
                    <th>Night Out</th>
                    <th>Hours</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($attendance_records)): ?>
                    <tr>
                        <td colspan="11" class="text-center text-muted py-4">
                            No attendance records found.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($attendance_records as $r): 
                        $name = trim($r['firstname'] . ' ' . ($r['middlename']?:'') . ' ' . $r['lastname'] . ' ' . $r['extension_name']);
                    ?>
                        <tr data-student-id="<?= $r['student_id'] ?>" data-date="<?= $r['date'] ?>">
                            <td><?= date("M j, Y", strtotime($r['date'])) ?></td>
                            <td><?= $r['student_id'] ?></td>
                            <td><span class="badge bg-primary"><?= $r['shift'] ?></span></td>
                            <td class="fw-semibold"><?= htmlspecialchars($name) ?></td>
                            <td><?= formatTime($r['amIn']) ?></td>
                            <td><?= formatTime($r['amOut']) ?></td>
                            <td><?= formatTime($r['pmIn']) ?></td>
                            <td><?= formatTime($r['pmOut']) ?></td>
                            <td><?= formatTime($r['nightIn']) ?></td>
                            <td><?= formatTime($r['nightOut']) ?></td>
                            <td class="text-success fw-bold"><?= $r['hoursRendered'] ?: '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function filterTable() {
    const studentId = document.getElementById('student_id').value;
    const start = document.getElementById('start_date').value;
    const end = document.getElementById('end_date').value;
    const rows = document.querySelectorAll('#attendanceTable tbody tr');

    rows.forEach(row => {
        const sid = row.dataset.studentId;
        const date = row.dataset.date;
        let show = true;

        if (studentId && sid !== studentId) show = false;
        if (start && end && date) {
            const d = new Date(date);
            const s = new Date(start);
            const e = new Date(end);
            if (d < s || d > e) show = false;
        }

        row.style.display = show ? '' : 'none';
    });
}

// Attach filters
['student_id', 'start_date', 'end_date'].forEach(id => {
    document.getElementById(id).addEventListener('change', filterTable);
});

// Run once on load
filterTable();
</script>
</body>
</html>