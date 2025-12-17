<?php
include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}


// === ADD NEW BATCH ===
if (isset($_POST['save'])) {
    $batch_year = trim($_POST['batch_year']);
    $start_date = $_POST['start_date'] ?: null;
    $end_date   = $_POST['end_date'] ?: null;
    $status     = $_POST['status'];
    $required_hours     = $_POST['required_hours'];

    // If new batch is set to Ongoing → deactivate all others
    if ($status === 'Ongoing') {
        $conn->query("UPDATE batch SET status = 'Archived' WHERE status = 'Ongoing'");
    }

    $stmt = $conn->prepare("INSERT INTO batch (batch_year, start_date, end_date, status,required_hours) VALUES (?, ?,?, ?, ?)");
    $stmt->bind_param("ssssi", $batch_year, $start_date, $end_date, $status,$required_hours);

    if ($stmt->execute()) {
         echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Batch Added Successfully!",
                     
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
                      title: "Error Adding Batch!",
                     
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

// === UPDATE BATCH ===
if (isset($_POST['update_batch'])) {
    $batch_id       = (int)$_POST['batch_id'];
    $start_date     = $_POST['start_date'] ?: null;
    $end_date       = $_POST['end_date'] ?: null;
    $status         = $_POST['status'];
    $required_hours = (int)$_POST['required_hours'];  // Cast to int for safety

    // NEW: Check for students in 'Ongoing' or 'Pending' status before proceeding
    $check_stmt = $conn->prepare("
        SELECT COUNT(*) 
        FROM student 
        WHERE batch_id = ? 
        AND status IN ('Ongoing', 'Pending')
    ");
    $check_stmt->bind_param("i", $batch_id);
    $check_stmt->execute();
    $check_stmt->bind_result($student_count);
    $check_stmt->fetch();
    $check_stmt->close();

    if ($student_count > 0) {
        // Prevent update and show error
        echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Update Prevented!",
                text: "Cannot update batch: There are students with Ongoing or Pending status.",
                icon: "error"
            }).then(function() {
                window.location.href = "";  // Redirect back
            });
            </script>
        ';
        exit();
    }

    // CRITICAL: If this batch is being set to Ongoing → deactivate all others
    if ($status === 'Ongoing') {
        $conn->query("UPDATE batch SET status = 'Archived' WHERE status = 'Ongoing' AND batch_id != $batch_id");
    }

    // Proceed with update
    $stmt = $conn->prepare("UPDATE batch SET start_date=?, end_date=?, status=?, required_hours=? WHERE batch_id=?");
    $stmt->bind_param("sssii", $start_date, $end_date, $status, $required_hours, $batch_id);

    if ($stmt->execute()) {
        echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Batch Updated Successfully!",
                icon: "success"
            }).then(function() {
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
                title: "Error Updating Batch!",
                icon: "error"
            }).then(function() {
                window.location.href = "";
            });
            </script>
        ';
        exit();
    }
}

// === FETCH ALL BATCHES ===
$result = $conn->query("SELECT * FROM batch ORDER BY batch_id asc");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Manage OJT Batch</title>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>

<div>

  <!-- Header -->
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-semibold m-0">Manage OJT Batch</h4>
  
    
  </div>
  <hr>
  <div class="text-end mb-2">
    <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#addBatchModal">
      Add Batch
    </button>
  </div>

  <!-- Table -->

    <div class="overflow-auto">

      <table class="table table-sm table-hover small table-bordered align-middle mb-0">
        <thead class="text-white" style="background-color: #820000;">
          <tr>
            
            <th>Batch</th>
            <th>Start</th>
            <th>End</th>
            <th>Hours Required</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>

        <tbody>
        <?php if ($result->num_rows > 0): ?>
          <?php while ($row = $result->fetch_assoc()): ?>
            <tr>
             
              <td>Batch <?= htmlspecialchars($row['batch_year']) ?></td>
              <td><?= $row['start_date'] ?: '—' ?></td>
              <td><?= $row['end_date'] ?: '—' ?></td>
              <td><?= $row['required_hours'] ?: '—' ?></td>

              <td class="text-center">
                <span class="badge 
                  <?= $row['status']=='Ongoing' ? 'bg-primary' : 
                     ($row['status']=='Completed' ? 'bg-success' : 'bg-secondary') ?>">
                  <?= $row['status'] ?>
                </span>
              </td>

              <td class="text-center ">
                <button class="btn btn-primary btn-sm"
                        data-bs-toggle="modal" data-bs-target="#editModal<?= $row['batch_id'] ?>">
                  <i class="fa-solid fa-pen-to-square"></i>
                </button>
              </td>
            </tr>

            <!-- Edit Modal -->
            <div class="modal fade" id="editModal<?= $row['batch_id'] ?>" tabindex="-1">
              <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                  <form method="POST">

                    <div class="modal-header bg-primary text-white">
                      <h6 class="modal-title m-0">Edit Batch</h6>
                      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">

                      <input type="hidden" name="batch_id" value="<?= $row['batch_id'] ?>">

                      <label class="form-label small mb-0">Batch Year</label>
                      <input type="text" name="batch_year" class="form-control form-control-sm mb-2"
                             value="<?= htmlspecialchars($row['batch_year']) ?>" required>

                      <label class="form-label small mb-0">Start Date</label>
                      <input type="date" name="start_date" class="form-control form-control-sm mb-2"
                             value="<?= $row['start_date'] ?>">

                      <label class="form-label small mb-0">End Date</label>
                      <input type="date" name="end_date" class="form-control form-control-sm mb-2"
                        value="<?= $row['end_date'] ?>">

                        <label class="form-label small mb-0">Required Hours</label>
                      <input type="number" name="required_hours" class="form-control form-control-sm mb-2"
                        value="<?= $row['required_hours'] ?>">

                      <label class="form-label small mb-0">Status</label>
                      <select name="status" class="form-select form-select-sm mb-2">
                        <option value="Ongoing" <?= $row['status']=='Ongoing'?'selected':'' ?>>Ongoing</option>
                        <option value="Archived" <?= $row['status']=='Archived'?'selected':'' ?>>Archived</option>
                      </select>

                    </div>

                    <div class="modal-footer">
                      <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                      <button type="submit" name="update_batch" class="btn btn-primary btn-sm">Save</button>
                    </div>

                  </form>
                </div>
              </div>
            </div>

          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="6" class="text-center p-3 text-muted">No Batch Records</td></tr>
        <?php endif; ?>
        </tbody>
      </table>

    </div>
 

  <!-- Add Modal -->
  <div class="modal fade" id="addBatchModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form method="POST">
          <div class="modal-header bg-success text-white">
            <h6 class="modal-title m-0">Add New Batch</h6>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>

          <div class="modal-body">
            <label class="form-label small mb-0">Batch Year</label>
            <select name="batch_year" class="form-select form-select-sm mb-2" required>
              <option value="">Select Year</option>
              <?php
              $current_year = date("Y");
              for ($i = 0; $i < 5; $i++) {
                  $year = $current_year + $i;
                  echo "<option value='{$year}–" . ($year+1) . "'>{$year}–" . ($year+1) . "</option>";
              }
              ?>
            </select>

            <label class="form-label small mb-0">Start Date</label>
            <input type="date" name="start_date" class="form-control form-control-sm mb-2">

            <label class="form-label small mb-0">End Date</label>
            <input type="date" name="end_date" class="form-control form-control-sm mb-2">

             <label class="form-label small mb-0">Required Hours</label>
                      <input type="number" name="required_hours" class="form-control form-control-sm mb-2"
                       >

            <label class="form-label small mb-0">Status</label>
            <select name="status" class="form-select form-select-sm mb-2">
              <option value="Ongoing">Ongoing</option>
        
              <option value="Archived">Archived</option>
            </select>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" name="save" class="btn btn-success btn-sm">Save</button>
          </div>
        </form>
      </div>
    </div>
  </div>

</div>


</body>
</html>
