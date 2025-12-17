<?php

include '../db.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: ../login.php");
    exit();
}

$student_id = intval($_SESSION['student_id']);
$alert = null;

// ================ FETCH STUDENT DATA ================
$student = $conn->query("SELECT s.*, b.batch_year FROM student s LEFT JOIN batch b ON s.batch_id = b.batch_id WHERE s.student_id = $student_id")->fetch_assoc();

// ================ REQUEST NEW COMPANY ================
if (isset($_POST['submit_company'])) {
    $email = trim($_POST['email']);
    $contact = trim($_POST['contact_number']);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $alert = ['type' => 'danger', 'msg' => 'Invalid email format.'];
    } elseif (!preg_match('/^09\d{9}$/', $contact)) {
        $alert = ['type' => 'danger', 'msg' => 'Contact must be 11 digits starting with 09.'];
    } else {
        $company_name = trim($_POST['company_name']);
        $province     = trim($_POST['province']);
        $municipality = trim($_POST['municipality']);
        $barangay     = trim($_POST['barangay']);
        $landmark     = trim($_POST['landmark']);

        $stmt = $conn->prepare("INSERT INTO company (company_name, email, contact_number, province, municipality, barangay, landmark, status) VALUES (?,?,?,?,?,?,?,'Pending')");
        $stmt->bind_param("sssssss", $company_name, $email, $contact, $province, $municipality, $barangay, $landmark);
        
        if ($stmt->execute()) {
            $alert = ['type' => 'success', 'msg' => 'Company request submitted successfully! Waiting for approval.'];
        } else {
            $alert = ['type' => 'danger', 'msg' => 'Failed to submit company request.'];
        }
        $stmt->close();
    }
}

// ================ CHANGE TO APPROVED COMPANY ================
if (isset($_POST['update_company'])) {
    $cid = intval($_POST['company_id']);
    if ($cid <= 0) {
        $alert = ['type' => 'warning', 'msg' => 'Please select a valid company.'];
    } else {
        $check = $conn->prepare("SELECT student_id FROM company_supervisor WHERE student_id = ?");
        $check->bind_param("i", $student_id);
        $check->execute();
        $exists = $check->get_result()->num_rows > 0;
        $check->close();

        if ($exists) {
            $stmt = $conn->prepare("UPDATE company_supervisor SET company_id = ?, status = 'Pending', supervisor_id = NULL, date_requested = NOW() WHERE student_id = ?");
            $stmt->bind_param("ii", $cid, $student_id);
        } else {
            $stmt = $conn->prepare("INSERT INTO company_supervisor (student_id, company_id, status) VALUES (?, ?, 'Pending')");
            $stmt->bind_param("ii", $student_id, $cid);
        }

        if ($stmt->execute()) {
            $alert = ['type' => 'success', 'msg' => 'Company changed successfully! Waiting for approval.'];
        } else {
            $alert = ['type' => 'danger', 'msg' => 'Failed to change company.'];
        }
        $stmt->close();
    }
}

// ================ ADD SUPERVISOR ================
if (isset($_POST['submit_supervisor'])) {
    $stmt = $conn->prepare("SELECT company_id FROM company_supervisor WHERE student_id = ? AND status = 'Approved'");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $alert = ['type' => 'warning', 'msg' => 'Your company must be approved first before adding a supervisor!'];
        $stmt->close();
    } else {
        $row = $result->fetch_assoc();
        $company_id = $row['company_id'];
        $stmt->close();

        $firstName   = trim($_POST['firstName']);
        $middleName  = trim($_POST['middleName'] ?? '');
        $lastName    = trim($_POST['lastName']);
        $email       = trim($_POST['email']);
        $contact     = trim($_POST['contact_number']);
        $position    = trim($_POST['position'] ?? '');
        $department  = trim($_POST['department'] ?? '');

        if (empty($firstName) || empty($lastName) || empty($email) || empty($contact)) {
            $alert = ['type' => 'danger', 'msg' => 'All required fields must be filled.'];
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $alert = ['type' => 'danger', 'msg' => 'Invalid email format.'];
        } elseif (!preg_match('/^09\d{9}$/', $contact)) {
            $alert = ['type' => 'danger', 'msg' => 'Contact must be 11 digits starting with 09.'];
        } else {
            $check = $conn->prepare("SELECT supervisor_id FROM supervisor WHERE email = ?");
            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();
            if ($check->num_rows > 0) {
                $alert = ['type' => 'danger', 'msg' => 'This supervisor email is already registered.'];
            } else {
                $stmt = $conn->prepare("INSERT INTO supervisor (firstName, middleName, lastName, email, contact_number, company_id, position, department, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");
                $stmt->bind_param("sssssiss", $firstName, $middleName, $lastName, $email, $contact, $company_id, $position, $department);

                if ($stmt->execute()) {
                    $alert = ['type' => 'success', 'msg' => 'Supervisor added successfully! Waiting for coordinator approval.'];
                } else {
                    $alert = ['type' => 'danger', 'msg' => 'Failed to add supervisor.'];
                }
                $stmt->close();
            }
            $check->close();
        }
    }
}

// ================ CHANGE SUPERVISOR ================
if (isset($_POST['get_supervisor'])) {
    $sid = intval($_POST['supervisor_id']);
    if ($sid <= 0) {
        $alert = ['type' => 'warning', 'msg' => 'Please select a valid supervisor.'];
    } else {
        $verify = $conn->prepare("SELECT s.supervisor_id FROM supervisor s JOIN company_supervisor cs ON s.company_id = cs.company_id WHERE s.supervisor_id = ? AND cs.student_id = ? AND s.status = 'Approved'");
        $verify->bind_param("ii", $sid, $student_id);
        $verify->execute();
        $valid = $verify->get_result()->num_rows > 0;
        $verify->close();

        if (!$valid) {
            $alert = ['type' => 'danger', 'msg' => 'Selected supervisor is not approved or not from your company.'];
        } else {
            $stmt = $conn->prepare("UPDATE company_supervisor SET supervisor_id = ? WHERE student_id = ?");
            $stmt->bind_param("ii", $sid, $student_id);
            if ($stmt->execute()) {
                $alert = ['type' => 'success', 'msg' => 'Supervisor changed successfully!'];
            } else {
                $alert = ['type' => 'danger', 'msg' => 'Failed to change supervisor.'];
            }
            $stmt->close();
        }
    }
}

// ================ COMPANY TRANSFER REQUEST ================
if (isset($_POST['submit_transfer'])) {
    $requested_company_id = intval($_POST['requested_company_id']);
    $reason = trim($_POST['reason']);

    // Check if student already has a pending transfer request
    $pending_check = $conn->prepare("SELECT id FROM company_transfer_request WHERE student_id = ? AND status = 'Pending' LIMIT 1");
    $pending_check->bind_param("i", $student_id);
    $pending_check->execute();
    $pending_result = $pending_check->get_result();

    if ($pending_result->num_rows > 0) {
        $alert = ['type' => 'warning', 'msg' => 'You already have a pending company transfer request. Please wait for approval before submitting a new one.'];
    }
    elseif ($requested_company_id <= 0) {
        $alert = ['type' => 'danger', 'msg' => 'Please select a company to transfer to.'];
    }
    elseif (empty($reason) || strlen($reason) < 10) {
        $alert = ['type' => 'danger', 'msg' => 'Reason must be at least 10 characters.'];
    }
    // PDF ONLY + MAX 5MB
    elseif (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
        $alert = ['type' => 'danger', 'msg' => 'Please upload a supporting document (PDF only).'];
    }
    else {
        $file = $_FILES['attachment'];
        $max_size = 5 * 1024 * 1024; // 5MB

        // Check file size
        if ($file['size'] > $max_size || $file['size'] === 0) {
            $alert = ['type' => 'danger', 'msg' => 'File size must not exceed 5MB.'];
        }
        // Check file extension
        elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf') {
            $alert = ['type' => 'danger', 'msg' => 'Only PDF files are allowed.'];
        }
        // Double-check MIME type (more secure)
        elseif (mime_content_type($file['tmp_name']) !== 'application/pdf') {
            $alert = ['type' => 'danger', 'msg' => 'Invalid file type. Only PDF is accepted.'];
        }
        else {
            // All checks passed → upload
            $upload_dir = '../uploads/transfer_requests/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            $new_filename = $student_id . '_transfer_' . time() . '.pdf';
            $destination = $upload_dir . $new_filename;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                // Get current company
                $current_res = $conn->query("SELECT company_id FROM company_supervisor WHERE student_id = $student_id AND status = 'Approved'");
                $current_company_id = $current_res->num_rows > 0 ? $current_res->fetch_assoc()['company_id'] : null;

                $stmt = $conn->prepare("INSERT INTO company_transfer_request 
                    (student_id, current_company_id, requested_company_id, reason, attachment, status, date_requested) 
                    VALUES (?, ?, ?, ?, ?, 'Pending', NOW())");
                $stmt->bind_param("iiiss", $student_id, $current_company_id, $requested_company_id, $reason, $new_filename);

                if ($stmt->execute()) {
                    $alert = ['type' => 'success', 'msg' => 'Transfer request submitted successfully! You will be notified once approved.'];
                } else {
                    unlink($destination); // cleanup
                    $alert = ['type' => 'danger', 'msg' => 'Failed to save request. Please try again.'];
                }
                $stmt->close();
            } else {
                $alert = ['type' => 'danger', 'msg' => 'Failed to upload file. Check folder permissions.'];
            }
        }
    }

    if (isset($pending_check)) $pending_check->close();
}
// ================ FETCH CURRENT ASSIGNMENT ================
$company = null;
$assigned_supervisor = null;
$assign_status = 'None';

$stmt = $conn->prepare("SELECT cs.*, c.* FROM company_supervisor cs JOIN company c ON cs.company_id = c.company_id WHERE cs.student_id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $assign_status = $row['status'];
    $company = $row;
    if ($row['supervisor_id']) {
        $sup = $conn->query("SELECT * FROM supervisor WHERE supervisor_id = " . intval($row['supervisor_id']))->fetch_assoc();
        $assigned_supervisor = $sup;
    }
}
$stmt->close();

// Approved companies & supervisors
$approved_companies = $conn->query("SELECT company_id, company_name FROM company WHERE status = 'Approved' ORDER BY company_name")->fetch_all(MYSQLI_ASSOC);

$supervisors = [];
$has_approved_supervisor = false;
if ($assign_status === 'Approved' && $company) {
    $stmt = $conn->prepare("SELECT supervisor_id, firstName, middleName, lastName, position, department FROM supervisor WHERE company_id = ? AND status = 'Approved' ORDER BY lastName");
    $stmt->bind_param("i", $company['company_id']);
    $stmt->execute();
    $supervisors = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $has_approved_supervisor = !empty($supervisors);
    $stmt->close();
}

// Transfer requests history
$requests = $conn->prepare("SELECT ctr.*, c_current.company_name AS current_company, c_requested.company_name AS requested_company FROM company_transfer_request ctr LEFT JOIN company c_current ON ctr.current_company_id = c_current.company_id LEFT JOIN company c_requested ON ctr.requested_company_id = c_requested.company_id WHERE ctr.student_id = ? ORDER BY ctr.id DESC");
$requests->bind_param("i", $student_id);
$requests->execute();
$transfer_result = $requests->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Company & Supervisor Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body { background-color: #f8f9fa; }
    .badge { font-size: 0.9em; }
    .table th { background-color: #820000; color: white; }
  </style>
</head>
<body>

<div>

  <div class="justify-content-between d-flex align-items-center mb-4">
    <h4 class="mb-0  text-maroon fw-bold">Company Details</h4>
     <button type="button" class="btn btn-sm btn-danger rounded" id="instructionBtn" data-bs-toggle="popover" title="Help" data-bs-html="true" data-bs-content='
    <ul>
    <li>Request a company for validation and wait for approval before it appears in the <strong>Company dropdown</strong>.</li>
    <li>You can submit documents and change your supervisor only after your <strong>assignment has been approved</strong>.</li>
    <li>Only approved supervisors will appear in the <strong>Supervisor dropdown</strong>.</li>
    <li>If requesting a transfer, wait for approval before taking any action.</li>
    <li>If the company does not exist, you may submit a <strong>new company request</strong> and wait for approval before it can be used.</li>
  </ul> 
'>
  <i class="fa-solid fa-circle-question small"></i>
</button>
     
  </div>
  <hr>
  
 

  <div class="row g-2 mb-3">
    <div  class="col-md-4"><label class="form-label mb-0">Company Name</label><input id="companyInput" type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($company['company_name'] ??'' )?>"></div>
    <div class="col-md-4"><label class="form-label mb-0">Email Address</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($company['email'] ?? '')?>"></div>
    <div class="col-md-4"><label class="form-label mb-0">Contact Number</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($company['contact_number'] ?? '')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Province</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($company['province'] ?? '')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Municipality</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($company['municipality'] ?? '')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Barangay</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($company['barangay'] ?? '')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Landmark</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($company['landmark'] ?? '')?>"></div>
  </div>

  <div class="text-end mb-4">
    <button class="btn btn-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalIdRequest">Request Transfer</button>
    <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalIdCompany">Request New Company</button>
    <button id="company" class="btn btn-warning btn-sm text-dark" data-bs-toggle="modal" data-bs-target="#modalIdCompanyUpdate">Choose Approved Company</button>
  </div>

  <h5 class="mb-0 mt-4 text-maroon fw-bold">Supervisor Details</h5>
  <div class="row g-2 mb-3">
    <div  class="col-md-4"><label class="form-label mb-0">Firstname</label><input id="supervisorInput" type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($assigned_supervisor['firstName'] ?? '')?>"></div>
    <div class="col-md-4"><label class="form-label mb-0">Middlename</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($assigned_supervisor['middleName'] ?? '')?>"></div>
    <div class="col-md-4"><label class="form-label mb-0">Lastname</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($assigned_supervisor['lastName'] ?? '')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Email Address</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($assigned_supervisor['email'] ?? '')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Contact No.</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($assigned_supervisor['contact_number'] ?? '')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Position</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($assigned_supervisor['position'] ?? '')?>"></div>
    <div class="col-md-3"><label class="form-label mb-0">Department</label><input type="text" class="form-control form-control-sm bg-light" readonly value="<?=htmlspecialchars($assigned_supervisor['department'] ?? '')?>"></div>
  </div>

  <div class="text-end mb-4">
    <?php if ($assign_status === 'Approved'): ?>
      <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalIdSupervisor">Add Supervisor</button>
      <?php if ($has_approved_supervisor): ?>
        <button id="supervisor" class="btn btn-warning btn-sm text-dark" data-bs-toggle="modal" data-bs-target="#modalIdSupervisorSave">Change Supervisor</button>
      <?php else: ?>
        <span class="badge bg-secondary">No approved supervisors yet</span>
      <?php endif; ?>
    <?php else: ?>
      <small class="text-muted"><i class="fas fa-clock"></i> Waiting for company approval...</small>
    <?php endif; ?>
  </div>

  <!-- Transfer History -->
  <h4 class="mb-3 ">Transfer History</h4>
  <?php if ($transfer_result->num_rows == 0): ?>
    <div class="alert alert-info text-center">
      <i class="fas fa-info-circle me-2"></i> You have not submitted any company transfer requests yet.
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm  small table-bordered table-hover align-middle">
        <thead class="text-white" style="background-color: #820000;">
          <tr>
            <th>Date</th>
            <th>From</th>
            <th>To</th>
            <th>Reason</th>
            <th>Attachment</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php while ($req = $transfer_result->fetch_assoc()): ?>
            <tr>
              <td><?= date('M d, Y', strtotime($req['date_requested'])) ?></td>
              <td><?= $req['current_company'] ? '<strong>'.htmlspecialchars($req['current_company']).'</strong>' : '<em class="text-muted">None</em>' ?></td>
              <td><strong class="text-primary"><?= htmlspecialchars($req['requested_company']) ?></strong></td>
              <td><?= htmlspecialchars(strlen($req['reason']) > 60 ? substr($req['reason'],0,60).'...' : $req['reason']) ?></td>
              <td class="text-center">
                <?php if ($req['attachment']): 
                  $ext = pathinfo($req['attachment'], PATHINFO_EXTENSION); 
                  $icon = ($ext === 'pdf') ? 'fa-file-pdf text-danger' : 'fa-image text-primary';
                ?>
                  <a href="../uploads/transfer_requests/<?= $req['attachment'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                    <i class="fas <?= $icon ?>"></i>
                  </a>
                <?php else: ?>—
                <?php endif; ?>
              </td>
              <td>
                <span class="badge badge-sm <?= $req['status']=='Approved'?'bg-success':($req['status']=='Rejected'?'bg-danger':'bg-warning text-dark') ?>">
                  <?= ucfirst($req['status']) ?>
                </span>
              </td>

            </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <?php $requests->close(); ?>

</div>

<!-- ALL MODALS (100% ORIGINAL & WORKING) -->
<!-- Request New Company Modal -->
<form method="post">
  <div class="modal fade" id="modalIdCompany" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header bg-success text-white"><h5>Request New Company Approval</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-2">
          <div class="col-md-4"><label>Company Name</label><input name="company_name" class="form-control form-control-sm bg-light" required></div>
          <div class="col-md-4"><label>Email</label><input name="email" type="email" class="form-control form-control-sm bg-light" required></div>
          <div class="col-md-4"><label>Contact Number</label><input name="contact_number" class="form-control form-control-sm bg-light" required placeholder="09xxxxxxxxx"></div>
          <div class="col-md-3"><label>Province</label><select id="prov2" name="province" class="form-select form-select-sm"><option>Select Province</option></select></div>
          <div class="col-md-3"><label>Municipality</label><select id="mun2" name="municipality" class="form-select form-select-sm"><option>Select Municipality</option></select></div>
          <div class="col-md-3"><label>Barangay</label><select id="brgy2" name="barangay" class="form-select form-select-sm"><option>Select Barangay</option></select></div>
          <div class="col-md-3"><label>Landmark</label><input name="landmark" class="form-control form-control-sm bg-light"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
          <button name="submit_company" class="btn btn-success btn-sm">Submit Request</button>
        </div>
      </div>
    </div>
  </div>
</form>

<!-- Choose Approved Company Modal -->
<form method="post">
  <div class="modal fade" id="modalIdCompanyUpdate" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header bg-warning text-dark"><h5>Select Approved Company</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <select name="company_id" class="form-select form-select-sm" required>
            <option value="">-- Choose Company --</option>
            <?php foreach($approved_companies as $c): ?>
              <option value="<?=$c['company_id']?>"><?=htmlspecialchars($c['company_name'])?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
          <button name="update_company" class="btn btn-warning btn-sm">Assign Company</button>
        </div>
      </div>
    </div>
  </div>
</form>

<!-- Add Supervisor Modal -->
<?php if ($assign_status === 'Approved'): ?>
<form method="post">
  <div class="modal fade" id="modalIdSupervisor" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header bg-success text-white">
          <h5>Add New Supervisor</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info mb-3">
            <strong>Your Company:</strong> <?= htmlspecialchars($company['company_name'] ?? 'N/A') ?><br>
            <small>This supervisor will be linked to your approved company and needs coordinator approval.</small>
          </div>
          <div class="row g-2">
            <div class="col-md-4"><label>First Name <span class="text-danger">*</span></label><input type="text" name="firstName" class="form-control form-control-sm bg-light" required></div>
            <div class="col-md-4"><label>Middle Name</label><input type="text" name="middleName" class="form-control form-control-sm bg-light"></div>
            <div class="col-md-4"><label>Last Name <span class="text-danger">*</span></label><input type="text" name="lastName" class="form-control form-control-sm bg-light" required></div>
            <div class="col-md-6"><label>Email <span class="text-danger">*</span></label><input type="email" name="email" class="form-control form-control-sm bg-light" required></div>
            <div class="col-md-6"><label>Contact Number <span class="text-danger">*</span></label><input type="text" name="contact_number" class="form-control form-control-sm bg-light" placeholder="09xxxxxxxxx" required></div>
            <div class="col-md-6"><label>Position</label><input type="text" name="position" class="form-control form-control-sm bg-light"></div>
            <div class="col-md-6"><label>Department</label><input type="text" name="department" class="form-control form-control-sm bg-light"></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="submit_supervisor" class="btn btn-success btn-sm">Submit for Approval</button>
        </div>
      </div>
    </div>
  </div>
</form>
<?php endif; ?>

<!-- Change Supervisor Modal -->
<?php if ($assign_status === 'Approved' && $has_approved_supervisor): ?>
<form method="post">
  <div class="modal fade" id="modalIdSupervisorSave" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header bg-warning text-dark">
          <h5 class="fw-bold">Change Supervisor</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="form-label  mb-2">Approved Supervisors</label>
          <select name="supervisor_id" class="form-select form-select-sm border-primary" required>
            <option value="">-- Choose Supervisor --</option>
            <?php foreach ($supervisors as $s): ?>
              <option value="<?= $s['supervisor_id'] ?>" <?= ($assigned_supervisor['supervisor_id'] ?? 0) == $s['supervisor_id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($s['firstName'] . ' ' . ($s['middleName']??'') . ' ' . $s['lastName']) ?>
                <?= !empty($s['position']) ? " - " . $s['position'] : '' ?>
                <?= !empty($s['department']) ? " | " . $s['department'] : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="mt-3 p-3 bg-light rounded border">
            <small class="text-success fw-bold">Current Company:</small><br>
            <strong><?= htmlspecialchars($company['company_name'] ?? 'N/A') ?></strong>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="get_supervisor" class="btn btn-primary btn-sm">Assign Supervisor</button>
        </div>
      </div>
    </div>
  </div>
</form>
<?php endif; ?>

<!-- Request Transfer Modal -->
<form method="post" enctype="multipart/form-data">
  <div class="modal fade" id="modalIdRequest" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header bg-primary text-white">
          <h5>Request Company Transfer</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <!-- current company info -->
          <?php if ($company): ?>
            <div class="alert alert-info mb-3">
              <strong>Current Company:</strong> <?= htmlspecialchars($company['company_name']) ?>
            </div>
          <?php endif; ?>

          <div class="mb-3">
            <label class="form-label ">Transfer To <span class="text-danger">*</span></label>
            <select name="requested_company_id" class="form-select form-select-sm" required>
              <option value="">-- Select Approved Company --</option>
              <?php 
              $companies = $conn->query("SELECT company_id, company_name FROM company WHERE status = 'Approved' ORDER BY company_name");
              while ($c = $companies->fetch_assoc()): 
                if ($company && $c['company_id'] == $company['company_id']) continue;
              ?>
                <option value="<?= $c['company_id'] ?>"><?= htmlspecialchars($c['company_name']) ?></option>
              <?php endwhile; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label ">Reason for Transfer <span class="text-danger">*</span></label>
            <textarea name="reason" class="form-control" rows="4" required minlength="10" placeholder="Explain clearly why you want to transfer..."></textarea>
          </div>

          <div class="mb-3">
            <label class="form-label ">Supporting Document <span class="text-danger">*</span></label>
            <input type="file" name="attachment" class="form-control form-control-sm bg-light" accept="application/pdf" required>
            <small class="text-muted">PDF | Max 5MB</small>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="submit_transfer" class="btn btn-primary btn-sm">Submit Request</button>
        </div>
      </div>
    </div>
  </div>
</form>

<!-- SweetAlert2 Trigger -->
<?php if ($alert): ?>
<script>


document.addEventListener("DOMContentLoaded", function () {
    const input = document.getElementById("companyInput");
    const btn = document.getElementById("company");

    // If PHP value exists → hide button
    if (input.value.trim() !== "") {
        btn.style.display = "none";
    }
});

Swal.fire({
    icon: '<?= $alert['type'] ?>',
    title: '<?= addslashes($alert['msg']) ?>',
    timer: <?= $alert['type'] === 'success' ? 3000 : 'false' ?>,
    showConfirmButton: <?= $alert['type'] === 'success' ? 'false' : 'true' ?>
}).then(() => {
    if ('<?= $alert['type'] ?>' === 'success') {
        location.href="";
    }
});
</script>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// PSGC Loader
function loadProvinces(id) {
  fetch('https://psgc.gitlab.io/api/provinces/').then(r=>r.json()).then(data=>{
    const sel = document.getElementById(id);
    sel.innerHTML = '<option>Select Province</option>';
    data.forEach(p=>{ const opt = new Option(p.name, p.name); opt.dataset.code = p.code; sel.appendChild(opt); });
  });
}
loadProvinces('prov2');

['2'].forEach(n=>{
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

document.addEventListener("DOMContentLoaded", function () {
    const pairs = [
        { input: "companyInput", button: "company" },
        { input: "supervisorInput", button: "supervisor" }
    ];

    pairs.forEach(pair => {
        const input = document.getElementById(pair.input);
        const btn = document.getElementById(pair.button);

        if (input && btn && input.value.trim() !== "") {
            btn.style.display = "none"; // Hide button
        }
    });
});


 const popoverTrigger = document.getElementById('instructionBtn');
    new bootstrap.Popover(popoverTrigger, {
      placement: 'bottom',
      trigger: 'click'
    });
</script>

</body>
</html>