<?php
include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Staff') {
    header("Location: login.php");
    exit();
}

// Handle status update (AJAX-friendly + secure)
$updateSuccess = false;
$updateMessage = '';

if (isset($_POST['update_status'])) {
    $id = intval($_POST['cs_id']);
    $status = $_POST['new_status']; // Pending, Approved, Reject

    // Validate status
    if (!in_array($status, ['Pending', 'Approved', 'Reject'])) {
        $updateMessage = "Invalid status.";
    } else {
        $stmt = $conn->prepare("UPDATE company_supervisor SET status = ?, date_approved = NOW() WHERE company_supervisor_id = ?");
        $stmt->bind_param("si", $status, $id);
        
        if ($stmt->execute()) {
            $updateSuccess = true;
            $updateMessage = "Status updated to <strong>$status</strong> successfully!";
              echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Student Workplace status has been updated",
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
        } else {
            $updateMessage = "Failed to update status.";
        }
        $stmt->close();
    }
}

// Fetch assignments (only current ongoing batch)
$assignments = $conn->query("
    SELECT 
    cs.company_supervisor_id,
    cs.status,
    cs.date_approved,
    cs.date_requested,
    s.student_id,
    s.extension_name,
    CONCAT(s.lastname, ', ', s.firstname, ' ', COALESCE(s.middlename, '')) AS student_name,
    COALESCE(c.company_name, 'Not Assigned Yet') AS company_name,
    CONCAT(COALESCE(sup.firstName,''), ' ', COALESCE(sup.lastName,'')) AS supervisor_name
FROM student s
JOIN batch b ON s.batch_id = b.batch_id
LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id
LEFT JOIN company c ON cs.company_id = c.company_id
LEFT JOIN supervisor sup ON cs.supervisor_id = sup.supervisor_id
WHERE b.status = 'Ongoing'
ORDER BY s.lastname ASC, cs.company_supervisor_id DESC;

");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workplace Assignment Approval</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .table th { background: #820000; color: white; }
        .badge-pending { background: #ffc107; color: #212529; }
        .badge-approved { background: #28a745; color: white; }
        .badge-rejected { background: #dc3545; color: white; }
        .btn-primary:hover { background: #680000; border-color: #680000; }
    </style>
</head>
<body class="bg-light">
<div>
    <h4 class="">
        Assignment Approval
    </h4>
    <hr>

    <!-- Success/Error Alert from PHP -->
    <?php if ($updateSuccess): ?>
        <script>
            Swal.fire({
                icon: 'success',
                title: 'Success!',
                html: '<?= $updateMessage ?>',
                timer: 2000,
                showConfirmButton: false
            });
        </script>
    <?php elseif (!empty($updateMessage)): ?>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: '<?= $updateMessage ?>'
            });
        </script>
    <?php endif; ?>

    <div class="row mb-3">
        <div class="col-md-4">
            <input type="text" id="searchStudent" class="form-control form-control-sm shadow-sm" 
                   placeholder="Search student, company, or supervisor..." autocomplete="off">
        </div>
    </div>

    <?php if ($assignments->num_rows == 0): ?>
        <div class="alert alert-info text-center py-5 rounded-3 shadow-sm">
            <i class="fas fa-info-circle fa-2x mb-3"></i><br>
            <strong>No workplace assignments found for the current batch.</strong>
        </div>
    <?php else: ?>
       
          
<div class="table-responsive">
    <table id="Students" class="text-nowrap table table-bordered small table-sm table-hover align-middle mb-0">
        <thead class="text-white" style="background: #820000;">
            <tr>
                <th width="5%">#</th>
                <th>Student ID</th>
                <th>Student Name</th>
                <th>Suffix</th>
                <th>Current Company</th>
                <th>Supervisor</th>
                <th>Requested On</th>
                <th>Approved On</th>
                <th width="12%">Status</th>
                <th width="10%">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no = 1; 
            while ($row = $assignments->fetch_assoc()): 
                $status = $row['status'] ?? 'Pending';

                // Clean and normalize status
                $displayStatus = match(trim($status)) {
                    'Approved'         => 'Approved',
                    'Reject'           => 'Rejected',
                    'Transferred'      => 'Transferred',
                    'Transfer Pending' => 'Transfer Pending',
                    default            => 'Pending'
                };

                // Beautiful badge colors
                $badgeClass = match(trim($status)) {
                    'Approved'         => 'bg-success text-white',
                    'Transferred'      => 'bg-primary text-white',        // Deep blue
                    'Transfer Pending' => 'bg-info text-white',          // Cyan
                    'Reject'           => 'bg-danger text-white',
                    default            => 'bg-warning text-dark'          // Yellow for pending
                };

                // Format dates nicely
                $requestedDate = !empty($row['date_requested']) && $row['date_requested'] !== '0000-00-00' 
                    ? date('M d, Y', strtotime($row['date_requested'])) 
                    : '';

                $approvedDate = !empty($row['date_approved']) && $row['date_approved'] !== '0000-00-00'
                    ? date('M d, Y', strtotime($row['date_approved']))
                    : '';
            ?>
                <tr class="align-middle">
                    <td class="text-center fw-bold"><?= $no++ ?></td>
                    <td><strong><?= htmlspecialchars($row['student_id']) ?></strong></td>
                    <td><?= htmlspecialchars($row['student_name']) ?></td>
                    <td class="text-center"><?= htmlspecialchars($row['extension_name'] ?: '') ?></td>
                    <td><?= htmlspecialchars($row['company_name'] ?: '') ?></td>
                    <td><?= htmlspecialchars($row['supervisor_name'] ?: '') ?></td>
                    <td class="text-center"><?= $requestedDate ?></td>
                    <td class="text-center"><?= $approvedDate ?></td>
                    <td class="text-center">
                        <span class="badge <?= $badgeClass ?>">
                            <?= $displayStatus ?>
                        </span>
                    </td>
                    <td class="text-center">
                        <button type="button" 
                                class="btn btn-primary btn-sm shadow-sm" 
                                data-bs-toggle="modal" 
                                data-bs-target="#statusModal"
                                onclick="setModalData(
                                    <?= (int)$row['company_supervisor_id'] ?>,
                                    '<?= addslashes(htmlspecialchars($row['student_name'])) ?>',
                                    '<?= addslashes(htmlspecialchars($row['company_name'])) ?>',
                                    '<?= addslashes($status) ?>'
                                )">
                            <i class="fas fa-pen-to-square"></i>
                        </button>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>
       
    <?php endif; ?>
</div>

<!-- Modal -->
<div class="modal fade" id="statusModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title"> Update Status</h5>
                <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body text-center">
                    <input type="hidden" name="cs_id" id="cs_id">

                    <div>
                        <h5 id="modalStudent" class="fw-bold text-dark"></h5>
                        <p class="text-muted small" id="modalCompany"></p>
                    </div>

                    <hr class="">

                    <label class="form-label fw-bold">New Status</label>
                    <select name="new_status" id="statusSelect" class="form-select form-select-sm text-center" required>
                        <option value="Pending" disabled>Pending</option>
                        <option value="Transferred" disabled>Transferred</option>
                        <option value="Approved">Approved</option>
                        <option value="Reject">Rejected</option>
                    </select>

                    <button type="submit" name="update_status" class="btn btn-success btn-sm px-5">
                        <i class="fas fa-check"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function setModalData(id, student, company, currentStatus) {
    document.getElementById('cs_id').value = id;
    document.getElementById('modalStudent').textContent = student;
    document.getElementById('modalCompany').textContent = company || 'Not Assigned';

    const select = document.getElementById('statusSelect');
    select.value = currentStatus;

    // Dynamic color
    select.className = 'form-select form-select-sm text-center mb-4 fw-bold';
    if (currentStatus === 'Approved') select.classList.add('text-success', 'bg-light-success');
    if (currentStatus === 'Reject') select.classList.add('text-danger', 'bg-light-danger');
    if (currentStatus === 'Pending') select.classList.add('text-warning', 'bg-light-warning');
}

// Live search
document.getElementById("searchStudent").addEventListener("input", function() {
    let filter = this.value.toLowerCase().trim();
    let rows = document.querySelectorAll("#Students tbody tr");
    let visible = 0;

    document.getElementById("noResultsRow")?.remove();

    rows.forEach(row => {
        if (row.textContent.toLowerCase().includes(filter)) {
            row.style.display = "";
            visible++;
        } else {
            row.style.display = "none";
        }
    });

    if (visible === 0 && filter !== "") {
        let cols = document.querySelectorAll("#Students thead th").length;
        let noRow = document.createElement("tr");
        noRow.id = "noResultsRow";
        noRow.innerHTML = `<td colspan="${cols}" class="text-center text-muted py-5">
            <i class="fas fa-search fa-2x mb-3 d-block"></i>
            <em>No student found matching "${filter}"</em>
        </td>`;
        document.querySelector("#Students tbody").appendChild(noRow);
    }
});
</script>
</body>
</html>