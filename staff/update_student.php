<?php
include '../db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = $_POST['id'];
    $student_id = $_POST['student_id'];
    $firstname = $_POST['firstname'];
    $middlename = $_POST['middlename'];
    $lastname = $_POST['lastname'];
    $birthdate = $_POST['birthdate'];
    $address = $_POST['address'];
    $section = $_POST['section'];
    $email = $_POST['email'];
    $contact = $_POST['contact_number'];
    $company = $_POST['company_name'];
    $companyaddr = $_POST['company_address'];
    $companyemail = $_POST['company_email'];
    $status = $_POST['status'];

    $sql = "UPDATE students SET 
        student_id='$student_id',
        firstname='$firstname',
        middlename='$middlename',
        lastname='$lastname',
        birthdate='$birthdate',
        address='$address',
        section='$section',
        email='$email',
        contact_number='$contact',
        company_name='$company',
        company_address='$companyaddr',
        company_email='$companyemail',
        status='$status'
        WHERE id='$id'";

    if ($conn->query($sql) === TRUE) {
       header("Location: " . $_SERVER['REQUEST_URI']);
exit;

    } else {
        echo "Error: " . $conn->error;
    }
}
?>
