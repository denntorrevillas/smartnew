<?php

include '../db.php';

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

$today = date('Y-m-d');

// Total Ongoing OJT Students
$totalStudents = $conn->query("
    SELECT COUNT(*) as total FROM student s 
    JOIN batch b ON s.batch_id = b.batch_id 
    WHERE b.status = 'Ongoing'
")->fetch_assoc()['total'];

// Students with location today (for map)
$onMap = $conn->query("
    SELECT da.*, s.firstname, s.middlename, s.lastname, s.profile_picture,
           c.company_name, sup.firstName AS sup_fname, sup.lastName AS sup_lname
    FROM daily_attendance da
    JOIN student s ON da.student_id = s.student_id
    JOIN batch b ON s.batch_id = b.batch_id
    LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
    LEFT JOIN company c ON c.company_id = cs.company_id
    WHERE da.date = '$today' AND b.status = 'Ongoing'
      AND da.latitude IS NOT NULL AND da.longitude IS NOT NULL
      AND da.latitude != 0 AND da.longitude != 0
    ORDER BY da.duty_id DESC
")->fetch_all(MYSQLI_ASSOC);

$inDuty = $doneDuty = 0;
foreach ($onMap as $r) {
    $hasIn = $r['amIn'] || $r['pmIn'] || $r['nightIn'];
    $hasOut = $r['amOut'] || $r['pmOut'] || $r['nightOut'];
    if ($hasIn && !$hasOut) $inDuty++;
    elseif ($hasOut) $doneDuty++;
}

// Full list with ALL columns (even without location)
$allStudents = $conn->query("
    SELECT da.*, 
           s.firstname, s.middlename, s.lastname, s.profile_picture,
           c.company_name,
           sup.firstName AS sup_fname, sup.lastName AS sup_lname
    FROM student s
    JOIN batch b ON s.batch_id = b.batch_id
    LEFT JOIN daily_attendance da ON da.student_id = s.student_id AND da.date = '$today'
    LEFT JOIN company_supervisor cs ON cs.student_id = s.student_id AND cs.status = 'Approved'
    LEFT JOIN supervisor sup ON sup.supervisor_id = cs.supervisor_id
    LEFT JOIN company c ON c.company_id = cs.company_id
    WHERE b.status = 'Ongoing'
    ORDER BY s.lastname, s.firstname
");

$studentList = [];
$absent = 0;
while ($row = $allStudents->fetch_assoc()) {
    $studentList[] = $row;
    if (!$row['duty_id']) $absent++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Tracking - SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
       
        #map { height: 70vh; margin-top: 20px; }
       
        .profile-mini { width: 45px; height: 45px; object-fit: cover; border: 1px solid #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.2); }
        .table th { background: #820000; color: white; font-weight: 600; }
        .badge-absent { background: #dc3545; }
        .badge-in-duty { background: #ffc107; color: #000; }
        .badge-done { background: #198754; }
        .badge-no-record { background: #6c757d; }
    </style>
</head>
<body>

<div >
    <h4 class="">
        Live Tracking & Daily Attendance
        <small class="text-muted fs-5">(<?= date("l, F j, Y") ?>)</small>
    </h4>
    <hr>

    <div class="row g-2 mb-4">
        <div class="col-lg-3 col-12">
            <div class="card stats-card bg-primary text-white">
                <div class="card-body text-center">
                    <h5>Total Students</h5>
                    <h3><?= $totalStudents ?></h3>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-12">
            <div class="card stats-card bg-success text-white">
                <div class="card-body text-center">
                    <h5>In Duty Now</h5>
                    <h3><?= $inDuty ?></h3>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-12">
            <div class="card stats-card bg-info text-white">
                <div class="card-body text-center">
                    <h5>Done Today</h5>
                    <h3><?= $doneDuty ?></h3>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-12">
            <div class="card stats-card bg-danger text-white"
            data-bs-toggle="modal" data-bs-target="#attendanceModal">
                <div class="card-body text-center">
                    <h5>Absent</h5>
                    <h3><?= $absent ?></h3>
                    
                </div>
            </div>
        </div>
    </div>

    <div id="map"></div>
</div>

<!-- FULL DAILY ATTENDANCE MODAL (ALL COLUMNS) -->
<div class="modal fade" id="attendanceModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header  text-dark">
                <h5 class="modal-title fw-bold">
                    Daily Attendance Report - <?= date("F j, Y") ?>
                </h5>
                <button type="button" class="btn-close btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm text-nowrap table-bordered small table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Photo</th>
                                <th>Student</th>
                                <th>Company</th>
                                <th>Shift</th>
                                <th>AM In</th>
                                <th>AM Out</th>
                                <th>PM In</th>
                                <th>PM Out</th>
                                <th>Night In</th>
                                <th>Night Out</th>
                                <th>Hours</th>
                              
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentList as $s): 
                                $name = trim($s['firstname'] . ' ' . ($s['middlename'] ? $s['middlename'][0].'. ' : '') . $s['lastname']);
                                $pic = $s['profile_picture'] && file_exists("../uploads/profile/".$s['profile_picture']) 
                                       ? "../uploads/profile/".$s['profile_picture'] : "../assets/img/default-avatar.png";

                                $hasIn = $s['amIn'] || $s['pmIn'] || $s['nightIn'];
                                $hasOut = $s['amOut'] || $s['pmOut'] || $s['nightOut'];
                                $hasLocation = $s['latitude'] && $s['longitude'] && $s['latitude'] != 0;

                                if (!$s['duty_id']) {
                                    $status = 'no-record'; $label = 'No Record';
                                } elseif (!$hasLocation) {
                                    $status = 'no-record'; $label = 'No Location';
                                } elseif ($hasIn && !$hasOut) {
                                    $status = 'in-duty'; $label = 'In Duty';
                                } else {
                                    $status = 'done'; $label = 'Done Duty';
                                }
                            ?>
                            <tr class="<?= $status === 'no-record' ? 'table-danger' : '' ?>">
                                <td><img src="<?= $pic ?>" class="rounded-circle profile-mini" alt=""></td>
                                <td class="fw-semibold"><?= htmlspecialchars($name) ?></td>
                                <td><?= htmlspecialchars($s['company_name'] ?: '') ?></td>
                                <td><span class="badge bg-secondary"><?= $s['shift'] ?: '' ?></span></td>
                                <td><?= $s['amIn']     ? date("h:i:s A", strtotime($s['amIn']))     : '' ?></td>
                                <td><?= $s['amOut']    ? date("h:i:s A", strtotime($s['amOut']))    : '' ?></td>
                                <td><?= $s['pmIn']     ? date("h:i:s A", strtotime($s['pmIn']))     : '' ?></td>
                                <td><?= $s['pmOut']    ? date("h:i:s A", strtotime($s['pmOut']))    : '' ?></td>
                                <td><?= $s['nightIn']  ? date("h:i:s A", strtotime($s['nightIn']))  : '' ?></td>
                                <td><?= $s['nightOut'] ? date("h:i:s A", strtotime($s['nightOut'])) : '' ?></td>
                                <td><strong><?= $s['hoursRendered'] ?: '0' ?> hrs</strong></td>
                                
                                <td>
                                    <span class="badge badge-<?= $status ?> px-3 py-2">
                                        <?= $label ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light justify-content-between">
                <small class="text-muted">Total: <?= count($studentList) ?> students</small>
                <button class="btn btn-danger btn-sm" onclick="window.print()">Print Report</button>
            </div>
        </div>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
    const map = L.map('map').setView([11.2442, 125.0036], 10);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    // Icons
    const greenIcon = L.icon({
        iconUrl: 'https://cdn.rawgit.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-green.png',
        shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.7.1/images/marker-shadow.png',
        iconSize: [25, 41],
        iconAnchor: [12, 41],
        popupAnchor: [1, -34]
    });

    const redIcon = L.icon({
        iconUrl: 'https://cdn.rawgit.com/pointhi/leaflet-color-markers/master/img/marker-icon-2x-red.png',
        shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.7.1/images/marker-shadow.png',
        iconSize: [25, 41],
        iconAnchor: [12, 41],
        popupAnchor: [1, -34]
    });

    const students = <?= json_encode($onMap) ?>;

    // Change this to your school / coordinator office coordinates
    const schoolLatLng = "11.2442,125.0036";   // Example: TUP-Visayas or your campus

    students.forEach(s => {
        const lat = parseFloat(s.latitude);
        const lng = parseFloat(s.longitude);

        if (!isNaN(lat) && !isNaN(lng) && lat !== 0 && lng !== 0) {
            const hasIn  = s.amIn || s.pmIn || s.nightIn;
            const hasOut = s.amOut || s.pmOut || s.nightOut;

            const profileImg = s.profile_picture 
                ? `../uploads/profile/${s.profile_picture}` 
                : `https://ui-avatars.com/api/?name=${encodeURIComponent(s.firstname + ' ' + s.lastname)}&background=820000&color=fff&size=128`;

            // Determine last clock-in/out text
            const lastIn = s.amIn || s.pmIn || s.nightIn || '-';
            const lastOut = s.amOut || s.pmOut || s.nightOut || '-';

            const popupContent = `
                <div class="text-center p-3" style="min-width:220px;">
                    <img src="${profileImg}" class="rounded-circle mb-3 shadow" width="80" height="80" style="object-fit:cover;">
                    <h6 class="fw-bold mb-1">${s.firstname} ${s.middlename ? s.middlename[0]+'.' : ''} ${s.lastname}</h6>
                    <small class="text-muted d-block mb-2">${s.company_name || '—'}</small>

                    <div class="text-start small mb-3">
                        <div><strong>Supervisor:</strong> ${s.sup_fname ? s.sup_fname + ' ' + s.sup_lname : '—'}</div>
                        <div><strong>Shift:</strong> ${s.shift || '—'}</div>
                        <div><strong>Last In:</strong> ${lastIn !== '-' ? new Date('1970-01-01 ' + lastIn).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}) : '-'}</div>
                        <div><strong>Last Out:</strong> ${lastOut !== '-' ? new Date('1970-01-01 ' + lastOut).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}) : '-'}</div>
                        <div><strong>Hours Today:</strong> ${s.hoursRendered || '0'} hrs</div>
                    </div>

                    <div class="d-grid gap-2">
                       
                        <a href="https://www.google.com/maps/dir/?api=1&origin=${schoolLatLng}&destination=${lat},${lng}&travelmode=driving"
                           target="_blank"
                           class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-route me-1"></i> View Route on Google Maps
                        </a>
                    </div>
                </div>`;

            const marker = L.marker([lat, lng], { 
                icon: hasOut ? redIcon : greenIcon 
            }).bindPopup(popupContent).addTo(map);
        }
    });

    // Auto-zoom to fit all markers
    if (students.length > 0) {
        const group = new L.featureGroup(students.map(s => 
            L.marker([s.latitude, s.longitude])
        ));
        map.fitBounds(group.getBounds().pad(0.4));
    }
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>