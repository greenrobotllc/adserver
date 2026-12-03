import 'bootstrap';
import {
    Chart,
    BarController,
    BarElement,
    CategoryScale,
    DoughnutController,
    ArcElement,
    Legend,
    LineController,
    LineElement,
    LinearScale,
    PointElement,
    Tooltip,
} from 'chart.js';

Chart.register(
    BarController, BarElement, CategoryScale, DoughnutController, ArcElement,
    Legend, LineController, LineElement, LinearScale, PointElement, Tooltip,
);

// Confirm destructive actions: <form data-confirm="Are you sure?">
document.addEventListener('submit', (event) => {
    const message = event.target.dataset?.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// <select data-form-action="/path/__ID__/x"> with numeric option values sets its form's
// action from that fixed template (e.g. "add this unit to zone 3"). Only digits are accepted.
document.addEventListener('change', (event) => {
    const select = event.target;
    if (!select.matches?.('select[data-form-action]')) return;
    const id = select.value;
    select.form.action = /^[0-9]+$/.test(id) ? select.dataset.formAction.replace('__ID__', id) : '';
});

// Game setup: hide the "new app" fields when an existing app is picked.
const appPicker = document.querySelector('select[data-toggle-new-app]');
const newApp = document.querySelector('[data-new-app]');
if (appPicker && newApp) {
    const sync = () => {
        const existing = appPicker.value !== '';
        newApp.hidden = existing;
        // Hidden fields are disabled too, so they are neither validated nor submitted.
        newApp.querySelectorAll('input, select').forEach((field) => { field.disabled = existing; });
    };
    appPicker.addEventListener('change', sync);
    sync();
}

// <a data-auto-follow> is followed right away (Connect hand-off to the network).
const autoFollow = document.querySelector('a[data-auto-follow]');
if (autoFollow) {
    setTimeout(() => autoFollow.click(), 50);
}

// Copy buttons: <button data-copy-target="#id">
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-target]');
    if (!button) return;
    const target = document.querySelector(button.dataset.copyTarget);
    if (!target) return;
    try {
        await navigator.clipboard.writeText(target.textContent.trim());
        const label = button.textContent;
        button.textContent = 'Copied!';
        setTimeout(() => { button.textContent = label; }, 1500);
    } catch {
        window.getSelection().selectAllChildren(target);
    }
});

// Reports charts. Data comes from <script type="application/json" id="report-data">.
const reportData = document.getElementById('report-data');
if (reportData) {
    const data = JSON.parse(reportData.textContent);
    const colors = { adsense: '#00a65a', lsm: '#d81b60', liberty: '#3c8dbc', other: '#ff851b' };
    const labels = { adsense: 'AdSense', lsm: 'LSM', liberty: 'Liberty', other: 'Other' };
    const lineChart = (id, series, prefix) => {
        const el = document.getElementById(id);
        if (!el) return;
        new Chart(el, {
            type: 'line',
            data: {
                labels: data.labels,
                datasets: Object.entries(series).map(([type, values]) => ({
                    label: labels[type] ?? type,
                    data: values,
                    borderColor: colors[type],
                    backgroundColor: colors[type],
                    tension: 0.2,
                })),
            },
            options: {
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true, ticks: { callback: (v) => prefix + v } } },
            },
        });
    };
    lineChart('income-chart', data.income, '$');
    lineChart('rpm-chart', data.rpm, '$');

    const viewsEl = document.getElementById('views-chart');
    if (viewsEl) {
        const types = Object.keys(data.views);
        new Chart(viewsEl, {
            type: 'doughnut',
            data: {
                labels: types.map((t) => labels[t] ?? t),
                datasets: [{ data: types.map((t) => data.views[t]), backgroundColor: types.map((t) => colors[t] ?? '#999') }],
            },
            options: { maintainAspectRatio: false },
        });
    }
}
