<?php

include '../db.php'; // your database connection

// Ensure user is logged in
if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Staff') {
    header("Location: login.php");
    exit();
}

$faculty_id = $_SESSION['faculty_id'];

// Handle POST (Add Announcement)
if (isset($_POST['post_announcement'])) {
    $title = $conn->real_escape_string($_POST['title']);
    $body = $conn->real_escape_string($_POST['body']);

    // Handle file upload
    $photo = null;
    if (!empty($_FILES['photo']['name'])) {
        $file = $_FILES['photo'];
        $allowedTypes = ['image/jpeg','image/png','image/gif'];
        $maxSize = 10 * 1024 * 1024; // 10MB

        if (!in_array($file['type'], $allowedTypes)) {
            echo "<script>Swal.fire('Error','Invalid file type','error');</script>";
        } elseif ($file['size'] > $maxSize) {
            echo "<script>Swal.fire('Error','File too large','error');</script>";
        } else {
            $photo = uniqid() . '-' . basename($file['name']);
            move_uploaded_file($file['tmp_name'], '../uploads/' . $photo);
        }
    }

    // Insert into database (date_posted handled by DB)
    $sql = "INSERT INTO post_update (faculty_id, title, body, photo) 
            VALUES ('$faculty_id','$title','$body','$photo')";
    if ($conn->query($sql)) {
        echo "<script>
            Swal.fire('Success','Announcement Posted','success').then(() => {
                window.location.href='post_updates.php';
            });
        </script>";
    } else {
        echo "<script>Swal.fire('Error','Failed to post announcement','error');</script>";
    }
}

// Handle POST (Update Announcement)
if (isset($_POST['update_announcement'])) {
    $id = intval($_POST['id']);
    $title = $conn->real_escape_string($_POST['title']);
    $body = $conn->real_escape_string($_POST['body']);

    $photo_update = "";
    if (!empty($_FILES['photo']['name'])) {
        $file = $_FILES['photo'];
        $allowedTypes = ['image/jpeg','image/png','image/gif'];
        $maxSize = 10 * 1024 * 1024;

        if (in_array($file['type'], $allowedTypes) && $file['size'] <= $maxSize) {
            $photo = uniqid() . '-' . basename($file['name']);
            move_uploaded_file($file['tmp_name'], '../uploads/' . $photo);
            $photo_update = ", photo='$photo'";
        }
    }

    $sql = "UPDATE post_update SET title='$title', body='$body' $photo_update WHERE id=$id";
    if ($conn->query($sql)) {
        echo "<script>
            Swal.fire('Success','Announcement Updated','success').then(() => {
                window.location.href='post_updates.php';
            });
        </script>";
    } else {
        echo "<script>Swal.fire('Error','Failed to update announcement','error');</script>";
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
  <title>Post Updates</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<div class="container mt-3">
    <h3>Post Updates</h3>
    <hr>
    <div class="text-end mb-2">
        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#announcement">Add Update</button>
    </div>

    <div class="overflow-auto">
        <table class="table table-sm table-bordered">
            <thead class="text-white" style="background-color:#820000;">
                <th>Title</th>
                <th>Body</th>
                <th>Posted By</th>
                <th>Action</th>
            </thead>
            <tbody>
                <?php if ($result_posts->num_rows > 0): ?>
                    <?php while($row = $result_posts->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['title']) ?></td>
                        <td><?= htmlspecialchars($row['body']) ?></td>
                        <td><?= htmlspecialchars($row['firstname'].' '.$row['lastname']) ?></td>
                        <td class="text-center">
                            <button 
                                class="btn btn-sm editBtn"
                                data-id="<?= $row['id'] ?>"
                                data-title="<?= htmlspecialchars($row['title']) ?>"
                                data-body="<?= htmlspecialchars($row['body']) ?>"
                                data-bs-toggle="modal" 
                                data-bs-target="#editModal">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td class="text-center">No announcements yet</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="announcement" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-md">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <div class="modal-header">
          <h5 class="modal-title">Add Announcement</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-2">
            <label class="form-label mb-0">Upload Photo</label>
            <input type="file" name="photo" class="form-control form-control-sm" accept="image/*">
          </div>
          <div class="mb-2">
            <label class="form-label mb-0">Announcement Title</label>
            <input type="text" name="title" class="form-control form-control-sm" required>
          </div>
          <div class="mb-2">
            <label class="form-label mb-0">Announcement Body</label>
            <textarea name="body" class="form-control" required></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          <button type="submit" name="post_announcement" class="btn btn-primary">Post</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-md">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <div class="modal-header">
          <h5 class="modal-title">Edit Announcement</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="id" id="edit_id">
          <div class="mb-2">
            <label class="form-label mb-0">Upload New Photo (optional)</label>
            <input type="file" name="photo" class="form-control form-control-sm" accept="image/*">
          </div>
          <div class="mb-2">
            <label class="form-label mb-0">Announcement Title</label>
            <input type="text" name="title" id="edit_title" class="form-control form-control-sm" required>
          </div>
          <div class="mb-2">
            <label class="form-label mb-0">Announcement Body</label>
            <textarea name="body" id="edit_body" class="form-control" required></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          <button type="submit" name="update_announcement" class="btn btn-warning">Update</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.editBtn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('edit_id').value = this.dataset.id;
        document.getElementById('edit_title').value = this.dataset.title;
        document.getElementById('edit_body').value = this.dataset.body;
    });
});
</script>
</body>
</html>
