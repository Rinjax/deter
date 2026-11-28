import deviceMap from './device-map';
import healthChart from './health-chart';
import pieChart from './pie-chart';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('deviceMap', deviceMap);
    window.Alpine.data('healthChart', healthChart);
    window.Alpine.data('pieChart', pieChart);
});
