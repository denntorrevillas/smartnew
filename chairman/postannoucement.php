
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartDocumentor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="../styles/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css">
</head>
<body>

<h3>Post Announcements</h3>
<hr>

<div class="text-end mb-2">
    <button class="btn btn-sm btn-primary"
    data-bs-toggle="modal"
    data-bs-target="#announcement">Add Announcement</button>
</div>
<div class="overflow-auto">
    <table class="table-sm table" >
        <thead class="text-white" style="background-color:#820000;">
            <th>Title</th>
            <th>Body</th>
            <th>Posted By</th>
            <th>Date Posted</th>
            <th>Action</th>
        </thead>
        <tbody>
            <td class="col-3"></td>
            <td  class="col-3"></td>
            <td  class="col-3"></td>
            <td class="col-2"></td>
            <td class="col-1 text-center">
                <i class="fa-solid fa-pen-to-square"  ></i>
            </td>
        </tbody>
    </table>
</div>


<div
    class="modal fade"
    id="announcement"
    tabindex="-1"
    data-bs-backdrop="static"
    data-bs-keyboard="false"
    
    role="dialog"
    aria-labelledby="modalTitleId"
    aria-hidden="true"
>
    <div
        class="modal-dialog modal-dialog-scrollable modal-dialog-centered modal-md"
        role="document"
    >
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitleId">
                   Add Announcement
                </h5>
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Close"
                ></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label for="" class="form-label form-label-sm mb-0">Announcement Title</label>
                    <input type="text" class="form-control form-control-sm">
                </div>

                <div class="mb-2">
                    <label for="" class="form-label form-label-sm mb-0">Announcement Body</label>
                 <textarea name="" id="" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button
                    type="button"
                    class="btn btn-secondary"
                    data-bs-dismiss="modal"
                >
                    Close
                </button>
                <button type="button" class="btn btn-primary">Post</button>
            </div>
        </div>
    </div>
</div>

<!-- Optional: Place to the bottom of scripts -->
<script>
    const myModal = new bootstrap.Modal(
        document.getElementById("modalId"),
        options,
    );
</script>




<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4" crossorigin="anonymous"></script>

</body>
</html>
