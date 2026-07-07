<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>WebGIS Môi Trường Thái Nguyên</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f4f6f8;
            color: #222;
        }
        header {
            background: #1b5e20;
            color: white;
            padding: 16px 24px;
        }
        header h1 { margin: 0; font-size: 20px; }
        header p { margin: 4px 0 0; font-size: 13px; opacity: 0.9; }

        #layout {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            padding: 16px;
        }
        #mapCol { flex: 2; min-width: 320px; }
        #sideCol { flex: 1; min-width: 300px; }

        .card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.1);
            padding: 16px;
            margin-bottom: 16px;
        }

        #map { height: 500px; width: 100%; border-radius: 10px; }

        #controls label { display: block; margin-bottom: 8px; font-size: 14px; }
        #controls input, #controls select {
            padding: 6px 8px; border: 1px solid #ccc; border-radius: 6px; margin-top: 4px;
        }
        #controls button {
            padding: 7px 14px; border: none; border-radius: 6px;
            background: #1b5e20; color: white; cursor: pointer; margin-right: 8px; margin-top: 8px;
        }
        #controls button:hover { background: #164a1b; }
        #controls button.secondary { background: #607d8b; }
        #controls button.secondary:hover { background: #4b636e; }

        .legend-item { display: flex; align-items: center; gap: 8px; margin: 6px 0; font-size: 13px; }
        .legend-dot { width: 14px; height: 14px; border-radius: 50%; display: inline-block; }

        #statusText { font-size: 13px; color: #666; margin-top: 8px; min-height: 18px; }

        #chartTitle { font-size: 15px; margin: 0 0 10px; }
        #emptyState { color: #888; font-size: 13px; }
    </style>
</head>
<body>

<header>
    <h1>🌍 Tra cứu môi trường TP Thái Nguyên</h1>
    <p>AQI · Nhiệt độ · Độ ẩm · Lượng mưa — cập nhật hàng ngày</p>
</header>

<div id="layout">
    <div id="mapCol">
        <div class="card">
            <div id="controls">
                <label>Xem theo ngày:
                    <input type="date" id="datePicker">
                </label>
                <button onclick="loadByDate()">Xem ngày đã chọn</button>
                <button class="secondary" onclick="loadLatest()">Về dữ liệu mới nhất</button>
                <div id="statusText"></div>
<p style="font-size:12px;color:#888;margin-top:8px;">💡 Mẹo: click vào bất kỳ vị trí nào trên bản đồ để tra cứu dữ liệu tại điểm đó.</p>
            </div>
        </div>

        <div class="card">
            <div id="map"></div>
        </div>
    </div>

    <div id="sideCol">
        <div class="card">
            <b>Chú giải mức AQI</b>
            <div class="legend-item"><span class="legend-dot" style="background:green"></span> 0–50: Tốt</div>
            <div class="legend-item"><span class="legend-dot" style="background:gold"></span> 51–100: Trung bình</div>
            <div class="legend-item"><span class="legend-dot" style="background:orange"></span> 101–150: Kém (nhạy cảm)</div>
            <div class="legend-item"><span class="legend-dot" style="background:red"></span> 151+: Xấu</div>
            <div class="legend-item"><span class="legend-dot" style="background:gray"></span> Không có dữ liệu</div>
        </div>

        <div class="card">
            <h3 id="chartTitle">Chọn 1 điểm trên bản đồ để xem xu hướng 7 ngày</h3>
            <div id="emptyState">👉 Click vào 1 chấm màu trên bản đồ để bắt đầu.</div>
            <canvas id="trendChart" style="display:none;"></canvas>
        </div>
    </div>
</div>

<script>
    const map = L.map('map').setView([21.5942, 105.8481], 12);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    let markers = [];
    let chart = null;

    function setStatus(text) {
        document.getElementById('statusText').innerText = text;
    }

    function aqiColor(aqi) {
        if (aqi === null || aqi === undefined) return 'gray';
        if (aqi <= 50) return 'green';
        if (aqi <= 100) return 'gold';
        if (aqi <= 150) return 'orange';
        return 'red';
    }

    function aqiLabel(aqi) {
        if (aqi === null || aqi === undefined) return 'Không có dữ liệu';
        if (aqi <= 50) return 'Tốt';
        if (aqi <= 100) return 'Trung bình';
        if (aqi <= 150) return 'Kém (nhạy cảm)';
        return 'Xấu';
    }

    function clearMarkers() {
        markers.forEach(m => map.removeLayer(m));
        markers = [];
    }

    function renderMarkers(data) {
        clearMarkers();

        if (!data || data.length === 0) {
            setStatus('Không có dữ liệu cho lựa chọn này.');
            return;
        }

        data.forEach(item => {
            const color = aqiColor(item.aqi);
            const marker = L.circleMarker([item.latitude, item.longitude], {
                radius: 10,
                fillColor: color,
                color: '#333',
                weight: 1,
                fillOpacity: 0.85
            }).addTo(map);

            marker.bindPopup(`
                <b>${item.location_name}</b><br>
                Ngày: ${item.record_date}<br>
                AQI: ${item.aqi ?? 'N/A'} (${aqiLabel(item.aqi)})<br>
                Nhiệt độ: ${item.temperature ?? 'N/A'} °C<br>
                Độ ẩm: ${item.humidity ?? 'N/A'} %<br>
                Lượng mưa: ${item.rainfall ?? 0} mm
            `);

            marker.on('click', () => loadHistory(item.location_id, item.location_name));

            markers.push(marker);
        });

        setStatus(`Đang hiển thị ${data.length} địa điểm.`);
    }

    async function loadLatest() {
        setStatus('Đang tải dữ liệu mới nhất...');
        try {
            const res = await fetch('/api/environment/latest');
            const json = await res.json();
            renderMarkers(json.data);
        } catch (e) {
            setStatus('Lỗi khi tải dữ liệu.');
        }
    }

    async function loadByDate() {
        const date = document.getElementById('datePicker').value;
        if (!date) { alert('Chọn ngày trước đã'); return; }
        setStatus(`Đang tải dữ liệu ngày ${date}...`);
        try {
            const res = await fetch(`/api/environment?date=${date}`);
            const json = await res.json();
            renderMarkers(json.data);
        } catch (e) {
            setStatus('Lỗi khi tải dữ liệu.');
        }
    }

    async function loadHistory(locationId, name) {
        document.getElementById('emptyState').style.display = 'none';
        document.getElementById('trendChart').style.display = 'block';
        document.getElementById('chartTitle').innerText = `Đang tải xu hướng - ${name}...`;

        try {
            const res = await fetch(`/api/environment/history?location_id=${locationId}&days=7`);
            const json = await res.json();
            const records = json.data;

            document.getElementById('chartTitle').innerText = `Xu hướng 7 ngày - ${name}`;

            const labels = records.map(r => r.record_date);
            const aqiData = records.map(r => r.aqi);
            const tempData = records.map(r => r.temperature);

            if (chart) chart.destroy();

            const ctx = document.getElementById('trendChart').getContext('2d');
            chart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        { label: 'AQI', data: aqiData, borderColor: 'red', backgroundColor: 'rgba(255,0,0,0.1)', yAxisID: 'y', tension: 0.3 },
                        { label: 'Nhiệt độ (°C)', data: tempData, borderColor: 'blue', backgroundColor: 'rgba(0,0,255,0.1)', yAxisID: 'y1', tension: 0.3 }
                    ]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: { type: 'linear', position: 'left', title: { display: true, text: 'AQI' } },
                        y1: { type: 'linear', position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: '°C' } }
                    }
                }
            });
        } catch (e) {
            document.getElementById('chartTitle').innerText = 'Lỗi khi tải xu hướng.';
        }
    }
let clickMarker = null;

map.on('click', async function (e) {
    const lat = e.latlng.lat.toFixed(6);
    const lng = e.latlng.lng.toFixed(6);

    if (clickMarker) map.removeLayer(clickMarker);

    clickMarker = L.marker([lat, lng]).addTo(map);
    clickMarker.bindPopup('Đang tải dữ liệu cho điểm này...').openPopup();

    try {
        const res = await fetch(`/api/query/point?lat=${lat}&lng=${lng}`);
        const item = await res.json();

        clickMarker.setPopupContent(`
            <b>Điểm tùy chọn (${lat}, ${lng})</b><br>
            Ngày: ${item.record_date}<br>
            AQI: ${item.aqi ?? 'N/A'} (${aqiLabel(item.aqi)})<br>
            Nhiệt độ: ${item.temperature ?? 'N/A'} °C<br>
            Độ ẩm: ${item.humidity ?? 'N/A'} %<br>
            Lượng mưa: ${item.rainfall ?? 0} mm
        `);

        loadHistoryByCoords(lat, lng, `Điểm (${lat}, ${lng})`);
    } catch (err) {
        clickMarker.setPopupContent('Lỗi khi lấy dữ liệu cho điểm này.');
    }
});

async function loadHistoryByCoords(lat, lng, name) {
    document.getElementById('emptyState').style.display = 'none';
    document.getElementById('trendChart').style.display = 'block';
    document.getElementById('chartTitle').innerText = `Đang tải xu hướng - ${name}...`;

    try {
        const res = await fetch(`/api/query/history?lat=${lat}&lng=${lng}&days=7`);
        const json = await res.json();
        const records = json.data;

        document.getElementById('chartTitle').innerText = `Xu hướng 7 ngày - ${name}`;

        const labels = records.map(r => r.record_date);
        const aqiData = records.map(r => r.aqi);
        const tempData = records.map(r => r.temperature);

        if (chart) chart.destroy();

        const ctx = document.getElementById('trendChart').getContext('2d');
        chart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    { label: 'AQI', data: aqiData, borderColor: 'red', backgroundColor: 'rgba(255,0,0,0.1)', yAxisID: 'y', tension: 0.3 },
                    { label: 'Nhiệt độ (°C)', data: tempData, borderColor: 'blue', backgroundColor: 'rgba(0,0,255,0.1)', yAxisID: 'y1', tension: 0.3 }
                ]
            },
            options: {
                responsive: true,
                scales: {
                    y: { type: 'linear', position: 'left', title: { display: true, text: 'AQI' } },
                    y1: { type: 'linear', position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: '°C' } }
                }
            }
        });
    } catch (e) {
        document.getElementById('chartTitle').innerText = 'Lỗi khi tải xu hướng.';
    }
}
    loadLatest();
</script>

</body>
</html>