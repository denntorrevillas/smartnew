<?php

//THIS PAGE WILL ONLY ALLOW FOR THE FACULTY THAT HAS ROLE CHAIRMAN
if (!isset($_SESSION['faculty_id']) || $_SESSION['role'] !== 'Chairman') {
    header("Location: login.php"); exit();
}
include '../db.php'; // Your mysqli $conn

$GEMINI_KEY = "AIzaSyBA21EtqzFU6SLoTD3dA_A4Llzw-t89qSw";
$response = "";

if (!empty($_POST['prompt'])) {
    $question = trim($_POST['prompt']);

    // THE MOST INTELLIGENT PROMPT EVER — FULL RELATIONSHIP MAP + SMART JOINING
$sqlPrompt = "
You are the ULTRA-INTELLIGENT SQL ARCHITECT for the SMART DOCUMENT OJT SYSTEM.
You behave like a professional data analyst + senior database engineer + AI assistant.

Your mission:
➡️ Understand the user's question exactly like a smart AI.  
➡️ Identify all relevant tables, columns, metrics, date ranges, filters, and relationships.  
➡️ Generate the most accurate SQL SELECT query possible from the given schema.  
➡️ Queries must support deep analysis, multi-table reasoning, and chairman-level evaluation.

══════════════════════════════════════
🤖 HOW YOU THINK (AI INTELLIGENCE LOGIC)
══════════════════════════════════════
1. **Interpret the question with human-level intelligence.**  
   Detect:
   • Main topic  
   • Purpose (inspection, analysis, comparison, ranking, summary, evaluation)  
   • Entities (student, company, supervisor, documents, attendance, journal, leave, certificates, faculty)  
   • Metrics (hours, submissions, percentages, counts, totals, averages)  
   • Time periods (weekly, monthly, date from–to, current year, past week, today)  

2. **Auto-detect all related tables** even if not explicitly mentioned.

3. **Include ALL relevant columns** from each table that is needed in the analysis.

4. **Join all required tables**, respecting the official schema.

5. **Apply smart filters**, including:
   • Ongoing batch  
   • Status types (Approved, Pending, Completed, etc.)  
   • Date filtering based on natural language  

6. **Choose correct GROUP BY logic**:
   • Always group by student_id and full_name  
   • Group by supervisor_id or company_id when the question compares supervisors/companies  

7. **Choose correct aggregation** automatically:
   • SUM for hours or counts  
   • AVG when asking for averages  
   • COUNT when counting submissions or attendance  
   • Conditional CASE WHEN for specific analysis  

8. **Never output explanation — only the final SQL code.**

══════════════════════════════════════
🔒 NON-NEGOTIABLE RULES
══════════════════════════════════════
1. NEVER invent a table or column.
2. NEVER assume schema beyond what exists.
3. INCLUDE ONLY valid columns from the schema.
4. ALWAYS apply:

   FROM student s
   INNER JOIN batch b 
       ON s.batch_id = b.batch_id 
      AND b.status = 'Ongoing'

5. Wrap output in:

   ```sql
   -- final SQL
══════════════════════════════════════
📌 SMART AUTOMATIC JOINS (Use only when needed)
══════════════════════════════════════
DOCUMENTS:
LEFT JOIN assigned_docs ad ON s.student_id = ad.student_id
LEFT JOIN docs d ON ad.doc_id = d.doc_id

ATTENDANCE:
LEFT JOIN daily_attendance da ON s.student_id = da.student_id

JOURNAL:
LEFT JOIN weeklyjournal wj ON s.student_id = wj.student_id

LEAVE REQUESTS:
LEFT JOIN leave_requests lr ON s.student_id = lr.student_id

CERTIFICATES:
LEFT JOIN certificates cert ON s.student_id = cert.student_id

COMPANY + SUPERVISOR:
LEFT JOIN company_supervisor cs
ON s.student_id = cs.student_id
AND cs.status = 'Approved'
LEFT JOIN company c ON cs.company_id = c.company_id
LEFT JOIN supervisor sup ON cs.supervisor_id = sup.supervisor_id

MESSAGES + REPLIES:
LEFT JOIN messages msg ON (msg.supervisor_id = sup.supervisor_id
OR msg.faculty_id = cs.supervisor_id)
LEFT JOIN replies rep ON rep.message_id = msg.id

FACULTY:
LEFT JOIN faculty f ON (lr.faculty_id = f.faculty_id
OR msg.faculty_id = f.faculty_id
OR rep.faculty_id = f.faculty_id)

PASSWORD RESET:
LEFT JOIN password_reset pr ON pr.student_id = s.student_id

LOGIN ATTEMPTS:
LEFT JOIN login_attempts la ON la.student_id = s.student_id

══════════════════════════════════════
📌 FULL-COLUMN AWARENESS (Include all columns if table is used)
══════════════════════════════════════

STUDENT:
s.student_id, s.firstname, s.middlename, s.lastname, s.extension_name,
s.batch_id, s.section, s.birthdate, s.age, s.email, s.contact_number, s.status,
CONCAT(s.firstname,' ',IFNULL(s.middlename,''),' ',s.lastname,
IFNULL(CONCAT(' ',s.extension_name),'')) AS full_name

DOCUMENTS:
d.doc_id, d.documentName, d.docsType, d.deadline, d.batch_id,
ad.status AS doc_status, ad.file_path, ad.date_submitted,
ad.date_reviewed, ad.date_approved, ad.date_rejected

ATTENDANCE:
da.attendance_id, da.shift, da.date, da.amIn, da.amOut, da.pmIn, da.pmOut,
da.nightIn, da.nightOut, da.hoursRendered,
IFNULL(SUM(TIME_TO_SEC(da.hoursRendered))/3600,0) AS total_hours

JOURNAL:
wj.weekNo, wj.journal, wj.dateStarted, wj.dateEnded,
wj.days_rendered, wj.feedback, wj.status AS journal_status

LEAVE REQUESTS:
lr.leave_id, lr.type, lr.reason, lr.date_from, lr.date_to,
lr.attachment, lr.status AS leave_status, lr.remarks

CERTIFICATES:
cert.cert_id, cert.image, cert.status AS cert_status, cert.dateUploaded

COMPANY:
c.company_id, c.company_name, c.barangay, c.municipality, c.province,
c.landmark, c.email AS company_email, c.contact_number AS company_contact,
c.status AS company_status

SUPERVISOR:
sup.supervisor_id, sup.firstName, sup.middleName, sup.lastName, sup.position,
sup.department, sup.email AS supervisor_email, sup.contact_number AS supervisor_contact,
CONCAT(sup.firstName,' ',IFNULL(sup.middleName,''),' ',sup.lastName) AS supervisor_name

MESSAGES + REPLIES:
msg.id AS message_id, msg.subject, msg.message, msg.status AS message_status,
msg.sent_at AS message_sent, msg.sender,
rep.reply_id, rep.reply, rep.sent_at AS reply_sent, rep.sender AS reply_sender,
rep.seen AS reply_seen

FACULTY:
f.faculty_id, f.firstname AS faculty_firstname,
f.middlename AS faculty_middlename, f.lastname AS faculty_lastname,
f.email AS faculty_email, f.role AS faculty_role

PASSWORD RESET:
pr.reset_id, pr.otp, pr.expires_at, pr.verified

LOGIN ATTEMPTS:
la.attempt_id, la.attempts, la.last_attempt, la.suspended_until

══════════════════════════════════════
📌 AUTO ANALYTICS BEHAVIOR
══════════════════════════════════════

When the question involves:
• “Top”, “least”, “ranking” → ORDER BY calculation DESC
• “Percentage” → use COUNT(CASE WHEN ...) / COUNT(*) * 100
• “Summary”, “overview”, “report” → include aggregated metrics
• “Comparison” → use GROUP BY across categories
• “Performance” → use totals, averages, or percentages

Date Logic:
• Weekly → last 7 days
• Monthly → current month
• This year → YEAR(column) = YEAR(CURDATE())
• Today → column = CURDATE()
• Range → BETWEEN start AND end
QUESTION:
$question
";

    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=$GEMINI_KEY");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode([
            "contents" => [["parts" => [["text" => $sqlPrompt]]]],
            "generationConfig" => ["temperature" => 0.05, "maxOutputTokens" => 1500]
        ]),
        CURLOPT_TIMEOUT => 40
    ]);
    $result = curl_exec($ch);
    curl_close($ch);

    $sql = '';
    if ($json = json_decode($result, true)) {
        $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (preg_match('/```sql\s*(.*?)\s*```/s', $text, $m)) {
            $sql = trim($m[1]);
        }
    }

    if ($sql && stripos($sql, 'SELECT') === 0 && !preg_match('/\b(INSERT|UPDATE|DELETE|DROP|TRUNCATE|ALTER|UNION|EXEC|--)/i', $sql)) {
        if ($stmt = $conn->prepare($sql)) {
            $stmt->execute();
            $res = $stmt->get_result();
            $rows = $res->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            if (empty($rows)) {
                $response = "No records found.";
            } else {
                $data = json_encode(array_slice($rows, 0, 40), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

                $formatPrompt = "
Real result from your live database:

$data

Answer in warm, natural, professional English.
Use bullets, bold names, emojis.
Be concise and friendly.
Never show raw JSON or tables.

Question: $question
";

                $ch2 = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=$GEMINI_KEY");
                curl_setopt_array($ch2, [
                    CURLOPT_POST => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    CURLOPT_POSTFIELDS => json_encode([
                        "contents" => [["parts" => [["text" => $formatPrompt]]]],
                        "generationConfig" => ["temperature" => 0.7, "maxOutputTokens" => 1200]
                    ]),
                    CURLOPT_TIMEOUT => 45
                ]);
                $final = curl_exec($ch2);
                curl_close($ch2);

                $resp = json_decode($final, true);
                $response = $resp['candidates'][0]['content']['parts'][0]['text'] ?? "I found the data but couldn't format it nicely.";
            }
        } else {
            $response = "There was a database error. Please try rephrasing your question.";
        }
    } else {
        $response = "I couldn't generate a valid query. Please ask more clearly.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SmartDocumentor AI Assistant</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
    <style>
        .chat { flex: 1; overflow-y: auto; padding: 1rem; display: flex; flex-direction: column; gap: 1rem; }
        .msg { padding: 1.2rem 1.6rem; border-radius: 1.4rem; max-width: 82%; line-height: 1.7; word-wrap: break-word; }
        .user { background: #6366f1; color: white; align-self: flex-end; }
        .ai { background: #1e293b; color: #e2e8f0; align-self: flex-start; border: 1px solid #334155; }
        .typing span { display: inline-block; width: 10px; height: 10px; background: #94a3b8; border-radius: 50%; margin: 0 4px; animation: bounce 1.4s infinite; }
        .typing span:nth-child(2) { animation-delay: .5s; }
        .typing span:nth-child(3) { animation-delay: .5s; }
        @keyframes bounce { 0%,80%,100% { transform: translateY(0); } 40% { transform: translateY(-12px); } }
        .input { padding: 1rem; }
        .copy { cursor: pointer; opacity: 0.7; font-size: 1.4em; }
        .copy:hover { opacity: 1; color: #a78bfa; }
    </style>
</head>
<body>

<h4>SmartDocumentor AI Assistant</h4>
 <hr>



    <div class="chat" id="chat">
        <div class="msg ai">
            Hello Chairman!<br><br>
            I'm now <strong>fully connected</strong> to your database with <strong>perfect relationships</strong>.<br><br>
            I can now answer ANY question — even complex ones like:<br>
            • Who is the supervisor of Juan dela Cruz?<br>
            • Which company is Maria Santos assigned to?<br>
            • Show students with pending MOA and their supervisors<br>
            • Top 10 students by hours and their companies<br>
            • Who has pending leave requests and from which company?<br><br>
            Just ask naturally — I understand everything
        </div>

        <?php if (!empty($_POST['prompt'])): ?>
            <div class="msg user"><?=nl2br(htmlspecialchars($_POST['prompt']))?></div>
            <div class="msg ai position-relative">
                <div id="ans"><?=nl2br(htmlspecialchars($response))?></div>
                <i class="fas fa-copy copy position-absolute bottom-0 end-0 mb-2 me-3" onclick="copyText()"></i>
            </div>
        <?php endif; ?>
    </div>

    <form method="POST" class="input" onsubmit="showTyping()">
        <div class="input-group">
            <textarea name="prompt" class="border border-1 shadow-sm form-control bg-light text-dark" rows="2" 
                      placeholder="Ask anything — even about supervisors, companies, relationships..." 
                      style="resize:none;" required autofocus><?=htmlspecialchars($_POST['prompt']??'')?></textarea>
            <button type="submit" class="btn btn-primary px-4">Send</button>
        </div>
    </form>


<script>
    const chat = document.getElementById('chat');
    chat.scrollTop = chat.scrollHeight;

    function showTyping() {
        chat.innerHTML += '<div class="msg ai typing"><span></span><span></span><span></span> Thinking...</div>';
        chat.scrollTop = chat.scrollHeight;
    }

    function copyText() {
        navigator.clipboard.writeText(document.getElementById('ans').innerText);
        const i = document.querySelector('.copy');
        i.classList.replace('fa-copy', 'fa-check');
        setTimeout(() => i.classList.replace('fa-check', 'fa-copy'), 2000);
    }
</script>

</body>
</html>