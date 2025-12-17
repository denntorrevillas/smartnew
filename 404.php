<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>404 - Page Not Found | SmartDocumentor</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<!-- Bootstrap -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
    body {
        background: #f8f9fa;
        height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        font-family: 'Segoe UI', sans-serif;
    }
    .error-box {
        background: #ffffff;
        border-radius: 15px;
        padding: 50px;
        max-width: 500px;
        width: 100%;
        text-align: center;
        box-shadow: 0 8px 30px rgba(0,0,0,0.08);
    }
    .error-code {
        font-size: 70px;
        font-weight: 800;
        color: #820000; /* SmartDocumentor Maroon */
        margin-bottom: 0;
    }
    .logo {
        width: 200px;
        
    }
    .btn-maroon {
        background: #820000;
        color: #fff;
        border-radius: 50px;
       
        font-size: 16px;
    }
    .btn-maroon:hover {
        background: #a00000;
        color: #fff;
    }
</style>
</head>

<body>

<div class="error-box">

    <!-- Logo -->
    <img src="/assets/maroonlogo.png" class="logo" alt="SmartDocumentor Logo">

    <!-- Error Code -->
    <h1 class="error-code">404</h1>

    <h5 class="mt-3 fw-bold">Page Not Found</h5>

    <p class="text-muted mt-2">
        The page you’re looking for may have been moved, deleted, or is temporarily unavailable.
    </p>

    <a href="index.php" class="btn btn-maroon ">
        Go Back Home
    </a>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
