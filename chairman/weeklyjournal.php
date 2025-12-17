<?php
include '../db.php';
if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}
// --- Get all students from Ongoing batches with Supervisor & Company ---
$sql = "
   SELECT 
    s.student_id,
    s.firstname,
    s.middlename,
    s.lastname,
    s.section,
    b.batch_year,
    
    -- Total journals submitted by this student
    COALESCE(j.submitted_count, 0) AS journals_submitted,
    
    -- Supervisor name (first one if multiple)
    COALESCE(
        GROUP_CONCAT(
            DISTINCT CONCAT(
                TRIM(CONCAT(sup.firstName, ' ', COALESCE(sup.middleName, ''), ' ', sup.lastName))
            ) 
            SEPARATOR ', '
        ), 
        'No Supervisor Assigned'
    ) AS supervisor_name,
    
    -- Company name (first one if multiple)
    COALESCE(
        GROUP_CONCAT(DISTINCT c.company_name SEPARATOR ', '), 
        'No Company Assigned'
    ) AS company_name

FROM student s
JOIN batch b ON s.batch_id = b.batch_id

-- Journals count per student
LEFT JOIN (
    SELECT student_id, COUNT(*) AS submitted_count 
    FROM weeklyjournal 
    GROUP BY student_id
) j ON s.student_id = j.student_id

-- Company & Supervisor (may have multiple, so we group them)
LEFT JOIN company_supervisor cs ON s.student_id = cs.student_id AND cs.status = 'Approved'
LEFT JOIN supervisor sup ON cs.supervisor_id = sup.supervisor_id
LEFT JOIN company c ON cs.company_id = c.company_id

WHERE b.status = 'Ongoing'

GROUP BY 
    s.student_id,
    s.firstname,
    s.middlename,
    s.lastname,
    s.section,
    b.batch_year,
    j.submitted_count

ORDER BY 
    s.lastname ASC, 
    s.firstname ASC";

$result = $conn->query($sql);
$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}

// Get distinct sections
$sections_result = $conn->query("
    SELECT DISTINCT s.section 
    FROM student s
    JOIN batch b ON s.batch_id = b.batch_id
    WHERE b.status = 'Ongoing' AND s.section IS NOT NULL AND s.section != ''
    ORDER BY s.section
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Weekly Journal Monitoring</title>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="https://kit.fontawesome.com/a2e0bf0a4c.js" crossorigin="anonymous"></script>
  <style>
    .table thead { background-color: #820000; color: white; }
  
    .journal-image { max-width: 100%; max-height: 400px; border-radius: 8px; margin: 10px 0; box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
    #noResults { display: none; }
    .supervisor-name { font-size: 0.9rem; }
  </style>
</head>
<body>

<div >
  <h4 class="mb-4"> Weekly Journal Monitoring</h4>
  <hr>

  <!-- Dynamic Search & Filter -->
  <div class="filter-card mb-4">
    <div class="row g-3 align-items-center">
      <div class="col-sm-6">
        <label class="form-label fw-bold">
          Search Student
        </label>
        <input type="text" id="searchInput" class="form-control form-control-sm" 
               placeholder="Type Student ID, Name, Supervisor, or Company..." autocomplete="off">
      </div>
      <div class="col-sm-4">
        <label class="form-label fw-bold">
         </i> Filter by Section
        </label>
        <select id="sectionFilter" class="form-select form-select-sm">
          <option value="">All Sections</option>
          <?php while ($sec = $sections_result->fetch_assoc()): ?>
            <option value="<?= htmlspecialchars($sec['section']) ?>">
              <?= htmlspecialchars($sec['section']) ?>
            </option>
          <?php endwhile; ?>
        </select>
      </div>
    </div>
  </div>

  <!-- Results Table -->
  <div class="table-responsive">
    <table class="table table-sm small text-nowrap table-bordered table-hover align-middle " id="studentTable">
      <thead class="text-white text-center align-middle">
        <tr>
          <th>Student ID</th>
          <th>Full Name</th>
          <th>Section</th>
          <th>Supervisor</th>
          <th>Company</th>
          <th>Journals Submitted</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="tableBody">
        <?php foreach ($students as $student): 
          $supervisor = trim($student['supervisor_name']  );
          $supervisor = $supervisor === ',' ? 'Not Assigned' : ($supervisor ?: 'Not Assigned');
          $company = $student['company_name'] ?: 'Not Assigned';
        ?>
          <tr data-section="<?= htmlspecialchars($student['section'] ?? '') ?>"
              data-supervisor="<?= htmlspecialchars($supervisor) ?>"
              data-company="<?= htmlspecialchars($company) ?>">
            <td class="text-center fw-bold"><?= htmlspecialchars($student['student_id']) ?></td>
            <td class="student-name"><?= htmlspecialchars($student['lastname'] . ', ' . $student['firstname'] . ' ' . $student['middlename']) ?></td>
            <td class="text-center"><?= htmlspecialchars($student['section'] ?? 'N/A') ?></td>
            <td class="text-center supervisor-name">
              <span ><?= $supervisor ?></span>
            </td>
            <td class="text-center">
              <?=htmlspecialchars($company) ?>
            </td>
            <td class="text-center">
              <span class="badge bg-primary"><?= $student['journals_submitted'] ?></span>
            </td>
            <td class="text-center">
              <button type="button" class="btn btn-primary btn-sm" 
                      data-bs-toggle="modal" 
                      data-bs-target="#journalsModal<?= $student['student_id'] ?>">
                <i class="fa-solid fa-eye"></i>
              </button>
            </td>
          </tr>

          <!-- Modal: Weekly Journals (unchanged) -->
          <div class="modal fade" id="journalsModal<?= $student['student_id'] ?>" tabindex="-1">
            <div class="modal-dialog modal-xl">
              <div class="modal-content">
                <div class="modal-header">
                  <h5 class="modal-title">
                    Journals - <?= htmlspecialchars($student['lastname'] . ', ' . $student['firstname']) ?>
                    <small>(ID: <?= $student['student_id'] ?> | <?= $student['section'] ?>)</small>
                  </h5>
                  <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                  <?php
                  $sid = $student['student_id'];
                  $jstmt = $conn->prepare("
                    SELECT weekNo, journal, feedback, dateStarted, dateEnded, 
                           days_rendered, image, status
                    FROM weeklyjournal WHERE student_id = ? ORDER BY weekNo ASC
                  ");
                  $jstmt->bind_param("s", $sid);
                  $jstmt->execute();
                  $jresult = $jstmt->get_result();

                  if ($jresult->num_rows > 0):
                    while ($j = $jresult->fetch_assoc()):
                  ?>
                    <div class="card mb-3">
                      <div class="card-header text-white bg-primary d-flex justify-content-between">
                        <strong>Week <?= $j['weekNo'] ?></strong>
                        <span class="badge bg-light text-dark"><?= ucfirst($j['status'] ?? 'pending') ?></span>
                      </div>
                      <div class="card-body">
                        <div class="row">
                          <div class="col-md-7">
                            <p><strong>Date:</strong> <?= date('F j, Y', strtotime($j['dateStarted'])) ?> - <?= date('F j, Y', strtotime($j['dateEnded'])) ?></p>
                            <p><strong>Days Rendered:</strong> <?= $j['days_rendered'] ?></p>
                            <hr>
                            <h6>Journal Entry</h6>
                            <textarea class="form-control" rows="6" readonly><?= htmlspecialchars($j['journal']) ?></textarea>
                          </div>
                          <div class="col-md-5">
                            <?php if (!empty($j['image'])): ?>
                              <h6>Proof of Activity</h6>
                              <img src="../uploads/journals/<?= htmlspecialchars($j['image']) ?>" 
                                   class="journal-image img-fluid" alt="Week <?= $j['weekNo'] ?>">
                            <?php else: ?>
                              <p class="text-muted mt-5"><em>No image uploaded</em></p>
                            <?php endif; ?>
                          </div>
                        </div>
                      </div>
                    </div>
                  <?php endwhile; else: ?>
                    <div class="alert alert-info text-center p-4">
                      <i class="fa-solid fa-info-circle fa-3x mb-3"></i><br>
                      No weekly journals submitted yet.
                    </div>
                  <?php endif; ?>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div id="noResults" class="text-center py-5">
      <i class="fa-solid fa-search fa-4x text-muted mb-4"></i>
      <h4 class="text-muted">No students found.</h4>
    </div>
  </div>
</div>


<script>
// Enhanced Real-time Filtering (now includes Supervisor & Company)
const searchInput = document.getElementById('searchInput');
const sectionFilter = document.getElementById('sectionFilter');
const tableBody = document.getElementById('tableBody');
const rows = tableBody.querySelectorAll('tr');
const noResults = document.getElementById('noResults');

function filterTable() {
    const searchTerm = searchInput.value.toLowerCase().trim();
    const selectedSection = sectionFilter.value;

    let visibleCount = 0;

    rows.forEach(row => {
        const studentId = row.cells[0].textContent.toLowerCase();
        const fullName = row.cells[1].textContent.toLowerCase();
        const section = row.getAttribute('data-section') || '';
        const supervisor = row.getAttribute('data-supervisor').toLowerCase();
        const company = row.getAttribute('data-company').toLowerCase();

        const matchesSearch = 
            studentId.includes(searchTerm) || 
            fullName.includes(searchTerm) ||
            supervisor.includes(searchTerm) ||
            company.includes(searchTerm);

        const matchesSection = selectedSection === '' || section === selectedSection;

        if (matchesSearch && matchesSection) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    noResults.style.display = visibleCount === 0 ? 'block' : 'none';
}

searchInput.addEventListener('input', filterTable);
sectionFilter.addEventListener('change', filterTable);

function clearFilters() {
    searchInput.value = '';
    sectionFilter.value = '';
    filterTable();
}

filterTable(); // Initial load
</script>

</body>
</html>