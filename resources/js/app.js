import deviceMap from './device-map';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('deviceMap', deviceMap);
});
