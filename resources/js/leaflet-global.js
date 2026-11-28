import L from 'leaflet';

// leaflet.markercluster attaches itself to a global `L`, so it must exist before that plugin loads.
window.L = L;

export default L;
