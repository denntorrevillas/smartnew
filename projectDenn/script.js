/* ---------------- NAVIGATION ---------------- */
$(".nav-link").click(function () {
  $(".nav-link").removeClass("active");
  $(this).addClass("active");

  $(".page").addClass("d-none");
  $("#" + $(this).data("page")).removeClass("d-none");
});

/* ---------------- TO-DO LIST ---------------- */
function loadTasks() {
  let tasks = JSON.parse(localStorage.getItem("tasks") || "[]");
  $("#taskList").empty();
  tasks.forEach((t, i) => {
    $("#taskList").append(`
      <li class="list-group-item d-flex justify-content-between ${t.done ? "text-decoration-line-through" : ""}">
        <span class="task-text" data-index="${i}">${t.text}</span>
        <span>
          <i class="fa fa-edit text-primary me-3 edit-btn" data-index="${i}"></i>
          <i class="fa fa-trash text-danger delete-btn" data-index="${i}"></i>
        </span>
      </li>
    `);
  });
}
loadTasks();

$("#addTask").click(() => {
  let text = $("#taskInput").val().trim();
  if (!text) return;
  let tasks = JSON.parse(localStorage.getItem("tasks") || "[]");
  tasks.push({ text, done:false });
  localStorage.setItem("tasks", JSON.stringify(tasks));
  $("#taskInput").val("");
  loadTasks();
});

$(document).on("click",".task-text",function(){
  let i = $(this).data("index");
  let tasks = JSON.parse(localStorage.getItem("tasks"));
  tasks[i].done = !tasks[i].done;
  localStorage.setItem("tasks", JSON.stringify(tasks));
  loadTasks();
});

$(document).on("click",".delete-btn",function(){
  let i = $(this).data("index");
  let tasks = JSON.parse(localStorage.getItem("tasks"));
  tasks.splice(i,1);
  localStorage.setItem("tasks", JSON.stringify(tasks));
  loadTasks();
});

$(document).on("click",".edit-btn",function(){
  let i = $(this).data("index");
  let tasks = JSON.parse(localStorage.getItem("tasks"));
  let newTask = prompt("Edit Task:", tasks[i].text);
  if(newTask){
    tasks[i].text = newTask;
    localStorage.setItem("tasks", JSON.stringify(tasks));
    loadTasks();
  }
});

/* ---------------- LIGHTBOX GALLERY ---------------- */
let imgs = $(".gallery-img");
let current = 0;

imgs.click(function(){
  current = imgs.index(this);
  $("#lightbox-img").attr("src", $(this).attr("src"));
  $("#lightbox").fadeIn();
});

$("#next").click(()=>{ current=(current+1)%imgs.length; $("#lightbox-img").attr("src",imgs.eq(current).attr("src")); });
$("#prev").click(()=>{ current=(current-1+imgs.length)%imgs.length; $("#lightbox-img").attr("src",imgs.eq(current).attr("src")); });
$("#lightbox").click(e=>{ if(e.target.id==="lightbox") $(this).fadeOut(); });

/* ---------------- FORM VALIDATION ---------------- */
function validate() {
  let ok = true;

  ($("#name").val()==="")
    ? ($("#nameError").text("Name required"), ok=false)
    : $("#nameError").text("");

  const email = $("#email").val();
  (/^[^ ]+@[^ ]+\.[a-z]{2,3}$/).test(email)
    ? $("#emailError").text("")
    : ($("#emailError").text("Invalid email"), ok=false);

  return ok;
}
$("#name,#email").keyup(validate);
$("#submitForm").click(()=>validate());

/* ---------------- FAQ ---------------- */
$(".q").click(function(){
  $(".a").slideUp();
  $(this).next().slideToggle();
});

/* ---------------- CLOCK ---------------- */
let is24 = false;
function updateClock(){
  let d = new Date(), h=d.getHours(), m=d.getMinutes(), s=d.getSeconds();
  let ampm="";
  if(!is24){ ampm = h>=12 ? " PM":" AM"; h = h%12 || 12; }
  $("#clockDisplay").text(`${h}:${m.toString().padStart(2,"0")}:${s.toString().padStart(2,"0")}${ampm}`);
}
setInterval(updateClock,1000);
$("#toggleFormat").click(()=>{ is24=!is24; updateClock(); });
