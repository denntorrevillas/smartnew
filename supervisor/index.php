<?php
session_start();
include '../db.php';

$error = '';
$remaining_attempts = null;
$show_attempts_box = true;

// Get max attempts for Supervisor from your admin table
$result = $conn->query("SELECT max_attempts FROM login_attempt_limits WHERE role = 'supervisor' LIMIT 1");
$row = $result->fetch_assoc();
$MAX_ATTEMPTS = (int)($row['max_attempts'] ?? 10);  // default 10

$LOCKOUT_MINUTES = 15;
$MAX_IP_ATTEMPTS = 25;
$IP_BLOCK_HOURS = 24;

// Get real IP
function get_client_ip() {
    $keys = ['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','HTTP_CLIENT_IP','HTTP_X_FORWARDED_FOR','REMOTE_ADDR'];
    foreach ($keys as $key) {
        if (!empty($_SERVER[$key])) {
            $ip = trim(explode(',', $_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
$client_ip = get_client_ip();

// Check if IP is blocked
$ip_stmt = $conn->prepare("SELECT blocked_at FROM blocked_ips WHERE ip_address = ? AND blocked_at IS NOT NULL");
$ip_stmt->bind_param("s", $client_ip);
$ip_stmt->execute();
if ($ip_stmt->get_result()->num_rows > 0) {
    $block = $ip_stmt->get_result()->fetch_assoc();
    $unblock_time = strtotime($block['blocked_at']) + ($IP_BLOCK_HOURS * 3600);
    if (time() < $unblock_time) {
        $hours = ceil(($unblock_time - time()) / 3600);
        $error = "<div class='alert alert-danger text-center'><strong>IP Blocked</strong><br>Try again in <strong>$hours hour(s)strong>.</div>";
        $show_attempts_box = false;
        goto show_form;
    } else {
        $conn->query("UPDATE blocked_ips SET blocked_at = NULL, attempts = 0 WHERE ip_address = '$client_ip'");
    }
}
$ip_stmt->close();

// Record failed login (IP level)
function record_failed_ip($conn, $ip) {
    global $MAX_IP_ATTEMPTS;
    $now = date('Y-m-d H:i:s');
    $stmt = $conn->prepare("INSERT INTO blocked_ips (ip_address, attempts, first_attempt) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE attempts = attempts + 1, first_attempt = IF(first_attempt IS NULL, ?, first_attempt)");
    $stmt->bind_param("sss", $ip, $now, $now);
    $stmt->execute();
    $stmt->close();

    $check = $conn->query("SELECT attempts FROM blocked_ips WHERE ip_address = '$ip'");
    if ($row = $check->fetch_assoc()) {
        if ($row['attempts'] >= $MAX_IP_ATTEMPTS) {
            $conn->query("UPDATE blocked_ips SET blocked_at = NOW() WHERE ip_address = '$ip'");
        }
    }
}

// Process login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = "<div class='alert alert-danger'>Please fill in all fields.</div>";
        record_failed_ip($conn, $client_ip);
        goto show_form;
    }

    $stmt = $conn->prepare("SELECT * FROM supervisor WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $supervisor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$supervisor) {
        $error = "<div class='alert alert-danger'>Invalid email or password.</div>";
        record_failed_ip($conn, $client_ip);
        goto show_form;
    }

    // Unique ID for this supervisor in login_attempts table
    $login_id = "sup_" . $supervisor['supervisor_id'];

    // Check if account is locked
    $lock_check = $conn->query("SELECT suspended_until FROM login_attempts WHERE student_id = '$login_id'");
    if ($lock_check->num_rows > 0) {
        $lock = $lock_check->fetch_assoc();
        if ($lock['suspended_until'] && strtotime($lock['suspended_until']) > time()) {
            $mins = ceil((strtotime($lock['suspended_until']) - time()) / 60);
            $error = "<div class='alert alert-danger text-center'><strong>Account Lockedstrong><br>Try again in <strong>$mins minute(s)strong>.</div>";
            $show_attempts_box = false;
            goto show_form;
        }
    }

    // Password correct?
    if (password_verify($password, $supervisor['password'])) {
        // SUCCESS
        $conn->query("DELETE FROM login_attempts WHERE student_id = '$login_id'");
        $conn->query("UPDATE blocked_ips SET attempts = GREATEST(attempts - 10, 0) WHERE ip_address = '$client_ip'");

        $_SESSION['supervisor_id'] = $supervisor['supervisor_id'];
        $_SESSION['firstname']     = $supervisor['firstName'];
        $_SESSION['lastname']      = $supervisor['lastName'];
        $_SESSION['email']         = $supervisor['email'];
        $_SESSION['role']          = 'supervisor';

        header("Location: home.php");
        exit;
    } else {
        // FAILED ATTEMPT
        $conn->query("INSERT INTO login_attempts (student_id, attempts, last_attempt) VALUES ('$login_id', 1, NOW()) ON DUPLICATE KEY UPDATE attempts = attempts + 1, last_attempt = NOW()");

        $res = $conn->query("SELECT attempts FROM login_attempts WHERE student_id = '$login_id'");
        $row = $res->fetch_assoc();
        $current = $row['attempts'];

        if ($current >= $MAX_ATTEMPTS) {
            $unlock = date('Y-m-d H:i:s', time() + ($LOCKOUT_MINUTES * 60));
            $conn->query("UPDATE login_attempts SET suspended_until = '$unlock' WHERE student_id = '$login_id'");
            $error = "<div class='alert alert-danger text-center'><strong>Too Many Attemptsstrong><br>Account locked for <strong>$LOCKOUT_MINUTES minutesstrong>.</div>";
            $show_attempts_box = false;
        } else {
            $remaining_attempts = $MAX_ATTEMPTS - $current;
            $error = "Wrong password. $remaining_attempts attempt(s) left.";
        }

        record_failed_ip($conn, $client_ip);
    }
}

// Show remaining attempts on page load if user typed email before
if (!empty($_POST['email'])) {
    $stmt = $conn->prepare("SELECT supervisor_id FROM supervisor WHERE email = ?");
    $stmt->bind_param("s", $_POST['email']);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        $login_id = "sup_" . $row['supervisor_id'];
        $res = $conn->query("SELECT attempts FROM login_attempts WHERE student_id = '$login_id'");
        if ($res->num_rows > 0) {
            $attempt = $res->fetch_assoc()['attempts'];
            $remaining_attempts = max(0, $MAX_ATTEMPTS - $attempt);
        }
    }
    $stmt->close();
}

show_form:
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SmartDocumentor Login</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../styles/style.css?v=1.0">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">

</head>
<body class="vh-100 bg-light">

<div class="vh-100 d-flex align-items-center justify-content-center">
    <div class="card border-1 shadow-sm bg-white rounded p-4 col-11 col-md-6 col-lg-4">

        <div class="text-center mb-3">
            <img class="img-fluid col-12 col-lg-10" src="../assets/maroonlogo.png" alt="Logo">
            <p class="mt-2 text-center">Please Login to Your Account</p>
        </div>

        <form method="POST" action="">
            <div class="mb-2">
                <label class="form-label form-label-sm mb-0">Email Address</label>
                <input type="email" name="email" class="form-control" required>
            </div>

            <div class="mb-3">
                        <label for="password" class="form-label mb-0">Password</label>
                        <div class="input-group">
                            <input name="password" type="password" class="form-control" id="password" placeholder="Enter password">
                            <span class="input-group-text" id="togglePassword" style="cursor: pointer;">
                                <i class="bi bi-eye-fill"></i>
                            </span>
                        </div>
                    </div>

            

 <?php if (!empty($error)): ?>
                <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

           

            <button type="submit" class="btn w-100 text-white" style="background-color:#820000">
                <b>Login <i class="fa-solid fa-right-to-bracket mx-2"></i></b>
            </button>

             
        </form>

        <div class="text-center mt-2">
           <small><a class="text-decoration-none" href="reset.php">Forgot Password?</a></small>
        </div>

    </div>
</div>

<script>
const togglePassword = document.querySelector("#togglePassword");
    const password = document.querySelector("#password");

    togglePassword.addEventListener("click", function () {
        // Toggle input type
        const type = password.getAttribute("type") === "password" ? "text" : "password";
        password.setAttribute("type", type);

        // Toggle icon
        const icon = this.querySelector("i");
        icon.classList.toggle("bi-eye-fill");
        icon.classList.toggle("bi-eye-slash-fill");
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
