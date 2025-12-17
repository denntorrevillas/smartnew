<?php
include '../db.php';

// Handle status update
if (isset($_POST['update_status'])) {
    $id = $_POST['company_id'];
    $status = $_POST['status'];

    $stmt = $conn->prepare("UPDATE company SET status = ? WHERE company_id = ?");
    $stmt->bind_param("si", $status, $id);
    if ($stmt->execute()) {
          echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Company status Updated",
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
    } else {
          echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Update Error",
                      text: "Email sent",
                      icon: "error"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
          
    }
    $stmt->close();
}

// === CORRECT QUERY: Count students assigned to this company via company_supervisor ===
$result = $conn->query("
    SELECT 
        c.company_id,
        c.company_name,
        c.province,
        c.municipality,
        c.barangay,
        c.landmark,
        c.email,
        c.contact_number,
        c.status,
        COALESCE(student_counts.student_count, 0) AS student_count
    FROM company c
    LEFT JOIN (
        SELECT 
            cs.company_id,
            COUNT(DISTINCT cs.student_id) AS student_count
        FROM company_supervisor cs
        WHERE cs.status = 'Approved'
        GROUP BY cs.company_id
    ) student_counts ON student_counts.company_id = c.company_id
    ORDER BY c.company_name ASC
");

$companies = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Company Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { background-color: #f8f9fa; }
        .table th { background-color: #820000; color: white; }
        .badge-approved { background-color: #28a745; }
        .badge-pending { background-color: #ffc107; color: #212529; }
        .badge-reject { background-color: #dc3545; }
        .badge-inactive { background-color: #6c757d; }
    </style>
</head>
<body>
    <h4>Company Management</h4>
    <hr>
       
            <div class="table-responsive">
                <table class="text-nowrap table table-bordered align-middle small table-hover table-sm" id="companyTable">
                    <thead class="align-middle">
                        <tr>
                            <th>Company Name</th>
                            <th>No. of Students</th>
                            <th>Landmark</th>
                            <th>Barangay</th>
                            <th>Municipality</th>
                            <th>Province</th>
                            <th>Email</th>
                            <th>Contact No.</th>
                            <th>Status</th>
                            <th width="80">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($companies as $company): ?>
                            <?php 
                                $status = $company['status'] ?? 'Pending';
                                $badgeClass = match($status) {
                                    'Approved' => 'bg-success',
                                    'Pending' => 'bg-warning text-dark',
                                    'Reject' => 'bg-danger',
                                    'Inactive' => 'bg-secondary',
                                    default => 'bg-info'
                                };
                            ?>
                            <tr data-company='<?= json_encode($company, JSON_HEX_APOS | JSON_HEX_QUOT) ?>'>
                                <td><strong><?= htmlspecialchars($company['company_name']) ?></strong></td>
                                <td class="text-center "><?= $company['student_count'] ?></td>
                                <td><?= htmlspecialchars($company['landmark'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($company['barangay']) ?></td>
                                <td><?= htmlspecialchars($company['municipality']) ?></td>
                                <td><?= htmlspecialchars($company['province']) ?></td>
                                <td><?= htmlspecialchars($company['email'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($company['contact_number'] ?? '-') ?></td>
                                <td>
                                    <span class="badge <?= $badgeClass ?> py-2">
                                        <?= ucfirst($status) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-outline-primary editBtn" title="Edit Status">
                                        <i class="fas fa-pen-to-square"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title"></i> Update Company Status</h5>
                    <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="company_id" id="modalCompanyId">

                    <div class="mb-3">
                        <label class="form-label form-label-sm mb-0 ">Company Name</label>
                        <input type="text" class="form-control form-control-sm" id="modalCompanyName" disabled>
                    </div>

                    <div class="mb-3">
                        <label class="form-label form-label-sm mb-0 ">Current Students Assigned</label>
                        <div class="form-control form-control-sm bg-light" id="modalStudentCount">0</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label form-label-sm mb-0 ">Update Status</label>
                        <select name="status" class="form-select form-select-sm" id="modalStatus" required>
                            <option value="Pending">Pending</option>
                            <option value="Approved">Approved</option>
                            <option value="Inactive">Inactive</option>
                            <option value="Reject">Reject</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_status" class="btn btn-sm btn-success">
                        <i class="fas fa-save"></i> Update Status
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const editModal = new bootstrap.Modal('#editModal');
    const modalCompanyId = document.getElementById('modalCompanyId');
    const modalCompanyName = document.getElementById('modalCompanyName');
    const modalStudentCount = document.getElementById('modalStudentCount');
    const modalStatus = document.getElementById('modalStatus');

    document.querySelectorAll('.editBtn').forEach(btn => {
        btn.addEventListener('click', function() {
            const tr = this.closest('tr');
            const company = JSON.parse(tr.dataset.company);

            modalCompanyId.value = company.company_id;
            modalCompanyName.value = company.company_name;
            modalStudentCount.textContent = company.student_count;
            modalStatus.value = company.status || 'Pending';

            editModal.show();
        });
    });
});
</script>
</body>
</html>