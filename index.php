<?php
include './db.php';

$sql = "SELECT p.*, u.firstname, u.lastname 
        FROM post_update p
        INNER JOIN faculty u ON p.faculty_id = u.faculty_id
        ORDER BY p.date_posted DESC LIMIT 6";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
   <style>
    :root { 
        --maroon: #820000; 
        --light: #f8f9fa; 
    }

    body { 
        background: var(--light); 
        font-family: 'Segoe UI', sans-serif; 
        color: #333; 
        line-height: 1.7; 
    }

    /* Navbar */
    .sticky-top { 
        background: var(--maroon) !important; 
        box-shadow: 0 2px 8px rgba(0,0,0,0.08); 
    }

    .nav-link { 
        color: white !important; 
        font-weight: 500; 
        transition: 0.2s; 
    }
    .nav-link:hover { 
        opacity: 0.9;
    }

    /* Hero Section */
    .hero-section { 
        background: white; 
        padding: 4rem 0; 
    }

    /* Update Cards */
    .update-card {
        border: none; 
        border-radius: 14px; 
        overflow: hidden;
        box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        transition: transform 0.25s, box-shadow 0.25s;
        cursor: pointer;
    }

    .update-card:hover { 
        transform: translateY(-6px); 
        box-shadow: 0 10px 20px rgba(0,0,0,0.08);
    }

    .update-card img {
        height: 200px; 
        object-fit: cover; 
        transition: transform 0.35s;
    }

    .update-card:hover img { 
        transform: scale(1.03); 
    }

    /* CTA Button */
    .btn-cta {
        background: var(--maroon); 
        color: white; 
        padding: 12px 36px; 
        border-radius: 40px;
        font-weight: 600; 
        transition: 0.25s; 
        text-decoration: none; 
        display: inline-block;
    }

    .btn-cta:hover { 
        background: #6b0000; 
        transform: translateY(-2px);
    }

    /* Titles */
    h2 { 
        color: var(--maroon); 
        
    }

    /* Info Card */
    .info-card {
        background: white; 
        padding: 2rem; 
        border-radius: 14px;
        box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        transition: transform 0.25s;
    }

    .info-card:hover { 
        transform: translateY(-4px); 
    }

    /* Modal */
    .modal-content { 
        border-radius: 8px; 
        overflow: hidden; 
    }

    /* Scroll to top button */
    .scroll-top {
        position: fixed; 
        bottom: 30px; 
        right: 30px; 
        background: var(--maroon); 
        color: white;
        width: 45px; 
        height: 45px; 
        border-radius: 50%; 
        display: flex; 
        align-items: center;
        justify-content: center; 
        font-size: 1.4rem; 
        cursor: pointer; 
        opacity: 0; 
        transition: 0.3s; 
        z-index: 999;
    }

    .scroll-top.show { 
        opacity: 1; 
    }
</style>

</head>
<body>

<!-- EXACT ORIGINAL HEADER -->
<div class="d-flex align-items-center sticky-top justify-content-between py-3 px-3">
    <div class="col-lg-2 col-8">
        <a href="https://smartdocumentor.site">
          <img class="img-fluid" src="./assets/logo.png" alt="">
      </a>
    </div>
    <div class="d-none d-lg-block">
        <nav class="nav-bar d-flex align-items-center">
            <ul class="list-unstyled d-flex align-items-center gap-5 mb-0">
                <li><a class="text-white text-decoration-none" href="#updates">Updates</a></li>
                <li><a class="text-white text-decoration-none" href="#key">Key Features</a></li>
                <li><a class="text-white text-decoration-none" href="#about">About Us</a></li>
                <li><a class="text-white text-decoration-none" href="">Contact Us</a></li>
            </ul>
        </nav>
    </div>
    <i class="fa-solid fa-bars fa-xl text-white d-sm-none d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#offcanvasRight"></i>
</div>

<!-- EXACT ORIGINAL HERO -->
<div class="d-flex flex-wrap-reverse bg-white justify-content-center px-lg-4 px-2 hero-section" data-aos="fade-up">
    <div class="col-md-7 d-flex align-items-center justify-content-center">
        <div data-aos="fade-right" data-aos-delay="200">
            <img src="assets/maroonlogo.png" alt="Logo" class="w-100 img-fluid">
            <p class="fs-6 fs-lg-2  ps-lg-3 ps-2 text-lg-start text-center">
               <b> Manage your OJT journey effortlessly at CTU Daanbantayan Campus.</b>
Easily track your journals, tasks, and reports in one smart platform designed for 4th-year BSIT interns. Stay organized, monitor your progress,
 and focus on learning, growing, and excelling in your on-the-job training every day.
            </p>
            <div class="ps-lg-3 ps-2 text-lg-start text-center mt-2">
                <a href="./student/login.php" class="btn-cta">Log In</a>
            </div>
        </div>
    </div>
    <div class="col-md-5 mt-4 d-flex justify-content-center" data-aos="fade-left">
        <img src="assets/bgcopy.png" alt="Background" class="img-fluid w-lg-100 w-75">
    </div>
</div>

<!-- EXACT ORIGINAL MOBILE MENU -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasRight" aria-labelledby="offcanvasRightLabel">
    <div class="offcanvas-header">
        <h3></h3>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <hr>
    <div class="offcanvas-body">
        <nav class="nav-bar align-items-center">
            <ul class="list-unstyled text-center align-items-center gap-5">
                <li class="mb-4"><a class="text-dark text-decoration-none" href="">Home</a></li>
                <li class="mb-4"><a class="text-dark text-decoration-none" href="">Announcements</a></li>
                <li class="mb-4"><a class="text-dark text-decoration-none" href="">Key Features</a></li>
                <li class="mb-4"><a class="text-dark text-decoration-none" href="#about">About Us</a></li>
                <li class="mb-4"><a class="text-dark text-decoration-none" href="">Contact Us</a></li>
                <!-- <button class="btn btn-light btn-md" style="background-color:#820000;">
                    <a href="student/login.php" class="text-decoration-none text-white">
                        <i class="fa-solid fa-right-to-bracket"></i>&nbsp;LOG IN
                    </a>
                </button> -->
            </ul>
        </nav>
    </div>
</div>

<!-- RECENT UPDATES - 100% ORIGINAL -->
<h2 id="updates" class="text-center mt-4">Recent Updates</h2>
<div class="d-flex flex-wrap gap-4 px-4 justify-content-center">
    <?php if ($result && $result->num_rows > 0): ?>
        <?php while($row = $result->fetch_assoc()): 
            $modalId = "updateModal".$row['id'];
        ?>
        <div class="col-12 col-sm-6 col-md-4 col-lg-3" data-aos="fade-up">
            <div class="update-card p-2 h-100" role="button" data-bs-toggle="modal" data-bs-target="#<?= $modalId ?>">
                <?php if (!empty($row['photo'])): ?>
                    <img class="card-img-top" src="./uploads/<?= htmlspecialchars($row['photo']) ?>" alt="Update Image" style="height:200px; object-fit:cover;">
                <?php else: ?>
                    <img class="card-img-top" src="./assets/ctulogo.png" alt="No Image" style="height:200px; object-fit:cover;">
                <?php endif; ?>
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title text-truncate p-2"  style="color:#820000;">
                        <?= htmlspecialchars($row['title']) ?>
                    </h5>
                    <p class="card-text p-2" style="-webkit-line-clamp: 2; -webkit-box-orient: vertical; display: -webkit-box; overflow: hidden;">
                        <?= htmlspecialchars($row['body']) ?>
                    </p>
                    
                </div>
            </div>
        </div>

        <!-- ORIGINAL MODAL -->
        <div class="modal fade" id="<?= $modalId ?>" tabindex="-1">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" style="color:#820000;">
                            <?= htmlspecialchars($row['title']) ?>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <img src="<?= !empty($row['photo']) ? './uploads/'.htmlspecialchars($row['photo']) : './assets/ctulogo.png' ?>" 
                             class="img-fluid mb-3 rounded" style="max-height:350px; object-fit:cover; width:100%;">
                        <p style="text-align:justify; line-height:1.6;">
                            <?= nl2br(htmlspecialchars($row['body'])) ?>
                        </p>
                    </div>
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

<div class="text-center mt-4">
    <a href="all_updates.php" class="btn-cta">View All Updates</a>
</div>

<!-- KEY FEATURES - 100% ORIGINAL CONTENT -->
<h2 id="key" class="text-center mt-4">Key Features</h2>
<div class="d-flex justify-content-center flex-wrap gap-4 px-4">
    <div class="col-md-5" data-aos="fade-up"><div class="info-card">
        <div class="card-body">
            <h4 class="card-title text-center"><i class="fa-solid fa-book fa-xl mb-2"></i><h5 class="card-title text-center">Digital Journal</h5></h4>
            <p class="card-text">
                Students can electronically submit and revise daily and weekly On-the-Job
                Training (OJT) journal entries. Entries are time-stamped and organized for
                efficient monitoring by internship coordinators.
            </p>
        </div>
    </div></div>

    <div class="col-md-5" data-aos="fade-up" data-aos-delay="100"><div class="info-card">
        <div class="card-body">
            <h4 class="card-title text-center"><i class="fa-solid fa-cloud-arrow-up fa-xl mb-2"></i><h5 class="card-title text-center">Document Upload</h5></h4>
            <p class="card-text">
                Students can electronically submit and revise daily and weekly On-the-Job
                Training (OJT) journal entries. Entries are time-stamped and organized for
                efficient monitoring by internship coordinators.
            </p>
        </div>
    </div></div>

    <div class="col-md-5" data-aos="fade-up" data-aos-delay="200"><div class="info-card">
        <div class="card-body">
            <h4 class="card-title text-center"><i class="fa-solid fa-clock fa-xl mb-2"></i><h5 class="card-title text-center">Real-Time Notifications</h5></h4>
            <p class="card-text">
                Users receive immediate alerts concerning deadlines, system updates,
                announcements, and feedback from coordinators, promoting timely action
                and accountability.
            </p>
        </div>
    </div></div>

    <div class="col-md-5" data-aos="fade-up" data-aos-delay="300"><div class="info-card">
        <div class="card-body">
            <h4 class="card-title text-center"><i class="fa-solid fa-bars-progress fa-xl mb-2"></i><h5 class="card-title text-center">Progress Tracker</h5></h4>
            <p class="card-text">
                Students can monitor the accumulation of their required OJT hours. This feature
                provides real-time visual progress updates to support time management and completion tracking.
            </p>
        </div>
    </div></div>

    <div class="col-md-5" data-aos="fade-up" data-aos-delay="400"><div class="info-card">
        <div class="card-body">
            <h4 class="card-title text-center"><i class="fa-solid fa-user-lock fa-xl"></i><h5 class="card-title text-center">Secure Login</h5></h4>
            <p class="card-text">
                Role-based authentication ensures safe and appropriate access for students, coordinators, and administrators. All information is stored and transmitted
                using secure encryption protocols.
            </p>
        </div>
    </div></div>
</div>

<!-- VISION & MISSION - 100% ORIGINAL -->
<h2 class="text-center mt-4">Vision and Mission</h2>
<div class="d-flex justify-content-center flex-wrap gap-4 px-4">
    <div class="col-md-5" data-aos="fade-up"><div class="info-card">
        <div class="card-body">
            <h3 class="card-title text-center">Vision</h3><hr>
            <p class="card-text">
                Mission
                To develop and maintain a centralized digital platform that enhances the overall 
                internship process by facilitating efficient documentation, real-time communication, 
                systematic monitoring, and accurate evaluation of student On-the-Job Training (OJT) 
                activities, in alignment with institutional standards and industry expectations.
            </p>
        </div>
    </div></div>

    <div class="col-md-5" data-aos="fade-up" data-aos-delay="200"><div class="info-card">
        <div class="card-body">
            <h3 class="card-title text-center">Mission</h3><hr>
            <p class="card-text">
                To establish an innovative and technology-driven internship management
                system that ensures a streamlined, transparent, and effective experience
                for all stakeholders, while upholding the values of academic excellence, integrity, 
                and professional development at Cebu Technological University.
            </p>
        </div>
    </div></div>
</div>

<!-- ABOUT US - 100% ORIGINAL -->
<h2 id="about" class="text-center mt-4">About Us</h2>
<div class="d-flex justify-content-center" data-aos="fade-up">
    <p class="text-justify" style="width:80%;">
        <strong>SmartDocuMentor</strong> is a web-based internship management system developed as a 
        capstone project by Bachelor of Science in Information Technology (BSIT) 
        students of Cebu Technological University – Daanbantayan Campus. 
        <br><br>
        This system is designed to streamline the documentation, communication,  
        and reporting processes of student internships. It serves as a centralized 
        platform that enhances efficiency, promotes accountability, and supports both 
        students and coordinators in managing internship requirements in alignment with 
        institutional standards.
    </p>
</div>

<!-- BENEFITS - 100% ORIGINAL -->
<h2 class="text-center mt-4">Benefits of using SmartDocuMentor</h2>
<div class="d-flex justify-content-center" data-aos="fade-up">
    <div style="width:80%">
        <ul class="width:80%">
            <li><strong>For Students</strong></li>
            <ul>
                <li>Streamlined Process – Eliminates the burden of manual paperwork through digitized journal and document submissions.</li>
                <li>Real-Time Access – Enables students to track their progress, submission deadlines, and OJT hour completion anytime, anywhere.</li>
                <li>Prompt Feedback – Accelerates coordinator responses, allowing students to revise and improve their outputs efficiently.</li>
                <li>Improved Accountability – Time-stamped entries and digital logs promote responsibility and transparency in submissions.</li>
            </ul>

            <li><strong>For Coordinators</strong></li>
            <ul>
                <li>Centralized Oversight – Consolidates all student data, journals, and documents into a single accessible dashboard.</li>
                <li>Efficient Evaluation – Supports organized and timely review of student performance with built-in comment and approval tools.</li>
                <li>Reduced Administrative Workload – Minimizes the need for manual record-keeping and document validation, saving time and effort.</li>
                <li>Structured Communication – Provides clear, traceable communication channels between students and coordinators.</li>
            </ul>

            <li><strong>For the Institution</strong></li>
            <ul>
                <li>Standardized Internship Management – Ensures consistency across all departments in handling OJT requirements and documentation.</li>
                <li>Enhanced Data Collection – Facilitates easy generation of reports for accreditation, compliance, and academic performance analysis.</li>
                <li>Supports Program Evaluation – Offers insights into student progress, coordinator engagement, and system usage for continuous improvement.</li>
                <li>Promotes Digital Transformation – Aligns with institutional goals toward technology integration and modernization of academic services.</li>
            </ul>
        </ul>
    </div>
</div>

<!-- CONTACT - 100% ORIGINAL -->
<h2 class="text-center mt-4">Contact Us</h2>
<div class="container mb-10" data-aos="fade-up">
    <div class="row g-4 align-items-start">
        <div class="col-12 col-md-6">
            <div class="info-card p-4">
                <ul class="list-unstyled fs-6">
                    <li><strong>Email:</strong> <a href="mailto:no-reply@smartdocumentor.site">no-reply@smartdocumentor.site</a></li>
                    <li><strong>Office Hours:</strong> Monday–Friday, 8:00 AM – 5:00 PM</li>
                    <li><strong>Location:</strong> CTU Daanbantayan Campus, Cebu</li>
                </ul>
            </div>
        </div>
        <div class="col-12 col-md-6 d-flex justify-content-center">
            <div class="ratio ratio-16x9" style="max-width: 400px;">
                <iframe src="https://www.google.com/maps/embed?pb=!1m14!1m8!1m3!1d1612.5535275893933!2d124.008602!3d11.266843!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x33a877b0a980f5e7%3A0xfe7d8c4f7a99b59d!2sCebu%20Technological%20University%20Daanbantayan%20Campus!5e1!3m2!1sen!2sph!4v1752918726337!5m2!1sen!2sph" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            </div>
        </div>
    </div>
</div>

<!-- SCROLL TO TOP -->
<div class="scroll-top" onclick="window.scrollTo({top:0,behavior:'smooth'})">
    <i class="fa-solid fa-arrow-up"></i>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>
    AOS.init({ duration: 800, once: true });
    window.addEventListener('scroll', () => {
        document.querySelector('.scroll-top').classList.toggle('show', window.scrollY > 500);
    });
</script>
</body>
</html>