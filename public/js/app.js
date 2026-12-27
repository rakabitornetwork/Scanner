document.addEventListener('alpine:init', () => {
    Alpine.directive('confirm', (element, { expression }) => {
        element.addEventListener('submit', (event) => {
            if (! window.confirm(expression)) {
                event.preventDefault();
            }
        });
    });

    Alpine.data('scanProgress', (initial) => ({
        ...initial,

        init() {
            if (this.isPolling) {
                this.schedule();
            }
        },

        schedule() {
            setTimeout(() => this.poll(), 3000);
        },

        async poll() {
            try {
                const response = await fetch(this.url, { headers: { Accept: 'application/json' } });

                if (! response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const state = await response.json();

                if (state.status !== this.status) {
                    window.location.reload();

                    return;
                }

                this.phase = state.phase_label;
                this.progress = state.progress;
                this.requests = state.requests;
            } catch (error) {
                console.warn('Status scan tidak dapat diperbarui:', error);
            }

            this.schedule();
        },
    }));

    Alpine.data('scoreChart', (points) => ({
        init() {
            const styles = getComputedStyle(document.documentElement);
            const color = (name) => styles.getPropertyValue(`--color-${name}`).trim();

            new Chart(this.$refs.canvas, {
                type: 'line',
                data: {
                    labels: points.map((point) => point.label),
                    datasets: [{
                        label: 'Skor keamanan',
                        data: points.map((point) => point.value),
                        borderColor: '#338ced',
                        backgroundColor: '#338ced',
                        borderWidth: 2,
                        borderJoinStyle: 'round',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBorderColor: color('panel') || '#191a1d',
                        pointBorderWidth: 2,
                    }],
                },
                options: {
                    maintainAspectRatio: false,
                    animation: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: { legend: { display: false }, tooltip: { displayColors: false } },
                    scales: {
                        x: { grid: { display: false }, border: { color: '#2e2f35' }, ticks: { color: '#a3a3ab', maxRotation: 0, autoSkipPadding: 16 } },
                        y: { min: 0, max: 100, ticks: { stepSize: 25, color: '#a3a3ab' }, grid: { color: '#2e2f35' }, border: { display: false } },
                    },
                },
            });
        },
    }));
});
