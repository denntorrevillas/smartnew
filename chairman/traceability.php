<?php

include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

// Fetch all students from the current ONGOING batch
$studentsRes = $conn->query("
    SELECT s.student_id, s.firstname, s.middlename, s.lastname, s.section,
           b.batch_year
    FROM student s
    INNER JOIN batch b ON s.batch_id = b.batch_id
    WHERE b.status = 'Ongoing'
    ORDER BY s.lastname ASC, s.firstname ASC
");

$students = [];
while ($row = $studentsRes->fetch_assoc()) {
    $students[$row['student_id']] = $row;
}

// Fetch all assigned documents for the ongoing batch
$assignedRes = $conn->query("
    SELECT 
        ad.assigned_id, ad.student_id, ad.doc_id, ad.file_path, 
        ad.date_submitted, ad.date_reviewed, ad.date_approved, ad.date_rejected, 
        ad.status, ad.staff_feedback, ad.chairman_feedback,
        d.documentName, d.docsType, d.date_assigned, d.deadline
    FROM assigned_docs ad
    INNER JOIN docs d ON ad.doc_id = d.doc_id
    INNER JOIN batch b ON d.batch_id = b.batch_id
    WHERE b.status = 'Ongoing'
");

$assigned = [];
while ($row = $assignedRes->fetch_assoc()) {
    $assigned[$row['student_id']][] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Document Summary</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
</head>
<body>
<div>
    <h4>Student Document Summary</h4>
    <hr>

    

    <div class="table-responsive">
<table class="table table-bordered table-sm small  text-nowrap table-hover">
    <thead class="text-white text-center" style="background-color:#820000;" >
        <tr>
            <th>Student ID</th>
            <th>Name</th>
            <th>Section</th>
            <th>Total Docs</th>
            <th>Submitted</th>
            <th>Reviewed</th>
            <th>Approved</th>
            <th>Actions</th>
        </tr>
    </thead>

    <tbody>
        <?php foreach ($students as $sid => $student): ?>
            <?php
                $studentDocs = $assigned[$sid] ?? [];
                $totalDocs = count($studentDocs);

                // counters
                $submittedCount = 0;
                $reviewedCount = 0;
                $approvedCount = 0;

                foreach ($studentDocs as $doc) {
                    if ($doc['status'] === 'Submitted') {
                        $submittedCount++;
                    }
                    if ($doc['status'] === 'Reviewed' || $doc['status'] === 'Approved') {
                        $reviewedCount++;
                    }
                    if ($doc['status'] === 'Approved') {
                        $approvedCount++;
                    }
                }
            ?>

            <tr>
                <td><?= htmlspecialchars($sid) ?></td>

                <td>
                    <?= htmlspecialchars($student['lastname'] . ', ' . $student['firstname'] . ' ' . ($student['middlename'] ?? '')) ?>
                </td>

                <td><?= htmlspecialchars($student['section'] ?? '-') ?></td>

                <td class="text-center"><?= $totalDocs ?></td>

                <td class="text-center">
                    <span class="badge bg-warning"><?= $submittedCount ?></span>
                </td>

                <td class="text-center">
                    <span class="badge bg-primary"><?= $reviewedCount ?></span>
                </td>

                <td class="text-center">
                    <span class="badge bg-success"><?= $approvedCount ?></span>
                </td>

                <td class="text-center">
                    <button class="btn btn-sm btn-primary viewDocsBtn"
                        data-student="<?= htmlspecialchars($student['firstname'] . ' ' . $student['lastname']) ?>"
                        data-docs='<?= json_encode($studentDocs, JSON_HEX_QUOT | JSON_HEX_APOS) ?>'>
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </td>
            </tr>

        <?php endforeach; ?>
    </tbody>
</table>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="viewDocsModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalTitle">Student Documents</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <table class="table table-sm small text-nowrap table-bordered align-middle" id="modalTable">
            <thead class="table-dark">
                <tr>
                    <th>Document Name</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Date Submitted</th>
                    <th>Date Reviewed</th>
                    <th>Date Approved</th>
                    <th>Date Rejected</th>
                    <th>File</th>
                    <th>Chairman Feedback</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.viewDocsBtn').forEach(btn => {
    btn.addEventListener('click', () => {
        const studentName = btn.dataset.student;
        const docs = JSON.parse(btn.dataset.docs);
        const tbody = document.querySelector('#modalTable tbody');
        tbody.innerHTML = '';

        docs.forEach(doc => {
            let statusIcon = '';
            let statusColor = '';
            switch(doc.status) {
                case 'Approved':  statusIcon = 'fa-circle-check'; statusColor = 'text-success'; break;
                case 'Reviewed':  statusIcon = 'fa-circle-check'; statusColor = 'text-primary'; break;
                case 'Pending':   statusIcon = 'fa-clock';        statusColor = 'text-warning'; break;
                case 'Rejected':  statusIcon = 'fa-circle-xmark'; statusColor = 'text-danger'; break;
                default:          statusIcon = 'fa-question';     statusColor = 'text-muted';
            }

            const fileLink = doc.file_path 
                ? `<a href="../uploads/${doc.file_path}" target="_blank" class="text-decoration-none">
                     <i class="fa-solid fa-file-lines text-primary"></i>
                   </a>`
                : '<span class="text-muted">No file</span>';

            tbody.innerHTML += `
                <tr>
                    <td><strong>${doc.documentName || '-'}</strong></td>
                    <td>${doc.docsType || '-'}</td>
                    <td><i class="fa-solid ${statusIcon} ${statusColor}"></i> <strong>${doc.status}</strong></td>
                    <td>${doc.date_submitted || '-'}</td>
                    <td>${doc.date_reviewed || '-'}</td>
                    <td>${doc.date_approved || '-'}</td>
                    <td>${doc.date_rejected || '-'}</td>
                    <td class="text-center">${fileLink}</td>
                    <td>${doc.chairman_feedback ? '<em>' + doc.chairman_feedback.replace(/\n/g, '<br>') + '</em>' : '-'}</td>
                </tr>`;
        });

        document.getElementById('modalTitle').textContent = studentName + "'s Documents";
        new bootstrap.Modal(document.getElementById('viewDocsModal')).show();
    });
});
</script>
</body>
</html>