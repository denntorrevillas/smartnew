<?php

require_once '../db.php'; // assuming you have this

if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php");
    exit();
}

$faculty_id = $_SESSION['faculty_id'];

// Handle Add Announcement
if (isset($_POST['post_announcement'])) {
    $title = $conn->real_escape_string($_POST['title']);
    $body  = $conn->real_escape_string($_POST['body']);
    $date_posted = date('Y-m-d H:i:s');

    $photo = null;
    if (!empty($_FILES['photo']['name'])) {
        $file = $_FILES['photo'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        $maxSize = 10 * 1024 * 1024; // 10MB

        if (!in_array($file['type'], $allowedTypes)) {
            echo "<script>Swal.fire('Error','Invalid file type. Only JPG, PNG, GIF allowed.','error');</script>";
        } elseif ($file['size'] > $maxSize) {
            echo "<script>Swal.fire('Error','File too large. Max 10MB.','error');</script>";
        } else {
            $photo = uniqid('post_') . '-' . basename($file['name']);
            if (move_uploaded_file($file['tmp_name'], '../uploads/updates/' . $photo)) {
                // success
            } else {
                $photo = null;
                echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Failed to upload photo",
                      text: "Overized photo",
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
    }

    $sql = "INSERT INTO post_update (faculty_id, title, body, photo, date_posted) 
            VALUES ('$faculty_id', '$title', '$body', " . ($photo ? "'$photo'" : "NULL") . ", '$date_posted')";

    if ($conn->query($sql)) {
        echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Update Posted",
                    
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
                      title: "Failed to post update",
                     
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
    }
}

// Handle Edit Announcement
if (isset($_POST['edit_announcement'])) {
    $id    = (int)$_POST['id'];
    $title = $conn->real_escape_string($_POST['title']);
    $body  = $conn->real_escape_string($_POST['body']);

    // Fetch old photo to delete if new one is uploaded
    $oldPhotoQuery = $conn->query("SELECT photo FROM post_update WHERE id = $id");
    $oldPhoto = $oldPhotoQuery->fetch_assoc()['photo'];

    $photo = $oldPhoto; // keep old if no new upload

    if (!empty($_FILES['photo']['name'])) {
        $file = $_FILES['photo'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        $maxSize = 10 * 1024 * 1024;

        if (!in_array($file['type'], $allowedTypes) || $file['size'] > $maxSize) {
            echo "<script>Swal.fire('Error','Invalid or too large photo.','error');</script>";
        } else {
            $photo = uniqid('post_') . '-' . basename($file['name']);
            if (move_uploaded_file($file['tmp_name'], '../uploads/updates/' . $photo)) {
                // Delete old photo if exists
                if ($oldPhoto && file_exists('../uploads/updates/' . $oldPhoto)) {
                    unlink('../uploads/updates/' . $oldPhoto);
                }
            } else {
                $photo = $oldPhoto; // fallback
            }
        }
    }

    $sql = "UPDATE post_update 
            SET title = '$title', body = '$body', photo = " . ($photo ? "'$photo'" : "NULL") . " 
            WHERE id = $id AND faculty_id = '$faculty_id'";

    if ($conn->query($sql)) {
        echo '
                  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                  <script>
                  Swal.fire({
                      title: "Update Edited",
                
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
                      title: "Failed to edit update",
                      text: "Email sent",
                      icon: "success"
                  }).then(function() {
                      // Optional: redirect after clicking OK
                      window.location.href = "";
                  });
                  </script>
                  ';
              exit(); 
    }
}

// Fetch all posts
$sql_posts = "SELECT p.*, u.firstname, u.lastname 
              FROM post_update p
              INNER JOIN faculty u ON p.faculty_id = u.faculty_id
              ORDER BY p.date_posted DESC";
$result_posts = $conn->query($sql_posts);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Post Updates</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<div class="container mt-4">
    <h3 class="mb-4">Post Updates</h3>
    <hr>
    <div class="text-end mb-3">
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addAnnouncementModal">
            <i class="fas fa-plus"></i> Add Update
        </button>
    </div>

    <div class="table-responsive">
        <table class="table table-sm small fw-semibold table-bordered align-middle">
            <thead class="text-white" style="background-color:#820000;">
                <tr>
                    <th>Title</th>
                    <th>Body</th>
                    <th>Posted By</th>
                    <th>Date Posted</th>
                    <th width="100" class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_posts->num_rows > 0): ?>
                    <?php while($row = $result_posts->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['title']) ?></td>
                        <td><?= nl2br(htmlspecialchars(substr($row['body'], 0, 100))) ?><?= strlen($row['body']) > 100 ? '...' : '' ?></td>
                        <td><?= htmlspecialchars($row['firstname'] . ' ' . $row['lastname']) ?></td>
                        <td><?= date('M d, Y H:i', strtotime($row['date_posted'])) ?></td>
                        <td class="text-center">
                            <button class="btn btn-warning btn-sm" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#editAnnouncementModal"
                                    onclick='fillEditModal(<?= json_encode($row) ?>)'>
                                <i class="fas fa-pen-to-square"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="5" class="text-center py-4">No announcements yet</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Announcement Modal -->
<div class="modal fade" id="addAnnouncementModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Announcement</h5>
                    <button type="button" class="btn btn-sm btn-sm btn-sm,-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Upload Photo <small class="text-muted">(Optional)</small></label>
                        <input type="file" name="photo" class="form-control form-control-sm" accept="image/*">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Body <span class="text-danger">*</span></label>
                        <textarea name="body" class="form-control form-control-sm" rows="5" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-sm btn-sm, btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="post_announcement" class="btn btn-sm btn-primary">Post Announcement</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Announcement Modal -->
<div class="modal fade" id="editAnnouncementModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Announcement</h5>
                    <button type="button" class="btn btn-sm btn-sm btn-sm,-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 text-center" id="current_photo_container" style="display:none;">
                        <label>Current Photo:</label><br>
                        <img id="current_photo" src="" alt="Current" style="max-height:200px; border-radius:8px;">
                        <br><small class="text-muted">Upload new photo to replace</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Upload New Photo <small class="text-muted">(Optional)</small></label>
                        <input type="file" name="photo" class="form-control form-control-sm" accept="image/*">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="edit_title" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Body <span class="text-danger">*</span></label>
                        <textarea name="body" id="edit_body" class="form-control form-control-sm" rows="5" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-sm btn-sm, btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_announcement" class="btn btn-sm btn-success">Update Announcement</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function fillEditModal(data) {
    document.getElementById('edit_id').value = data.id;
    document.getElementById('edit_title').value = data.title;
    document.getElementById('edit_body').value = data.body;

    const photoContainer = document.getElementById('current_photo_container');
    const photoImg = document.getElementById('current_photo');

    if (data.photo) {
        photoImg.src = '../uploads/updates/' + data.photo;
        photoContainer.style.display = 'block';
    } else {
        photoContainer.style.display = 'none';
    }
}
</script>
</body>
</html>