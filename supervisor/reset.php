<?php
session_start();
include '../db.php'; // Ensure database connection

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

date_default_timezone_set('Asia/Manila');

$step = 1; // 1=email, 2=OTP sent, 3=verify OTP, 4=reset, 5=success
$message = '';
$supervisor_data = null;

// ------------------ STEP 1: Enter Email ------------------
if (isset($_POST['email']) && !isset($_POST['otp']) && !isset($_POST['password'])) {
    $email = trim($conn->real_escape_string($_POST['email']));

    $q = $conn->query("
        SELECT supervisor_id, firstName, middleName, lastName, position, department, email 
        FROM supervisor 
        WHERE email = '$email' 
        LIMIT 1
    ");

    if ($q->num_rows !== 1) {
        $message = '<div class="alert alert-danger">Email not found.</div>';
    } else {
        $supervisor_data = $q->fetch_assoc();
        $_SESSION['reset_supervisor_id'] = $supervisor_data['supervisor_id'];
        $_SESSION['reset_email'] = $email;

        $otp = rand(100000, 999999);
        $expires = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        // Clear old OTPs
        $conn->query("DELETE FROM password_reset WHERE supervisor_id = '{$supervisor_data['supervisor_id']}'");

        $conn->query("INSERT INTO password_reset (supervisor_id, otp, expires_at) 
                      VALUES ('{$supervisor_data['supervisor_id']}', '$otp', '$expires')");

        // Send OTP
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.hostinger.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'no-reply@smartdocumentor.site';
            $mail->Password   = 'SmartDocumentor_080704';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false, 
                    'verify_peer_name' => false, 
                    'allow_self_signed' => true
                ]
            ];

            $fullName = trim($supervisor_data['firstName'] . ' ' . 
                             ($supervisor_data['middleName'] ? $supervisor_data['middleName'][0].'.' : '') . ' ' . 
                             $supervisor_data['lastName']);

            $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor');
            $mail->addAddress($email);
            $mail->isHTML(true);
            $mail->Subject = "Supervisor Password Reset - Your OTP";

            $mail->Body = '
            <div style="font-family:Arial,sans-serif;max-width:600px;margin:40px auto;background:#fff;padding:30px;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,0.1);text-align:center;">
                <h2 style="color:#820000;">SmartDocumentor</h2>
                <h3>Hello ' . htmlspecialchars($fullName) . ',</h3>
                <p>A password reset was requested for your <strong>Supervisor Account</strong>.</p>
                <div style="background:#f8d7da;color:#820000;font-size:32px;font-weight:bold;padding:20px;border-radius:10px;margin:25px 0;">
                    ' . $otp . '
                </div>
                <p>This OTP expires in <strong>10 minutes</strong>.</p>
                <small style="color:#666;">If you didn’t request this, contact the admin immediately.</small>
            </div>';

            $mail->send();
            $step = 2;
            $message = '<div class="alert alert-success">OTP sent to your email!</div>';
        } catch (Exception $e) {
            $message = '<div class="alert alert-danger">Failed to send OTP. Try again later.</div>';
        }
    }
}

// ------------------ STEP 2: Verify OTP ------------------
if (isset($_POST['otp']) && isset($_SESSION['reset_supervisor_id']) && !isset($_POST['password'])) {
    $otp = $conn->real_escape_string($_POST['otp']);
    $supervisor_id = $_SESSION['reset_supervisor_id'];

    $check = $conn->query("
        SELECT * FROM password_reset 
        WHERE supervisor_id = '$supervisor_id' 
          AND otp = '$otp' 
          AND verified = 0 
          AND expires_at > NOW()
        ORDER BY created_at DESC LIMIT 1
    ");

    if ($check->num_rows === 1) {
        $conn->query("UPDATE password_reset SET verified = 1 WHERE supervisor_id = '$supervisor_id' AND otp = '$otp'");
        $step = 4;
        $message = '<div class="alert alert-success">OTP Verified! Enter your new password.</div>';
    } else {
        $message = '<div class="alert alert-danger">Invalid or expired OTP.</div>';
        $step = 2;
    }
}

// ------------------ STEP 3: Reset Password ------------------
if (isset($_POST['password'], $_POST['confirm_password']) && isset($_SESSION['reset_supervisor_id'])) {
    $pass = $_POST['password'];
    $confirm = $_POST['confirm_password'];
    $supervisor_id = $_SESSION['reset_supervisor_id'];

    if ($pass !== $confirm) {
        $message = '<div class="alert alert-danger">Passwords do not match.</div>';
        $step = 4;
    } elseif (strlen($pass) < 6) {
        $message = '<div class="alert alert-danger">Password must be at least 6 characters.</div>';
        $step = 4;
    } else {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $conn->query("UPDATE supervisor SET password = '$hash' WHERE supervisor_id = '$supervisor_id'");

        $conn->query("DELETE FROM password_reset WHERE supervisor_id = '$supervisor_id'");
        unset($_SESSION['reset_supervisor_id'], $_SESSION['reset_email']);

        $step = 5;
        $message = '<div class="alert alert-success">Password reset successful!</div>';
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Supervisor Password Reset - SmartDocumentor</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
<style>
    
    .role-badge { font-size: 1.1em; padding: 8px 20px; border-radius: 50px; }
</style>
</head>
<body class="min-vh-100 d-flex bg-light align-items-center justify-content-center">

<div class="col-11 col-md-6 col-lg-4">
    <div class="card border border-1">
        <div class="card-body p-5">
            <div class="text-center mb-4">
                <img src="../assets/maroonlogo.png" class="img-fluid" style="max-height:30px;" alt="Logo">
                <p class="mt-3 text-maroon ">Supervisor Password Reset</p>
            </div>
            <hr>

            <?= $message ?>

            <!-- Step 1: Enter Email -->
            <?php if ($step == 1): ?>
            <form method="POST">
                <div class="mb-3">
                    <input type="email" name="email" class="form-control " placeholder="Enter supervisor email" required autofocus>
                </div>
                <button class="btn text-white w-100 btn-md " style="background-color: #820000;">Send OTP</button>
            </form>

            <!-- Step 2: Show Account + Enter OTP -->
            <?php elseif ($step == 2 && $supervisor_data): 
                $fullName = trim($supervisor_data['firstName'] . ' ' . ($supervisor_data['middleName'] ? $supervisor_data['middleName'][0].'.' : '') . ' ' . $supervisor_data['lastName']);
            ?>
            <div class="text-center mb-4">
                <i class="fas fa-user-tie fa-3x text-maroon mb-3"></i>
                <h5>Account Found</h5>
                <p class="fw-bold fs-5"><?= htmlspecialchars($fullName) ?></p>
                <span class="badge bg-secondary role-badge text-white"><?= htmlspecialchars($supervisor_data['position']) ?> | <?= htmlspecialchars($supervisor_data['department']) ?></span>
                <small class="d-block text-muted mt-2">Email: <?= htmlspecialchars($supervisor_data['email']) ?></small>
            </div>
            <form method="POST">
                <div class="mb-3">
                    <input type="text" name="otp" class="form-control  text-center" 
                           placeholder="Enter 6-digit OTP" maxlength="6" required>
                </div>
                <button class="btn btn-primary w-100 btn-md">Verify OTP</button>
            </form>

            <!-- Step 4: Reset Password -->
            <?php elseif ($step == 4): ?>
            <form method="POST">
                <div class="mb-3">
                    <input type="password" name="password" class="form-control form-control-lg" placeholder="New Password" required>
                </div>
                <div class="mb-3">
                    <input type="password" name="confirm_password" class="form-control form-control-lg" placeholder="Confirm Password" required>
                </div>
                <button class="btn btn-success w-100 btn-md">Reset Password</button>
            </form>

            <!-- Step 5: Success -->
            <?php elseif ($step == 5): ?>
            <div class="text-center py-4">
                <i class="fas fa-check-circle text-success fa-4x mb-3"></i>
                <h4>Password Changed!</h4>
                <a href="index.php" class="btn btn-maroon text-white w-100 btn-md">Login Now</a>
            </div>
            <?php endif; ?>

            <div class="text-center mt-4">
                <a href="index.php" class="text-muted small"><i class="fas fa-arrow-left"></i> Back to Login</a>
            </div>
        </div>
    </div>
    <div class="text-center text-white mt-3 small">
        © 2025 SmartDocumentor - Supervisor Only
    </div>
</div>

</body>
</html>
