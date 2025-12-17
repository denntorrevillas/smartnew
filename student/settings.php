<?php

include '../db.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id = intval($_SESSION['student_id']);
$alert = $error = $success = '';

// ================ FETCH STUDENT DATA ================
$student = $conn->query("SELECT s.*, b.batch_year FROM student s LEFT JOIN batch b ON s.batch_id = b.batch_id WHERE s.student_id = $student_id")->fetch_assoc();

// ================ PROFILE PICTURE ================
$profile_pic_url = "../uploads/profile/default.jpg"; // fallback
$possible_cols = ['profile_pic', 'profile_picture'];
$pic_filename = null;

foreach ($possible_cols as $col) {
    if (isset($student[$col]) && !empty(trim($student[$col]))) {
        $pic_filename = trim($student[$col]);
        break;
    }
}

if ($pic_filename && file_exists("../uploads/profile/" . $pic_filename)) {
    $profile_pic_url = "../uploads/profile/" . $pic_filename . "?v=" . time();
}

// ================ UPDATE PROFILE ================
if (isset($_POST['update_profile'])) {
    // Handle profile picture
    if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === 0) {
        $file = $_FILES['profile_pic'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];

        if (in_array($ext, $allowed) && $file['size'] <= 5 * 1024 * 1024) {
            $new_name = "student_{$student_id}.{$ext}";
            $upload_dir = "../uploads/profile/";
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

            if (move_uploaded_file($file['tmp_name'], $upload_dir . $new_name)) {
                $stmt = $conn->prepare("UPDATE student SET profile_picture = ? WHERE student_id = ?");
                $stmt->bind_param("si", $new_name, $student_id);
                $stmt->execute();
                $stmt->close();
                $profile_pic_url = $upload_dir . $new_name . "?v=" . time();
            }
        }
    }
    $newEmail = $_POST['email'];

$check = $conn->prepare("SELECT student_id FROM student WHERE email = ? AND student_id != ?");
$check->bind_param("si", $newEmail, $student_id);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    echo '
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({
            icon: "error",
            title: "Email Already Exists",
            text: "Please use another email address."
        }).then(function() {
            window.history.back();
        });
        </script>
    ';
    exit();
}

$check->close();

    // Update personal info
   $stmt = $conn->prepare("
    UPDATE student 
    SET 
        contact_number = ?, 
        birthdate = ?, 
        age = ?, 
        province = ?, 
        municipality = ?, 
        barangay = ?, 
        purok = ?, 
        gender = ?,
        email=?
    WHERE student_id = ?
");

$stmt->bind_param(
    "ssissssssi", 
    $_POST['contact_number'],    // s
    $_POST['birthdate'],         // s
    $_POST['age'],               // i
    $_POST['province'],          // s
    $_POST['municipality'],      // s
    $_POST['barangay'],          // s
    $_POST['purok'],             // s
    $_POST['gender'],            // s
     $_POST['email'],            // s
    $student_id                  // i
);

$stmt->execute();
$stmt->close();


    echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Profile Updated!",
                    
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
}

// ================ CHANGE PASSWORD (PURE POST) ================
if (isset($_POST['change_password'])) {
    $old_password = $_POST['old_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
        $error = "All password fields are required.";
          echo '<script>setTimeout(() => { window.location.href = ""; }, 5000);</script>';
    }
    elseif ($new_password !== $confirm_password) {
        $error = "New passwords do not match.";
          echo '<script>setTimeout(() => { window.location.href = ""; }, 5000);</script>';
    }
    elseif (!preg_match("/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/", $new_password)) {
        $error = "Password too weak!<br>Must contain:<br>• 8+ characters<br>• 1 uppercase<br>• 1 lowercase<br>• 1 number<br>• 1 special char (@$!%*?&)";
     echo '<script>setTimeout(() => { window.location.href = ""; });</script>';
      }
    else {
        // Verify old password
        $stmt = $conn->prepare("SELECT password FROM student WHERE student_id = ?");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if (!password_verify($old_password, $user['password'])) {
          
            echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Current Password Incorrect!",
                     
                      icon: "error"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
        } else {
            // Update password
            $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $update = $conn->prepare("UPDATE student SET password = ?, status = 'Ongoing' WHERE student_id = ?");
$update->bind_param("si", $new_hash, $student_id);
            if ($update->execute()) {
                echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Password Changed Successfully!",
                    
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
                      title: "Failed to Change Password!",                      icon: "error"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
            }
              
        }
    }
}

$stmt = $conn->prepare("
    SELECT status 
    FROM company_supervisor
    WHERE student_id = ?
    ORDER BY date_requested DESC
    LIMIT 1
");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$rs = $stmt->get_result();
$company = $rs->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Student Settings</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    .profile-img { width:160px; height:160px; object-fit:cover; border:1px solid #000; border-radius:50%; }
  </style>
</head>
<body class="bg-light">

<div>
  <h4 class="mb-0">Your Profile</h4>
  <hr class="mt-2">

  <div class="text-center mb-4">
    <img src="<?= $profile_pic_url ?>" class="shadow-sm profile-img" id="profilePreview" alt="Profile Picture">
  </div>

  <div class="text-center mb-4">
    <h3 class="mb-0">
        <?= htmlspecialchars($student['firstname'] ?? '') ?>
        <?= htmlspecialchars($student['lastname'] ?? '') ?>
        <?= htmlspecialchars($student['extension_name'] ?? '') ?>
    </h3>

    <?php
        // Student status
        $student_status = strtolower($student['status'] ?? 'pending');

        // Company Supervisor status
        $company_status = strtolower($company['status'] ?? 'pending');

        // Function to return badge class
        function statusBadge($s) {
            return match($s) {
                'pending'   => 'bg-warning text-dark',
                'ongoing'   => 'bg-primary',
                'completed' => 'bg-success',
                default     => 'bg-secondary'
            };
        }
    ?>

    <!-- Student Status Badge -->
    <small class="d-block mt-2">
        <span class="badge <?= statusBadge($student_status) ?>">
            OJT Status: <?= ucfirst($student_status) ?>
        </span>
    </small>

    <!-- Company Supervisor Status Badge -->
    <small class="d-block mt-1">
        <span class="badge <?= statusBadge($company_status) ?>">
            Assignment Status: <?= ucfirst($company_status) ?>
        </span>
    </small>
</div>


    <div class="text-end mt-2 mb-2">
      <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modaldSecurity">Security Settings</button>
      <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#modalIdProfile">Edit Profile</button>
    </div>

  <div class="row g-2">
    <h5>Personal Details</h5>
    <div class="col-md-3"><label class="form-label mb-0">Student ID</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['student_id']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Section</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['section']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Gender</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['gender']??'')?>"></div>
        <div class="col-md-3"><label class="form-label mb-0">Batch</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['batch_year']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Email</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['email']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Contact No.</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['contact_number']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Birthdate</label><input type="date" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['birthdate']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Age</label><input type="number" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['age']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Province</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['province']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Municipality</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['municipality']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Barangay</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['barangay']??'')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Purok/Sitio</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($student['purok']??'')?>"></div>

  
  </div>
</div>

<!-- Edit Profile Modal -->
<form method="post" enctype="multipart/form-data">
  <div class="modal fade" id="modalIdProfile" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header"><h5>Edit Profile</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-2">
          <div class="col-12 text-center mb-2">
            <img src="<?= $profile_pic_url ?>" class="rounded-circle border mb-2" style="width:120px;height:120px;object-fit:cover;" id="modalPicPreview">
            <br>
            <input type="file" name="profile_pic" class="form-control form-control-sm bg-light w-75 mx-auto" accept="image/*" onchange="previewImg(event)" required>
            <small class="text-muted">Max 5MB • JPG/PNG/GIF</small>
          </div>
          <div class="col-md-6"><label class="label form-label-sm mb-0">Contact Number</label><input name="contact_number" class="form-control form-control-sm bg-light" value="<?=htmlspecialchars($student['contact_number']??'')?>" required></div>
          <div class="col-md-6"><label class="label form-label-sm mb-0">Email</label><input name="email" class="form-control form-control-sm bg-light" value="<?=htmlspecialchars($student['email']??'')?>" required></div>
          <div class="col-md-4"><label class="label form-label-sm mb-0">Gender</label>
          <select name="gender" class="form-select form-select-sm" id="">
            <option value="Male">Male</option>
             <option value="Female">Female</option>
          </select>
          </div>
          <div class="col-md-4"><label class="label form-label-sm mb-0">Birthdate</label><input type="date" id="birthdate" name="birthdate" class="form-control form-control-sm bg-light" value="<?=htmlspecialchars($student['birthdate']??'')?>" required></div>
          <div class="col-md-4"><label class="label form-label-sm mb-0">Age</label><input type="number" id="age" name="age" class="form-control form-control-sm bg-light" value="<?=htmlspecialchars($student['age']??'')?>" readonly required></div>
          <div class="col-md-3"><label class="label form-label-sm mb-0">Province</label><select id="prov1" name="province" class="form-select form-select-sm" required><option><?=htmlspecialchars($student['province']??'')?></option></select></div>
          <div class="col-md-3"><label class="label form-label-sm mb-0">Municipality</label><select id="mun1" name="municipality" class="form-select form-select-sm" required><option><?=htmlspecialchars($student['municipality']??'')?></option></select></div>
          <div class="col-md-3"><label class="label form-label-sm mb-0">Barangay</label><select id="brgy1" name="barangay" class="form-select form-select-sm" required><option><?=htmlspecialchars($student['barangay']??'')?></option></select></div>
          <div class="col-md-3"><label class="label form-label-sm mb-0">Purok/Sitio</label><input name="purok" class="form-control form-control-sm bg-light" value="<?=htmlspecialchars($student['purok']??'')?>" required></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
          <button type="submit" name="update_profile" class="btn btn-primary btn-sm">Save Changes</button>
        </div>
      </div>
    </div>
  </div>
</form>

<!-- Change Password Modal -->
<div class="modal fade" id="modaldSecurity" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog modal-dialog-centered modal-md">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Change Password</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <div class="mb-2">
            <label class="form-label form-label-sm mb-0">Current Password</label>
            <input type="text" name="old_password" class="form-control form-control-sm bg-light" required>
          </div>
          <div class="mb-2">
            <label class="form-label form-label-sm mb-0">New Password</label>
            <input type="text" name="new_password" class="form-control form-control-sm bg-light" required>
          </div>
          <div class="mb-2">
            <label class="form-label form-label-sm mb-0">Confirm New Password</label>
            <input type="text" name="confirm_password" class="form-control form-control-sm bg-light" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
          <button type="submit" name="change_password" class="btn btn-primary btn-sm">Update Password</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// Image preview
function previewImg(e) {
  if (e.target.files[0]) {
    const url = URL.createObjectURL(e.target.files[0]);
    document.getElementById('profilePreview').src = url;
    document.getElementById('modalPicPreview').src = url;
  }
}

// PSGC & Age Calculator (unchanged)
function loadProvinces(id) {
  fetch('https://psgc.gitlab.io/api/provinces/')
    .then(r=>r.json())
    .then(data => {
    const sel = document.getElementById(id);
    sel.innerHTML = '<option>Select Province</option>';

    // Sort alphabetically by p.name
    data.sort((a, b) => a.name.localeCompare(b.name));

    data.forEach(p => {
        const opt = new Option(p.name, p.name);
        opt.dataset.code = p.code;
        sel.appendChild(opt);
    });
});
}
loadProvinces('prov1');

['1'].forEach(n=>{
  const p = document.getElementById('prov'+n);
  const m = document.getElementById('mun'+n);
  const b = document.getElementById('brgy'+n);
  p?.addEventListener('change',()=>{ 
    const code = p.selectedOptions[0]?.dataset.code||''; 
    m.innerHTML='<option>Select Municipality</option>'; 
    b.innerHTML='<option>Select Barangay</option>'; 
    if(code) fetch(`https://psgc.gitlab.io/api/provinces/${code}/cities-municipalities/`).then(r=>r.json()).then(d=>d.forEach(x=>{const o=new Option(x.name,x.name);o.dataset.code=x.code;m.appendChild(o)})); 
  });
  m?.addEventListener('change',()=>{ 
    const code = m.selectedOptions[0]?.dataset.code||''; 
    b.innerHTML='<option>Select Barangay</option>'; 
    if(code) fetch(`https://psgc.gitlab.io/api/cities-municipalities/${code}/barangays/`).then(r=>r.json()).then(d=>d.forEach(x=>b.add(new Option(x.name,x.name)))); 
  });
});

document.getElementById('birthdate')?.addEventListener('change', function(){
  const bd = new Date(this.value);
  if(isNaN(bd)) return;
  const today = new Date();
  let age = today.getFullYear() - bd.getFullYear();
  const m = today.getMonth() - bd.getMonth();
  if (m < 0 || (m === 0 && today.getDate() < bd.getDate())) age--;
  document.getElementById('age').value = age >= 0 ? age : '';
});

// SweetAlert Feedback
<?php if ($success): ?>
Swal.fire({
  icon: 'success',
  title: 'Success!',
  html: '<?= $success ?>',
  timer: 5000,
  showConfirmButton: false
}).then(() => {
  if ('<?= $success ?>' === 'Password changed successfully!') {
    bootstrap.Modal.getInstance(document.getElementById('modaldSecurity'))?.hide();
  }
  
});

<?php endif; ?>

<?php if ($error): ?>
Swal.fire({
  icon: 'error',
  title: 'Error',
  html: '<?= addslashes(nl2br($error)) ?>'
});
<?php endif; ?>

</script>

</body>
</html>