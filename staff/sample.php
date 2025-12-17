<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Smart Rescue System with Reporter Info</title>
<link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet-routing-machine/dist/leaflet-routing-machine.css" />
<style>
  #map { height: 70vh; width: 100%; margin-bottom: 10px; }
  p { font-weight: bold; }
</style>
</head>
<body>
<h3>Smart Rescue System with Reporter Info</h3>

<label for="threshold">Alert Distance Threshold (km):</label>
<input type="number" id="threshold" value="0.5" step="0.1">

<div id="map"></div>
<p id="status">Waiting for incidents...</p>

<!-- Alarm Audio -->
<audio id="alarmAudio">
  <source src="https://actions.google.com/sounds/v1/alarms/alarm_clock.ogg" type="audio/ogg">
</audio>

<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet-routing-machine/dist/leaflet-routing-machine.js"></script>
<script>
const map = L.map('map').setView([11.288576, 124.695347], 15);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap contributors' }).addTo(map);

let alarmAudio = document.getElementById('alarmAudio');
let thresholdInput = document.getElementById('threshold');
let statusEl = document.getElementById('status');

let rescuers = [];
let incidents = [];

// Initialize rescuer(s)
function addRescuer(lat, lng, name="Rescuer") {
    const marker = L.marker([lat, lng]).addTo(map).bindPopup(`${name}`);
    rescuers.push({marker, name, closestIncident: null});
}

// Add incident with reporter details
function addIncident(lat, lng, reporterName, reporterContact) {
    const popupContent = `<b>Incident Reported!</b><br>Reporter: ${reporterName}<br>Contact: ${reporterContact}`;
    const marker = L.marker([lat, lng], {
        icon: L.icon({iconUrl: 'https://cdn-icons-png.flaticon.com/512/564/564619.png', iconSize:[30,30]})
    }).addTo(map).bindPopup(popupContent);
    incidents.push({marker, lat, lng, alarmTriggered:false});
    statusEl.innerText = `Incidents: ${incidents.length}`;
    updateAllRoutes();
}

// Update routing and alarms for all rescuers
function updateAllRoutes() {
    rescuers.forEach(rescuer => {
        const rescuerLatLng = rescuer.marker.getLatLng();
        let closest = null;
        let minDist = Infinity;

        incidents.forEach((incident, index) => {
            const dist = rescuerLatLng.distanceTo([incident.lat, incident.lng]) / 1000; // km
            if(dist < minDist){
                minDist = dist;
                closest = { ...incident, index, distance: dist };
            }
        });

        if(closest){
            const threshold = parseFloat(thresholdInput.value);
            if(closest.distance <= threshold && !incidents[closest.index].alarmTriggered){
                alarmAudio.play();
                incidents[closest.index].alarmTriggered = true;
                alert(`${rescuer.name} nearby incident! Alarm triggered! Distance: ${closest.distance.toFixed(2)} km`);
            }

            if(rescuer.closestIncident !== closest.index){
                if(rescuer.routingControl) {
                    rescuer.routingControl.setWaypoints([rescuerLatLng, [closest.lat, closest.lng]]);
                } else {
                    rescuer.routingControl = L.Routing.control({
                        waypoints: [rescuerLatLng, [closest.lat, closest.lng]],
                        routeWhileDragging: true,
                        draggableWaypoints: false,
                        addWaypoints: false,
                        show: false
                    }).addTo(map);
                }
                rescuer.closestIncident = closest.index;
            }
        }
    });
}

// Watch rescuer location
function watchRescuer(rescuer) {
    if(navigator.geolocation){
        navigator.geolocation.watchPosition(position => {
            rescuer.marker.setLatLng([position.coords.latitude, position.coords.longitude]);
            map.setView([position.coords.latitude, position.coords.longitude], 15);
            updateAllRoutes();
        }, error => alert("Error: " + error.message), {enableHighAccuracy:true, maximumAge:100});
    } else {
        alert("Geolocation not supported.");
    }
}

// Demo: Add one rescuer
addRescuer(11.288576, 124.695347, "Rescuer 1");
watchRescuer(rescuers[0]);

// Simulate random incidents with reporter details every 5 seconds
setInterval(() => {
    const lat = 11.28 + Math.random() * 0.04;
    const lng = 124.69 + Math.random() * 0.04;
    const reporterName = `Reporter ${Math.floor(Math.random()*100)}`;
    const reporterContact = `09${Math.floor(Math.random()*100000000)}`;
    addIncident(lat, lng, reporterName, reporterContact);
}, 5000);

</script>
</body>
</html>
