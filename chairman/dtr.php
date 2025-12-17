<?php

include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php"); exit();
}

// Get ongoing batch
$batch = $conn->query("SELECT batch_id FROM batch WHERE status='Ongoing' LIMIT 1")->fetch_assoc();
if (!$batch) die("No ongoing batch found.");
$batch_id = $batch['batch_id'];

// Fetch all students + company + supervisor + total hours
$students = $conn->query("
    SELECT 
        s.student_id,
        s.profile_picture,
        CONCAT(s.lastname, ', ', s.firstname, ' ', IFNULL(s.middlename,'')) AS fullname,
        s.section,
        c.company_name,
        CONCAT(sup.firstName, ' ', sup.lastName) AS supervisor,
        COALESCE(
            CONCAT(
                FLOOR(SUM(TIME_TO_SEC(da.hoursRendered)) / 3600), 'h ',
                LPAD(FLOOR((SUM(TIME_TO_SEC(da.hoursRendered)) % 3600) / 60), 2, '0'), 'm'
            ), '0h 00m'
        ) AS total_hours
    FROM student s
    LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    LEFT JOIN company c ON c.company_id = cs.company_id
    LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
    LEFT JOIN daily_attendance da ON da.student_id = s.student_id
    WHERE s.batch_id = $batch_id
    GROUP BY s.student_id
    ORDER BY s.lastname, s.firstname
");

// Preload all attendance records for modal
$all_attendance = [];
$result = $conn->query("SELECT student_id, date, shift, amIn, amOut, pmIn, pmOut, nightIn, nightOut, hoursRendered 
                        FROM daily_attendance WHERE student_id IN (SELECT student_id FROM student WHERE batch_id = $batch_id) 
                        ORDER BY date DESC");
while ($row = $result->fetch_assoc()) {
    $all_attendance[$row['student_id']][] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daily Attendance</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <style>
        body { background: #f4f6f9; }
        .table img { width: 30px; height: 30px; object-fit: cover; }
    </style>
</head>
<body>

<div>
    <h4>
        Daily Attendance Monitor
    </h4>
    <hr>

    <div class="table-responsive">
        <table class="table table-sm small fw-semibold table-bordered text-nowrap table-hover align-middle">
            <thead style="background:#820000" class="text-white">
                <tr>
                    <th>Photo</th>
                    <th>Student Name</th>
                    <th>Section</th>
                    <th>Company</th>
                    <th>Supervisor</th>
                    <th>Total Hours</th>
                    <th>View</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($s = $students->fetch_assoc()): ?>
                <tr>
                    <td class="text-center">
                        <img src="../uploads/profile/<?= htmlspecialchars($s['profile_picture'] ?? 'default.png') ?>" 
                             class="rounded-circle border" 
                             onerror="this.src='../uploads/profile/default.png'">
                    </td>
                    <td class="fw-semibold"><?= htmlspecialchars($s['fullname']) ?></td>
                    <td><?= htmlspecialchars($s['section'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($s['company_name'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($s['supervisor'] ?? '-') ?></td>
                    <td class="text-center fw-bold text-primary"><?= $s['total_hours'] ?></td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-primary" 
                                onclick="showAttendance('<?= $s['student_id'] ?>','<?= addslashes($s['fullname']) ?>','<?= addslashes($s['company_name'] ?? 'None') ?>','<?= addslashes($s['supervisor'] ?? 'None') ?>')">
                            <i class="fa-solid fa-eye"></i>
                        </button>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="attendanceModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Attendance Records</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="modalBody">
                <div class="text-center py-5 text-muted">Click "View" to see attendance</div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Preloaded attendance data
const attendanceData = <?= json_encode($all_attendance, JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

function showAttendance(student_id, name, company, supervisor) {
    const records = attendanceData[student_id] || [];
    
    document.getElementById('modalTitle').textContent = `${name} — ${company} (Supervisor: ${supervisor})`;

    let table = `
        <div class="table-responsive">
            <table class="table table-sm text-nowrap table-bordered text-center small">
                <thead class="table-dark">
                    <tr>
                        <th>Date</th>
                        <th>Shift</th>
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
    `;

    if (records.length === 0) {
        table += `<tr><td colspan="9" class="text-muted py-4">No attendance recorded yet.</td></tr>`;
    } else {
        records.forEach(r => {
            const format = t => t && t !== '00:00:00' ? new Date('2000-01-01 ' + t).toLocaleTimeString('en-US', {hour: 'numeric', minute: '2-digit'}) : '—';
            const hrs = r.hoursRendered && r.hoursRendered !== '00:00:00' ? r.hoursRendered.substring(0,5) : '0h 0m';

            table += `
                <tr>
                    <td><strong>${new Date(r.date).toLocaleDateString('en-US', {weekday:'short', month:'short', day:'numeric'})}</strong></td>
                    <td>${r.shift || '—'}</td>
                    <td>${format(r.amIn)}</td>
                    <td>${format(r.amOut)}</td>
                    <td>${format(r.pmIn)}</td>
                    <td>${format(r.pmOut)}</td>
                    <td>${format(r.nightIn)}</td>
                    <td>${format(r.nightOut)}</td>
                    <td class="fw-bold text-success">${hrs}</td>
                </tr>`;
        });
    }

    table += `</tbody></table></div>`;
    document.getElementById('modalBody').innerHTML = table;

    new bootstrap.Modal(document.getElementById('attendanceModal')).show();
}
</script>

</body>
</html>