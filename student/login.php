<?php
session_start();
include '../db.php'; // Your mysqli connection

$error = '';
$lockout_minutes = 60;               // Account lockout time
$MAX_PER_IP = 10;                    // 10 fails from same IP → BLOCK IP for 24h
$IP_BLOCK_HOURS = 24;
$result = $conn->query("SELECT max_attempts FROM login_attempt_limits WHERE role = 'student'");
$row = $result->fetch_assoc();
$MAX_PER_STUDENT_ID = $row['max_attempts'] ?? 3; // default 3 if not found
function get_client_ip() {
    $headers = ['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','HTTP_CLIENT_IP',
                'HTTP_X_FORWARDED_FOR','HTTP_X_FORWARDED','HTTP_FORWARDED_FOR',
                'HTTP_FORWARDED','REMOTE_ADDR'];
    foreach ($headers as $key){
        if (!empty($_SERVER[$key])){
            $ip = trim(explode(',',$_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
                return $ip;
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
$client_ip = get_client_ip();

// BLOCK IP FIRST — HIGHEST PRIORITY
$ip_check = $conn->prepare("SELECT blocked_at FROM blocked_ips WHERE ip_address = ? AND blocked_at IS NOT NULL");
$ip_check->bind_param("s", $client_ip);
$ip_check->execute();
$ip_res = $ip_check->get_result();

if ($ip_res->num_rows > 0) {
    $block = $ip_res->fetch_assoc();
    $unblock_time = strtotime($block['blocked_at']) + ($IP_BLOCK_HOURS * 3600);
    if (time() < $unblock_time) {
        $hours_left = ceil(($unblock_time - time()) / 3600);
        $error = "Your IP is blocked due to too many login attempts. \n Try again in {$hours_left} hour(s).";
        http_response_code(403);
        $ip_check->close();
        goto show_form;
    } else {
        // Auto unblock expired
        $conn->query("UPDATE blocked_ips SET blocked_at = NULL, attempts = 0 WHERE ip_address = '$client_ip'");
    }
}
$ip_check->close();

// COUNT FAILED LOGIN + APPLY RULES
function count_failed_attempt($conn, $student_id, $ip) {
    global $MAX_PER_STUDENT_ID, $MAX_PER_IP, $lockout_minutes, $IP_BLOCK_HOURS;

    $now = date('Y-m-d H:i:s');

    // 1. Count per Student ID
    $stmt = $conn->prepare("
        INSERT INTO login_attempts (student_id, attempts, last_attempt, suspended_until)
        VALUES (?, 1, ?, NULL)
        ON DUPLICATE KEY UPDATE
            attempts = attempts + 1,
            last_attempt = ?,
            suspended_until = IF(attempts + 1 >= ?, DATE_ADD(?, INTERVAL ? MINUTE), suspended_until)
    ");
    $stmt->bind_param("sssisi", $student_id, $now, $now, $MAX_PER_STUDENT_ID, $now, $lockout_minutes);
    $stmt->execute();
    $stmt->close();

    // 2. Count per IP
    $stmt = $conn->prepare("
        INSERT INTO blocked_ips (ip_address, attempts, first_attempt)
        VALUES (?, 1, ?)
        ON DUPLICATE KEY UPDATE
            attempts = attempts + 1,
            first_attempt = IF(first_attempt IS NULL, ?, first_attempt)
    ");
    $stmt->bind_param("sss", $ip, $now, $now);
    $stmt->execute();
    $stmt->close();

    // 3. BLOCK IP if 10+ attempts
    $check = $conn->prepare("SELECT attempts FROM blocked_ips WHERE ip_address = ?");
    $check->bind_param("s", $ip);
    $check->execute();
    $res = $check->get_result();
    if ($row = $res->fetch_assoc()) {
        if ($row['attempts'] >= $MAX_PER_IP) {
            $block = $conn->prepare("
                UPDATE blocked_ips 
                SET blocked_at = NOW(), 
                    reason = 'brute_force_ip',
                    attempts = attempts + 1000
                WHERE ip_address = ? AND (blocked_at IS NULL OR blocked_at < NOW())
            ");
            $block->bind_param("s", $ip);
            $block->execute();
            $block->close();
        }
    }
    $check->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = trim($_POST['student_id'] ?? '');
    $password   = $_POST['password'] ?? '';

    if (empty($student_id) || empty($password)) {
        $error = "Please fill in all fields.";
        goto show_form;
    }

    // Check if this Student ID is currently suspended
    $check = $conn->prepare("SELECT suspended_until FROM login_attempts WHERE student_id = ?");
    $check->bind_param("s", $student_id);
    $check->execute();
    $res = $check->get_result();
    if ($row = $res->fetch_assoc()) {
        if ($row['suspended_until'] && strtotime($row['suspended_until']) > time()) {
            $mins = ceil((strtotime($row['suspended_until']) - time()) / 60);
            $error = "Too many failed attempts. Account suspended.<br>Try again in {$mins} minute(s).";
            $check->close();
            goto show_form;
        }
    }
    $check->close();

    // Verify login
    $stmt = $conn->prepare("SELECT user_id, student_id, firstname, lastname, password FROM student WHERE student_id = ? LIMIT 1");
    $stmt->bind_param("s", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $student = $result->fetch_assoc();
        if (password_verify($password, $student['password'])) {
            // SUCCESS → Reset everything
            $conn->query("DELETE FROM login_attempts WHERE student_id = '" . $conn->real_escape_string($student_id) . "'");
            $conn->query("UPDATE blocked_ips SET attempts = GREATEST(attempts - 5, 0) WHERE ip_address = '" . $conn->real_escape_string($client_ip) . "'");

            $_SESSION['user_id']     = $student['user_id'];
            $_SESSION['student_id']  = $student['student_id'];
            $_SESSION['firstname']   = $student['firstname'];
            $_SESSION['lastname']    = $student['lastname'];

            header("Location: home.php");
            exit;
        }
    }

    // FAILED → count it
    // FAILED → count it
count_failed_attempt($conn, $student_id, $client_ip);

// Fetch current attempts for this student
$attempts = 0;
$stmt = $conn->prepare("SELECT attempts FROM login_attempts WHERE student_id = ?");
$stmt->bind_param("s", $student_id);
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) {
    $attempts = (int)$row['attempts'];
}
$stmt->close();

// Calculate remaining attempts
$remaining = max($MAX_PER_STUDENT_ID - $attempts, 0);

// Show alert message
$error = "Invalid Student ID or Password. You have {$remaining} attempt(s) remaining.";

}

show_form:
$conn->close();
?>

<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SmartDocumentor Login</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../styles/style.css?v=1.0">
 <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
</head>
<body class="vh-100 bg-light">

<div class="vh-100 d-flex align-items-center justify-content-center">
    <div class="card shadow-sm bg-white rounded p-4 col-11 col-md-6 col-lg-4">
        <div class="text-center mb-3">
            <img class="img-fluid col-12 col-lg-10" src="../assets/maroonlogo.png" alt="Logo">
            <p class="mt-2 text-center">Please Login to Your Account</p>
        </div>

        <form method="POST" action="">
           <div class="mb-2">
    <label for="student_id" class="form-label mb-0">Student ID</label>
    <input type="text" 
            name="student_id"
           class="form-control" 
           id="student_id" 
           name="student_id"
           placeholder="Enter your Student ID"
           maxlength="7"
           oninput="this.value = this.value.replace(/[^0-9]/g,'');" 
           required>
</div>

            <div class="mb-2">
                        <label for="password" class="form-label mb-0">Password</label>
                        <div class="input-group">
                            <input type="password" name="password" class="form-control" id="password" placeholder="Enter password">
                            <span class="input-group-text"  id="togglePassword" style="cursor: pointer;">
                                <i class="bi bi-eye-fill"></i>
                            </span>
                    </div>
            </div>


            <?php if(!empty($error)): ?>
                <div class="alert alert-danger py-2 text-center"><?= htmlspecialchars($error) ?>
            <div class="text-center">
                <small><a href="quick_unlock.php">Request Suspension Lift</a></small>
            </div></div>
            <?php endif; ?>

            <button type="submit" class="btn text-white w-100 btn mb-2" style="background-color:#820000">
                <b>Login<i class="fa-solid fa-right-to-bracket mx-2"></i></b>
            </button>
        </form>

        <div class="text-center  mt-2">
            <a class="text-decoration-none small" href="reset.php">Forgot Password?</a>
        </div>
    </div>
</div>


<!-- Password Toggle Script -->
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