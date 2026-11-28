import L from './leaflet-global';
import 'leaflet.markercluster';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import 'leaflet.markercluster/dist/MarkerCluster.Default.css';

const UK_CENTRE = [54.5, -3.0];

const ONLINE_COLOUR = '#4ade80';
const OFFLINE_COLOUR = '#ef4444';

/**
 * Cluster icon: red when any device inside it is offline, green when all are online.
 */
function clusterIcon(cluster) {
    const anyOffline = cluster.getAllChildMarkers().some((marker) => marker.options.status !== 'online');

    return L.divIcon({
        html: `<div><span>${cluster.getChildCount()}</span></div>`,
        className: `marker-cluster ${anyOffline ? 'marker-cluster-offline' : 'marker-cluster-online'}`,
        iconSize: L.point(40, 40),
    });
}

/**
 * Popup body, built with textContent so device names are never parsed as HTML.
 * The link uses Livewire's SPA navigation, like wire:navigate links elsewhere.
 */
function popupFor(device, url) {
    const body = document.createElement('div');
    const name = document.createElement('strong');
    const details = document.createElement('div');
    const link = document.createElement('a');

    name.textContent = device.name;
    details.textContent = `${device.identifier} · ${device.status}`;
    link.href = url;
    link.textContent = 'View device';
    link.addEventListener('click', (event) => {
        // Let ctrl/cmd/shift-click open a new tab or window as normal.
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) {
            return;
        }

        event.preventDefault();
        window.Livewire.navigate(link.href);
    });
    body.append(name, details, link);

    return body;
}

/**
 * Alpine component: a Leaflet map with one clustered dot per device.
 *
 * The map lives in a closure, not on the Alpine object, so Alpine never wraps
 * Leaflet's objects in reactive proxies.
 */
export default (devices, deviceUrlTemplate) => {
    let map = null;

    const urlFor = (device) => deviceUrlTemplate.replace('__device__', encodeURIComponent(device.identifier));

    return {
        init() {
            map = L.map(this.$el, { preferCanvas: true });

            // The first view is set once, with no animation: leaving the page mid-animation breaks Leaflet.
            // Bounds come from the devices themselves, as with chunkedLoading the cluster group fills in later.
            if (devices.length > 0) {
                map.fitBounds(devices.map((device) => [device.latitude, device.longitude]), { padding: [20, 20] });
            } else {
                map.setView(UK_CENTRE, 6);
            }

            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                maxZoom: 19,
            }).addTo(map);

            const clusters = L.markerClusterGroup({ chunkedLoading: true, iconCreateFunction: clusterIcon });

            clusters.addLayers(devices.map((device) => L.circleMarker([device.latitude, device.longitude], {
                radius: 8,
                weight: 1,
                color: '#18181b',
                fillColor: device.status === 'online' ? ONLINE_COLOUR : OFFLINE_COLOUR,
                fillOpacity: 1,
                status: device.status,
            }).bindPopup(() => popupFor(device, urlFor(device)))));

            map.addLayer(clusters);
        },

        destroy() {
            map?.remove();
            map = null;
        },
    };
};
