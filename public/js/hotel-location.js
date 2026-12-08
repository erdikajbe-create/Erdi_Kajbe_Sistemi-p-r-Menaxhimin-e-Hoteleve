document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-hotel-map]').forEach((root) => {
        const canvas = root.querySelector('[data-hotel-map-canvas]');
        if (!canvas || !window.L) return;

        const latitude = Number(root.dataset.lat);
        const longitude = Number(root.dataset.lng);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return;

        const map = window.L.map(canvas, { scrollWheelZoom: false, tap: true }).setView([latitude, longitude], 16);
        const tiles = window.L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a> &copy; <a href="https://carto.com/attributions">CARTO</a>',
        }).addTo(map);
        tiles.once('tileload', () => {
            root.classList.add('has-tiles');
            window.setTimeout(() => map.invalidateSize(), 80);
        });

        const icon = window.L.divIcon({
            className: 'hotel-map-div-icon',
            html: '<span class="hotel-map-pin" aria-hidden="true">E</span>',
            iconSize: [42, 50],
            iconAnchor: [21, 47],
            popupAnchor: [0, -44],
        });
        const marker = window.L.marker([latitude, longitude], { icon, title: root.dataset.name || 'Hotel Erdi', alt: root.dataset.name || 'Hotel Erdi' }).addTo(map);

        const popup = document.createElement('div');
        popup.className = 'hotel-location-popup';
        const name = document.createElement('strong');
        name.textContent = root.dataset.name || 'Hotel Erdi';
        const address = document.createElement('p');
        address.textContent = root.dataset.address || '';
        const actions = document.createElement('div');
        actions.className = 'hotel-location-popup__actions';
        const directions = document.createElement('a');
        directions.href = root.dataset.directions || '#';
        directions.target = '_blank';
        directions.rel = 'noopener noreferrer';
        directions.textContent = `${root.dataset.directionsLabel || 'Directions'} ↗`;
        actions.append(directions);
        if (root.dataset.phone) {
            const phone = document.createElement('a');
            phone.href = `tel:${root.dataset.phone.replace(/[^0-9+]/g, '')}`;
            phone.textContent = root.dataset.callLabel || 'Call';
            actions.append(phone);
        }
        popup.append(name, address, actions);
        marker.bindPopup(popup, { closeButton: true, autoPan: true });
    });
});
