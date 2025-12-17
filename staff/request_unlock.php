<?php
include '../db.php';
if (!isset($_SESSION['faculty_id'])) { header("Location: login.php"); exit(); }

$message = "";
$action_row = "";

/* -----------------------------
   HANDLE UNBLOCK IP (SELF DELETE)
-------------------------------- */
if (isset($_POST['unblock_ip'])) {
    $ip = $_POST['unblock_ip'];

    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        $stmt = $conn->prepare("DELETE FROM blocked_ips WHERE ip_address = ?");
        $stmt->bind_param("s", $ip);
        $stmt->execute();
        $stmt->close();

        $message = "IP $ip removed from blocklist";
        $action_row = "ip_$ip"; // row ID to hide
    }
}

/* -----------------------------
   HANDLE RESET ATTEMPTS (SELF DELETE)
-------------------------------- */
if (isset($_POST['reset_attempts'])) {
    $student_id = (int) $_POST['reset_attempts'];

    if ($student_id > 0) {
        $stmt = $conn->prepare("DELETE FROM login_attempts WHERE student_id = ?");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $stmt->close();

        $message = "Login attempts cleared for Student ID $student_id";
        $action_row = "stu_$student_id"; // row ID to hide
    }
}

// Delete logs older than 60 days (optional)
$conn->query("DELETE FROM login_log WHERE login_time < DATE_SUB(NOW(), INTERVAL 60 DAY)");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Security Monitoring</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
body { background:#f8f9fa; font-family:'Segoe UI',sans-serif; }
.card { border-radius:15px; box-shadow:0 4px 20px rgba(0,0,0,0.08); }
.card-header { border-radius:15px 15px 0 0 !important; }
.ip-blocked { background:#fff5f5; }
.table td { vertical-align:middle; font-size:0.9rem; }
</style>
</head>
<body>

<div>

    <div class="d-flex justify-content-between mb-3">
        <h4>Security & Attack Monitoring</h4>
        <button onclick="location.reload()" class="btn btn-outline-primary btn-sm">Refresh</button>
    </div>

    <!-- SHOW SWEETALERT -->
    <?php if (!empty($message)): ?>
        <script>
            Swal.fire({
                title: "Success!",
                text: "<?= $message ?>",
                icon: "success",
                timer: 2000,
                showConfirmButton: false
            });
            setTimeout(() => {
                let row = document.getElementById("<?= $action_row ?>");
                if (row) row.style.display = "none";
            }, 300);
        </script>
    <?php endif; ?>

    <div class="row g-4">

        <!-- BLOCKED IP ADDRESSES -->
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">
                        Blocked IP Addresses (<?= $conn->query("SELECT COUNT(*) FROM blocked_ips")->fetch_row()[0] ?>)
                    </h5>
                </div>
                <div class="card-body">

                    <?php $blocked = $conn->query("SELECT * FROM blocked_ips ORDER BY blocked_at DESC"); ?>

                    <?php if ($blocked->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>IP</th>
                                        <th>Blocked At</th>
                                        <th>Reason</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php while ($b = $blocked->fetch_assoc()): ?>
                                    <tr class="ip-blocked" id="ip_<?= htmlspecialchars($b['ip_address']) ?>">
                                        <td class="font-monospace fw-bold"><?= htmlspecialchars($b['ip_address']) ?></td>
                                        <td><?= date('M d, Y H:i', strtotime($b['blocked_at'])) ?></td>
                                        <td><code><?= htmlspecialchars($b['reason']) ?></code></td>
                                        <td>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="unblock_ip" value="<?= $b['ip_address'] ?>">
                                                <button class="btn btn-success btn-sm">Unblock</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-muted py-4">No blocked IPs.</p>
                    <?php endif; ?>

                </div>
            </div>
        </div>

        <!-- FAILED LOGIN ATTEMPTS -->
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-warning">
                    <h5 class="mb-0">Failed Login Attempts (Students)</h5>
                </div>
                <div class="card-body">

                    <input type="text" id="searchAttempts" class="form-control form-control-sm mb-3"
                           placeholder="Search by ID or Name..." style="max-width:350px;">

                    <?php
                    $attempts = $conn->query("
                        SELECT la.student_id, la.attempts, la.last_attempt, la.suspended_until,
                               CONCAT(s.firstname,' ',COALESCE(s.middlename,''),' ',s.lastname) AS name,
                               s.section
                        FROM login_attempts la
                        JOIN student s ON la.student_id = s.student_id
                        WHERE la.attempts > 0
                        ORDER BY la.attempts DESC
                    ");
                    ?>

                    <?php if ($attempts->num_rows > 0): ?>
                        <table class="table table-sm table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Section</th>
                                    <th>Attempts</th>
                                    <th>Last Try</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="attemptsTable">

                            <?php while ($a = $attempts->fetch_assoc()): ?>
                                <tr id="stu_<?= $a['student_id'] ?>">
                                    <td><strong><?= $a['student_id'] ?></strong></td>
                                    <td><?= htmlspecialchars($a['name']) ?></td>
                                    <td><?= $a['section'] ?: '—' ?></td>
                                    <td>
                                        <span class="badge <?= $a['attempts'] >= 5 ? 'bg-danger':'bg-warning' ?>">
                                            <?= $a['attempts'] ?>
                                        </span>
                                    </td>
                                    <td><?= date('M d, Y H:i', strtotime($a['last_attempt'])) ?></td>
                                    <td>
                                        <?php if ($a['suspended_until'] && strtotime($a['suspended_until']) > time()): ?>
                                            <span class="badge bg-danger">Suspended</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Active</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST">
                                            <input type="hidden" name="reset_attempts" value="<?= $a['student_id'] ?>">
                                            <button class="btn btn-outline-primary btn-sm">Reset</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>

                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="text-center text-muted py-4">No failed attempts.</p>
                    <?php endif; ?>

                </div>
            </div>
        </div>

    </div>
</div>

<script>
// LIVE SEARCH
document.getElementById('searchAttempts').addEventListener('input', function () {
    let value = this.value.toLowerCase();
    document.querySelectorAll('#attemptsTable tr').forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(value) ? '' : 'none';
    });
});
</script>

</body>
</html>
