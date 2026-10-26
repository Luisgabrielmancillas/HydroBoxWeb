import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const view = readFileSync(new URL('../../resources/views/dashboard.blade.php', import.meta.url), 'utf8');
const chartFunctions = view.slice(view.indexOf('        function chartNumber('), view.indexOf("        document.addEventListener('DOMContentLoaded'"));

for (const dark of [false, true]) {
    test(`summary charts render and refresh canonical ORP readings in ${dark ? 'dark' : 'light'} theme`, () => {
        const charts = new Map();
        const context = {
            barChartInstance: null,
            lineChartInstance: null,
            document: {
                documentElement: { classList: { contains: () => dark } },
                getElementById: id => ({ id }),
            },
            Chart: class {
                constructor(canvas, config) {
                    this.data = config.data;
                    charts.set(canvas.id, this);
                }
                update(mode) { this.updated = mode; }
            },
        };
        runInNewContext(chartFunctions, context);
        const data = {
            labels: ['10:00', '10:05'],
            averages: { ph: 6.1, orp: 356.02, tempAgua: 22, tempAire: 24, humAire: 59, nivelAgua: 17 },
            datasets: { ph: [6, 6.2], orp: [354.8, 357.24], tempAgua: [21, 23], tempAire: [23, 25], humAire: [58, 60], nivelAgua: [16, 18] },
        };
        context.updateCharts(data);
        const bar = charts.get('barChart');
        const line = charts.get('lineChart');
        assert.equal(bar.data.datasets[0].data[bar.data.labels.indexOf('ORP')], 356.02);
        assert.deepEqual(Array.from(line.data.datasets.find(d => d.label === 'ORP').data), data.datasets.orp);
        data.averages.orp = 0;
        data.datasets.orp = [0, 0];
        context.updateCharts(data);
        assert.equal(charts.get('barChart'), bar);
        assert.equal(charts.get('lineChart'), line);
        assert.equal(bar.data.datasets[0].data[bar.data.labels.indexOf('ORP')], 0);
        assert.deepEqual(Array.from(line.data.datasets.find(d => d.label === 'ORP').data), [0, 0]);
        assert.equal(bar.updated, 'none');
        assert.equal(line.updated, 'none');
    });
}
