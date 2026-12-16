const dataElement = document.getElementById('finance-chart-data');

if (dataElement) {
    const chartData = JSON.parse(dataElement.textContent || '{}');
    const lineCanvas = document.getElementById('finance-line-chart');
    const donutCanvas = document.getElementById('finance-donut-chart');

    if (lineCanvas || donutCanvas) {
        import('chart.js/auto')
            .then(({ default: Chart }) => {
                const rupiahFormatter = (value) =>
                    'Rp ' + Number(value || 0).toLocaleString('id-ID');

                if (lineCanvas && chartData.monthly) {
                    new Chart(lineCanvas, {
                        type: 'line',
                        data: {
                            labels: (chartData.monthly.labels || []),
                            datasets: [
                                {
                                    label: 'Pemasukan',
                                    data: chartData.monthly.income || [],
                                    borderColor: '#3a5280',
                                    backgroundColor: 'rgba(58, 82, 128, 0.12)',
                                    tension: 0.3,
                                    fill: true,
                                },
                                {
                                    label: 'Pengeluaran',
                                    data: chartData.monthly.expense || [],
                                    borderColor: '#b42318',
                                    backgroundColor: 'rgba(180, 35, 24, 0.10)',
                                    tension: 0.3,
                                    fill: true,
                                },
                            ],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: { position: 'bottom' },
                                tooltip: {
                                    callbacks: {
                                        label: (context) =>
                                            `${context.dataset.label}: ${rupiahFormatter(context.parsed.y)}`,
                                    },
                                },
                            },
                            scales: {
                                y: {
                                    ticks: {
                                        callback: (value) => rupiahFormatter(value),
                                    },
                                },
                            },
                        },
                    });
                }

                if (donutCanvas && chartData.expenseCategories && (chartData.expenseCategories.labels || []).length > 0) {
                    new Chart(donutCanvas, {
                        type: 'doughnut',
                        data: {
                            labels: chartData.expenseCategories.labels || [],
                            datasets: [
                                {
                                    data: chartData.expenseCategories.values || [],
                                    backgroundColor: [
                                        '#3a5280',
                                        '#c39a3b',
                                        '#b42318',
                                        '#4c6794',
                                        '#6f88b0',
                                        '#a37d29',
                                        '#9fb1d0',
                                        '#8f1d14',
                                    ],
                                },
                            ],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: { position: 'bottom' },
                                tooltip: {
                                    callbacks: {
                                        label: (context) =>
                                            `${context.label}: ${rupiahFormatter(context.parsed)}`,
                                    },
                                },
                            },
                        },
                    });
                }
            })
            .catch(() => {
                // Grafik gagal dimuat: tabel ringkas tetap tersedia.
            });
    }
}
