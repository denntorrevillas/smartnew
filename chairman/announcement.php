<?php
include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

// PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

$faculty_id = $_SESSION['faculty_id'];

// Get current ongoing batch
$batch = $conn->query("SELECT batch_id FROM batch WHERE status='Ongoing' ORDER BY batch_id DESC LIMIT 1")->fetch_assoc();
$batch_id = $batch['batch_id'] ?? 0;

$sent_to = []; // Will store student names who received email

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title   = trim($_POST['title'] ?? 'New Announcement');
    $content = trim($_POST['content'] ?? '');

    if ($content !== '') {
        // 1. Insert announcement
        $stmt = $conn->prepare("INSERT INTO announcements (faculty_id, title, content) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $faculty_id, $title, $content);
        $stmt->execute();

        // 2. Get students
        $students_q = $conn->query("SELECT firstname, middlename, lastname, email FROM student WHERE batch_id = $batch_id AND status = 'Ongoing'");

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.hostinger.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'no-reply@smartdocumentor.site';
            $mail->Password   = 'SmartDocumentor_080704';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor');
            $mail->addReplyTo('no-reply@smartdocumentor.site');
            $mail->isHTML(true);
            $mail->Subject = "New Announcement: " . $title;

            // Send one email per student (personalized name)
            while ($student = $students_q->fetch_assoc()) {
                $email = $student['email'];
                $full_name = trim($student['firstname'] . ' ' . ($student['middlename'] ?? '') . ' ' . $student['lastname']);

                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $mail->clearAddresses();
                    $mail->addAddress($email);

                    $mail->Body = '
                    <div style="font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 12px; background:#f9f9f9;">
                        <h2 style="color:#820000; text-align:center;">SmartDocumentor</h2>
                        <p style="font-size:16px;"><strong>Dear ' . htmlspecialchars($full_name) . ',</strong></p>
                        <div style="background:white; padding:20px; border-radius:10px; border-left:5px solid #820000;">
                            <h3 style="color:#333; margin-top:0;">' . htmlspecialchars($title) . '</h3>
                            <p style="line-height:1.7; color:#444;">' . nl2br(htmlspecialchars($content)) . '</p>
                        </div>
                        <hr>
                        <p style="color:#666; font-size:14px;"><em>This is an automated announcement from SmartDocumentor System</em></p>
                    </div>';

                    $mail->send();
                    $sent_to[] = $full_name; // Save name for success message
                }
            }

            // Success with list of recipients
            $count = count($sent_to);
            $names_list = implode('<br>• ', $sent_to);

            echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Success!",
                html: `<strong>' . $count . ' students received your announcement:</strong><br><br>• ' . $names_list . '`,
                icon: "success",
                confirmButtonText: "OK"
            }).then(() => {
                window.location.href = "";
            });
            </script>';
            exit();

        } catch (Exception $e) {
            echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Email Failed",
                text: "Error: ' . addslashes($mail->ErrorInfo) . '",
                icon: "error"
            });
            </script>';
            exit();
        }
    } else {
        echo '
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({
            title: "Empty Message",
            text: "Please write your announcement before sending.",
            icon: "warning"
        });
        </script>';
        exit();
    }
}

// Fetch announcements for display
$announcements = $conn->query("
    SELECT a.*, f.firstname, f.lastname 
    FROM announcements a 
    JOIN faculty f ON a.faculty_id = f.faculty_id 
    ORDER BY a.date_posted DESC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcement • SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="bg-light">

<div>
    <h4 class="fw-bold">Announcement</h4>
    <hr>

    <form method="POST">
         <div class="input-group mb-1">
            <input type="text" name="title" class="bg-light form-control w-100" placeholder="Title (optional)">
           
        </div>
        <div class="input-group mb-1">
            <textarea name="content" class="form-control bg-light" rows="5" 
                      placeholder="Write your announcement here..." required></textarea>
        </div>
        <div class="text-end">
             <button type="submit" class="btn btn-primary btn-sm">
                Send Announcement
        </button>
        </div>
       
    </form>

    <!-- Announcements List of Past Announcements -->
    <div class="mt-5">
        <h5 class="text-muted mb-3">Previous Announcements</h5>
        <?php while ($a = $announcements->fetch_assoc()): ?>
            <div class="card mb-3 shadow-sm border border-1 ">
                <div class="card-body">
                    <h4 class="fw-bold text-danger mb-2">
                        <?= htmlspecialchars($a['title'] ?: 'General Announcement') ?>
                    </h4>
                    <p class="mb-2"><?= nl2br(htmlspecialchars($a['content'])) ?></p>
                    <small class="text-muted">
                        By <strong><?= htmlspecialchars($a['firstname'] . ' ' . $a['lastname']) ?></strong>
                        • <?= date('M d, Y \a\t g:i A', strtotime($a['date_posted'])) ?>
                    </small>
                </div>
            </div>
        <?php endwhile; ?>

        <?php if ($announcements->num_rows === 0): ?>
            <p class="text-center text-muted py-4">No announcements yet.</p>
        <?php endif; ?>
    </div>
</div>

</body>
</html>