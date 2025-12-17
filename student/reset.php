<?php
session_start();
include '../db.php'; // existing connection

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';




// Set PHP timezone to match DB
date_default_timezone_set('Asia/Manila');

$step = 1; // 1=email, 2=OTP, 3=reset password, 4=success
$message = '';

// ------------------ STEP 1: Send OTP ------------------
if(isset($_POST['email']) && !isset($_POST['otp']) && !isset($_POST['password'])){
    $email = trim($conn->real_escape_string($_POST['email']));
    $studentQ = $conn->query("SELECT * FROM student WHERE email='$email' LIMIT 1");

    if($studentQ->num_rows !== 1){
        $message = '<div class="alert alert-danger">Email not registered.</div>';
        $step = 1;
    } else {
        $student = $studentQ->fetch_assoc();
        $student_id = $student['student_id'];
        $_SESSION['reset_student_id'] = $student_id;
        $_SESSION['reset_email'] = $email;

        // Generate OTP and expiration
        $otp = rand(100000, 999999);
        $expires = date('Y-m-d H:i:s', strtotime('+5 minutes'));
        $conn->query("INSERT INTO password_reset (student_id, otp, expires_at) VALUES ('$student_id','$otp','$expires')");

        // Send OTP via PHPMailer
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.hostinger.com';       // Hostinger SMTP server
            $mail->SMTPAuth = true;
            $mail->Username = 'no-reply@smartdocumentor.site'; // Your Hostinger email
            $mail->Password = 'SmartDocumentor_080704';      // Your Hostinger email password
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // or PHPMailer::ENCRYPTION_SMTPS
            $mail->Port = 587; // Use 587 for TLS, 465 for SSLs

            $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor-Support');
            $mail->addAddress($email, $student['firstname'].' '.$student['lastname']);
           $mail->isHTML(true);
$mail->Subject = "Your One-Time Password (OTP)";

$mail->Body = '
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>OTP Email</title>
  <style>
    body { font-family: Arial, sans-serif; color: #333; margin: 0; padding: 0; }
    .container { max-width: 600px; margin: 20px auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; }
    .otp-box { text-align: center; padding: 15px; background-color: #f8f9fa; border: 1px dashed #0d6efd; border-radius: 5px; font-size: 24px; font-weight: bold; color: #0d6efd; margin: 20px 0; }
    .footer { font-size: 12px; color: #777; margin-top: 20px; }
    h4 { margin-bottom: 15px; }
  </style>
</head>
<body>
  <div class="container">
    <h4>Hello '.$student['firstname'].',</h4>
    <p>We received a request to generate a One-Time Password (OTP) for your account. Your OTP is:</p>
    <div class="otp-box">'.$otp.'</div>
    <p>This OTP will expire in <strong>10 minutes</strong>. Please do not share it with anyone.</p>
    <div class="footer">If you did not request this OTP, please ignore this email.</div>
  </div>
</body>
</html>
';

            $mail->send();
            $step = 2;
            $message = '<div class="alert alert-success">OTP sent to your email.</div>';

        } catch(Exception $e){
            $message = '<div class="alert alert-danger">Failed to send OTP: '.$mail->ErrorInfo.'</div>';
            $step = 1;
        }
    }
}

// ------------------ STEP 2: Verify OTP ------------------
if(isset($_POST['otp']) && isset($_SESSION['reset_student_id']) && !isset($_POST['password'])){
    $otp = trim($conn->real_escape_string($_POST['otp']));
    $student_id = $_SESSION['reset_student_id'];

    // Check latest unverified OTP
    $otpQ = $conn->query("
        SELECT * FROM password_reset
        WHERE student_id='$student_id' 
          AND otp='$otp' 
          AND verified=0 
          AND expires_at >= NOW()
        ORDER BY created_at DESC
        LIMIT 1
    ");

    if($otpQ->num_rows === 1){
        // Mark OTP as verified
        $conn->query("UPDATE password_reset SET verified=1 WHERE student_id='$student_id' AND otp='$otp'");

        // Schedule deletion: remove verified OTPs older than 5 minutes
        $conn->query("DELETE FROM password_reset WHERE verified=1 AND created_at <= NOW() - INTERVAL 5 MINUTE");

        $message = '<div class="alert alert-success">OTP verified. You can now reset your password.</div>';
        $step = 3;
    } else {
        $message = '<div class="alert alert-danger">Invalid or expired OTP.</div>';
        $step = 2;
    }
}

// ------------------ STEP 3: Reset Password ------------------
elseif(isset($_POST['password']) && isset($_POST['confirm_password']) && isset($_SESSION['reset_student_id'])){
    $password = trim($_POST['password']);
    $confirm  = trim($_POST['confirm_password']);
    $student_id = $_SESSION['reset_student_id'];

    if($password !== $confirm){
        $step = 3;
        $message = '<div class="alert alert-danger">Passwords do not match.</div>';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $conn->query("UPDATE student SET password='$hash' WHERE student_id='$student_id'");
        unset($_SESSION['reset_student_id']);
        unset($_SESSION['reset_email']);
        $step = 4;
        $message = '<div class="alert alert-success">Password reset successful. <a href="login.php">Login now</a>.</div>';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>OTP Verification & Password Reset</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="vh-100 d-flex align-items-center justify-content-center bg-light">

<div class="shadow-sm bg-white rounded p-4 col-11 col-md-5 col-lg-4">
    <div class="text-center">
         <img src="../assets/maroonlogo.png" class="col-8 mb-2" alt="" srcset="">
    </div>
    <hr>
    <h5 class="text-center mb-2">Password Recovery</h5>
    <?= $message ?>

    <?php if($step==1): ?>
    <form method="POST">
       
        <input type="email" name="email" class="form-control mb-2" placeholder="Enter registered email" required>
        <button class="btn text-white w-100" style="background-color:#820000;">Send OTP</button>
    </form>

    <?php elseif($step==2): ?>
    <form method="POST">
        <input type="text" name="otp" class="form-control mb-2" placeholder="Enter OTP" required>
        <button class="btn btn-primary w-100">Verify OTP</button>
    </form>

    <?php elseif($step==3): ?>
    <form method="POST">
        <input type="password" name="password" class="form-control mb-2" placeholder="New Password" required>
        <input type="password" name="confirm_password" class="form-control mb-2" placeholder="Confirm Password" required>
        <button class="btn btn-success w-100">Reset Password</button>
    </form>

    <?php elseif($step==4): ?>
    <div class="text-center">
        <a href="login.php" class="btn btn-primary w-100 mt-2">Login Now</a>
    </div>
    <?php endif; ?>
</div>

</body>
</html>
