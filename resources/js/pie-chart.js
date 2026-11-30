import { Chart, DoughnutController, ArcElement, Tooltip } from 'chart.js';

// Only the parts a doughnut chart needs, so the bundle stays small.
Chart.register(DoughnutController, ArcElement, Tooltip);

/**
 * Alpine component: a doughnut of device counts. A slice with a url opens it when clicked.
 * The total in the middle is plain HTML laid over the canvas by the Blade view.
 *
 * slices: [{label, count, colour, darkColour?, url?}], darkColour is used in dark mode when given.
 *
 * The chart lives in a closure, not on the Alpine object, so Alpine never wraps it in a reactive proxy.
 */
export default (slices) => {
    let chart = null;

    return {
        init() {
            // The gap between slices is drawn in the card's own colour, so it reads as a gap in both themes.
            const dark = document.documentElement.classList.contains('dark');
            const surface = getComputedStyle(this.$el.closest('[data-flux-card]') ?? this.$el).backgroundColor;

            chart = new Chart(this.$refs.canvas, {
                type: 'doughnut',
                data: {
                    labels: slices.map((slice) => slice.label),
                    datasets: [
                        {
                            data: slices.map((slice) => slice.count),
                            backgroundColor: slices.map((slice) => (dark && slice.darkColour) || slice.colour),
                            borderColor: surface,
                            borderWidth: 2,
                            hoverOffset: 6,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    cutout: '65%',
                    layout: { padding: 6 },
                    onHover: (event, elements) => {
                        event.native.target.style.cursor = elements.length && slices[elements[0].index].url ? 'pointer' : 'default';
                    },
                    onClick: (event, elements) => {
                        if (elements.length && slices[elements[0].index].url) {
                            window.Livewire.navigate(slices[elements[0].index].url);
                        }
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: (item) => ` ${item.label}: ${item.parsed.toLocaleString()}`,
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
