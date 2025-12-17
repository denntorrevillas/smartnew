<?php
include '../db.php';

if (!isset($_SESSION['faculty_id'])) {
    header("Location: HOME.php"); exit();
}
$faculty_id = $_SESSION['faculty_id'];
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
/* SEND NEW MESSAGE */
if (isset($_POST['send_new_message'])) {
    $supervisor_id = (int)$_POST['supervisor_id'];
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);

    if ($supervisor_id && $subject && $message) {
        // Insert message
        $stmt = $conn->prepare("
            INSERT INTO messages (faculty_id, supervisor_id, subject, message, status, sender, sent_at) 
            VALUES (?, ?, ?, ?, 'Sent', 'faculty', NOW())
        ");
        $stmt->bind_param("iiss", $faculty_id, $supervisor_id, $subject, $message);
        $stmt->execute();
        $message_id = $stmt->insert_id;
        $stmt->close();

        // === SEND EMAIL TO SUPERVISOR ===
        $sup_stmt = $conn->prepare("SELECT firstName, lastName, email FROM supervisor WHERE supervisor_id = ?");
        $sup_stmt->bind_param("i", $supervisor_id);
        $sup_stmt->execute();
        $sup_result = $sup_stmt->get_result();
        $supervisor = $sup_result->fetch_assoc();
        $sup_stmt->close();

        $supervisor_name  = trim($supervisor['firstName'] . ' ' . $supervisor['lastName']);
        $supervisor_email = $supervisor['email'];

        // Get faculty name
        $fac_stmt = $conn->prepare("SELECT firstname, lastname FROM faculty WHERE faculty_id = ?");
        $fac_stmt->bind_param("i", $faculty_id);
        $fac_stmt->execute();
        $fac_result = $fac_stmt->get_result();
        $faculty = $fac_result->fetch_assoc();
        $fac_stmt->close();

        $faculty_name = trim($faculty['firstname'] . ' ' . $faculty['lastname']);

        if (!empty($supervisor_email) && filter_var($supervisor_email, FILTER_VALIDATE_EMAIL)) {
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.hostinger.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'no-reply@smartdocumentor.site';
                $mail->Password   = 'SmartDocumentor_080704';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;  // SSL
                $mail->Port       = 465;                          // SSL Port

                $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor System');
                $mail->addAddress($supervisor_email, $supervisor_name);

                $mail->isHTML(true);
                $mail->Subject = "New Message from Chairman: " . htmlspecialchars($subject);

                $mail->Body = "
                    <h3>Hello {$supervisor_name},</h3>
                    <p>You have received a <strong>new message</strong> from the Chairman:</p>
                    <div style='background:#f8f9fa;padding:20px;border-radius:10px;border-left:5px solid #0d6efd;margin:20px 0;'>
                        <p><strong>From:</strong> {$faculty_name} (Chairman)</p>
                        <p><strong>Subject:</strong> " . htmlspecialchars($subject) . "</p>
                        <hr>
                        <p><strong>Message:</strong></p>
                        <p style='white-space: pre-wrap;'>" . nl2br(htmlspecialchars($message)) . "</p>
                    </div>
                    <p>Please log in to <strong>SmartDocumentor</strong> to view and reply.</p>
                    <br>
                    <p>Best regards,<br><strong>SmartDocumentor System</strong></p>
                ";

                $mail->send();
            } catch (Exception $e) {
                error_log("PHPMailer Error (Message ID: $message_id): " . $mail->ErrorInfo);
            }
        }

        echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Message Sent!",
                text: "Your message has been sent. The supervisor has been notified via email.",
                icon: "success"
            }).then(() => window.location.href = "");
            </script>
        ';
        exit();
    }
}

/* SEND REPLY - Faculty to Supervisor */
if (isset($_POST['send_reply'])) {
    $message_id = (int)$_POST['message_id'];
    $supervisor_id = (int)$_POST['supervisor_id'];
    $reply = trim($_POST['reply']);

    if ($reply && $message_id && $supervisor_id) {
        // Insert reply
        $stmt = $conn->prepare("
            INSERT INTO replies (message_id, supervisor_id, faculty_id, reply, sender, seen, sent_at) 
            VALUES (?, ?, ?, ?, 'faculty', 0, NOW())
        ");
        $stmt->bind_param("iiis", $message_id, $supervisor_id, $faculty_id, $reply);
        $stmt->execute();
        $reply_id = $stmt->insert_id;
        $stmt->close();

        // Update original message status
        $conn->query("UPDATE messages SET status='Replied' WHERE id = $message_id");

        // === SEND EMAIL TO SUPERVISOR ===
        $sup_stmt = $conn->prepare("SELECT firstName, lastName, email FROM supervisor WHERE supervisor_id = ?");
        $sup_stmt->bind_param("i", $supervisor_id);
        $sup_stmt->execute();
        $sup_result = $sup_stmt->get_result();
        $supervisor = $sup_result->fetch_assoc();
        $sup_stmt->close();

        $supervisor_name  = trim($supervisor['firstName'] . ' ' . $supervisor['lastName']);
        $supervisor_email = $supervisor['email'];

        // Get original subject
        $msg_stmt = $conn->prepare("SELECT subject FROM messages WHERE id = ?");
        $msg_stmt->bind_param("i", $message_id);
        $msg_stmt->execute();
        $msg_result = $msg_stmt->get_result();
        $original_subject = $msg_result->fetch_assoc()['subject'] ?? 'No Subject';
        $msg_stmt->close();

        // Get faculty name
        $fac_stmt = $conn->prepare("SELECT firstname, lastname FROM faculty WHERE faculty_id = ?");
        $fac_stmt->bind_param("i", $faculty_id);
        $fac_stmt->execute();
        $fac_result = $fac_stmt->get_result();
        $faculty = $fac_result->fetch_assoc();
        $fac_stmt->close();

        $faculty_name = trim($faculty['firstname'] . ' ' . $faculty['lastname']);

        if (!empty($supervisor_email) && filter_var($supervisor_email, FILTER_VALIDATE_EMAIL)) {
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.hostinger.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'no-reply@smartdocumentor.site';
                $mail->Password   = 'SmartDocumentor_080704';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $mail->Port       = 465;

                $mail->setFrom('no-reply@smartdocumentor.site', 'SmartDocumentor System');
                $mail->addAddress($supervisor_email, $supervisor_name);

                $mail->isHTML(true);
                $mail->Subject = "Re: " . htmlspecialchars($original_subject);

                $mail->Body = "
                    <h3>Hello {$supervisor_name},</h3>
                    <p>The Chairman has <strong>replied</strong> to your message:</p>
                    <div style='background:#f8f9fa;padding:20px;border-radius:10px;border-left:5px solid #0d6efd;margin:20px 0;'>
                        <p><strong>From:</strong> {$faculty_name} (Chairman)</p>
                        <p><strong>Original Subject:</strong> " . htmlspecialchars($original_subject) . "</p>
                        <hr>
                        <p><strong>Reply:</strong></p>
                        <p style='white-space: pre-wrap;'>" . nl2br(htmlspecialchars($reply)) . "</p>
                    </div>
                    <p>Please log in to <strong>SmartDocumentor</strong> to view the full conversation.</p>
                    <br>
                    <p>Best regards,<br><strong>SmartDocumentor System</strong></p>
                ";

                $mail->send();
            } catch (Exception $e) {
                error_log("PHPMailer Error (Reply ID: $reply_id): " . $mail->ErrorInfo);
            }
        }

        echo '
            <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
            <script>
            Swal.fire({
                title: "Reply Sent!",
                text: "Your reply has been sent. The supervisor has been notified via email.",
                icon: "success"
            }).then(() => window.location.href = "");
            </script>
        ';
        exit();
    }
}


/* ALL SUPERVISORS FOR DROPDOWN */
$supervisors = $conn->query("SELECT s.supervisor_id, s.firstName, s.lastName, c.company_name 
    FROM supervisor s 
    LEFT JOIN company_supervisor cs ON s.supervisor_id=cs.supervisor_id 
    LEFT JOIN company c ON cs.company_id=c.company_id 
    ORDER BY s.lastName");

/* ALL THREADS – now includes supervisor_id properly */
$threads = $conn->query("
    SELECT m.id, m.subject, m.sent_at, m.supervisor_id,
    m.resolve_status,
           s.firstName, s.lastName, s.profile_picture,
           COALESCE(c.company_name, 'No Company') AS company_name
    FROM messages m
    JOIN supervisor s ON m.supervisor_id = s.supervisor_id
    LEFT JOIN company_supervisor cs ON s.supervisor_id = cs.supervisor_id
    LEFT JOIN company c ON cs.company_id = c.company_id
    WHERE m.faculty_id = $faculty_id OR m.sender = 'faculty'
    GROUP BY m.id
    ORDER BY MAX(m.sent_at) DESC
");

if (isset($_POST['mark_resolved'])) {
    $message_id = (int)$_POST['message_id'];
    $conn->query("UPDATE messages SET resolve_status='Resolved' WHERE id=$message_id");
    echo "<script>window.location='';</script>"; exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Messages - Chairman</title>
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
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newMsg">New Message</button>
  </div>
  <hr>

  <?php if ($threads->num_rows == 0): ?>
    <p class="text-center text-muted py-5">No messages yet.</p>
  <?php else: while ($t = $threads->fetch_assoc()): 
      $msg_id = $t['id'];
      $sup_id = $t['supervisor_id'];
      $supName = $t['firstName'].' '.$t['lastName'];
  ?>
    <div class="msg-item" data-bs-toggle="modal" data-bs-target="#thread<?=$msg_id?>">
      <div class="d-flex align-items-center">
        <img src="../uploads/profile/<?=htmlspecialchars($t['profile_picture']?:'default.png')?>" class="avatar me-3">
        <div class="flex-grow-1">
          <strong><?=htmlspecialchars($supName)?></strong>
          <small class="text-muted d-block"><?=htmlspecialchars($t['company_name'])?></small>
          <div class="text-truncate" style="max-width:280px"><strong><?=htmlspecialchars($t['subject'])?></strong></div>
        </div>
       <div class="d-flex flex-column">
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

    <!-- THREAD MODAL – FIXED: supervisor_id is now available -->
    <div class="modal fade" id="thread<?=$msg_id?>">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header border-0">
            <div class="d-flex align-items-center">
              <img src="../uploads/profile/<?=htmlspecialchars($t['profile_picture']?:'default.png')?>" class="avatar me-3">
             
              <div>
                <h6 class="mb-0"><?=htmlspecialchars($supName)?></h6>
                <small class="text-muted"><?=htmlspecialchars($t['company_name'])?></small>
              </div>
            </div>
            <button class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body" style="max-height:70vh;">
            <?php
            $all = $conn->query("
                SELECT 'msg' AS type, subject, message AS content, sent_at, sender FROM messages WHERE id=$msg_id
                UNION ALL
                SELECT 'rep', NULL, reply, sent_at, sender FROM replies WHERE message_id=$msg_id
                ORDER BY sent_at
            ");
            while ($m = $all->fetch_assoc()):
              $isYou = $m['sender'] === 'faculty';
            ?>
            <div class="d-flex mb-4 <?=$isYou?'justify-content-end':'justify-content-start'?>">
              <?php if (!$isYou): ?>
                <img src="../uploads/profile/<?=htmlspecialchars($t['profile_picture']?:'default.png')?>" class="rounded-circle me-3" width="40" height="40">
              <?php endif; ?>
              <div class="chat-bubble <?=$isYou?'chat-you':'chat-them'?>">
                <?php if ($m['type']==='msg' && $m['subject']): ?><strong><?=htmlspecialchars($m['subject'])?></strong><br><?php endif; ?>
                <?=nl2br(htmlspecialchars($m['content']))?>
               <div class="small mt-2 <?=$isYou?'text-white opacity-75':'text-muted'?>">
    <?=$isYou?'You':$supName?> • <?=date("M d, h:i A", strtotime($m['sent_at']))?>

    <?php if($isYou): ?>
        <?php if($m['type']=='msg'): 
              // fetch seen
              $seenQ = $conn->query("SELECT seen FROM messages WHERE id=$msg_id")->fetch_assoc()['seen'];
        ?>
            <?php if($seenQ==1): ?>
                <span class="text-info ms-2">Seen</span>
            <?php endif; ?>
        <?php else: 
            // for reply bubble
            $seenR = $conn->query("SELECT seen FROM replies WHERE reply='$m[content]' LIMIT 1")->fetch_assoc()['seen'];
        ?>
            <?php if($seenR==1): ?>
                <span class="text-info ms-2">Seen</span>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

              </div>
              <?php if ($isYou): ?>
                <img src="../uploads/profile/default.png" class="rounded-circle ms-3" width="40" height="40">
              <?php endif; ?>
            </div>
            <?php endwhile; ?>
          </div>

                
           <form method="POST" class="ms-2 mb-2">
                          <input type="hidden" name="message_id" value="<?=$msg_id?>">
                          <?php
                              $rs = $conn->query("SELECT resolve_status FROM messages WHERE id=$msg_id")->fetch_assoc()['resolve_status'];
                              if ($rs === 'Unresolved'):
                          ?>
                              <button name="mark_resolved" class="btn btn-success btn-sm">
                                  ✔ Mark as Resolved
                              </button>
                          <?php else: ?>
                              <button class="btn btn-outline-success btn-sm" disabled>
                                  ✔ Resolved
                              </button>
                          <?php endif; ?>
                      </form>

          <!-- REPLY FORM – NOW WORKS WITHOUT ERRORS -->
          <div class="p-3 border-top bg-white">
            <form method="POST">
              <input type="hidden" name="message_id" value="<?=$msg_id?>">
              <input type="hidden" name="supervisor_id" value="<?=$sup_id?>">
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

<!-- NEW MESSAGE MODAL -->
<div class="modal fade" id="newMsg">
  <div class="modal-dialog"><form method="POST">
    <div class="modal-content">
      <div class="modal-header"><h5>New Message</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <select name="supervisor_id" class="form-select mb-3" required>
          <option value="">-- Select Supervisor --</option>
          <?php while ($s = $supervisors->fetch_assoc()): ?>
            <option value="<?=$s['supervisor_id']?>">
              <?=htmlspecialchars($s['lastName'].', '.$s['firstName'])?> <?= $s['company_name'] ? ' - '.$s['company_name'] : '' ?>
            </option>
          <?php endwhile; $supervisors->data_seek(0); ?>
        </select>
        <input type="text" name="subject" class="form-control mb-3" placeholder="Subject" required>
        <textarea name="message" class="form-control" rows="6" placeholder="Message" required></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button name="send_new_message" class="btn btn-primary">Send Message</button>
      </div>
    </div>
  </form></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  document.querySelectorAll('[data-bs-toggle="modal"]').forEach(e => 
    e.addEventListener('click', () => setTimeout(() => 
      document.querySelector(e.dataset.bsTarget + ' .modal-body').scrollTop = 99999, 100)
    )
  );
</script>
</body>
</html>