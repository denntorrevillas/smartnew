<?php

include '../db.php'; // Make sure this creates $conn = new mysqli(...)

// Handle form submission (no AJAX)
if ($_POST['action'] ?? '' === 'update') {
    $role     = $_POST['role'];
    $attempts = (int)$_POST['attempts'];

    if ($attempts < 1) $attempts = 1;

    $stmt = $conn->prepare("UPDATE login_attempt_limits SET max_attempts = ? WHERE role = ?");
    $stmt->bind_param("is", $attempts, $role);
    $stmt->execute();
    $stmt->close();

    // Success message stored in session so it survives refresh
    $_SESSION['msg'] = "Attempts for <strong>" . ucfirst($role) . "</strong> updated to <strong>$attempts</strong>";
    echo "<script>
    window.location.href='';
    </script>";
    exit;
}

// Fetch current values
$limits = [];
$result = $conn->query("SELECT role, max_attempts FROM login_attempt_limits");
while ($row = $result->fetch_assoc()) {
    $limits[$row['role']] = $row['max_attempts'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Login Attempt Limits</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
     
    </style>
</head>
<body>


 
            <h4 class="mb-0">Manage Login Attempt Limits</h4>
        <hr>
        <div class="">

            <?php if (isset($_SESSION['msg'])): ?>
                <script>
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        html: '<?= $_SESSION['msg'] ?>',
                        timer: 3000,
                        showConfirmButton: false
                    });
                </script>
                <?php unset($_SESSION['msg']); ?>
            <?php endif; ?>

            <table class="table table-bordered table-sm small table-hover align-middle text-center">
                <thead class="table-dark">
                    <tr>
                        <th>Role</th>
                        <th>Max Attempts</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>Student</strong></td>
                        <td><span class="badge bg-info "><?= $limits['student'] ?? 3 ?></span></td>
                        <td>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal"
                                data-role="student" data-value="<?= $limits['student'] ?? 3 ?>">
                                Change
                            </button>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>Faculty</strong></td>
                        <td><span class="badge bg-warning"><?= $limits['faculty'] ?? 5 ?></span></td>
                        <td>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal"
                                data-role="faculty" data-value="<?= $limits['faculty'] ?? 5 ?>">
                                Change
                            </button>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>Supervisor</strong></td>
                        <td><span class="badge bg-success"><?= $limits['supervisor'] ?? 10 ?></span></td>
                        <td>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal"
                                data-role="supervisor" data-value="<?= $limits['supervisor'] ?? 10 ?>">
                                Change
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
 
<!-- Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Update Login Attempts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Change maximum attempts for: <strong id="roleName"></strong></p>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="role" id="roleInput">
                    <label class="form-label fw-bold">New Max Attempts</label>
                    <input type="number" name="attempts" id="attemptsInput" class="form-control" min="1" max="999" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const modal = document.getElementById('editModal');
modal.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    const role = button.getAttribute('data-role');
    const value = button.getAttribute('data-value');

    document.getElementById('roleName').textContent = role.charAt(0).toUpperCase() + role.slice(1);
    document.getElementById('roleInput').value = role;
    document.getElementById('attemptsInput').value = value;
});
</script>

</body>
</html>