

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartDocumentor Welcome</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="./styles/style.css?v=<?php echo time(); ?>">

</head>
<body>

<div class="top top-sticky d-flex align-items-center justify-content-between px-4">
    
   <div class="d-flex align-items-center">
         <i id="bar" class=" fa-solid fa-bars fa-xl" data-bs-toggle="offcanvas" href="#navbar" role="button" aria-controls="navbar" style="color: #ffffff;"></i>
         <img class="img-fluid col-lg-2 col-7" src="../assets/logo.png" alt="" srcset="">
   </div>

   <div class="d-flex align-items-center gap-2">
        <div class="dropdown-center bg-transparent">
               <div class="profile d-flex align-items-center profile rounded-circle overflow-hidden"  data-bs-toggle="dropdown" aria-expanded="false">
                     <img class="img-fluid w-100 h-100 object-fit-cover dropdown-toggle" src="<?= $image_path ?>" alt="">      
                </div>
        
            <ul class="dropdown-menu">
                <li class="gap-4"><a class="dropdown-item" href="../logout.php">
                  <i class="fa-solid fa-power-off"></i>  Log Out</a></li>
               
            </ul>
        </div>
   </div>

   

</div>

 <div class="offcanvas offcanvas-start" tabindex="-1" id="navbar" aria-labelledby="offcanvasExampleLabel">
        <div class="offcanvas-header">
            <h2 class="text-dark text-center">SmartDocumentor</h2>
            <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
                <div class="links">


                <div class="nav-link mb-4">
                   <i class="fa-solid fa-users-line"></i>
                    <a href="?page=community">Community</a>
                </div> 

                 <div class="nav-link mb-4">
                   <i class="fa-solid fa-cloud-arrow-up"></i>
                    <a href="?page=uploaddocs">Upload Requirements</a>
                </div> 

                
                 <div class="nav-link mb-4">
                    <a data-bs-toggle="collapse" href="#journal" role="button" aria-expanded="false"
                    class="d-flex align-items-center text-decoration-none w-100">
                       <i class="fa-solid fa-book me-2"></i>
                        <span>Journal</span>
                        <i class="fa-solid fa-chevron-down ms-auto"></i>
                    </a>
                </div>

                <div class="collapse ms-4 mt-2" id="journal">
                     <a href="?page=weeklyjournal" class="d-block text-decoration-none mb-2 text-dark ps-3">Weekl Journal</a>
                     <a href="#" class="d-block  text-decoration-none mb-2 text-dark ps-3">Final Report</a>       
                </div>

                 <div class="nav-link mb-4">
                    <i class="fa-solid fa-file-signature"></i>
                    <a href="">Request Endorsement</a>
                </div> 

                 <div class="nav-link mb-4">
                    <i class="fa-solid fa-user-gear"></i>
                    <a href="">Account Settings</a>
                </div>      
           </div>  
        </div>
        </div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4" crossorigin="anonymous"></script>

    
</body>
</html>