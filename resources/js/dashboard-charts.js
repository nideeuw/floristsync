import Chart from 'chart.js/auto';

const colors = ['#7E8C69', '#F6B0BB', '#9CAD8C', '#F1C8CB', '#374030'];
const rupiah = (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(v);
const base = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { position: 'bottom' } },
};

const readData = (canvas) => {
    try {
        return JSON.parse(canvas.dataset.chart);
    } catch (e) {
        return null;
    }
};

const drawChannel = () => {
    const canvas = document.getElementById('channelChart');
    const channels = canvas ? readData(canvas) : null;

    if (! channels) {
        return;
    }

    new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: channels.labels,
            datasets: [{ data: channels.data, backgroundColor: ['#7E8C69', '#F6B0BB'] }],
        },
        options: {
            ...base,
            plugins: {
                ...base.plugins,
                tooltip: { callbacks: { label: (ctx) => ' ' + ctx.label + ': ' + rupiah(ctx.parsed) } },
            },
        },
    });
};

const drawPayment = () => {
    const canvas = document.getElementById('paymentChart');
    const methods = canvas ? readData(canvas) : null;

    if (! methods) {
        return;
    }

    new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: methods.map((m) => m.label),
            datasets: [{ data: methods.map((m) => m.orders), backgroundColor: colors }],
        },
        options: {
            ...base,
            plugins: {
                ...base.plugins,
                tooltip: {
                    callbacks: {
                        label: (ctx) => ' ' + ctx.label + ': ' + ctx.parsed + ' orders (' + rupiah(methods[ctx.dataIndex].revenue) + ')',
                    },
                },
            },
        },
    });
};

const drawRevenueAndCategories = async () => {
    const revenueCanvas = document.getElementById('revenueChart');
    const categoryCanvas = document.getElementById('categoryChart');

    if (! revenueCanvas || ! categoryCanvas) {
        return;
    }

    const headers = { Accept: 'application/json' };
    const days = revenueCanvas.dataset.days || '7';

    const load = async (url) => (await fetch(url, { headers })).json();

    // Both at once: the second chart does not wait for the first one.
    const [revenue, categories] = await Promise.all([
        load('/api/dashboard/revenue?days=' + encodeURIComponent(days)),
        load('/api/dashboard/top-categories'),
    ]);

    new Chart(revenueCanvas, {
        type: 'bar',
        data: {
            labels: revenue.labels,
            datasets: revenue.datasets.map((set, i) => ({
                ...set,
                backgroundColor: i === 0 ? '#7E8C69' : '#F6B0BB',
                borderRadius: 6,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { ticks: { callback: rupiah } } },
        },
    });

    new Chart(categoryCanvas, {
        type: 'doughnut',
        data: {
            labels: categories.labels,
            datasets: [{
                data: categories.data,
                backgroundColor: ['#7E8C69', '#F6B0BB', '#9CAD8C', '#F1C8CB', '#374030'],
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
        },
    });
};

const run = () => {
    drawChannel();
    drawPayment();
    drawRevenueAndCategories().catch((error) => console.error('Could not draw the dashboard charts.', error));
};

// The canvases are new after a reload-free update (see live.js).
document.addEventListener('live:updated', () => {
    Object.values(Chart.instances).forEach((chart) => chart.destroy());
    run();
});

// Same timing as the old DOMContentLoaded inline script: after every module on the page has run.
if (document.readyState === 'complete') {
    run();
} else {
    window.addEventListener('load', run, { once: true });
}
