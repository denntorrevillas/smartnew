<?php
include '../db.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit(); }

$success = $error = '';

if (isset($_POST['delete_student'])) {
    $student_id = (int)$_POST['student_id'];

    if ($student_id <= 0) {
        $error = "Invalid student ID.";
    } else {
        $conn->begin_transaction();
        try {
            $check = $conn->prepare("SELECT firstname, lastname FROM student WHERE student_id = ?");
            $check->bind_param("i", $student_id);
            $check->execute();
            $result = $check->get_result();

            if ($result->num_rows === 0) {
                throw new Exception("Student not found.");
            }

            $student = $result->fetch_assoc();
            $full_name = htmlspecialchars($student['firstname'] . ' ' . $student['lastname']);

            // Delete all related records
            $conn->query("DELETE FROM assigned_docs WHERE student_id = $student_id");
            $conn->query("DELETE FROM daily_attendance WHERE student_id = $student_id");
            $conn->query("DELETE FROM weeklyjournal WHERE student_id = $student_id");
            $conn->query("DELETE FROM company_supervisor WHERE student_id = $student_id");
            $conn->query("DELETE FROM company_transfer_request WHERE student_id = $student_id");
            $conn->query("DELETE FROM leave_requests WHERE student_id = $student_id");
            $conn->query("DELETE FROM login_log WHERE user_id = $student_id AND user_type = 'student'");

            // Finally delete the student
            $delete = $conn->prepare("DELETE FROM student WHERE student_id = ?");
            $delete->bind_param("i", $student_id);
            $delete->execute();

            if ($delete->affected_rows > 0) {
                $conn->commit();
                $success = "Student <strong>$full_name</strong> (ID: $student_id) has been permanently deleted.";
            } else {
                throw new Exception("Failed to delete student record.");
            }
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

// Fetch all students
$students = $conn->query("
    SELECT s.student_id, s.firstname, s.middlename, s.lastname, s.section, b.batch_year
    FROM student s
    LEFT JOIN batch b ON s.batch_id = b.batch_id
    ORDER BY s.lastname ASC, s.firstname ASC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Accounts • Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="bg-light">

<div class="container py-4">
    <h4 class="fw-bold mb-4">Student Accounts Management</h4>
    <hr>

    <?php if ($success): ?>
        <script>Swal.fire('Deleted!', '<?=addslashes($success)?>', 'success').then(()=>location.href='');</script>
    <?php endif; ?>
    <?php if ($error): ?>
        <script>Swal.fire('Error!', '<?=addslashes($error)?>', 'error');</script>
    <?php endif; ?>

    <div class="row mb-3">
        <div class="col-md-4">
            <label class="form-label fw-bold">Search by Student ID</label>
            <input type="text" id="searchID" class="form-control form-control-sm" placeholder="e.g. 2021001">
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table id="dataTable" class="table table-bordered table-sm small table-hover mb-0">
                    <thead class="bg-primary text-white">
                        <tr>
                            <th width="10%">#ID</th>
                            <th>Full Name</th>
                            <th>Section</th>
                            <th>Batch</th>
                            <th width="10%" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($s = $students->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center fw-bold"><?= $s['student_id'] ?></td>
                            <td><?= htmlspecialchars($s['lastname'] . ', ' . $s['firstname'] . ' ' . ($s['middlename'] ?? '')) ?></td>
                            <td><?= htmlspecialchars($s['section'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($s['batch_year'] ?: '—') ?></td>
                            <td class="text-center">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="student_id" value="<?= $s['student_id'] ?>">
                                    <button type="submit" name="delete_student" class="btn btn-danger btn-sm">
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
        <small class="text-muted">Total Students: <strong><?= $students->num_rows ?></strong></small>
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