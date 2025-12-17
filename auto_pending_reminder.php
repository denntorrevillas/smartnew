<?php
// auto_pending_reminder.php - FINAL UPGRADED VERSION
date_default_timezone_set('Asia/Manila');

// =================== CONFIG ===================
$CONFIG = [
    'test_email'       => 'denntorrevillas@gmail.com',
    'smtp_host'        => 'smtp.hostinger.com',
    'smtp_user'        => 'no-reply@smartdocumentor.site',
    'smtp_pass'        => 'SmartDocumentor_080704',
    'smtp_from_name'   => 'SmartDocumentor OJT',
    'dashboard_url'    => 'https://smartdocumentor.site/faculty/dashboard.php',
    'delay_per_email'  => 3,
    'db_path'          => '/home/u134897540/domains/smartdocumentor.site/public_html/db.php',
    'log_dir'          => './logs'
];

if (!is_dir($CONFIG['log_dir'])) mkdir($CONFIG['log_dir'], 0777, true);
if (!file_exists($CONFIG['db_path'])) die("ERROR: db.php not found!\n");

require $CONFIG['db_path'];
require './PHPMailer/src/Exception.php';
require './PHPMailer/src/PHPMailer.php';
require './PHPMailer/src/SMTP.php';
use PHPMailer\PHPMailer\PHPMailer;

$test_mode = isset($_GET['test']);
$start_time = microtime(true);

// =================== HTML OUTPUT HEADER ===================
echo "<!DOCTYPE html>
<html><head>
<title>Daily Reminder - Sending...</title>
<meta charset='utf-8'>
<style>
    body { background:#000; color:#0f0; font-family: Consolas, monospace; padding:20px; }
    .box { background:#111; padding:25px; border-radius:12px; border:1px solid #333; max-width:1000px; margin:auto; }
    h1 { text-align:center; color:#0f0; }
    .log { background:#000; padding:20px; border:1px solid #0f0; height:600px; overflow-y:auto; }
    .success { color:#0f0; }
    .error { color:#ff4466; }
    .info { color:#aaff88; }
</style>
</head><body>
<div class='box'>
<h1>DAILY PENDING REQUESTS REMINDER</h1>
<div class='log'>";

echo "Started: " . date('Y-m-d H:i:s') . "<br>";
echo "Mode: " . ($test_mode ? "<span class='info'>TEST MODE</span>" : "LIVE MODE") . "<br><br>";

// =================== GET FACULTY EMAILS ===================
$faculty_emails = [];
$res = $conn->query("SELECT email FROM faculty WHERE email IS NOT NULL AND email!='' AND email!='000'");
while ($row = $res->fetch_assoc()) {
    if (filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
        $faculty_emails[] = $row['email'];
    }
}

if ($test_mode || empty($faculty_emails)) {
    $faculty_emails = [$CONFIG['test_email']];
    echo "Using test email: <strong>{$CONFIG['test_email']}</strong><br><br>";
}

echo "Total emails: <strong>" . count($faculty_emails) . "</strong><br>";
echo str_repeat("─", 80) . "<br>";

// =================== PENDING COUNTS ===================
$pending = [
    'supervisor_requests'  => 0,
    'transfer_requests'    => 0,
    'company_approvals'    => 0,
    'supervisors'          => 0,
    'transferred_status'   => 0,
    'unresolved_messages'  => 0,
    'docs_submitted'       => 0,
    'docs_reviewed'        => 0,
];

$pending['supervisor_requests']  = $conn->query("SELECT COUNT(*) FROM company_supervisor WHERE status='Pending'")->fetch_row()[0];
$pending['transfer_requests']    = $conn->query("SELECT COUNT(*) FROM company_transfer_request WHERE status='Pending'")->fetch_row()[0];
$pending['company_approvals']    = $conn->query("SELECT COUNT(*) FROM company WHERE status='Pending'")->fetch_row()[0];
$pending['supervisors']          = $conn->query("SELECT COUNT(*) FROM supervisor WHERE status='Pending'")->fetch_row()[0];

// NEW COUNTS
$pending['transferred_status']   = $conn->query("SELECT COUNT(*) FROM company_supervisor WHERE status='Transferred'")->fetch_row()[0];
$pending['unresolved_messages']  = $conn->query("SELECT COUNT(*) FROM messages WHERE resolve_status!='Resolved'")->fetch_row()[0];
$pending['docs_submitted']       = $conn->query("SELECT COUNT(*) FROM assigned_docs WHERE status='Submitted'")->fetch_row()[0];
$pending['docs_reviewed']        = $conn->query("SELECT COUNT(*) FROM assigned_docs WHERE status='Reviewed'")->fetch_row()[0];

$total_pending = array_sum($pending);

echo "<strong>Pending Overview:</strong><br>";
foreach ($pending as $k => $v) {
    echo " • " . ucfirst(str_replace('_', ' ', $k)) . ": <strong>$v</strong><br>";
}
echo str_repeat("═", 80) . "<br><br>";

if ($total_pending == 0) {
    echo "<span class='info'>All clear! No pending items today.</span>";
    echo "</div></div></body></html>";
    exit;
}

// =================== SEND EMAILS ===================
$mail = new PHPMailer(true);
$mail->isSMTP();
$mail->Host = $CONFIG['smtp_host'];
$mail->SMTPAuth = true;
$mail->Username = $CONFIG['smtp_user'];
$mail->Password = $CONFIG['smtp_pass'];
$mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
$mail->Port = 587;
$mail->setFrom($CONFIG['smtp_user'], $CONFIG['smtp_from_name']);
$mail->isHTML(true);
$mail->Subject = "Daily Pending OJT Notifications – $total_pending Items";
$mail->Body = email_body($pending);

$sent = 0;

foreach ($faculty_emails as $i => $email) {
    $mail->clearAddresses();
    $mail->addAddress($email);
    $num = str_pad($i + 1, 2, '0', STR_PAD_LEFT);

    try {
        $mail->send();
        echo "<span class='success'>[$num] SENT → $email</span><br>";
        $sent++;
    } catch (Exception $e) {
        echo "<span class='error'>[$num] FAILED → $email</span><br>Error: {$mail->ErrorInfo}<br>";
    }

    echo "     Waiting {$CONFIG['delay_per_email']} secs...<br><br>";
    flush();
    if ($i < count($faculty_emails) - 1) sleep($CONFIG['delay_per_email']);
}

// =================== FINISH ===================
$time_taken = round(microtime(true) - $start_time, 1);

echo str_repeat("═", 80) . "<br>";
echo "<strong>FINISHED!</strong><br>";
echo "Sent: <strong>$sent / " . count($faculty_emails) . "</strong><br>";
echo "Total pending items: <strong>$total_pending</strong><br>";
echo "Time: <strong>{$time_taken}s</strong><br>";
echo "Completed: " . date('Y-m-d H:i:s') . "<br>";

error_log("[" . date('Y-m-d H:i:s') . "] Sent $sent emails | Pending: $total_pending\n", 3, $CONFIG['log_dir'] . "/cron.log");

echo "<br><span class='info'>Log saved to cron.log</span><br>";
echo "</div></div></body></html>";


// =================== EMAIL TEMPLATE ===================
function email_body($p) {
    return "
    <div style='font-family:Arial; padding:20px; background:#fff4f4; border:2px solid #820000; border-radius:12px;'>
        <h2 style='color:#820000; text-align:center;'>Daily Pending Reminder</h2>
        <p>Good day, Faculty!</p>

        <table style='width:100%; border-collapse: collapse; margin:20px 0;'>
            <tr style='background:#820000; color:white;'>
                <th style='padding:12px'>Request Type</th>
                <th style='padding:12px'>Count</th>
            </tr>

            <tr><td style='padding:12px;'>Supervisor Requests</td><td style='padding:12px; text-align:center;'>{$p['supervisor_requests']}</td></tr>
            <tr><td style='padding:12px;'>Company Transfer Requests</td><td style='padding:12px; text-align:center;'>{$p['transfer_requests']}</td></tr>
            <tr><td style='padding:12px;'>New Company Approvals</td><td style='padding:12px; text-align:center;'>{$p['company_approvals']}</td></tr>
            <tr><td style='padding:12px;'>Supervisor Registrations</td><td style='padding:12px; text-align:center;'>{$p['supervisors']}</td></tr>

            <tr><td style='padding:12px;'>Transferred Supervisor Status</td><td style='padding:12px; text-align:center;'>{$p['transferred_status']}</td></tr>
            <tr><td style='padding:12px;'>Unresolved Messages</td><td style='padding:12px; text-align:center;'>{$p['unresolved_messages']}</td></tr>
            <tr><td style='padding:12px;'>Documents Submitted (Waiting Review)</td><td style='padding:12px; text-align:center;'>{$p['docs_submitted']}</td></tr>
            <tr><td style='padding:12px;'>Documents Reviewed (Waiting Approval)</td><td style='padding:12px; text-align:center;'>{$p['docs_reviewed']}</td></tr>
        </table>

        <div style='text-align:center; margin-top:20px;'>
            <a href='https://smartdocumentor.site/faculty/dashboard.php'
               style='background:#820000; color:white; padding:14px 30px; border-radius:50px; text-decoration:none; font-size:16px;'>
               Review All Items
            </a>
        </div>

        <p style='text-align:center; margin-top:15px; font-size:13px; color:#666;'>
            Auto-generated reminder • " . date('l, F d, Y') . "
        </p>
    </div>
    ";
}
?>
