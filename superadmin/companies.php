<?php
include '../db.php';
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit(); }

$success = $error = '';

if (isset($_POST['delete_company'])) {
    $company_id = (int)$_POST['company_id'];

    if ($company_id <= 0) {
        $error = "Invalid company ID.";
    } else {
        $conn->begin_transaction();
        try {
            $check = $conn->query("SELECT company_name FROM company WHERE company_id = $company_id");
            if ($check->num_rows === 0) throw new Exception("Company not found.");

            $company = $check->fetch_assoc();
            $name = htmlspecialchars($company['company_name']);

            // Delete related records
            $conn->query("DELETE FROM company_supervisor WHERE company_id = $company_id");
            $conn->query("DELETE FROM company_transfer_request WHERE current_company_id = $company_id OR requested_company_id = $company_id");

            // Delete company
            $del = $conn->prepare("DELETE FROM company WHERE company_id = ?");
            $del->bind_param("i", $company_id);
            $del->execute();

            $conn->commit();
            $success = "Company <strong>$name</strong> (ID: $company_id) deleted successfully.";
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

$companies = $conn->query("
    SELECT company_id, company_name, email, contact_number, barangay, municipality, province 
    FROM company 
    ORDER BY company_name ASC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Company Accounts • Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="bg-light">

<div class="container py-4">
    <h4 class="fw-bold mb-4">Company Accounts Management</h4>
    <hr>

    <?php if ($success): ?>
        <script>Swal.fire('Deleted!', '<?=addslashes($success)?>', 'success').then(()=>location.href='');</script>
    <?php endif; ?>
    <?php if ($error): ?>
        <script>Swal.fire('Error!', '<?=addslashes($error)?>', 'error');</script>
    <?php endif; ?>

    <div class="row mb-3">
        <div class="col-md-4">
            <label class="form-label fw-bold">Search Company ID</label>
            <input type="text" id="searchID" class="form-control form-control-sm" placeholder="e.g. 15">
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table id="dataTable" class="table table-bordered table-sm small table-hover mb-0">
                    <thead class="bg-success text-white">
                        <tr>
                            <th width="8%">#ID</th>
                            <th>Company Name</th>
                            <th>Email</th>
                            <th>Contact</th>
                            <th>Location</th>
                            <th width="10%" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($c = $companies->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center fw-bold"><?= $c['company_id'] ?></td>
                            <td><?= htmlspecialchars($c['company_name']) ?></td>
                            <td><?= htmlspecialchars($c['email'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($c['contact_number'] ?: '—') ?></td>
                            <td class="small">
                                <?= htmlspecialchars($c['barangay'] . ', ' . $c['municipality'] . ', ' . $c['province']) ?>
                            </td>
                            <td class="text-center">
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="company_id" value="<?= $c['company_id'] ?>">
                                    <button type="submit" name="delete_company" class="btn btn-danger btn-sm">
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
        <small class="text-muted">Total Companies: <strong><?= $companies->num_rows ?></strong></small>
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