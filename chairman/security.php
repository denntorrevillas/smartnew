<?php

include '../db.php';

if (!isset($_SESSION['faculty_id']) || 
    ($_SESSION['role'] ?? '') !== 'Chairman') {
    header("Location: login.php");
    exit();
}

// Unblock IP
if (isset($_POST['unblock_ip'])) {
    $ip = $conn->real_escape_string($_POST['unblock_ip']);
    $conn->query("DELETE FROM blocked_ips WHERE ip_address = '$ip'");
    echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
          <script>Swal.fire("Unblocked!", "IP removed from blocklist.", "success").then(()=>window.location.href="");</script>';
    exit();
}

// === Stats ===
$stats = [
    'failed_today' => $conn->query("SELECT COUNT(*) FROM login_attempts WHERE DATE(last_attempt) = CURDATE()")->fetch_row()[0],
    'total_failed' => $conn->query("SELECT COUNT(*) FROM login_attempts WHERE attempts > 0")->fetch_row()[0],
    'blocked_ips'  => $conn->query("SELECT COUNT(*) FROM blocked_ips")->fetch_row()[0],
    'locked_accounts' => $conn->query("
        SELECT COUNT(*) FROM (
            SELECT student_id FROM login_attempts WHERE suspended_until > NOW()
            UNION ALL
            SELECT faculty_id FROM faculty WHERE lockout_until > NOW()
        ) AS locked
    ")->fetch_row()[0]
];

// === Recent Failed Attempts (Students + Faculty) ===
$failed_attempts = $conn->query("
    SELECT 'Student' as type, la.student_id as id, s.firstname, s.lastname, s.email, la.attempts, la.last_attempt, la.suspended_until
    FROM login_attempts la
    JOIN student s ON la.student_id = s.student_id
    WHERE la.attempts > 0
    UNION ALL
    SELECT 'Faculty' as type, f.faculty_id as id, f.firstname, f.lastname, f.email, f.failed_attempts, f.lockout_until as last_attempt, f.lockout_until
    FROM faculty f
    WHERE f.failed_attempts > 0 OR f.lockout_until > NOW()
    ORDER BY last_attempt DESC
    LIMIT 25
");

// === Locked Accounts ===
$locked_accounts = $conn->query("
    SELECT 'Student' as type, s.student_id as id, s.firstname, s.lastname, s.email, la.suspended_until as locked_until
    FROM login_attempts la
    JOIN student s ON la.student_id = s.student_id
    WHERE la.suspended_until > NOW()
    UNION ALL
    SELECT 'Faculty' as type, f.faculty_id, f.firstname, f.lastname, f.email, f.lockout_until
    FROM faculty f
    WHERE f.lockout_until > NOW()
");

// === Blocked IPs ===
$blocked_ips = $conn->query("SELECT * FROM blocked_ips ORDER BY blocked_at DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Security Monitoring - SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .stat-card { transition: .3s; border-left: 5px solid; }
        .high { border-color: #dc3545; }
        .medium { border-color: #ffc107; }
        .low { border-color: #0d6efd; }
        .bg-locked { background: linear-gradient(135deg, #2c3e50, #34495e); color: white; }
    </style>
</head>
<body class="bg-light">

<div >
   <h4>Security Monitoring</h4>
   <hr>
   <br>

    <!-- Stats Cards -->
    <div class="row g-4 mb-5">
        <div class="col-md-3">
            <div class="card stat-card high shadow">
                <div class="card-body text-center">
                    <i class="fas fa-exclamation-triangle fa-3x text-danger mb-3"></i>
                    <h2><?= $stats['total_failed'] ?></h2>
                    <p class="mb-0 fw-bold">Total Failed Logins</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card medium shadow">
                <div class="card-body text-center">
                    <i class="fas fa-clock fa-3x text-warning mb-3"></i>
                    <h2><?= $stats['failed_today'] ?></h2>
                    <p class="mb-0 fw-bold">Failed Today</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card high shadow bg-danger text-white">
                <div class="card-body text-center">
                    <i class="fas fa-user-lock fa-3x mb-3"></i>
                    <h2><?= $stats['locked_accounts'] ?></h2>
                    <p class="mb-0 fw-bold">Locked Accounts</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card high shadow bg-dark text-white">
                <div class="card-body text-center">
                    <i class="fas fa-ban fa-3x mb-3"></i>
                    <h2><?= $stats['blocked_ips'] ?></h2>
                    <p class="mb-0 fw-bold">Blocked IPs</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-2">
        <!-- Failed Login Attempts -->
        <div class="col-lg-12">
            <div class="card shadow border-0">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="fas fa-skull-crossbones"></i> Recent Failed Login Attempts</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Type</th>
                                    <th>User</th>
                                    <th>Email/ID</th>
                                    <th>Attempts</th>
                                    <th>Last Attempt</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($row = $failed_attempts->fetch_assoc()): ?>
                                <tr class="<?= ($row['attempts'] ?? $row['failed_attempts']) >= 5 ? 'table-danger' : 'table-warning' ?>">
                                    <td><span class="badge bg-secondary"><?= $row['type'] ?></span></td>
                                    <td><?= htmlspecialchars($row['firstname'] . ' ' . $row['lastname']) ?></td>
                                    <td><small><?= htmlspecialchars($row['email'] ?? $row['id']) ?></small></td>
                                    <td><span class="badge bg-dark"><?= $row['attempts'] ?? $row['failed_attempts'] ?></span></td>
                                    <td><small><?= date("M j, Y H:i", strtotime($row['last_attempt'])) ?></small></td>
                                    <td>
                                        <?php if ($row['suspended_until'] && $row['suspended_until'] > date('Y-m-d H:i:s')): ?>
                                            <span class="badge bg-dark">Locked</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning">Warning</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Blocked IPs + Locked Accounts -->
        <div class="col-lg-12">
            <div class="card shadow border-0 mb-4">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="fas fa-ban"></i> Blocked IP Addresses</h5>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <?php while($ip = $blocked_ips->fetch_assoc()): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <code class="fw-bold"><?= htmlspecialchars($ip['ip_address']) ?></code>
                                <br><small class="text-muted">Blocked: <?= date("M j, Y H:i", strtotime($ip['blocked_at'])) ?></small>
                            </div>
                            <form method="post" class="d-inline">
                                <input type="hidden" name="unblock_ip" value="<?= $ip['ip_address'] ?>">
                                <button type="submit" class="btn btn-sm btn-success">Unblock</button>
                            </form>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>

            <div class="card shadow border-0 bg-locked">
                <div class="card-header text-white">
                    <h5 class="mb-0"><i class="fas fa-user-lock"></i> Currently Locked Accounts</h5>
                </div>
                <div class="card-body">
                    <?php while($acc = $locked_accounts->fetch_assoc()): ?>
                    <div class="d-flex justify-content-between align-items-center mb-3 p-3 bg-white rounded shadow-sm">
                        <div>
                            <strong><?= htmlspecialchars($acc['firstname'] . ' ' . $acc['lastname']) ?></strong><br>
                            <small><?= $acc['type'] ?> • <?= htmlspecialchars($acc['email']) ?></small>
                        </div>
                        <span class="badge bg-danger">Until <?= date("M j, H:i", strtotime($acc['locked_until'])) ?></span>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>