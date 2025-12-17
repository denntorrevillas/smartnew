<?php
session_start();
require_once '../db.php';
if (!isset($_SESSION['student_id'])) { header('Location: login.php'); exit(); }
$student_id = (int)$_SESSION['student_id'];
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Journal Summary</title>
    <style>
        body{font-family:Arial,sans-serif;margin:40px;}
        .week{margin-bottom:30px;}
        .week h3{margin:0 0 5px;}
        img{max-width:100%;height:auto;margin-top:10px;}
        hr{border:0;border-top:1px dashed #aaa;margin:20px 0;}
    </style>
</head>
<body>
<h1 style="text-align:center;">Weekly Journal Summary</h1>

<?php
$stmt = $conn->prepare("SELECT * FROM weeklyjournal WHERE student_id=? ORDER BY weekNo ASC");
$stmt->bind_param('i',$student_id);
$stmt->execute();
$res = $stmt->get_result();
while($r=$res->fetch_assoc()): ?>
<div class="week">
    <h3>Week <?=$r['weekNo']?></h3>
    <p><strong>Date Started:</strong> <?=date('F j, Y',strtotime($r['dateStarted']))?></p>
    <p><strong>Date Ended:</strong> <?=date('F j, Y',strtotime($r['dateEnded']))?></p>
    <p><?=nl2br(htmlspecialchars($r['journal']))?></p>
    <?php if($r['image'] && file_exists("../uploads/journals/".$r['image'])): ?>
        <img src="../uploads/journals/<?=$r['image']?>" alt="Week <?=$r['weekNo']?>">
    <?php endif; ?>
    <hr>
</div>
<?php endwhile; ?>
</body>
</html>