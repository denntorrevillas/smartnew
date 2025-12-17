<?php
// File: doc_reminder_cron.php
// Run this daily via Cron Job: 0 8 * * * php /path/to/doc_reminder_cron.php

date_default_timezone_set('Asia/Manila');

include '/home/u134897540/domains/smartdocumentor.site/public_html/db.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require './PHPMailer/src/Exception.php';
require './PHPMailer/src/PHPMailer.php';
require './PHPMailer/src/SMTP.php';

// Hostinger SMTP (your working credentials)
define('SMTP_HOST', 'smtp.hostinger.com');
define('SMTP_USER', 'no-reply@smartdocumentor.site');
define('SMTP_PASS', 'SmartDocumentor_080704');
define('SMTP_FROM', 'no-reply@smartdocumentor.site');
define('SMTP_NAME', 'Smart Documentor');

$today = date('Y-m-d');
$reminder_sent = 0;

echo "Document Reminder Cron Started at " . date('Y-m-d H:i:s') . "\n";

// Find assigned docs with deadline in 3 days or less AND reminder not sent yet
$sql = "
    SELECT 
        ad.assigned_id,
        ad.student_id,
        ad.doc_id,
        ad.status,
        ad.file_path,
        d.documentName,
        d.deadline,
        DATEDIFF(d.deadline, '$today') AS days_left,
        s.firstname,
        s.lastname,
        s.email,
        s.student_id,
        b.batch_year
    FROM assigned_docs ad
    JOIN docs d ON ad.doc_id = d.doc_id
    JOIN student s ON ad.student_id = s.student_id
    JOIN batch b ON d.batch_id = b.batch_id
    WHERE b.status = 'Ongoing'
      AND d.deadline >= '$today'
      AND DATEDIFF(d.deadline, '$today') <= 3
      AND ad.status = 'Assigned'  -- Only if not submitted yet
      AND ad.assigned_id NOT IN (SELECT assigned_id FROM reminder_log WHERE reminder_type = 'doc_deadline')  -- Prevent duplicate
    ORDER BY days_left ASC
";

$result = $conn->query($sql);

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $days_left = (int)$row['days_left'];
        $student_name = $row['firstname'] . ' ' . $row['lastname'];
        $doc_name = $row['documentName'];
        $deadline = date('F d, Y', strtotime($row['deadline']));

        // === SEND EMAIL ===
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ];

            $mail->setFrom(SMTP_FROM, SMTP_NAME);
            $mail->addAddress($row['email'], $student_name);
            $mail->isHTML(true);
            $mail->Subject = "REMINDER: Document Submission Deadline Approaching!";

            $mail->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 15px; background: #fff3cd;'>
                    <div style='text-align: center; padding: 20px; background: #dc3545; color: white; border-radius: 12px 12px 0 0;'>
                        <h2>URGENT REMINDER</h2>
                    </div>
                    <div style='padding: 30px; text-align: center;'>
                        <i class='fas fa-exclamation-triangle' style='font-size: 60px; color: #dc3545;'></i>
                        <h3 style='color: #dc3545;'>Hello {$row['firstname']},</h3>
                        <p style='font-size: 18px;'>This is a <strong>final reminder</strong> about your pending document submission.</p>

                        <div style='background: white; padding: 20px; border-radius: 10px; margin: 25px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1);'>
                            <h4 style='color: #820000;'>Document: <strong>$doc_name</strong></h4>
                            <p><strong>Deadline:</strong> $deadline</p>
                            <h2 style='color: #dc3545; margin: 15px 0;'>
                                Only <strong>$days_left day" . ($days_left == 1 ? '' : 's') . "</strong> left!
                            </h2>
                        </div>

                        <p>Please submit this document immediately in your <strong>Smart Documentor Portal</strong> to avoid penalties.</p>
                        <a href='https://smartdocumentor.site/student' style='background:#820000; color:white; padding:12px 30px; text-decoration:none; border-radius:8px; display:inline-block; margin-top:15px;'>
                            Go to Portal Now
                        </a>
                    </div>
                    <div style='text-align: center; padding: 15px; background: #f8d7da; color: #721c24; border-radius: 0 0 12px 12px; font-size: 13px;'>
                        © 2025 Smart Documentor • This is an automated reminder
                    </div>
                </div>
            ";

            $mail->send();
            $reminder_sent++;

            // Log that reminder was sent (to prevent duplicates)
            $conn->query("INSERT INTO reminder_log (assigned_id, reminder_type, sent_at) 
                          VALUES ('{$row['assigned_id']}', 'doc_deadline', NOW())");

            echo "Reminder sent to {$row['email']} - $doc_name ($days_left days left)\n";

        } catch (Exception $e) {
            echo "Email failed for {$row['email']}: {$mail->ErrorInfo}\n";
        }
    }
}

echo "Cron finished. $reminder_sent reminder(s) sent.\n";
$conn->close();
?>