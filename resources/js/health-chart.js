import { Chart, LineController, LineElement, PointElement, LinearScale, Tooltip } from 'chart.js';

// Only the parts a line chart needs, so the bundle stays small.
Chart.register(LineController, LineElement, PointElement, LinearScale, Tooltip);

// Health reports arrive every 15 minutes. A longer gap means the device was quiet, so the line breaks there.
const MAX_GAP_MS = 30 * 60 * 1000;

const utcTime = new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const utcHour = new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', hour: '2-digit', minute: '2-digit' });

/**
 * Alpine component: one line chart of a health value over time, with its check's
 * threshold as a dashed line.
 *
 * points: [{x, y}], x is Unix time in milliseconds, y may be null.
 * options: {label, unit, colour, threshold, min?, max?}
 *
 * The chart lives in a closure, not on the Alpine object, so Alpine never wraps it in a reactive proxy.
 */
export default (points, options) => {
    let chart = null;

    return {
        init() {
            const dark = document.documentElement.classList.contains('dark');
            const gridColour = dark ? 'rgba(255, 255, 255, 0.1)' : 'rgba(0, 0, 0, 0.08)';
            const textColour = dark ? '#a1a1aa' : '#71717a';
            const first = points[0].x;
            const last = points[points.length - 1].x;

            chart = new Chart(this.$refs.canvas, {
                type: 'line',
                data: {
                    datasets: [
                        {
                            label: options.label,
                            data: points,
                            borderColor: options.colour,
                            borderWidth: 2,
                            pointRadius: 0,
                            pointHitRadius: 6,
                            spanGaps: MAX_GAP_MS,
                        },
                        {
                            label: 'Alert threshold',
                            data: [{ x: first, y: options.threshold }, { x: last, y: options.threshold }],
                            borderColor: '#ef4444',
                            borderWidth: 1,
                            borderDash: [6, 4],
                            pointRadius: 0,
                            pointHitRadius: 0,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    interaction: { mode: 'nearest', axis: 'x', intersect: false },
                    scales: {
                        x: {
                            type: 'linear',
                            min: first,
                            max: last,
                            grid: { color: gridColour },
                            ticks: { color: textColour, maxTicksLimit: 8, callback: (value) => utcHour.format(value) },
                        },
                        y: {
                            min: options.min,
                            max: options.max,
                            grid: { color: gridColour },
                            ticks: { color: textColour, callback: (value) => `${value}${options.unit}` },
                        },
                    },
                    plugins: {
                        tooltip: {
                            filter: (item) => item.datasetIndex === 0,
                            callbacks: {
                                title: (items) => `${utcTime.format(items[0].parsed.x)} UTC`,
                                label: (item) => `${options.label}: ${item.parsed.y}${options.unit}`,
                            },
                        },
                    },
                },
            });
        },

        destroy() {
            chart?.destroy();
            chart = null;
        },
    };
};
