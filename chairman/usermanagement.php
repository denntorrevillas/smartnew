<?php

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}
include '../db.php';
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$msg = $err = '';

// === ADD NEW STUDENT (No Contact Number) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {

    $student_id     = trim($_POST['student_id']);
    $firstname      = trim($_POST['firstname']);
    $middlename     = trim($_POST['middlename'] ?? '');
    $lastname       = trim($_POST['lastname']);
    $extension_name = $_POST['extension_name'] ?? '';
    $section        = trim($_POST['section']);
    $email          = trim(strtolower($_POST['email']));

    // Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = "Invalid email format.";
    } 
    // Check duplicate email
    elseif ($conn->query("SELECT 1 FROM student WHERE email = '$email'")->num_rows > 0) {
        $err = "Email already registered.";
       
    } 
    // Check duplicate student ID
    elseif ($conn->query("SELECT 1 FROM student WHERE student_id = '$student_id'")->num_rows > 0) {
        $err = "Student ID already exists.";
    } 
    else {

        // Get active batch
        $batch = $conn->query("SELECT batch_id FROM batch WHERE status = 'Ongoing' LIMIT 1")->fetch_assoc();

        if (!$batch) {
            $err = "No active batch found.";
        } else {

            // Generate temporary password
            $tempPass = strtolower($lastname) . date('Y');
            $hash = password_hash($tempPass, PASSWORD_DEFAULT);

            // Insert into student table
            $stmt = $conn->prepare("
                INSERT INTO student 
                (student_id, firstname, middlename, lastname, extension_name, section, email, password, batch_id, status, profile_picture) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', 'default.png')
            ");

            $stmt->bind_param(
                "ssssssssi", 
                $student_id, 
                $firstname, 
                $middlename, 
                $lastname, 
                $extension_name, 
                $section, 
                $email, 
                $hash, 
                $batch['batch_id']
            );

            if ($stmt->execute()) {

                // Insert also into company_supervisor table
                $stmt2 = $conn->prepare("
                    INSERT INTO company_supervisor (student_id) VALUES (?)
                ");
                $stmt2->bind_param("s", $student_id);
                $stmt2->execute();
                $stmt2->close();

                // Send email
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
                    $mail->Subject = "Your OJT Account is Ready!";
                    $mail->Body = "
<div style='font-family: Arial, sans-serif; color:#333; line-height:1.5; max-width:600px; margin:auto; border:1px solid #ddd; border-radius:8px; overflow:hidden;'>
    <!-- Header -->
    <div style='background-color:#820000; color:#fff; padding:20px; text-align:center;'>
        <h1 style='margin:0; font-size:24px;'>Welcome to SmartDocumentor, $firstname!</h1>
    </div>

    <!-- Body -->
    <div style='padding:20px;'>
        <p>Dear <strong>$firstname $lastname</strong>,</p>
        <p>Your OJT account has been created successfully. Below are your login details:</p>

        <table style='width:100%; border-collapse:collapse; margin:15px 0;'>
            <tr>
                <td style='padding:8px; border:1px solid #ddd; background:#f9f9f9; font-weight:bold;'>Student ID:</td>
                <td style='padding:8px; border:1px solid #ddd;'><code>$student_id</code></td>
            </tr>
            <tr>
                <td style='padding:8px; border:1px solid #ddd; background:#f9f9f9; font-weight:bold;'>Temporary Password:</td>
                <td style='padding:8px; border:1px solid #ddd;'><code>$tempPass</code></td>
            </tr>
        </table>

        <p style='text-align:center; margin:20px 0;'>
            <a href='https://smartdocumentor.site/student/login.php' style='background-color:#820000; color:#ffffff; text-decoration:none; padding:12px 20px; border-radius:5px; display:inline-block; font-weight:bold;'>Login Here</a>
        </p>

        <p style='color:#820000; font-weight:bold;'>
            <strong>Important:</strong> Please update your account details and change your password immediately after logging in to secure your account.
        </p>

        <p>Thank you,<br>SmartDocumentor Team</p>
    </div>

    <!-- Footer -->
    <div style='background:#f1f1f1; color:#555; text-align:center; padding:10px; font-size:12px;'>
        &copy; ".date('Y')." SmartDocumentor. All rights reserved.
    </div>
</div>
";

                    $mail->send();

                    echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Student Account Created",
                      text: "Email sent",
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 

                
                } catch (Exception $e) {
                    echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Adding failed.",
                     
                      icon: "error"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 

                }

            } else {
                $err = "Failed to add student.";
            }

            $stmt->close();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_csv'])) {

    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== 0) {
        echo "CSV upload failed.";
        exit;
    }

    $fileTmp = $_FILES['csv_file']['tmp_name'];

    if (($handle = fopen($fileTmp, "r")) !== FALSE) {
        fgetcsv($handle); // Skip header

        $inserted = 0;
        $skipped  = 0;
        $emails_to_send = []; // Queue emails

        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {

            $student_id     = trim($data[0]);
            $firstName      = trim($data[1]);
            $middleName     = trim($data[2]);
            $lastName       = trim($data[3]);
            $extension_name = trim($data[4]);
            $email          = strtolower(trim($data[5]));
            $section        = trim($data[6]);

            // Skip empty required fields
            if ($student_id === "" || $firstName === "" || $lastName === "" || $email === "") {
                $skipped++;
                continue;
            }

            // Validate email
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped++;
                continue;
            }

            // Skip duplicates
            $stmtCheck = $conn->prepare("SELECT 1 FROM student WHERE student_id=? OR email=? LIMIT 1");
            $stmtCheck->bind_param("ss", $student_id, $email);
            $stmtCheck->execute();
            $stmtCheck->store_result();
            if ($stmtCheck->num_rows > 0) {
                $stmtCheck->close();
                $skipped++;
                continue;
            }
            $stmtCheck->close();

            // Get active batch
            $batch = $conn->query("SELECT batch_id FROM batch WHERE status='Ongoing' LIMIT 1")->fetch_assoc();
            if (!$batch) {
                $skipped++;
                continue;
            }

            // Generate temporary password
            $tempPass = strtolower($lastName) . date('Y');
            $hash = password_hash($tempPass, PASSWORD_DEFAULT);

            // Insert student
            $stmt = $conn->prepare("
                INSERT INTO student 
                (student_id, firstName, middleName, lastName, extension_name, section, email, password, batch_id, status, profile_picture) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', 'default.png')
            ");
            $stmt->bind_param(
                "ssssssssi",
                $student_id,
                $firstName,
                $middleName,
                $lastName,
                $extension_name,
                $section,
                $email,
                $hash,
                $batch['batch_id']
            );

            if ($stmt->execute()) {
                $inserted++;

                // Insert company_supervisor
                $stmt2 = $conn->prepare("INSERT INTO company_supervisor (student_id) VALUES (?)");
                $stmt2->bind_param("s", $student_id);
                $stmt2->execute();
                $stmt2->close();

                // Queue email
                $emails_to_send[] = [
                    'firstName' => $firstName,
                    'lastName'  => $lastName,
                    'student_id'=> $student_id,
                    'email'     => $email,
                    'tempPass'  => $tempPass
                ];
            } else {
                $skipped++;
            }

            $stmt->close();
        }

        fclose($handle);

        // Send all queued emails
        foreach ($emails_to_send as $e) {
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
                $mail->addAddress($e['email']);

                $mail->isHTML(true);
                $mail->Subject = "Your OJT Account is Ready!";
                $mail->Body = "
<div style='font-family: Arial, sans-serif; color:#333; line-height:1.5; max-width:600px; margin:auto; border:1px solid #ddd; border-radius:8px; overflow:hidden;'>
    <div style='background-color:#820000; color:#fff; padding:20px; text-align:center;'>
        <h1 style='margin:0; font-size:24px;'>Welcome to SmartDocumentor, {$e['firstName']}!</h1>
    </div>
    <div style='padding:20px;'>
        <p>Dear <strong>{$e['firstName']} {$e['lastName']}</strong>,</p>
        <p>Your OJT account has been created successfully. Login details:</p>
        <table style='width:100%; border-collapse:collapse; margin:15px 0;'>
            <tr>
                <td style='padding:8px; border:1px solid #ddd; background:#f9f9f9; font-weight:bold;'>Student ID:</td>
                <td style='padding:8px; border:1px solid #ddd;'><code>{$e['student_id']}</code></td>
            </tr>
            <tr>
                <td style='padding:8px; border:1px solid #ddd; background:#f9f9f9; font-weight:bold;'>Temporary Password:</td>
                <td style='padding:8px; border:1px solid #ddd;'><code>{$e['tempPass']}</code></td>
            </tr>
        </table>
        <p style='text-align:center; margin:20px 0;'>
            <a href='https://smartdocumentor.site/student/login.php' style='background-color:#820000; color:#fff; text-decoration:none; padding:12px 20px; border-radius:5px; display:inline-block; font-weight:bold;'>Login Here</a>
        </p>
        <p style='color:#820000; font-weight:bold;'>
            <strong>Important:</strong> Update your account details and change your password immediately.
        </p>
        <p>Thank you,<br>SmartDocumentor Team</p>
    </div>
    <div style='background:#f1f1f1; color:#555; text-align:center; padding:10px; font-size:12px;'>
        &copy; ".date('Y')." SmartDocumentor. All rights reserved.
    </div>
</div>
                ";
                $mail->send();
            } catch (Exception $ex) {
                // Optionally log error
            }
        }

        // SweetAlert
        echo '
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        Swal.fire({
            title: "CSV Import Complete",
            html: "Inserted: '.$inserted.'<br>Skipped: '.$skipped.'",
            icon: "success"
        }).then(() => { history.back(); });
        </script>
        ';
        exit;
    }
}
    
// === UPDATE STUDENT ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_student'])) {
    $student_id = $_POST['student_id'];
    $fn = trim($_POST['firstname']);
    $mn = trim($_POST['middlename'] ?? '');
    $ln = trim($_POST['lastname']);
    $ext = $_POST['extension_name'] ?? '';
    $sec = trim($_POST['section']);
    $email = trim(strtolower($_POST['email']));
    $pass = $_POST['password'] ?? '';

    $sql = "UPDATE student SET firstname=?, middlename=?, lastname=?, extension_name=?, section=?, email=?";
    $params = [$fn, $mn, $ln, $ext, $sec, $email];
    $types = "ssssss";

    if (!empty($pass)) {
        $sql .= ", password=?";
        $params[] = password_hash($pass, PASSWORD_DEFAULT);
        $types .= "s";
    }
    $sql .= " WHERE student_id=?";
    $params[] = $student_id;
    $types .= "s";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
   echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Student Account Updated",
                     
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 

}

// === FETCH STUDENTS (Ongoing Batch) ===
$search = $_GET['search'] ?? '';
$sectionFilter = $_GET['section'] ?? '';

$sql = "SELECT s.* FROM student s 
        JOIN batch b ON s.batch_id = b.batch_id 
        WHERE b.status = 'Ongoing'";

if ($search !== '') {
    $like = "%" . $conn->real_escape_string($search) . "%";
    $sql .= " AND (s.student_id LIKE '$like' OR s.firstname LIKE '$like' OR s.lastname LIKE '$like' OR s.email LIKE '$like')";
}
if ($sectionFilter !== '') {
    $sec = $conn->real_escape_string($sectionFilter);
    $sql .= " AND s.section = '$sec'";
}
$sql .= " ORDER BY s.lastname, s.firstname";

$result = $conn->query($sql);

// Get distinct sections
$sections = $conn->query("SELECT DISTINCT section FROM student WHERE section IS NOT NULL ORDER BY section");
$i = 1;
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Student Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
  <style>
   
    .table thead { background: #820000; color: white; }
    .form-control form-control-sm bg-light, .form-select form-select-sm { border-radius: 8px; }
    .btn i { font-size: 1.1em; }
  </style>
</head>
<body>

<div>
  <h4 class="mb-4">Student Accounts <small class="text-muted">(Ongoing Batch)</small></h4>
  <hr>

  <div class="d-flex justify-content-end align-items-center mb-3 gap-2">
    <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#addModal">
      Add Student
    </button>

    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#ModalIdExcel">
      Import Excel File
    </button>
  </div>

  <!-- Live Search + Section Filter (No Button) -->
  <div class="row g-3 mb-4">
  <div class="col-md-7 position-relative">
    <input type="text" id="liveSearch" class="form-control form-control-sm bg-light form-control form-control-sm bg-light-sm" 
           placeholder="Search by Name, Student ID" autocomplete="off">
    <input type="text" id="searchInput" value="<?=htmlspecialchars($search ?? '')?>" hidden>
  </div>
  <div class="col-md-5">
    <select id="sectionFilter" class="form-select form-select-sm form-select form-select-sm-sm">
      <option value="">All Sections</option>
      <?php
      $sections->data_seek(0); // Reset pointer if already used
      while($sec = $sections->fetch_assoc()): ?>
        <option value="<?=htmlspecialchars($sec['section'])?>" 
          <?= ($sectionFilter ?? '') === $sec['section'] ? 'selected' : '' ?>>
            <?=htmlspecialchars($sec['section'])?>
        </option>
      <?php endwhile; ?>
    </select>
  </div>
</div>
  <!-- Students Table -->
  
    <div class="overflow-auto">
      <table id="studentTable" class="table fw-semibold text-nowrap table-hover table-sm small table-bordered align-middle">
        <thead>
          <tr>
             <th></th>
            <th></th>
            <th>Student ID</th>
            <th>Last Name</th>
            <th>First Name</th>
            <th>Middle</th>
            <th>Ext</th>
            <th>Gender</th>
            <th>Section</th>
            <th>Province</th>
            <th>City/Muciality</th>
            <th>Barangay</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($result->num_rows > 0): ?>
            <?php while($row = $result->fetch_assoc()): ?>
            <tr>
                 <td><?php echo $i++; ?></td>
              <td class="text-center fw-bold">
                <img src="../uploads/profile/<?= htmlspecialchars($row['profile_picture']) ?>" 
                    alt="Profile" 
                    width="25" height="25"
                    style="object-fit: cover; border-radius: 50%; border: 1px black;">
              </td>
              <td><strong><?=htmlspecialchars($row['student_id'])?></strong></td>
              <td><?=htmlspecialchars($row['lastname'])?></td>
              <td><?=htmlspecialchars($row['firstname'])?></td>
              <td><?=htmlspecialchars($row['middlename'])?></td>
              <td><?=htmlspecialchars($row['extension_name'])?></td>
              <td>
                  <?php 
                      $gender = strtolower($row['gender'] ?? '');
                      if ($gender === 'male') {
                          echo '<span class="badge bg-primary">Male</span>';
                      } elseif ($gender === 'female') {
                          echo '<span class="badge bg-warning text-dark">Female</span>';
                      } else {
                          echo '<span class="badge bg-secondary"></span>';
                      }
                  ?>
              </td>
              <td class="text-center"><?=htmlspecialchars($row['section'])?></td>
              <td><?=htmlspecialchars($row['province'])?></td>
              <td><?=htmlspecialchars($row['municipality'])?></td>
              <td><?=htmlspecialchars($row['barangay'])?></td>
              
              <td class="text-center">
                <?php 
                    $status = $row['status'] ?? 'Pending'; // default to Pending
                    $badgeClass = match(strtolower($status)) {
                        'pending'   => 'bg-warning text-dark',
                        'ongoing'   => 'bg-primary',
                        'completed' => 'bg-success',
                        default     => 'bg-secondary'
                    };
                ?>
                <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($status) ?></span>
            </td>

           
              <td class="text-center">
                <button class="btn btn-sm btn-primary p-1" data-bs-toggle="modal" data-bs-target="#editModal"
                  data-id="<?=htmlspecialchars($row['student_id'])?>"
                  data-fn="<?=htmlspecialchars($row['firstname'])?>"
                  data-mn="<?=htmlspecialchars($row['middlename'])?>"
                  data-ln="<?=htmlspecialchars($row['lastname'])?>"
                  data-ext="<?=htmlspecialchars($row['extension_name'])?>"
                  data-sec="<?=htmlspecialchars($row['section'])?>"
                  data-email="<?=htmlspecialchars($row['email'])?>">
                  <i class="fa-solid fs-sm fa-pen-to-square"></i>
                </button>
              </td>
            </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr><td colspan="13" class="text-center text-muted">
              <div
                class="alert alert-warning"
                role="alert"
              >
                <strong>No students found.</strong>
              </div>
              
            </td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  
</div>

<!-- Add Modal (No Contact Number) -->
<div class="modal fade" id="addModal">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="POST">
        <div class="modal-header text-dark">
          <h5 class="modal-title">Add New Student</h5>
          <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-2">
            <div class="col-md-6">
              <label class="form-label form-label-sm mb-0">Student ID</label>
         <input 
            type="text"
            name="student_id"
            class="form-control form-control-sm bg-light"
            required
            maxlength="7"
            inputmode="numeric"
            pattern="[0-9]{1,7}"
            oninput="this.value = this.value.replace(/[^0-9]/g, '');"
            title="Student ID must be numbers only and up to 7 digits">

            </div>
            <div class="col-md-6">
              <label class="form-label form-label-sm mb-0">Section</label>
              <select name="section" class="form-select form-select-sm" required>
                <option value="">Select</option>
                <?php foreach(range('A','G') as $s): ?>
                  <option value="<?=$s?>"> <?=$s?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label form-label-sm mb-0">Email</label>
              <input type="email" name="email" class="form-control form-control-sm bg-light" required>
            </div>
            <div class="col-4">
              <label class="form-label form-label-sm mb-0">First Name</label>
              <input type="text" min="0" maxlength="20" title="Max. of 20 charcaters only!" name="firstname" class="form-control form-control-sm bg-light" required>
            </div>
            <div class="col-4">
              <label class="form-label form-label-sm mb-0">Middle Name</label>
              <input  type="text" min="0" maxlength="20" title="Max. of 20 charcaters only!" name="middlename" class="form-control form-control-sm bg-light">
            </div>
            <div class="col-4">
              <label class="form-label form-label-sm mb-0">Last Name</label>
              <input  type="text" min="0" maxlength="20" title="Max. of 20 charcaters only!" name="lastname" class="form-control form-control-sm bg-light" required>
            </div>
            <div class="col-4">
              <label class="form-label form-label-sm mb-0">Extension</label>
              <select name="extension_name" class="form-select form-select-sm">
                <option value="">None</option>
                <option>Jr.</option><option>Sr.</option><option>I</option><option>II</option><option>III</option><option>IV</option>
              </select>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" name="add_student" class="btn btn-sm btn-success">Create & Send Email</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <form method="POST">
        <input type="hidden" name="update_student" value="1">
        <input type="hidden" name="student_id" id="editId">
        <div class="modal-header">
          <h5>Edit Student</h5>
          <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-2">
            <div class="col-md-4"><label class="form-label form-label-sm mb-0">First Name</label><input name="firstname" id="editFn" class="form-control form-control-sm bg-light" required></div>
            <div class="col-md-4"><label class="form-label form-label-sm mb-0">Middle Name</label><input name="middlename" id="editMn" class="form-control form-control-sm bg-light"></div>
            <div class="col-md-4"><label class="form-label form-label-sm mb-0">Last Name</label><input name="lastname" id="editLn" class="form-control form-control-sm bg-light" required></div>
            <div class="col-md-3"><label class="form-label form-label-sm mb-0">Extension</label>
              <select name="extension_name" id="editExt" class="form-select form-select-sm">
                <option value="">None</option>
                <option>Jr.</option><option>Sr.</option><option>I</option><option>II</option><option>III</option><option>IV</option>
              </select>
            </div>
            <div class="col-md-3"><label class="form-label form-label-sm mb-0">Section</label><input name="section" id="editSec" class="form-control form-control-sm bg-light" required></div>
            <div class="col-6"><label class="form-label form-label-sm mb-0">Email</label><input type="email" name="email" id="editEmail" class="form-control form-control-sm bg-light" required></div>
            <div class="col-6"><label class="form-label form-label-sm mb-0">New Password (optional)</label><input type="text" name="password" class="form-control form-control-sm bg-light"></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-sm btn-primary">Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>
 
<!-- Modal trigger button -->


<!-- Modal Body -->
<!-- if you want to close by clicking outside the modal, delete the last endpoint:data-bs-backdrop and data-bs-keyboard -->
<div
  class="modal fade"
  id="ModalIdExcel"
  tabindex="-1"
  data-bs-backdrop="static"
  data-bs-keyboard="false"
  
  role="dialog"
  aria-labelledby="modalTitleId"
  aria-hidden="true"
>
  <div
    class="modal-dialog modal-dialog-scrollable modal-dialog-centered modal-md"
    role="document"
  >
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalTitleId">
          Import Excel File  
        </h5>
        <button
          type="button"
          class="btn-close"
          data-bs-dismiss="modal"
          aria-label="Close"
        ></button>
      </div>
      <form method="POST" enctype="multipart/form-data">
  <div class="modal-body">
      <label class="form-label form-label-sm">CSV File</label>
      <input 
        type="file" 
        name="csv_file" 
        class="form-control form-control-sm bg-light" 
        accept=".csv" 
        required
      >
      <div class="text-end">
              <a href="../assets/csvformat.csv" class="btn mt-2 btn-sm btn-info mb-3" download>
                  <i class="bi bi-download"></i> Download CSV Template
              </a>
              
      </div>
  </div>

  <div class="modal-footer">
      <button type="submit" name="import_csv" class="btn btn-primary btn-sm">
        Import CSV
      </button>
  </div>
</form>
    </div>
  </div>
</div>

<!-- Optional: Place to the bottom of scripts -->
<script>
  const myModal = new bootstrap.Modal(
    document.getElementById("modalId"),
    options,
  );
</script>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Fill Edit Modal
document.getElementById('editModal').addEventListener('show.bs.modal', e => {
  const btn = e.relatedTarget;
  document.getElementById('editId').value = btn.dataset.id;
  document.getElementById('editFn').value = btn.dataset.fn;
  document.getElementById('editMn').value = btn.dataset.mn || '';
  document.getElementById('editLn').value = btn.dataset.ln;
  document.getElementById('editExt').value = btn.dataset.ext || '';
  document.getElementById('editSec').value = btn.dataset.sec;
  document.getElementById('editEmail').value = btn.dataset.email;
});


// Live filtering without page reload
document.addEventListener('DOMContentLoaded', function () {
  const searchInput = document.getElementById('liveSearch');
  const sectionFilter = document.getElementById('sectionFilter');
  const tableRows = document.querySelectorAll('#studentTable tbody tr');

  function filterTable() {
    const search = searchInput.value.toLowerCase().trim();
    const section = sectionFilter.value;

    tableRows.forEach(row => {
      const text = row.textContent.toLowerCase();
      const rowSection = row.cells[8].textContent.trim(); // Section column

      const matchesSearch = text.includes(search);
      const matchesSection = section === '' || rowSection === section;

      row.style.display = (matchesSearch && matchesSection) ? '' : 'none';
    });
  }

  // Trigger filter on input or select change
  searchInput.addEventListener('input', filterTable);
  sectionFilter.addEventListener('change', filterTable);

  // Initial filter on page load (preserves current search/section)
  filterTable();
});

</script>

<?php if($msg): ?>
<script>
Swal.fire('Success!', `<?= addslashes($msg) ?>`, 'success')
.then(() => {
    history.back();
});
</script>
<?php elseif($err): ?>
<script>
Swal.fire('Error', `<?= addslashes($err) ?>`, 'error')
.then(() => {
    history.back();
});
</script>
<?php endif; ?>


</body>
</html>