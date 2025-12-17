<?php

include '../db.php';

if (!isset($_SESSION['supervisor_id'])) {
    header('Location: login.php');
    exit();
}

$supervisor_id = $_SESSION['supervisor_id'];

// Fetch current supervisor data
$supervisorQ = $conn->query("SELECT * FROM supervisor WHERE supervisor_id = '$supervisor_id'");
$supervisor = $supervisorQ->fetch_assoc();

// Strong Password Validation
function isStrongPassword($password) {
    return strlen($password) >= 8 &&
           preg_match("/[A-Z]/", $password) &&
           preg_match("/[a-z]/", $password) &&
           preg_match("/[0-9]/", $password) &&
           preg_match("/[^A-Za-z0-9]/", $password);
}

// Handle Profile Update
if (isset($_POST['update_profile'])) {
    $position       = $conn->real_escape_string($_POST['position']);
    $department     = $conn->real_escape_string($_POST['department']);
    $email          = $conn->real_escape_string($_POST['email']);
    $contact_number = $conn->real_escape_string($_POST['contact_number']);
    $new_password   = $_POST['password'] ?? '';

    // === Profile Picture Upload ===
    $profile_picture = $supervisor['profile_picture'];
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['profile_picture']['tmp_name'];
        $fileName    = $_FILES['profile_picture']['name'];
        $fileExt     = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowed     = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        if (in_array($fileExt, $allowed) && getimagesize($fileTmpPath)) {
            $newFileName = 'supervisor_' . $supervisor_id . '.' . $fileExt;
            $uploadPath  = '../uploads/profile/' . $newFileName;

            if (move_uploaded_file($fileTmpPath, $uploadPath)) {
                // Delete old photo
                if ($profile_picture && $profile_picture !== 'default.png' && file_exists('../uploads/profile/' . $profile_picture)) {
                    unlink('../uploads/profile/' . $profile_picture);
                }
                $profile_picture = $newFileName;
            }
        }
    }

    // === Password Update ===
    $passwordHash = $supervisor['password'];
    if (!empty($new_password)) {
        if (!isStrongPassword($new_password)) {
            echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({title:"Weak Password!", text:"Must be 8+ chars with uppercase, lowercase, number & special char.", icon:"error"});
                  </script>';
                 
          
        }
        $passwordHash = password_hash($new_password, PASSWORD_DEFAULT);
    }

    // === Update Database ===
    $stmt = $conn->prepare("UPDATE supervisor SET profile_picture=?, position=?, department=?, email=?, contact_number=?, password=? WHERE supervisor_id=?");
    $stmt->bind_param("ssssssi", $profile_picture, $position, $department, $email, $contact_number, $passwordHash, $supervisor_id);

    if ($stmt->execute()) {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>
              Swal.fire({title:"Success!", text:"Profile updated successfully.", icon:"success", timer:2000, showConfirmButton:false})
              .then(() => history.back());
              </script>';
    } else {
        echo '<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
              <script>Swal.fire({title:"Error", text:"Update failed.", icon:"error"});</script>';
    }
    $stmt->close();
    exit();
}


// Refresh data after update
$supervisor = $conn->query("SELECT * FROM supervisor WHERE supervisor_id = '$supervisor_id'")->fetch_assoc();

// Safe Profile Photo Path
$default_photo = '../uploads/profile/default.png';
$photo_path = $default_photo;
if (!empty($supervisor['profile_picture'])) {
    $file = '../uploads/profile/' . basename($supervisor['profile_picture']);
    if (file_exists($file)) $photo_path = $file;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supervisor Account Settings</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="bg-white">



            <h4 > Account Settings</h4>
            <hr>

            <!-- Profile Picture (Large) -->
            <div class="d-flex justify-content-center mb-4">
                <img src="<?= htmlspecialchars($photo_path) ?>" 
                     alt="Profile" 
                     class="shadow-lg rounded-circle border border-5 border-white"
                     style="width:220px; height:220px; object-fit:cover;"
                     onerror="this.src='<?= $default_photo ?>';">
            </div>

            <div class="text-end mb-3">
                <button class="btn btn-warning btn-sm shadow" data-bs-toggle="modal" data-bs-target="#editProfileModal">
                    <i class="fas fa-edit"></i> Edit Profile
                </button>
            </div>

            <!-- Display Info -->
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label text-muted small">First Name</label><input type="text" class="form-control" value="<?= htmlspecialchars($supervisor['firstName'] ?? '') ?>" disabled></div>
                <div class="col-md-4"><label class="form-label text-muted small">Last Name</label><input type="text" class="form-control" value="<?= htmlspecialchars($supervisor['lastName'] ?? '') ?>" disabled></div>
                <div class="col-md-4"><label class="form-label text-muted small">Middle Name</label><input type="text" class="form-control" value="<?= htmlspecialchars($supervisor['middleName'] ?? '') ?>" disabled></div>
                <div class="col-md-6"><label class="form-label text-muted small">Email</label><input type="email" class="form-control" value="<?= htmlspecialchars($supervisor['email'] ?? '') ?>" disabled></div>
                <div class="col-md-6"><label class="form-label text-muted small">Contact</label><input type="text" class="form-control" value="<?= htmlspecialchars($supervisor['contact_number'] ?? '') ?>" disabled></div>
                <div class="col-md-6"><label class="form-label text-muted small">Position</label><input type="text" class="form-control" value="<?= htmlspecialchars($supervisor['position'] ?? '') ?>" disabled></div>
                <div class="col-md-6"><label class="form-label text-muted small">Department</label><input type="text" class="form-control" value="<?= htmlspecialchars($supervisor['department'] ?? '') ?>" disabled></div>
            </div>
        </div>
    </div>
</div>

<!-- Edit Profile Modal -->
<div class="modal fade" id="editProfileModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="" method="post" enctype="multipart/form-data" class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-user-edit"></i> Edit Profile</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                <!-- Profile Picture with Live Preview -->
                <div class="d-flex flex-column align-items-center mb-4">
                    <div class="position-relative">
                        <img id="previewImg" src="<?= htmlspecialchars($photo_path) ?>" class="rounded-circle shadow" style="width:150px; height:150px; object-fit:cover;">
                        <label for="profile_picture" class="position-absolute bottom-0 end-0 bg-primary text-white rounded-circle p-3 shadow-lg" style="cursor:pointer;">
                            <i class="fas fa-camera"></i>
                        </label>
                    </div>
                    <input type="file" name="profile_picture" id="profile_picture" class="d-none" accept="image/*">
                    <small class="text-muted mt-2">Click camera to change photo</small>
                </div>

                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Position</label><input type="text" name="position" class="form-control" value="<?= htmlspecialchars($supervisor['position'] ?? '') ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Department</label><input type="text" name="department" class="form-control" value="<?= htmlspecialchars($supervisor['department'] ?? '') ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= htmlspecialchars($supervisor['email'] ?? '') ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Contact No.</label><input type="text" name="contact_number" class="form-control" value="<?= htmlspecialchars($supervisor['contact_number'] ?? '') ?>" required></div>
                    <div class="col-12"><label class="form-label">New Password (leave blank to keep current)</label>
                        <input type="password" name="password" class="form-control" placeholder="Enter new password">
                        <small class="text-muted">Min 8 chars: A-Z, a-z, 0-9, !@#$%</small>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="update_profile" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
  

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Live Preview
document.getElementById('profile_picture').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        if (!file.type.startsWith('image/')) return alert('Please select an image');
        if (file.size > 5*1024*1024) return alert('Image too large (max 5MB)');

        const reader = new FileReader();
        reader.onload = e => document.getElementById('previewImg').src = e.target.result;
        reader.readAsDataURL(file);
    }
});
</script>
</body>
</html>