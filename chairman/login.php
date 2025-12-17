<?php
session_start();
include '../db.php';

$error = '';

// ============= CONFIG =============
// $MAX_ACCOUNT_ATTEMPTS = 5;           // 5 fails → account suspended 10 mins
$ACCOUNT_LOCKOUT_MINUTES = 10;

$MAX_IP_ATTEMPTS = 10;               // 10 fails from same IP → BLOCK IP 24h
$IP_BLOCK_HOURS = 24;
// ===================================
$result = $conn->query("SELECT max_attempts FROM login_attempt_limits WHERE role = 'Faculty'");
$row = $result->fetch_assoc();
$MAX_ACCOUNT_ATTEMPTS = $row['max_attempts'] ?? 3; // default 3 if not found

function get_client_ip() {
    $headers = ['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','HTTP_CLIENT_IP',
                'HTTP_X_FORWARDED_FOR','HTTP_X_FORWARDED','HTTP_FORWARDED_FOR',
                'HTTP_FORWARDED','REMOTE_ADDR'];
    foreach ($headers as $key){
        if (!empty($_SERVER[$key])){
            $ip = trim(explode(',', $_SERVER[$key])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
                return $ip;
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
$client_ip = get_client_ip();

// === 1. CHECK IF THIS IP IS BLOCKED ===
$ip_check = $conn->prepare("SELECT blocked_at FROM blocked_ips WHERE ip_address = ? AND blocked_at IS NOT NULL");
$ip_check->bind_param("s", $client_ip);
$ip_check->execute();
$ip_result = $ip_check->get_result();

if ($ip_result->num_rows > 0) {
    $block = $ip_result->fetch_assoc();
    $unblock_time = strtotime($block['blocked_at']) + ($IP_BLOCK_HOURS * 3600);
    if (time() < $unblock_time) {
        $hours_left = ceil(($unblock_time - time()) / 3600);
        $error = "Your IP has been blocked due to too many login attempts. 
                  Try again in $hours_left hour(s)";
        http_response_code(403);
        $ip_check->close();
        goto show_form;
    } else {
        // Auto unblock expired IP
        $conn->query("UPDATE blocked_ips SET blocked_at = NULL, attempts = 0 WHERE ip_address = '$client_ip'");
    }
}
$ip_check->close();

// === 2. RECORD FAILED ATTEMPT + BLOCK IP IF >10 ===
function record_failed_login($conn, $ip) {
    global $MAX_IP_ATTEMPTS;

    $now = date('Y-m-d H:i:s');

    // Increment IP attempts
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

    // BLOCK IP if 10+ attempts
    $check = $conn->prepare("SELECT attempts FROM blocked_ips WHERE ip_address = ?");
    $check->bind_param("s", $ip);
    $check->execute();
    $res = $check->get_result();
    if ($row = $res->fetch_assoc()) {
        if ($row['attempts'] >= $MAX_IP_ATTEMPTS) {
            $block = $conn->prepare("
                UPDATE blocked_ips 
                SET blocked_at = NOW(), reason = 'brute_force' 
                WHERE ip_address = ? AND blocked_at IS NULL
            ");
            $block->bind_param("s", $ip);
            $block->execute();
            $block->close();
        }
    }
    $check->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = "Please fill in all fields.";
        record_failed_login($conn, $client_ip);
        goto show_form;
    }

    $email_safe = $conn->real_escape_string($email);

    $sql = "SELECT * FROM faculty 
        WHERE email = '$email_safe' 
          AND role IN ('Chairman') 
          AND status = 'Active' 
        LIMIT 1";
    $result = $conn->query($sql);

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        // === ACCOUNT LOCKED? ===
        if ($user['lockout_until'] && strtotime($user['lockout_until']) > time()) {
            $mins = ceil((strtotime($user['lockout_until']) - time()) / 60);
            $error = "Account suspended. Try again in <strong>$mins minute(s)</strong>.";
            goto show_form;
        }

        // Clear expired lockout
        if ($user['lockout_until'] && strtotime($user['lockout_until']) <= time()) {
            $conn->query("UPDATE faculty SET failed_attempts = 0, lockout_until = NULL WHERE faculty_id = '{$user['faculty_id']}'");
        }

        // === PASSWORD CORRECT? ===
        if (password_verify($password, $user['password'])) {
            // SUCCESS → reset everything
            $conn->query("UPDATE faculty SET failed_attempts = 0, lockout_until = NULL WHERE faculty_id = '{$user['faculty_id']}'");
            $conn->query("UPDATE blocked_ips SET attempts = GREATEST(attempts - 5, 0) WHERE ip_address = '$client_ip'");

            $_SESSION['faculty_id'] = $user['faculty_id'];
            $_SESSION['firstname']  = $user['firstname'];
            $_SESSION['lastname']   = $user['lastname'];
            $_SESSION['role']       = $user['role'];

            header("Location: home.php");
            exit;
        } else {
            // === WRONG PASSWORD ===
            $attempts = $user['failed_attempts'] + 1;

            if ($attempts >= $MAX_ACCOUNT_ATTEMPTS) {
                $lockout_time = date('Y-m-d H:i:s', strtotime("+$ACCOUNT_LOCKOUT_MINUTES minutes"));
                $conn->query("UPDATE faculty SET 
                              failed_attempts = $attempts,
                              lockout_until = '$lockout_time'
                              WHERE faculty_id = '{$user['faculty_id']}'");
                $error = "Too many failed attempts. Account suspended for $ACCOUNT_LOCKOUT_MINUTES minutes.";
            } else {
                $conn->query("UPDATE faculty SET failed_attempts = $attempts WHERE faculty_id = '{$user['faculty_id']}'");
                $remaining = $MAX_ACCOUNT_ATTEMPTS - $attempts;
                $error = "Invalid password. $remaining attempt(s) left.";
            }

            // Record failed attempt → may block IP
            record_failed_login($conn, $client_ip);
        }
    } else {
        $error = "Email not found or not authorized.";
        record_failed_login($conn, $client_ip); // Count even fake emails
    }
}

show_form:
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SmartDocumentor Chairman Login</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../styles/style.css?v=1.0">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
</head>
<body class="vh-100 bg-light">

<div class="vh-100 d-flex align-items-center justify-content-center">
  <div class=" card shadow-sm bg-white rounded p-4 col-11 col-md-6 col-lg-4">
    <div class="text-center mb-3">
      <img class="img-fluid col-12 col-lg-10" src="../assets/maroonlogo.png" alt="Logo">
      <p class="mt-2 text-center">Chairman Login</p>
    </div>

   

    <form method="POST" action="">
      <div class="d-grid mb-2 mt-2">
        <label class="form-label mb-0" for="email">Email Address</label>
        <input type="email" name="email" class="form-control form-control-m" placeholder="chairman@gmail.com" required autofocus>
      </div>

      <div class="d-grid mb-2 mt-2">
         <label for="password" class="form-label mb-0">Password</label>
                        <div class="input-group">
                            <input name="password" type="password" class="form-control" id="password" placeholder="Enter password">
                            <span class="input-group-text" id="togglePassword" style="cursor: pointer;">
                                <i class="bi bi-eye-fill"></i>
                            </span>
                        </div>
      </div>
       <?php if(!empty($error)): ?>
      <div class="alert alert-danger "><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

      <button type="submit" class="btn-m text-white w-100 btn mb-2" style="background-color:#820000">
        <b>Login <i class="fa-solid fa-right-to-bracket mx-2"></i></b>
      </button>

      <div class="text-center">
        <small class="text-style-none"><a href="reset.php">Forgot Password?</a></small>
      </div>
    </form>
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