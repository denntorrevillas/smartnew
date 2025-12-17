<?php
include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

use PHPMailer\PHPMailer\PHPMailer;
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

function sendWelcomeEmail($email, $name, $faculty_id, $password) {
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
        $mail->addAddress($email);
        $mail->isHTML(true);
        $mail->Subject = "Welcome to SmartDocumentor – Your Account is Ready!";

        $mail->Body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>
            <h2 style='color: #820000;'>Welcome, $name!</h2>
            <p>Your faculty account has been successfully created.</p>
            <hr>
            <p><strong>Email Address</strong> <code>$email</code></p>
            <p><strong>Temporary Password:</strong> <code>$password</code></p>
            <p style='margin: 20px 0;'>
                <a href='https://smartdocumentor.site/chairman/login.php' 
                   style='background: #820000; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px;'>
                  Chairman Login 
                </a>

                 <a href='https://smartdocumentor.site/staff/login.php' 
                   style='background: #820000; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px;'>
                  Staff Login 
                </a>
            </p>
            <p><strong>Important:</strong> Change your password immediately after logging in.</p>
            <hr>
            <small style='color: #777;'>© " . date('Y') . " SmartDocumentor – CTU Daanbantayan Campus</small>
        </div>";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Welcome email failed: " . $mail->ErrorInfo);
        return false;
    }
}

// ================= ADD FACULTY =================
if (isset($_POST['save_faculty'])) {
    $faculty_id   = trim($_POST['faculty_id']);
    $firstname    = trim($_POST['firstname']);
    $middlename   = trim($_POST['middlename'] ?? '');
    $lastname     = trim($_POST['lastname']);
    $email        = trim($_POST['email']);
    $contact      = trim($_POST['contact_number'] ?? '');
    $role         = $_POST['role'];
    $raw_password = trim($_POST['password']);

    // Generate password if empty
    if (empty($raw_password)) {
        $raw_password = substr(str_shuffle("123456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ"), 0, 10);
    }

    $hashed_password = password_hash($raw_password, PASSWORD_DEFAULT);

    // Handle profile picture
    $profile_pic = 'default.png';
    if (!empty($_FILES['profile_picture']['name'])) {
        $ext = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
        $profile_pic = time() . "_" . rand(1000,9999) . "." . $ext;
        $upload_path = "../uploads/" . $profile_pic;

        if (!move_uploaded_file($_FILES['profile_picture']['tmp_name'], $upload_path)) {
            $profile_pic = 'default.png';
        }
    }

    // Use prepared statement
    $stmt = $conn->prepare("INSERT INTO faculty 
        (faculty_id, firstname, middlename, lastname, email, contact_number, password, role, profile_picture, status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')");

    $stmt->bind_param("sssssssss", $faculty_id, $firstname, $middlename, $lastname, $email, $contact, $hashed_password, $role, $profile_pic);

    if ($stmt->execute()) {
        $name = "$firstname $lastname";
        $emailSent = sendWelcomeEmail($email, $name, $faculty_id, $raw_password);

        echo "<script>
            Swal.fire({
                icon: 'success',
                title: 'Faculty Added!',
                text: 'Account created successfully." . ($emailSent ? " Welcome email sent!" : " Email failed to send.") . "',
                timer: 3000,
                showConfirmButton: false
            });
            window.location.href = '';
        </script>";
    } else {
        echo "<script>
            Swal.fire('Error!', 'Failed to add faculty. " . ($conn->error) . "', 'error');
        </script>";
    }
    $stmt->close();
}

// ================= UPDATE FACULTY =================
if (isset($_POST['update_faculty'])) {
    $id      = $_POST['faculty_id'];
    $email   = trim($_POST['email']);
    $contact = trim($_POST['contact_number'] ?? '');
    $status  = $_POST['status'];
    $new_pass = trim($_POST['password'] ?? '');

    $sql = "UPDATE faculty SET email=?, contact_number=?, status=?";
    $params = [$email, $contact, $status];
    $types = "sss";

    if (!empty($new_pass)) {
        $hash = password_hash($new_pass, PASSWORD_DEFAULT);
        $sql .= ", password=?";
        $params[] = $hash;
        $types .= "s";
    }

    if (!empty($_FILES['profile_picture']['name'])) {
        $ext = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
        $new_pic = time() . "_" . rand(1000,9999) . "." . $ext;
        $path = "../uploads/" . $new_pic;
        if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $path)) {
            $sql .= ", profile_picture=?";
            $params[] = $new_pic;
            $types .= "s";
        }
    }

    $sql .= " WHERE faculty_id=?";
    $params[] = $id;
    $types .= "s";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);

    if ($stmt->execute()) {
          echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Faculty Updated",
                   
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
    } else {
          echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Update Failed",
                     
                      icon: "error"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
    }
    
}

// Fetch all faculty
$res = $conn->query(query: "SELECT * FROM faculty ORDER BY lastname ASC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Faculty Management</title>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
</head>
<body class="bg-light">

<div >
    <h4>Faculty Accounts</h4>
    <hr>

    <div class="text-end">
        <button class="btn btn-danger btn-sm mb-3" data-bs-toggle="modal" data-bs-target="#addModal">
        Add Faculty
    </button>
    </div>
    
    <div class="overflow-auto">
            <table class="table small text-nowrap fw-semibold align-middle table-bordered table-sm">
        <thead style="background:#820000;color:white;">
            <tr>
                
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
    <?php if ($res && $res->num_rows > 0): ?>
        <?php while ($r = $res->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($r['firstname'] . ' ' . $r['lastname'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($r['email'], ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                    <span class="badge bg-<?= $r['role'] === 'Chairman' ? 'danger' : ($r['role'] === 'Coordinator' ? 'primary' : 'info') ?>">
                        <?= htmlspecialchars($r['role'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </td>
                <td>
                    <span class="badge bg-<?= $r['status'] === 'Active' ? 'success' : 'secondary' ?>">
                        <?= htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </td>
                <td class="text-center">
                    <button class="btn btn-sm btn-primary editBtn p-1"
                            data-id="<?= htmlspecialchars($r['faculty_id'], ENT_QUOTES, 'UTF-8') ?>"
                            data-email="<?= htmlspecialchars($r['email'], ENT_QUOTES, 'UTF-8') ?>"
                            data-contact="<?= htmlspecialchars($r['contact_number'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            data-status="<?= htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8') ?>">
                        <i class="fas fa-edit"></i> 
                    </button>
                </td>
            </tr>
        <?php endwhile; ?>
    <?php else: ?>
        <tr>
            <td colspan="5" class="text-center text-muted py-4">
                <i class="fas fa-users-slash"></i> No faculty members found
            </td>
        </tr>
    <?php endif; ?>
</tbody>
    </table>

    </div>

</div>

<!-- Add Modal -->
<div class="modal fade modal-dialog-centred" id="addModal">
    <div class="modal-dialog">
        <form method="POST" enctype="multipart/form-data">
            <div class="modal-content">
                <div class="modal-header">
                    <h5>Add Faculty</h5>
                    <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="number" name="faculty_id" placeholder="Faculty ID" class="form-control form-control-sm mb-2" required>
                    <input type="text" name="firstname" placeholder="Firstname" class="form-control form-control-sm mb-2" required>
                    <input type="text" name="middlename" placeholder="Middlename" class="form-control form-control-sm mb-2">
                    <input type="text" name="lastname" placeholder="Lastname" class="form-control form-control-sm mb-2" required>
                    <input type="email" name="email" placeholder="Email" class="form-control form-control-sm mb-2" required>
                    <input type="text" name="contact_number" placeholder="Contact" class="form-control form-control-sm mb-2">
                    <select name="role" class="form-select form-select-sm mb-2">
                        <option value="Staff">Staff</option>
                        <option value="Chairman">Chairman</option>
                    </select>
                    <input type="file" name="profile_picture" class="form-control form-control-sm mb-2">
                    <input type="text" name="password" placeholder="Password (leave blank = auto)" class="form-control form-control-sm">
                </div>
                <div class="modal-footer">
                    <button type="submit" name="save_faculty" class="btn btn-sm btn-danger">Save & Send Email</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal (Simple Fields Only) -->
<div class="modal fade" id="editModal">
    <div class="modal-dialog">
        <form method="POST" enctype="multipart/form-data">
            <div class="modal-content">
                <div class="modal-header">
                    <h5>Edit Faculty</h5>
                    <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="faculty_id" id="eid">
                    <input type="email" name="email" id="eemail" class="form-control form-control-sm mb-2" required>
                    <input type="text" name="contact_number" id="econtact" class="form-control form-control-sm mb-2" placeholder="Contact Number" required>
                    <select name="status" id="estatus" class="form-select form-select-sm mb-2">
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                    <input type="text" name="password" placeholder="New Password (optional)" class="form-control form-control-sm mb-2">
                    <input type="file" name="profile_picture" class="form-control form-control-sm mb-2">
                </div>
                <div class="modal-footer">
                    <button type="submit" name="update_faculty" class="btn btn-sm btn-danger">Update</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Edit button
document.querySelectorAll('.editBtn').forEach(btn => {
    btn.onclick = function() {
        document.getElementById('eid').value = this.dataset.id;
        document.getElementById('eemail').value = this.dataset.email;
        document.getElementById('econtact').value = this.dataset.contact;
        document.getElementById('estatus').value = this.dataset.status;
        new bootstrap.Modal(document.getElementById('editModal')).show();
    }
});
</script>
</body>
</html>