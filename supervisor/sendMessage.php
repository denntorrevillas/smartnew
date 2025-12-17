<?php
include '../db.php';

if (!isset($_SESSION['supervisor_id'])) {
    header("Location: login.php"); exit();
}
$supervisor_id = $_SESSION['supervisor_id'];

/* GET SUPERVISOR INFO */
$sup_info = $conn->query("SELECT firstName, lastName, profile_picture FROM supervisor WHERE supervisor_id = $supervisor_id")->fetch_assoc();

/* GET CHAIRMAN INFO (assuming only one active chairman) */
$chairman = $conn->query("SELECT faculty_id, firstName, lastName, profile_picture FROM faculty WHERE role = 'chairman' AND status = 'active' LIMIT 1")->fetch_assoc();
if (!$chairman) die("No active Chairman found.");

/* SEND NEW MESSAGE TO CHAIRMAN */
if (isset($_POST['send_new_message'])) {
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);

    if ($subject && $message) {
        // Insert message into database
        $stmt = $conn->prepare("
            INSERT INTO messages (faculty_id, supervisor_id, subject, message, status, sender, seen, sent_at)
            VALUES (?, ?, ?, ?, 'Sent', 'supervisor', 0, NOW())
        ");
        $stmt->bind_param("iiss", $chairman['faculty_id'], $supervisor_id, $subject, $message);
        $stmt->execute();
        $message_id = $stmt->insert_id; // Get the inserted message ID
        $stmt->close();

        // === SEND EMAIL NOTIFICATION TO CHAIRMAN ===
        // Fetch chairman's email and name
        $chair_stmt = $conn->prepare("
            SELECT firstname, lastname, email 
            FROM faculty 
            WHERE faculty_id = ?
        ");
        $chair_stmt->bind_param("i", $chairman['faculty_id']);
        $chair_stmt->execute();
        $chair_result = $chair_stmt->get_result();
        $chairman_info = $chair_result->fetch_assoc();
        $chair_stmt->close();

        $chairman_name  = trim($chairman_info['firstname'] . ' ' . $chairman_info['lastname']);
        $chairman_email = $chairman_info['email'];

        if (!empty($chairman_email) && filter_var($chairman_email, FILTER_VALIDATE_EMAIL)) {
            require '../PHPMailer/src/Exception.php';
            require '../PHPMailer/src/PHPMailer.php';
            require '../PHPMailer/src/SMTP.php';

            $mail = new PHPMailer\PHPMailer\PHPMailer(true);

            try {
                // SMTP Configuration (Hostinger - as per your previous setup)
                $mail->isSMTP();
                $mail->Host       = 'smtp.hostinger.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'no-reply@smartdocumentor.site';
                $mail->Password   = 'SmartDocumentor_080704';
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                // Recipients
                $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor Messaging System');
                $mail->addAddress($chairman_email, $chairman_name);
                $mail->addReplyTo('no-reply@smartdocumentor.site', 'No Reply');

                // Email content
                $mail->isHTML(true);
                $mail->Subject = "New Message from Supervisor: " . htmlspecialchars($subject);

                // Fetch supervisor name for email
                $sup_stmt = $conn->prepare("SELECT firstName, lastName FROM supervisor WHERE supervisor_id = ?");
                $sup_stmt->bind_param("i", $supervisor_id);
                $sup_stmt->execute();
                $sup_result = $sup_stmt->get_result();
                $sup_info = $sup_result->fetch_assoc();
                $sup_stmt->close();

                $supervisor_name = trim($sup_info['firstName'] . ' ' . $sup_info['lastName']);

                $mail->Body = "
                    <h3>Hello {$chairman_name},</h3>
                    <p>You have received a <strong>new message</strong> from your OJT Supervisor:</p>
                    <div style='background:#f8f9fa; padding:20px; border-radius:10px; border-left:5px solid #0d6efd; margin:20px 0;'>
                        <p><strong>From:</strong> {$supervisor_name} (Supervisor)</p>
                        <p><strong>Subject:</strong> " . htmlspecialchars($subject) . "</p>
                        <hr>
                        <p><strong>Message:</strong></p>
                        <p style='white-space: pre-wrap;'>" . nl2br(htmlspecialchars($message)) . "</p>
                    </div>
                    <p>Please log in to the SmartDocumentor to view and reply to this message.</p>
                    <br>
                    <p>Best regards,<br><strong>SmartDocumentor Messaging System</strong></p>
                ";

                $mail->send();
            } catch (Exception $e) {
                error_log("PHPMailer Error (New Message ID: $message_id): " . $mail->ErrorInfo);
                // Don't block success if email fails
            }
        }

        // Success feedback
        echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Message Sent!",
                text: "Your message has been sent successfully. The Chairman has been notified via email.",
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
            Swal.fire("Error", "Subject and message are required.", "error");
            </script>
        ';
    }
}

/* SEND REPLY */
if (isset($_POST['send_reply'])) {
    $message_id = (int)$_POST['message_id'];
    $reply = trim($_POST['reply']);

    if ($reply && $message_id) {
        // Insert reply into database
        $stmt = $conn->prepare("
            INSERT INTO replies (message_id, supervisor_id, faculty_id, reply, sender, seen, sent_at) 
            VALUES (?, ?, ?, ?, 'supervisor', 0, NOW())
        ");
        $stmt->bind_param("iiis", $message_id, $supervisor_id, $chairman['faculty_id'], $reply);
        $stmt->execute();
        $reply_id = $stmt->insert_id; // Get inserted reply ID
        $stmt->close();

        // Update message status to 'Replied'
        $conn->query("UPDATE messages SET status='Replied' WHERE id = $message_id");

        // === SEND EMAIL NOTIFICATION TO CHAIRMAN ===
        // Fetch chairman's email and name
        $chair_stmt = $conn->prepare("
            SELECT firstname, lastname, email 
            FROM faculty 
            WHERE faculty_id = ?
        ");
        $chair_stmt->bind_param("i", $chairman['faculty_id']);
        $chair_stmt->execute();
        $chair_result = $chair_stmt->get_result();
        $chairman_info = $chair_result->fetch_assoc();
        $chair_stmt->close();

        $chairman_name  = trim($chairman_info['firstname'] . ' ' . $chairman_info['lastname']);
        $chairman_email = $chairman_info['email'];

        // Fetch original message subject for context
        $msg_stmt = $conn->prepare("SELECT subject FROM messages WHERE id = ?");
        $msg_stmt->bind_param("i", $message_id);
        $msg_stmt->execute();
        $msg_result = $msg_stmt->get_result();
        $original_subject = $msg_result->fetch_assoc()['subject'] ?? 'No Subject';
        $msg_stmt->close();

        // Fetch supervisor name
        $sup_stmt = $conn->prepare("SELECT firstName, lastName FROM supervisor WHERE supervisor_id = ?");
        $sup_stmt->bind_param("i", $supervisor_id);
        $sup_stmt->execute();
        $sup_result = $sup_stmt->get_result();
        $sup_info = $sup_result->fetch_assoc();
        $sup_stmt->close();

        $supervisor_name = trim($sup_info['firstName'] . ' ' . $sup_info['lastName']);

        if (!empty($chairman_email) && filter_var($chairman_email, FILTER_VALIDATE_EMAIL)) {
            require '../PHPMailer/src/Exception.php';
            require '../PHPMailer/src/PHPMailer.php';
            require '../PHPMailer/src/SMTP.php';

            $mail = new PHPMailer\PHPMailer\PHPMailer(true);

            try {
                // SMTP Configuration (Hostinger)
                $mail->isSMTP();
                $mail->Host       = 'smtp.hostinger.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'no-reply@smartdocumentor.site';
                $mail->Password   = 'SmartDocumentor_080704';
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                // Recipients
                $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor Messaging System');
                $mail->addAddress($chairman_email, $chairman_name);
                $mail->addReplyTo('no-reply@smartdocumentor.site', 'No Reply');

                // Email content
                $mail->isHTML(true);
                $mail->Subject = "Re: " . htmlspecialchars($original_subject);

                $mail->Body = "
                    <h3>Hello {$chairman_name},</h3>
                    <p>You have received a <strong>new reply</strong> from your OJT Supervisor:</p>
                    <div style='background:#f8f9fa; padding:20px; border-radius:10px; border-left:5px solid #0d6efd; margin:20px 0;'>
                        <p><strong>From:</strong> {$supervisor_name} (Supervisor)</p>
                        <p><strong>Original Subject:</strong> " . htmlspecialchars($original_subject) . "</p>
                        <hr>
                        <p><strong>Reply:</strong></p>
                        <p style='white-space: pre-wrap;'>" . nl2br(htmlspecialchars($reply)) . "</p>
                    </div>
                    <p>Please log in to the SmartDocumentor to view the full conversation and respond if needed.</p>
                    <br>
                    <p>Best regards,<br><strong>SmartDocumentor Messaging System</strong></p>
                ";

                $mail->send();
            } catch (Exception $e) {
                error_log("PHPMailer Error (Reply ID: $reply_id): " . $mail->ErrorInfo);
                // Email failure doesn't block reply saving
            }
        }

        // Success feedback
        echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Reply Sent!",
                text: "Your reply has been sent successfully. The Chairman has been notified via email.",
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
            Swal.fire("Error", "Reply message is required.", "error");
            </script>
        ';
    }
}
/* ALL THREADS (including ones started by supervisor) */
$threads = $conn->query("
    SELECT m.id, m.subject, m.sent_at, m.resolve_status, m.sender AS original_sender,
           f.firstName, f.lastName, f.profile_picture AS chair_pic
    FROM messages m
    JOIN faculty f ON m.faculty_id = f.faculty_id
    WHERE m.supervisor_id = $supervisor_id
    GROUP BY m.id
    ORDER BY MAX(m.sent_at) DESC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Messages - Supervisor</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body{background:#f9f9f9;font-family:system-ui,-apple-system,sans-serif}
    .msg-item{border-bottom:1px solid #eee;padding:16px 0;cursor:pointer;transition:.2s}
    .msg-item:hover{background:#f0f0f0}
    .chat-you{background:#0d6efd;color:white}
    .chat-them{background:#e9ecef;color:black}
    .chat-bubble{max-width:78%;padding:12px 16px;border-radius:20px;display:inline-block;word-wrap:break-word}
    .avatar{width:44px;height:44px;object-fit:cover;border-radius:50%}
  </style>
</head>
<body>
<div>

  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0 fw-semibold">Messages</h4>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newMsgModal">New Message</button>
  </div>
  <hr>

  <?php if ($threads->num_rows == 0): ?>
    <p class="text-center text-muted py-5">No messages yet. Send one to the Chairman!</p>
  <?php else: while ($t = $threads->fetch_assoc()): 
      $msg_id = $t['id'];
      $chairName = $t['firstName'].' '.$t['lastName'];
  ?>
    <div class="msg-item" data-bs-toggle="modal" data-bs-target="#thread<?=$msg_id?>">
      <div class="d-flex align-items-center">
        <img src="../uploads/profile/<?=htmlspecialchars($t['chair_pic']?:'default_chairman.png')?>" class="avatar me-3">
        <div class="flex-grow-1">
          <strong><?=htmlspecialchars($chairName)?> (Chairman)</strong>
          <div class="text-truncate" style="max-width:280px"><strong><?=htmlspecialchars($t['subject'])?></strong></div>
        </div>
       <div class="d-flex flex-column" >
           <small class="text-muted"><?=date("M d", strtotime($t['sent_at']))?></small>
        <?php
$badgeClass = ($t['resolve_status'] === 'Resolved') 
              ? 'bg-success' 
              : 'bg-warning text-dark';
?>
<span class="badge <?=$badgeClass?>">
    <?=htmlspecialchars($t['resolve_status'])?>
</span>
       </div>

      </div>
    </div>

    <!-- THREAD MODAL -->
    <div class="modal fade" id="thread<?=$msg_id?>">
      <div class="modal-dialog  modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header border-1">
            <div class="d-flex align-items-center">
              <img src="../uploads/profile/<?=htmlspecialchars($t['chair_pic']?:'default.png')?>" class="avatar me-3">
              <h6 class="mb-0"><?=htmlspecialchars($chairName)?> (Chairman)</h6>
            </div>
            <button class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <?php
// Mark chairman messages as seen when Supervisor opens the thread
$conn->query("UPDATE messages 
              SET seen = 1 
              WHERE id = $msg_id 
              AND sender = 'faculty'");

$conn->query("UPDATE replies 
              SET seen = 1 
              WHERE message_id = $msg_id 
              AND sender = 'faculty'");
?>

          <div class="modal-body" style="max-height:70vh;">
            <?php
            $all = $conn->query("
                SELECT 'msg' AS type, subject, message AS content, sent_at, sender FROM messages WHERE id=$msg_id
                UNION ALL
                SELECT 'rep', NULL, reply, sent_at, sender FROM replies WHERE message_id=$msg_id
                ORDER BY sent_at
            ");
            while ($m = $all->fetch_assoc()):
              $isYou = $m['sender'] === 'supervisor';
            ?>
            <div class="d-flex mb-4 <?=$isYou?'justify-content-end':'justify-content-start'?>">
              <?php if (!$isYou): ?>
                <img src="../uploads/profile/<?=htmlspecialchars($t['chair_pic']?:'default.png')?>" class="rounded-circle me-3" width="40" height="40">
              <?php endif; ?>
              <div class="chat-bubble <?=$isYou?'chat-you':'chat-them'?>">
                <?php if ($m['type']==='msg'): ?><strong><?=htmlspecialchars($m['subject'])?></strong><br><?php endif; ?>
                <?=nl2br(htmlspecialchars($m['content']))?>
                <div class="small mt-2 <?=$isYou?'text-white opacity-75':'text-muted'?>">
    <?=$isYou?'You':$chairName?> • <?=date("M d, h:i A", strtotime($m['sent_at']))?>

    <?php if ($isYou): ?>
        <?php if ($m['type'] === 'msg'): ?>
            <?php 
            $seen = $conn->query("SELECT seen FROM messages WHERE id=$msg_id")->fetch_assoc()['seen'];
            if ($seen == 1): ?>
                <span class="text-info ms-2">Seen</span>
            <?php endif; ?>

        <?php else: ?>
            <?php
            $seenR = $conn->query("SELECT seen FROM replies 
                                   WHERE message_id=$msg_id AND reply='".$conn->real_escape_string($m['content'])."' 
                                   ORDER BY reply_id DESC LIMIT 1")
                                   ->fetch_assoc()['seen'];
            if ($seenR == 1): ?>
                <span class="text-info ms-2">Seen</span>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

              </div>
              <?php if ($isYou): ?>
                <img src="../uploads/profile/<?=htmlspecialchars($sup_info['profile_picture']?:'default.png')?>" class="rounded-circle ms-3" width="40" height="40">
              <?php endif; ?>
            </div>
            <?php endwhile; ?>
          </div>
          <div class="p-3 border-top bg-white">
            <form method="POST">
              <input type="hidden" name="message_id" value="<?=$msg_id?>">
              <div class="input-group">
                <textarea name="reply" class="form-control" rows="2" placeholder="Type your reply..." required></textarea>
                <button name="send_reply" class="btn btn-primary">Send</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  <?php endwhile; endif; ?>
</div>

<!-- NEW MESSAGE MODAL (Supervisor → Chairman) -->
<div class="modal fade" id="newMsgModal">
  <div class="modal-dialog">
    <form method="POST">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Send Message to Chairman</h5>
          <button class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info small mb-3">
            To: <strong><?=htmlspecialchars($chairman['firstName'].' '.$chairman['lastName'])?></strong> (Active Chairman)
          </div>
          <div class="mb-3">
            <label class="form-label">Subject</label>
            <input type="text" name="subject" class="form-control" required>
          </div>
          <div>
            <label class="form-label">Message</label>
            <textarea name="message" class="form-control" rows="6" required></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button name="send_new_message" class="btn btn-primary">Send Message</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  document.querySelectorAll('[data-bs-toggle="modal"]').forEach(e => 
    e.addEventListener('click', () => setTimeout(() => 
      document.querySelector(e.dataset.bsTarget + ' .modal-body')?.scrollTop = 99999, 100)
    )
  );
</script>
</body>
</html>