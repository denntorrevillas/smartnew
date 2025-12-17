<?php
include '../db.php'; // Your mysqli connection
session_start();
// Include PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

$student_id = '';
$email_input = '';
$message = '';
$error = '';
$step = 1; // 1 = form, 2 = upload

// Fetch active faculty/staff emails (adjust table/column names if needed)
$faculty_emails_query = $conn->query("SELECT email FROM faculty WHERE role IN ('faculty', 'admin', 'staff','Chairman') AND status = 'Active'");
$faculty_emails = [];
while ($row = $faculty_emails_query->fetch_assoc()) {
    $faculty_emails[] = $row['email'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['verify'])) {
        $student_id = trim($_POST['student_id'] ?? '');
        $email_input = trim($_POST['email'] ?? '');

        if (empty($student_id) || empty($email_input)) {
            $error = "Please fill in both Student ID and Email.";
        } else {
            $stmt = $conn->prepare("SELECT firstname, lastname FROM student WHERE student_id = ? AND email = ? LIMIT 1");
            $stmt->bind_param("ss", $student_id, $email_input);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $student = $result->fetch_assoc();
                $_SESSION['unlock_student_id'] = $student_id;
                $_SESSION['unlock_student_name'] = $student['firstname'] . ' ' . $student['lastname'];
                $_SESSION['unlock_email'] = $email_input;
                $step = 2; // Proceed to upload
                $message = "Identity verified. Please upload a clear photo of yourself holding your Student ID card.";
            } else {
                $error = "No account found with that Student ID and Email combination.";
            }
            $stmt->close();
        }
    }

    elseif (isset($_POST['upload'])) {
        // Verify session
        if (!isset($_SESSION['unlock_student_id'])) {
            $error = "Session expired. Please start again.";
        } else {
            $student_id = $_SESSION['unlock_student_id'];
            $student_name = $_SESSION['unlock_student_name'];
            $student_email = $_SESSION['unlock_email'];

            if (!isset($_FILES['id_photo']) || $_FILES['id_photo']['error'] !== UPLOAD_ERR_OK) {
                $error = "Please select a photo to upload.";
            } else {
                $file = $_FILES['id_photo'];
                $allowed_types = ['image/jpeg', 'image/jpg', 'image/png'];
                $max_size = 5 * 1024 * 1024; // 5MB

                if (!in_array($file['type'], $allowed_types)) {
                    $error = "Only JPG or PNG images are allowed.";
                } elseif ($file['size'] > $max_size) {
                    $error = "Image must be less than 5MB.";
                } else {
                    // Secure filename
                    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $filename = 'unlock_' . $student_id . '_' . time() . '.' . $ext;
                    $upload_dir = 'uploads/unlock_requests/';

                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }

                    $filepath = $upload_dir . $filename;

                    if (move_uploaded_file($file['tmp_name'], $filepath)) {
                        // Send email using PHPMailer
                        $mail = new PHPMailer(true);

                        try {
                            // Server settings
                            $mail->isSMTP();
                            $mail->Host = 'smtp.hostinger.com';
                            $mail->SMTPAuth = true;
                            $mail->Username = 'no-reply@smartdocumentor.site'; // Your Hostinger email
                            $mail->Password = 'SmartDocumentor_080704'; // Your Hostinger email password
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port = 587;

                            // Recipients
                            $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor-Support');

                            // Add all active faculty as BCC (to keep emails private)
                            foreach ($faculty_emails as $faculty_email) {
                                $mail->addBCC($faculty_email);
                            }

                            // If no faculty, send to a fallback admin email (optional)
                            if (empty($faculty_emails)) {
                                $mail->addAddress('admin@smartdocumentor.site'); // Fallback
                            }

                            // Content
                            $mail->isHTML(true);
                            $mail->Subject = "Account Unlock Request - Student ID: $student_id";

                            $mail->Body = "
                                <h3>Account Unlock Request</h3>
                                <p>A student has requested to lift their account suspension.</p>
                                <ul>
                                    <li><strong>Student ID:</strong> $student_id</li>
                                    <li><strong>Name:</strong> $student_name</li>
                                    <li><strong>Email:</strong> $student_email</li>
                                </ul>
                                <p>They have attached a photo holding their Student ID card for verification.</p>
                                <p>Please review the attached image and unlock the account if verified.</p>
                                <p>Thank you,<br>SmartDocumentor Support</p>
                            ";

                            // Attach the uploaded photo
                            $mail->addAttachment($filepath, $filename);

                            // Send email
                            $mail->send();

                            $message = "<strong class='text-success'>Request sent successfully!</strong><br>
                                        Your unlock request has been sent to the faculty with your photo.<br>
                                        You will be notified or your account will be unlocked soon.";
                        } catch (Exception $e) {
                            $error = "Failed to send email. Error: " . $mail->ErrorInfo;
                        }

                        // Clear session
                        unset($_SESSION['unlock_student_id'], $_SESSION['unlock_student_name'], $_SESSION['unlock_email']);
                        $step = 1;
                    } else {
                        $error = "Failed to save uploaded image. Try again.";
                    }
                }
            }
        }
    }
}

// Pre-fill from URL
if ($step === 1 && isset($_GET['student_id'])) {
    $student_id = htmlspecialchars($_GET['student_id']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Account Unlock</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
    </style>
</head>
<body class=" bg-light vh-100 d-flex justify-content-center align-items-center ">
    
        <div class="card p-4 col-lg-4 col-11">
            <div class="text-center">
                <img class="img-fluid  w-75" src="../assets/maroonlogo.png" alt="" srcset="">
            </div>
            <hr>
            <h4 class="text-center mb-4">Request to Lift Account Suspension</h4>

            <?php if ($step === 1): ?>
             
                
            <?php if ($error): ?>
                <div class="alert alert-danger py-2 text-center"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if ($message): ?>
                <div class="alert alert-info py-3 text-center"><?= $message ?></div>
            <?php endif; ?>


                <form method="post">
                    <div class="mb-2">
                        <label class="form-label mb-0">Student ID</label>
                        <input type="text" name="student_id" class="form-control form-control-sm bg-light" value="<?= htmlspecialchars($student_id) ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label mb-0">Registered Email</label>
                        <input type="email" name="email" class="form-control form-control-sm bg-light" value="<?= htmlspecialchars($email_input) ?>" required>
                    </div>
                    <button type="submit" name="verify" class="btn-sm text-white btn  w-100"
                    style="background-color: #820000;">Verify & Continue</button>
                </form>

                <div class="text-center mt-3">
                    <a href="login.php" class="text-muted">← Back to Login</a>
                </div>
            <?php else: ?>
                <p class="text-center mb-4">
                    <strong>Step 2:</strong> Upload a clear photo of yourself holding your Student ID card.
                </p>

                <form method="post" enctype="multipart/form-data">
                    <div class="mb-4 text-center">
                        <img src="https://via.placeholder.com/300x200?text=Hold+Your+ID+Clearly" class="img-fluid rounded border" alt="Example">
                        <p class="text-muted mt-2 small">Example: Hold your ID card next to your face clearly</p>
                    </div>

                    <div class="mb-4">
                        <label class="form-label mb-0">Upload Photo</label>
                        <input type="file" name="id_photo" class="form-control form-control-sm bg-light" accept="image/jpeg,image/jpg,image/png" required>
                        <div class="form-text">Max 5MB • JPG or PNG only</div>
                    </div>

                    <button type="submit" name="upload" class="btn btn-success btn-sm w-100">Send Unlock Request</button>
                </form>

                <div class="text-center mt-3">
                    <a href="request_unlock.php" class="text-muted">← Start Over</a>
                </div>
            <?php endif; ?>
        </div>
   
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>