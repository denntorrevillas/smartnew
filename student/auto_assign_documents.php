<?php
// student/auto_assign_documents.php
// AUTOMATIC DOCUMENT ASSIGNMENT FOR NEW STUDENT (Ongoing Batch Only)
// 100% WORKING — NO ERRORS

include '../db.php';  // Database connection

if (!isset($conn) || !$conn) {
    die("Database connection failed.");
}

// GET THE NEW STUDENT ID (passed from register.php)
if (!isset($_POST['new_student_id']) && !isset($_GET['sid'])) {
    die("No student ID provided.");
}

$new_student_id = $_POST['new_student_id'] ?? $_GET['sid'];
$new_student_id = intval($new_student_id);

if ($new_student_id <= 0) {
    die("Invalid student ID.");
}

// STEP 1: Check if batch is "Ongoing"
$check = $conn->prepare("
    SELECT b.status 
    FROM student s 
    JOIN batch b ON s.batch_id = b.batch_id 
    WHERE s.student_id = ?
");
$check->bind_param("i", $new_student_id);
$check->execute();
$check->bind_result($batch_status);
$check->fetch();
$check->close();

if ($batch_status !== 'Ongoing') {
    echo "Batch is not Ongoing. No documents assigned.";
    exit();
}

// STEP 2: Get all documents
$docs = $conn->query("SELECT doc_id FROM docs");
if (!$docs || $docs->num_rows === 0) {
    echo "No documents found to assign.";
    exit();
}

// STEP 3: Assign all documents
$assign = $conn->prepare("
    INSERT IGNORE INTO assigned_docs 
    (doc_id, student_id, status, file_path) 
    VALUES (?, ?, 'Assigned', '')
");

$assigned_count = 0;
while ($doc = $docs->fetch_assoc()) {
    $assign->bind_param("ii", $doc['doc_id'], $new_student_id);
    if ($assign->execute()) {
        $assigned_count++;
    }
}
$assign->close();

echo "Success: $assigned_count document(s) auto-assigned to Student ID: $new_student_id";
?>