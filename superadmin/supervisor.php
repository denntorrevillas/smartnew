<?php
include '../db.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit(); }

$success = $error = '';

if (isset($_POST['delete_supervisor'])) {
    $sup_id = (int)$_POST['supervisor_id'];

    if ($sup_id <= 0) {
        $error = "Invalid supervisor ID.";
    } else {
        $conn->begin_transaction();
        try {
            $check = $conn->query("SELECT firstName, lastName FROM supervisor WHERE supervisor_id = $sup_id");
            if ($check->num_rows === 0) throw new Exception("Supervisor not found.");

            $sup = $check->fetch_assoc();
            $name = htmlspecialchars($sup['firstName'] . ' ' . $sup['lastName']);

            // Remove from assignments first
            $conn->query("DELETE FROM company_supervisor WHERE supervisor_id = $sup_id");

            // Delete supervisor
            $del = $conn->prepare("DELETE FROM supervisor WHERE supervisor_id = ?");
            $del->bind_param("i", $sup_id);
            $del->execute();

            $conn->commit();
            $success = "Supervisor <strong>$name</strong> (ID: $sup_id) deleted successfully.";
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

$supervisors = $conn->query("
    SELECT s.supervisor_id, s.firstName, s.middleName, s.lastName, s.email, s.position, c.company_name
    FROM supervisor s
    LEFT JOIN company c ON s.company_id = c.company_id
    ORDER BY s.lastName, s.firstName
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supervisor Accounts • Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="bg-light">

<div class="container py-4">
    <h4 class="fw-bold mb-4">Supervisor Accounts Management</h4>
    <hr>

    <?php if ($success): ?>
        <script>Swal.fire('Deleted!', '<?=addslashes($success)?>', 'success').then(()=>location.href='');</script>
    <?php endif; ?>
    <?php if ($error): ?>
        <script>Swal.fire('Error!', '<?=addslashes($error)?>', 'error');</script>
    <?php endif; ?>

    <div class="row mb-3">
        <div class="col-md-4">
            <label class="form-label fw-bold">Search Supervisor ID</label>
            <input type="text" id="searchID" class="form-control form-control-sm" placeholder="e.g. 201">
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table id="dataTable" class="table table-bordered table-sm small table-hover mb-0">
                    <thead class="bg-info text-white">
                        <tr>
                            <th width="8%">#ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Position</th>
                            <th>Company</th>
                            <th width="10%" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($s = $supervisors->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center fw-bold"><?= $s['supervisor_id'] ?></td>
                            <td><?= htmlspecialchars($s['lastName'].', '.$s['firstName'].' '.($s['middleName']??'')) ?></td>
                            <td><?= htmlspecialchars($s['email'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($s['position'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($s['company_name'] ?: 'No Company') ?></td>
                            <td class="text-center">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="supervisor_id" value="<?= $s['supervisor_id'] ?>">
                                    <button type="submit" name="delete_supervisor" class="btn btn-danger btn-sm">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-3 text-end">
        <small class="text-muted">Total Supervisors: <strong><?= $supervisors->num_rows ?></strong></small>
    </div>
</div>

<script>
document.getElementById('searchID').addEventListener('input', function(){
    let val = this.value.trim();
    let rows = document.querySelectorAll('#dataTable tbody tr');
    rows.forEach(r => {
        let id = r.cells[0].textContent;
        r.style.display = id.includes(val) ? '' : 'none';
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>