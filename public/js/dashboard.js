(function () {
    'use strict';

    const charts = [];

    function cssVar(name, fallback) {
        const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return value || fallback;
    }

    function themeColors() {
        return {
            text: cssVar('--bs-body-color', '#212529'),
            muted: cssVar('--bs-secondary-color', '#6c757d'),
            grid: cssVar('--bs-border-color', '#dee2e6'),
            primary: cssVar('--bs-primary', '#0d6efd'),
            success: cssVar('--bs-success', '#198754'),
            warning: cssVar('--bs-warning', '#ffc107'),
            danger: cssVar('--bs-danger', '#dc3545'),
            secondary: cssVar('--bs-secondary', '#6c757d'),
            info: cssVar('--bs-info', '#0dcaf0'),
        };
    }

    function showFallback(id) {
        const el = document.getElementById(id);
        if (el) {
            el.classList.remove('d-none');
        }
    }

    function destroyCharts() {
        while (charts.length) {
            const chart = charts.pop();
            try { chart.destroy(); } catch (e) { /* ignore */ }
        }
    }

    function donut(canvasId, labels, data, colors, fallbackId) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || typeof Chart === 'undefined') {
            showFallback(fallbackId);
            return;
        }
        if (!data.some((v) => Number(v) > 0)) {
            canvas.parentElement.innerHTML = '<div class="text-secondary small">Aucune donnée pour cette période.</div>';
            return;
        }
        const c = themeColors();
        const chart = new Chart(canvas, {
            type: 'doughnut',
            data: { labels, datasets: [{ data, backgroundColor: colors, borderWidth: 0 }] },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { color: c.text } } },
            },
        });
        charts.push(chart);
    }

    function bars(canvasId, labels, data, color, fallbackId, horizontal) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || typeof Chart === 'undefined') {
            showFallback(fallbackId);
            return;
        }
        if (!data.length || !data.some((v) => Number(v) > 0)) {
            canvas.parentElement.innerHTML = '<div class="text-secondary small">Aucune donnée pour cette période.</div>';
            return;
        }
        const c = themeColors();
        const chart = new Chart(canvas, {
            type: 'bar',
            data: { labels, datasets: [{ label: 'Tâches', data, backgroundColor: color, borderRadius: 6 }] },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { ticks: { color: c.muted }, grid: { color: c.grid } },
                    y: { ticks: { color: c.muted }, grid: { color: c.grid }, beginAtZero: true, precision: 0 },
                },
            },
        });
        charts.push(chart);
    }

    function line(canvasId, labels, data, fallbackId) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || typeof Chart === 'undefined') {
            showFallback(fallbackId);
            return;
        }
        const c = themeColors();
        const chart = new Chart(canvas, {
            type: 'line',
            data: {
                labels,
                datasets: [{
                    label: 'Terminées',
                    data,
                    borderColor: c.success,
                    backgroundColor: c.success,
                    tension: 0.3,
                    fill: false,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { labels: { color: c.text } } },
                scales: {
                    x: { ticks: { color: c.muted }, grid: { color: c.grid } },
                    y: { ticks: { color: c.muted }, grid: { color: c.grid }, beginAtZero: true, precision: 0 },
                },
            },
        });
        charts.push(chart);
    }

    function calendar(elementId, url, fallbackId) {
        const el = document.getElementById(elementId);
        if (!el) { return; }
        if (typeof FullCalendar === 'undefined') {
            showFallback(fallbackId);
            el.classList.add('d-none');
            return;
        }
        const c = themeColors();
        const cal = new FullCalendar.Calendar(el, {
            initialView: 'dayGridMonth',
            locale: 'fr',
            firstDay: 1,
            height: 'auto',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,listWeek',
            },
            buttonText: { today: "Aujourd'hui", month: 'Mois', week: 'Semaine', list: 'Liste' },
            events: url,
            eventClick: function (info) {
                if (info.event.url) {
                    info.jsEvent.preventDefault();
                    window.location.href = info.event.url;
                }
            },
        });
        cal.render();
        el.dataset.rendered = '1';
        el._teamoCalendar = cal;
    }

    function renderEmployeeDashboard() {
        const dataEl = document.getElementById('employeeDashboardData');
        if (!dataEl) { return; }

        destroyCharts();

        let status = {}; let priority = {}; let completed = []; let workload = [];
        try { status = JSON.parse(dataEl.dataset.status || '{}'); } catch (e) { status = {}; }
        try { priority = JSON.parse(dataEl.dataset.priority || '{}'); } catch (e) { priority = {}; }
        try { completed = JSON.parse(dataEl.dataset.completed || '[]'); } catch (e) { completed = []; }
        try { workload = JSON.parse(dataEl.dataset.workload || '[]'); } catch (e) { workload = []; }

        const c = themeColors();
        donut('employeeStatusChart',
            ['À faire', 'En cours', 'Bloquée', 'Terminée'],
            [status.todo || 0, status.in_progress || 0, status.blocked || 0, status.done || 0],
            [c.secondary, c.primary, c.danger, c.success],
            'employeeStatusChartFallback'
        );

        bars('employeePriorityChart',
            ['Basse', 'Moyenne', 'Haute', 'Urgente'],
            [priority.low || 0, priority.medium || 0, priority.high || 0, priority.urgent || 0],
            [c.secondary, c.primary, c.warning, c.danger],
            'employeePriorityChartFallback',
            false
        );

        line('employeeCompletionChart',
            completed.map((d) => d.label),
            completed.map((d) => d.total),
            'employeeCompletionChartFallback'
        );

        if (Array.isArray(workload) && workload.length) {
            bars('employeeWorkloadChart',
                workload.map((w) => w.project),
                workload.map((w) => w.total),
                c.info,
                'employeeWorkloadChartFallback',
                true
            );
        }

        const calEl = document.getElementById('employeeCalendar');
        if (calEl && !calEl.dataset.rendered) {
            calendar('employeeCalendar', dataEl.dataset.calendarUrl, 'employeeCalendarFallback');
        } else if (calEl && calEl._teamoCalendar) {
            calEl._teamoCalendar.render();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        renderEmployeeDashboard();

        const observer = new MutationObserver(function (mutations) {
            for (const m of mutations) {
                if (m.attributeName === 'data-bs-theme') {
                    renderEmployeeDashboard();
                    break;
                }
            }
        });
        observer.observe(document.documentElement, { attributes: true });
    });
})();