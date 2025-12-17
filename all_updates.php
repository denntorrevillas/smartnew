
<?php
include './db.php';


// Fetch latest 6 announcements
$sql = "SELECT p.*, u.firstname, u.lastname 
        FROM post_update p
        INNER JOIN faculty u ON p.faculty_id = u.faculty_id
        ORDER BY p.date_posted DESC
       ";
$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="../styles/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
</head>
<body>
    <div class="d-flex align-items-center sticky-top mb-4 justify-content-between py-3 px-3" style="background-color:#820000;">
  <div class="col-lg-2 col-8">
    <img class="img-fluid" src="./assets/logo.png" alt="">
  </div>
  

</div>

<div class="text-center mb-4">
    <h2>All Updates</h2>
</div>


<div class="d-flex flex-wrap gap-4 px-4 justify-content-center">
    <?php if ($result && $result->num_rows > 0): ?>
        <?php while($row = $result->fetch_assoc()): ?>
            <?php $modalId = "updateModal".$row['id']; ?>

            <!-- Card (whole card clickable) -->
            <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                <div class="card h-100 "
                     role="button"
                     data-bs-toggle="modal"
                     data-bs-target="#<?= $modalId ?>">

                    <!-- Image -->
                    <?php if (!empty($row['photo'])): ?>
                        <img class="card-img-top" 
                             src="./uploads/<?= htmlspecialchars($row['photo']) ?>" 
                             alt="Update Image"
                             style="height:200px; object-fit:cover;">
                    <?php else: ?>
                        <img class="card-img-top" 
                             src="./assets/ctulogo.png" 
                             alt="No Image"
                             style="height:200px; object-fit:cover;">
                    <?php endif; ?>

                    <!-- Card Body -->
                    <div class="card-body d-flex flex-column">
                        <h5 class="card-title" style="color:#820000;">
                            <?= htmlspecialchars($row['title']) ?>
                        </h5>
                        <p class="card-text"
                           style="-webkit-line-clamp: 2; -webkit-box-orient: vertical; display: -webkit-box; overflow: hidden;">
                            <?= htmlspecialchars($row['body']) ?>
                        </p>
                        <small class="text-muted mt-auto">
                            Posted by <?= htmlspecialchars($row['firstname'].' '.$row['lastname']) ?><br>
                            <?= date("M d, Y", strtotime($row['date_posted'])) ?>
                        </small>
                    </div>
                </div>
            </div>

            <!-- Modal (same UI as card, expanded) -->
  <div class="modal fade" id="<?= $modalId ?>" tabindex="-1" aria-labelledby="<?= $modalId ?>Label" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">

      <!-- Modal Header -->
      <div class="modal-header">
        <h5 class="modal-title" id="<?= $modalId ?>Label" style="color:#820000;">
          <?= htmlspecialchars($row['title']) ?>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <!-- Modal Body -->
      <div class="modal-body">
        <!-- Image -->
        <img src="<?php 
            if (!empty($row['photo'])) { 
                echo './uploads/' . htmlspecialchars($row['photo']); 
            } else { 
                echo './assets/ctulogo.png'; 
            } 
        ?>" 
        class="img-fluid mb-3 rounded" 
        alt="Update Image"
        style="max-height:350px; object-fit:cover; width:100%;">

        <!-- Body Content -->
        <p style="text-align:justify; line-height:1.6;">
          <?= nl2br(htmlspecialchars($row['body'])) ?>
        </p>
      </div>

      <!-- Modal Footer -->
      <div class="modal-footer">
        <small class="text-muted">
          Posted by <strong><?= htmlspecialchars($row['firstname'].' '.$row['lastname']) ?></strong>
          on <?= date("F d, Y h:i A", strtotime($row['date_posted'])) ?>
        </small>
      </div>
      
    </div>
  </div>
</div>

            

        <?php endwhile; ?>
    <?php else: ?>
        <p class="text-muted">No updates yet.</p>
    <?php endif; ?>
</div>



<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4" crossorigin="anonymous"></script>

</body>
</html>