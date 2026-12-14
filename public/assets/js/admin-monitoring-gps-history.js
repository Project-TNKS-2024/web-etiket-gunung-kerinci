(() => {
    const map = window.__monitoringMap;
    const banner = document.getElementById('gps-history-banner');
    const titleEl = document.getElementById('gps-history-title');
    const metaEl = document.getElementById('gps-history-meta');
    const closeBtn = document.getElementById('gps-history-close');
    if (!map || !banner || !titleEl || !metaEl || !closeBtn) return;

    const historyLayer = L.layerGroup().addTo(map);
    const pointPaneName = 'gpsHistoryPoints';
    if (!map.getPane(pointPaneName)) {
        const pane = map.createPane(pointPaneName);
        pane.style.zIndex = '650';
    }
    const dateTimeClock = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });

    const GAP_DISTANCE_METERS = 500;
    const GAP_DURATION_MS = 30 * 60 * 1000;
    let activeController = null;

    function node(tag, text, className = '') {
        const el = document.createElement(tag);
        el.textContent = text;
        el.className = className;
        return el;
    }

    function haversineMeters(a, b) {
        const toRad = (deg) => (deg * Math.PI) / 180;
        const R = 6371000;
        const dLat = toRad(b.latitude - a.latitude);
        const dLon = toRad(b.longitude - a.longitude);
        const lat1 = toRad(a.latitude);
        const lat2 = toRad(b.latitude);
        const h = Math.sin(dLat / 2) ** 2 + Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLon / 2) ** 2;
        return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
    }

    function formatDistance(meters) {
        if (meters >= 1000) return `${(meters / 1000).toFixed(2)} km`;
        return `${Math.round(meters)} m`;
    }

    function formatDuration(ms) {
        const mins = Math.round(ms / 60000);
        if (mins < 1) return '< 1 menit';
        if (mins < 60) return `${mins} menit`;
        const hours = Math.floor(mins / 60);
        const rem = mins % 60;
        return rem ? `${hours} jam ${rem} menit` : `${hours} jam`;
    }

    function formatWib(iso) {
        const ts = Date.parse(iso);
        return Number.isFinite(ts) ? `${dateTimeClock.format(new Date(ts))} WIB` : 'waktu tidak diketahui';
    }

    function clearHistory() {
        if (activeController) {
            activeController.abort();
            activeController = null;
        }
        historyLayer.clearLayers();
        banner.classList.add('d-none');
    }

    function buildPointPopup(point, index, total, hikerName) {
        const box = node('div', '');
        box.append(node('strong', `${hikerName} — Titik GPS #${index + 1} dari ${total}`));
        box.append(node('div', 'Sumber: Titik GPS nyata di server (bukan pos check-in)', 'small text-primary-emphasis mt-1'));
        box.append(node('div', `Waktu: ${formatWib(point.recorded_at)}`, 'small'));
        box.append(node('div', `Koordinat: ${point.latitude.toFixed(6)}, ${point.longitude.toFixed(6)}`, 'small'));
        const extras = [];
        if (point.altitude !== null && point.altitude !== undefined) extras.push(`Elevasi ${Math.round(point.altitude)} mdpl`);
        if (point.accuracy !== null && point.accuracy !== undefined) extras.push(`Akurasi ±${Math.round(point.accuracy)} m`);
        if (point.battery_level !== null && point.battery_level !== undefined) extras.push(`Baterai ${point.battery_level}%`);
        if (extras.length) {
            box.append(node('div', extras.join(' · '), 'small text-muted'));
        }
        return box;
    }

    function renderHistory(payload) {
        historyLayer.clearLayers();
        const hikerName = payload.pendaki?.name || 'Pendaki';
        const points = Array.isArray(payload.points) ? payload.points : [];
        banner.classList.remove('d-none');
        titleEl.textContent = `Riwayat Titik GPS (Server): ${hikerName}`;

        if (!points.length) {
            metaEl.textContent = 'Belum ada titik GPS yang tersimpan di server untuk pendaki ini.';
            return;
        }

        let gapSegments = 0;
        const latLngs = [];

        for (let i = 0; i < points.length; i++) {
            const p = points[i];
            const lat = Number(p.latitude);
            const lon = Number(p.longitude);
            if (!Number.isFinite(lat) || !Number.isFinite(lon)) continue;
            const coord = [lat, lon];
            latLngs.push(coord);

            if (i > 0) {
                const prev = points[i - 1];
                const prevCoord = [Number(prev.latitude), Number(prev.longitude)];
                const distM = haversineMeters(prev, p);
                const dtMs = Math.max(0, Date.parse(p.recorded_at) - Date.parse(prev.recorded_at));
                const isGap = distM > GAP_DISTANCE_METERS || dtMs > GAP_DURATION_MS;
                if (isGap) gapSegments++;

                const line = L.polyline([prevCoord, coord], isGap ? {
                    color: '#fd7e14',
                    weight: 2.5,
                    opacity: 0.8,
                    dashArray: '2, 8',
                } : {
                    color: '#0d6efd',
                    weight: 3,
                    opacity: 0.85,
                    dashArray: '6, 6',
                }).addTo(historyLayer);

                const tip = isGap
                    ? `Jeda data GPS berjauhan (${formatDistance(distM)} · ${formatDuration(dtMs)}) — jalur antara titik #${i} dan #${i + 1} tidak diketahui pasti`
                    : `Penghubung titik GPS #${i} → #${i + 1} (${formatDistance(distM)} · ${formatDuration(dtMs)})`;
                line.bindTooltip(tip, { sticky: true });
            }

            const isFirst = i === 0;
            const isLast = i === points.length - 1;
            const fillColor = isLast ? '#198754' : isFirst ? '#0dcaf0' : '#0d6efd';
            L.circleMarker(coord, {
                pane: pointPaneName,
                radius: isFirst || isLast ? 6 : 4.5,
                color: '#ffffff',
                weight: 1.5,
                fillColor,
                fillOpacity: 0.95,
            }).addTo(historyLayer).bindPopup(buildPointPopup(p, i, points.length, hikerName));
        }

        const firstTime = formatWib(points[0].recorded_at);
        const lastTime = formatWib(points[points.length - 1].recorded_at);
        const parts = [
            `${payload.returned_points} titik GPS ditampilkan`,
            `Rentang: ${firstTime} – ${lastTime}`,
        ];
        if (payload.truncated) {
            parts.push(`Terbatas ${payload.limit} titik terbaru dari total ${payload.total_points} titik di server`);
        }
        if (points.length === 1) {
            parts.push('Hanya 1 titik tercatat (belum membentuk garis)');
        } else if (gapSegments > 0) {
            parts.push(`${gapSegments} segmen jeda berjauhan (>500 m atau >30 menit, garis titik-titik oranye)`);
        }
        metaEl.textContent = parts.join(' · ');

        if (latLngs.length >= 2) {
            map.fitBounds(L.latLngBounds(latLngs), { padding: [48, 48], maxZoom: 16 });
        } else if (latLngs.length === 1) {
            map.setView(latLngs[0], 15);
        }
    }

    async function loadHistory(hiker) {
        if (!hiker?.gps_history_url) return;
        if (activeController) activeController.abort();
        activeController = new AbortController();

        banner.classList.remove('d-none');
        titleEl.textContent = `Riwayat Titik GPS (Server): ${hiker.name || 'Pendaki'}`;
        metaEl.textContent = 'Memuat riwayat titik GPS dari server…';

        try {
            const response = await fetch(hiker.gps_history_url, {
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeController.signal,
            });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            const payload = await response.json();
            renderHistory(payload);
        } catch (error) {
            if (error.name === 'AbortError') return;
            historyLayer.clearLayers();
            metaEl.textContent = 'Gagal memuat riwayat titik GPS dari server. Periksa koneksi atau sesi login.';
        } finally {
            activeController = null;
        }
    }

    closeBtn.addEventListener('click', clearHistory);
    document.addEventListener('monitoring:gps-history', (event) => {
        loadHistory(event.detail?.hiker);
    });
})();
