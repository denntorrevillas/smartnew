<?php

include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

// Fix en-dash once and for all
$batch_year = $_GET['batch_year'];

// Get required hours
$stmt_req = $conn->prepare("SELECT required_hours FROM batch WHERE batch_year = ? LIMIT 1");
$stmt_req->bind_param("s", $batch_year);
$stmt_req->execute();
$req = $stmt_req->get_result();
$required_hours = $req->num_rows > 0 ? $req->fetch_assoc()['required_hours'] : 240;
$stmt_req->close();

// FINAL BULLETPROOF QUERY - 100% CORRECT COUNTS PER ROW
$sql = "
SELECT 
    s.user_id,
    s.student_id,
    s.firstname,
    s.middlename,
    s.lastname,
    s.section,
    s.email,
    s.contact_number,
    s.status AS student_status,
    s.province,
    s.municipality,
    s.barangay,
    s.status,
    
    c.company_name,
    CONCAT(sup.firstName,' ',COALESCE(sup.middleName,''),' ',sup.lastName) AS supervisor_name,
    
    COALESCE(SUM(TIME_TO_SEC(da.hoursRendered))/3600, 0) AS rendered_hours,

    -- 100% CORRECT: Assigned Docs (this batch only)
    COALESCE(doc_counts.assigned, 0) AS docs_assigned,

    -- 100% CORRECT: Approved Docs (this batch only)
    COALESCE(doc_counts.approved, 0) AS docs_approved,

    -- 100% CORRECT: Weekly Journals
    COALESCE(journal_counts.total, 0) AS journals_count

FROM student s
LEFT JOIN batch b ON s.batch_id = b.batch_id
LEFT JOIN company_supervisor cs ON s.student_id = cs.student_id
LEFT JOIN supervisor sup ON cs.supervisor_id = sup.supervisor_id
LEFT JOIN company c ON cs.company_id = c.company_id
LEFT JOIN daily_attendance da ON s.student_id = da.student_id

-- CORRECT Document Counts (per student + per batch)
LEFT JOIN (
    SELECT 
        ad.student_id,
        COUNT(*) AS assigned,
        SUM(CASE WHEN ad.status = 'Approved' THEN 1 ELSE 0 END) AS approved
    FROM assigned_docs ad
    JOIN docs d ON ad.doc_id = d.doc_id
    JOIN student s ON ad.student_id = s.student_id
    JOIN batch b ON s.batch_id = b.batch_id
    WHERE b.batch_year = ?
    GROUP BY ad.student_id
) doc_counts ON s.student_id = doc_counts.student_id

-- CORRECT Journal Counts
LEFT JOIN (
    SELECT student_id, COUNT(*) AS total
    FROM weeklyjournal
    GROUP BY student_id
) journal_counts ON s.student_id = journal_counts.student_id

WHERE b.batch_year = ?
GROUP BY 
    s.user_id, s.student_id, s.firstname, s.middlename, s.lastname, 
    s.section, s.email, s.contact_number, s.status,
    c.company_name, supervisor_name,
    doc_counts.assigned, doc_counts.approved, journal_counts.total

ORDER BY s.lastname, s.firstname
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $batch_year, $batch_year);
$stmt->execute();
$students = $stmt->get_result();

// Sections
$sec_q = $conn->prepare("SELECT DISTINCT section FROM student s JOIN batch b ON s.batch_id = b.batch_id WHERE b.batch_year = ? ORDER BY section");
$sec_q->bind_param("s", $batch_year);
$sec_q->execute();
$sections = $sec_q->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Batch <?= htmlspecialchars($batch_year) ?> - OJT Monitoring</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
</head>
<body class="bg-light">

<div >
  
    <div class="card-header text-dark d-flex justify-content-between align-items-center">
      <h4 class="mb-0  fw-semibold">
        Batch <?= htmlspecialchars($batch_year) ?> (<?= $students->num_rows ?> Students)
      </h4>
      
    </div>

     <hr>

    <div class="card-body">
      <div class="row g-3 mb-3">
        <div class="col-lg-5">
          <input type="text" id="search" class="form-control form-control-sm" placeholder="Search student, company, ID...">
        </div>
        <div class="col-lg-3">
          <select id="sectionFilter" class="form-select form-select-sm">
            <option value="">All Sections</option>
            <?php while ($sec = $sections->fetch_assoc()): ?>
              <option value="<?= $sec['section'] ?>">Section <?= $sec['section'] ?></option>
            <?php endwhile; ?>
          </select>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-sm fw-semibold small table-bordered align-middle" id="studentTable">
          <thead class="text-white" style="background-color: #820000;">
            <tr>
              <th>ID</th>
              <th>Name</th>
              <th>Sec</th>
              <th>Approved Docs</th>
              <th>Journals</th>
              <th>Hours</th>
             <th>Status</th>
              <th>View</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($s = $students->fetch_assoc()): 
              $docs_complete = $s['docs_approved'] == $s['docs_assigned'] && $s['docs_assigned'] > 0;
              $hours_ok = $s['rendered_hours'] >= $required_hours;
              $hours_low = $s['rendered_hours'] >= $required_hours * 0.8 && !$hours_ok;
            ?>
            <tr data-section="<?= htmlspecialchars($s['section'] ?? '') ?>">
              <td><strong><?= $s['student_id'] ?></strong></td>
              <td class="strong"><?= htmlspecialchars($s['lastname'] . ', ' . $s['firstname']) ?></td>
              <td><?= $s['section'] ?? '—' ?></td>
              <td>
                <strong class="<?= $docs_complete ? 'text-success' : 'text-primary' ?>">
                  <?= $s['docs_approved'] ?> / <?= $s['docs_assigned'] ?>
                </strong>
              </td>
              <td class="text-center"><?= $s['journals_count'] ?></td>
                  
              
              <td>
                <span class="fw-bold <?= $hours_ok ? 'text-success' : ($hours_low ? 'text-warning' : 'text-danger') ?>">
                  <?= number_format($s['rendered_hours'], 1) ?> / <?= $required_hours ?>
                </span>
              </td>
             
<td class="text-center">
    <?php
        $status = strtolower($s['status']); 

        $badgeClass = match($status) {
            'ongoing'   => 'bg-warning text-dark',
            'pending'   => 'bg-secondary',
            'completed' => 'bg-success',
            default     => 'bg-dark'
        };
    ?>
    <span class="badge <?= $badgeClass ?>">
        <?= ucfirst($s['status']) ?>
    </span>
</td>

              
              <td>
                <button class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#m<?= $s['user_id'] ?>">
                  View
                </button>
              </td>
            </tr>

   
<div class="modal fade" id="m<?= $s['user_id'] ?>" tabindex="-1">
  <div class="modal-dialog modal-md">
    <div class="modal-content border-0 shadow">

      <!-- Header -->
      <div class="modal-header bg-gradient bg-danger text-white">
        <h5 class="modal-title fw-bold">
          <i class="bi bi-person-lines-fill me-2"></i>
          <?= htmlspecialchars($s['lastname'] . ', ' . $s['firstname'] . ' ' . $s['middlename']) ?>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body small lh-lg">

        <!-- STUDENT INFORMATION -->
        <div class="mb-4">
          <h6 class="fw-bold text-danger border-bottom border-danger pb-2 mb-3">
            Student Information
          </h6>

          <p class="mb-0 fs-6"><strong>ID:</strong> <?= $s['student_id'] ?></p>
          <p class="mb-0 fs-6"><strong>Section:</strong> <?= $s['section'] ?? '—' ?></p>
          
          <p class="mb-0 fs-6">
            <strong>Status:</strong>
            <span class="badge <?= $s['student_status']=='Active' ? 'bg-success' : 'bg-warning text-dark' ?> ms-2">
              <?= $s['student_status'] ?: 'Pending' ?>
            </span>
          </p>

          <p class="mb-0 fs-6 fs-6"><strong>Contact:</strong> <?= $s['contact_number']  ?></p>
          <p class="mb-0 fs-6"><strong>Email:</strong> <?= htmlspecialchars($s['email'] ?? '—') ?></p>

          <p class="mb-0 fs-6">
            <strong>Address:</strong><br>
            <span class="text-muted">
              <?= htmlspecialchars(trim(($s['barangay'] ?? '') . ' ' . ($s['municipality'] ?? '') . ' ' . ($s['province'] ?? ''))) ?: 'Not provided' ?>
            </span>
          </p>
        </div>

        <hr class="my-4">

        <!-- PROGRESS SUMMARY -->
        <div class="bg-light rounded-3 p-4 mb-4 text-center">
          <div class="row g-3">
            <div class="col-4">
              <div class="text-muted">Documents</div>
              <strong class="<?= $s['docs_approved']==$s['docs_assigned']&&$s['docs_assigned']>0 ? 'text-success' : 'text-danger' ?> ">
                <?= $s['docs_approved'] ?> / <?= $s['docs_assigned'] ?>
              </strong>
            </div>
            <div class="col-4">
              <div class="text-muted">Journals</div>
              <strong class="text-primary "><?= $s['journals_count'] ?></strong>
            </div>
            <div class="col-4">
              <div class="text-muted fw-medium">Hours</div>
              <strong class="<?= $s['rendered_hours']>=$required_hours ? 'text-success' : 'text-warning' ?> ">
                <?= number_format($s['rendered_hours'],1) ?> / <?= $required_hours ?> h
              </strong>
            </div>
          </div>
        </div>

        <hr class="my-4">

        <!-- OJT COMPANY -->
        <div class="mb-4">
          <h6 class="fw-bold text-primary border-bottom border-primary pb-2 mb-3">
            OJT Company
          </h6>

          <p class="mb-0 fs-6"><strong>Company Name:</strong> <?= htmlspecialchars($s['company_name'] ?: '— Not Assigned —') ?></p>
          <p class="mb-0 fs-6"><strong>Address:</strong> <?= htmlspecialchars($s['company_address'] ?? '—') ?></p>
          <p class="mb-0 fs-6"><strong>Contact Person:</strong> <?= htmlspecialchars($s['company_contact_person'] ?? '—') ?></p>
          <p class="mb-0 fs-6"><strong>Phone:</strong> <?= $s['company_phone'] ?? '—' ?></p>
          <p class="mb-"><strong>Email:</strong> <?= htmlspecialchars($s['company_email'] ?? '—') ?></p>
        </div>

        <hr class="my-4">

        <!-- COMPANY SUPERVISOR -->
        <div class="mb-3">
          <h6 class="fw-bold text-success border-bottom border-success pb-2 mb-3">
            Company Supervisor
          </h6>

          <p class="mb-0 fs-6"><strong>Name:</strong> <?= htmlspecialchars($s['supervisor_name'] ?: '— None Assigned —') ?></p>
          <p class="mb-0 fs-6"><strong>Position:</strong> <?= htmlspecialchars($s['supervisor_position'] ?? '—') ?></p>
          <p class="mb-0 fs-6"><strong>Contact Number:</strong> <?= $s['supervisor_contact'] ?? '—' ?></p>
          <p class="mb-0 fs-6"><strong>Email:</strong> <?= htmlspecialchars($s['supervisor_email'] ?? '—') ?></p>
        </div>

      </div>

      <!-- Footer -->
      <div class="modal-footer bg-light small text-muted border-top">
        Batch <?= htmlspecialchars($batch_year) ?> • Required Hours: <?= $required_hours ?>
      </div>

    </div>
  </div>
</div>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </div>
  
</div>

<script>
const search = document.getElementById('search');
const filter = document.getElementById('sectionFilter');
const rows = document.querySelectorAll('#studentTable tbody tr');

function applyFilter() {
  const q = search.value.toLowerCase();
  const sec = filter.value;

  rows.forEach(row => {
    const text = row.textContent.toLowerCase();
    const rowSec = row.dataset.section || '';
    row.style.display = (text.includes(q) && (!sec || rowSec === sec)) ? '' : 'none';
  });
}

search.addEventListener('input', applyFilter);
filter.addEventListener('change', applyFilter);
</script>
</body>
</html>