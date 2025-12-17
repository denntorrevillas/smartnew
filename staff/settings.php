<?php
include '../db.php';

if (!isset($_SESSION['faculty_id'])) {
    header("Location: login.php");
    exit();
}

$faculty_id = $_SESSION['faculty_id'];

// Fetch current faculty data
$stmt = $conn->prepare("SELECT * FROM faculty WHERE faculty_id = ?");
$stmt->bind_param("i", $faculty_id);
$stmt->execute();
$faculty = $stmt->get_result()->fetch_assoc();
$stmt->close();

// ==================== HANDLE UPDATE (ONLY EMAIL, CONTACT, PHOTO, PASSWORD) ====================
if (isset($_POST['update_profile'])) {

    $email       = trim($_POST['email']);
    $contact     = trim($_POST['contact_number']);
    $password    = $_POST['password'] ?? '';
    $profile_pic = $faculty['profile_picture'];

// === Strong Password Check ===
if (!empty($password)) {
    if (strlen($password) < 8) $msg = "Password must be at least 8 characters.";
    elseif (!preg_match("/[A-Z]/", $password)) $msg = "Include at least one uppercase letter.";
    elseif (!preg_match("/[a-z]/", $password)) $msg = "Include at least one lowercase letter.";
    elseif (!preg_match("/[0-9]/", $password)) $msg = "Include at least one number.";
    elseif (!preg_match("/[^A-Za-z0-9]/", $password)) $msg = "Include one special character (!@#$%^&*).";

    if (isset($msg)) {
        echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
              <script>
              Swal.fire({
                  icon: 'warning',
                  title: 'Weak Password',
                  html: '<strong>$msg</strong>',
                  confirmButtonText: 'OK'
              }).then(() => history.back());
              </script>";
        exit();
    }
    $new_password = password_hash($password, PASSWORD_DEFAULT);
} else {
    $new_password = $faculty['password'];
}

// === Profile Picture Upload ===
if (!empty($_FILES['profile_picture']['name'])) {
    $file     = $_FILES['profile_picture'];
    $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed  = ['jpg','jpeg','png','gif'];

    if (!in_array($ext, $allowed)) {
        echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
              <script>Swal.fire('Invalid File','Only JPG, PNG, GIF allowed.','error').then(()=>history.back());</script>";
        exit();
    }
    if ($file['size'] > 5*1024*1024) {
        echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
              <script>Swal.fire('Too Large','Max 5MB allowed.','error').then(()=>history.back());</script>";
        exit();
    }

    $new_name = "faculty_{$faculty_id}_".time().".{$ext}";
    $path = "../uploads/profile/{$new_name}";

    if (move_uploaded_file($file['tmp_name'], $path)) {
        if ($profile_pic && $profile_pic !== 'default.png' && file_exists("../uploads/profile/{$profile_pic}")) {
            unlink("../uploads/profile/{$profile_pic}");
        }
        $profile_pic = $new_name;
    }
}

// === UPDATE ONLY ALLOWED FIELDS ===
$stmt = $conn->prepare("UPDATE faculty SET 
    email = ?, contact_number = ?, password = ?, profile_picture = ? 
    WHERE faculty_id = ?");

$stmt->bind_param("ssssi", $email, $contact, $new_password, $profile_pic, $faculty_id);

if ($stmt->execute()) {
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
          <script>
          Swal.fire({
              icon: 'success',
              title: 'Updated!',
              text: 'Your profile has been updated successfully.',
              timer: 1800,
              showConfirmButton: false
          }).then(() => history.back());
          </script>";
} else {
    echo "<script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
          <script>Swal.fire('Error','Failed to update profile.','error');</script>";
}
$stmt->close();
exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Settings</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { background: #f8f9fa; font-family: system-ui, sans-serif; }
        .profile-img { width: 150px; height: 150px; object-fit: cover;
            border: 6px solid white; box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        .info-box { background: #f1f3f5; border-radius: 12px; padding: 16px; }
    </style>
</head>
<body>

<div class="container py-5">
    <div class="text-center mb-5">
        <img src="../uploads/profile/<?= htmlspecialchars($faculty['profile_picture'] ?? 'default.png') ?>" 
             class="rounded-circle shadow" alt="Profile" id="mainPreview"
             style="width:140px; height:140px; object-fit:cover;">
        <h4 class="mt-3"><?= htmlspecialchars($faculty['firstname'].' '.$faculty['lastname']) ?></h4>
        <p class="text-muted">Faculty ID: <?= $faculty['faculty_id'] ?></p>
    </div>

    <div class="row g-2 justify-content-center">
        
            <div class="info-box mb-2"><small class="text-muted">First Name</small><p class="mb-0"><?= htmlspecialchars($faculty['firstname']) ?></p></div>
            <div class="info-box mb-2"><small class="text-muted">Middle Name</small><p class="mb-0"><?= htmlspecialchars($faculty['middlename'] ?? '—') ?></p></div>
            <div class="info-box mb-2"><small class="text-muted">Last Name</small><p class="mb-0"><?= htmlspecialchars($faculty['lastname']) ?></p></div>
            <div class="info-box mb-2"><small class="text-muted">Email</small><p class="mb-0"><?= htmlspecialchars($faculty['email']) ?></p></div>
            <div class="info-box mb-4"><small class="text-muted">Contact Number</small><p class="mb-0"><?= htmlspecialchars($faculty['contact_number'] ?: 'Not set') ?></p></div>

            <div class="text-end">
                <button class="btn btn-danger btn-sm px-5 shadow-sm" data-bs-toggle="modal" data-bs-target="#editModal">
                    Edit Profile
                </button>
            </div>
        
    </div>
</div>

<!-- Edit Modal - ONLY editable fields -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="POST" enctype="multipart/form-data" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Update Profile</h5>
                <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">

                <!-- Profile Picture -->
                <div class="text-center mb-4">
                    <img src="../uploads/profile/<?= htmlspecialchars($faculty['profile_picture'] ?? 'default.png') ?>" 
                         class="rounded-circle shadow" width="120" height="120" id="modalPreview">
                    <div class="mt-3">
                        <input type="file" name="profile_picture" class="form-control form-control-sm bg-light" accept="image/*"
                               onchange="previewImage(event, 'modalPreview')">
                        <small class="text-muted">JPG, PNG, GIF • Max 5MB</small>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-12">
                        <label>Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control form-control-sm bg-light" value="<?= htmlspecialchars($faculty['email']) ?>" required>
                    </div>
                    <div class="col-12">
                        <label>Contact Number</label>
                        <input type="text" name="contact_number" class="form-control form-control-sm bg-light" value="<?= htmlspecialchars($faculty['contact_number'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label>New Password <small class="text-muted">(leave blank to keep current)</small></label>
                        <div class="input-group">
                            <input type="password" name="password" id="passField" class="form-control form-control-sm bg-light" placeholder="Enter new password">
                          
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="showPass" onchange="togglePass()">
                            <label class="form-check-label small text-muted" for="showPass">Show password</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="update_profile" class="btn btn-sm btn-danger px-5">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function previewImage(e, id) {
    if (e.target.files[0]) {
        document.getElementById(id).src = URL.createObjectURL(e.target.files[0]);
    }
}

function togglePass() {
    const field = document.getElementById('passField');
    const icon  = document.getElementById('eyeIcon');
    const check = document.getElementById('showPass');
    if (check.checked) {
        field.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        field.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}
</script>
</body>
</html>

<?php $conn->close(); ?>