<?php
include '../db.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit(); }

$success = $error = '';

if (isset($_POST['delete_faculty'])) {
    $faculty_id = (int)$_POST['faculty_id'];
    if ($faculty_id <= 0) {
        $error = "Invalid faculty ID.";
    } else {
        $conn->begin_transaction();
        try {
            $check = $conn->prepare("SELECT firstname, lastname FROM faculty WHERE faculty_id = ?");
            $check->bind_param("i", $faculty_id);
            $check->execute();
            if ($check->get_result()->num_rows === 0) throw new Exception("Faculty not found.");

            // Delete related data
            $conn->query("DELETE FROM announcements WHERE faculty_id = $faculty_id");
            $conn->query("DELETE FROM assigned_docs WHERE faculty_id = $faculty_id OR chairman_id = $faculty_id");

            // Delete faculty
            $del = $conn->prepare("DELETE FROM faculty WHERE faculty_id = ?");
            $del->bind_param("i", $faculty_id);
            $del->execute();

            if ($del->affected_rows > 0) {
                $conn->commit();
                $success = "Faculty member deleted successfully.";
            } else {
                throw new Exception("Failed to delete faculty.");
            }
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

$faculty = $conn->query("SELECT faculty_id, firstname, middlename, lastname, email, role FROM faculty ORDER BY lastname, firstname");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Accounts • Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="bg-light">
<div class="container py-4">
    <h4 class="fw-bold mb-4">Faculty Accounts Management</h4>
    <hr>

    <?php if ($success): ?>
        <script>Swal.fire('Success!', '<?=addslashes($success)?>', 'success').then(()=>location.href='');</script>
    <?php endif; ?>
    <?php if ($error): ?>
        <script>Swal.fire('Error!', '<?=addslashes($error)?>', 'error');</script>
    <?php endif; ?>

    <div class="row mb-3">
        <div class="col-md-4">
            <label class="form-label fw-bold">Search Faculty ID</label>
            <input type="text" id="searchID" class="form-control form-control-sm" placeholder="e.g. 1001">
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <table id="dataTable" class="table table-bordered table-sm small table-hover mb-0">
                <thead class="bg-primary text-white">
                    <tr>
                        <th width="10%">#ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th width="12%" class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($f = $faculty->fetch_assoc()): ?>
                    <tr>
                        <td class="text-center"><?= $f['faculty_id'] ?></td>
                        <td><?= htmlspecialchars($f['lastname'].', '.$f['firstname'].' '.($f['middlename']??'')) ?></td>
                        <td><?= htmlspecialchars($f['email']) ?></td>
                        <td><span class="badge bg-info"><?= $f['role'] ?></span></td>
                        <td class="text-center">
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="faculty_id" value="<?= $f['faculty_id'] ?>">
                                <button type="submit" name="delete_faculty" class="btn btn-danger btn-sm">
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