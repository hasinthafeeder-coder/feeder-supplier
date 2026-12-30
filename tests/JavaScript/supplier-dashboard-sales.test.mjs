import assert from "node:assert/strict";
import fs from "node:fs";
import test from "node:test";
import vm from "node:vm";

const script = fs.readFileSync(new URL("../../public/assets/js/custom/supplier-dashboard-sales.js", import.meta.url), "utf8");

function deferred() {
    let resolve;
    const promise = new Promise((done) => { resolve = done; });
    return { promise, resolve };
}

function setup(fetch) {
    const elements = {};
    for (const id of ["supplier_total_sales_chart", "sales-period-form", "sales-period", "sales-chart-status", "sales-chart-retry", "overview"]) {
        elements[id] = {
            dataset: {}, style: {}, attributes: {}, listeners: {}, textContent: "", hidden: false,
            setAttribute(name, value) { this.attributes[name] = value; },
            addEventListener(name, callback) { this.listeners[name] = callback; },
        };
    }
    const chartElement = elements.supplier_total_sales_chart;
    chartElement.dataset.chart = JSON.stringify({ labels: ["Jan"], orders: [1], sales: [20] });
    chartElement.dataset.url = "/dashboard/sales";
    elements["sales-period"].value = "this_year";
    elements.overview.textContent = "unchanged overview";
    const instances = [];
    class Chart {
        constructor(element, options) {
            this.element = element;
            this.options = options;
            this.updates = [];
            instances.push(this);
        }
        render() { return Promise.resolve(); }
        updateOptions(options) { this.updates.push(options); return Promise.resolve(); }
    }
    vm.runInNewContext(script, {
        document: { getElementById: (id) => elements[id] },
        ApexCharts: Chart, fetch, AbortController, URLSearchParams,
        console: { error() {} },
    });
    return { elements, chart: instances[0], instances };
}

function response(data, ok = true) {
    return { ok, status: ok ? 200 : 500, json: async () => data };
}

test("each filter updates only the existing chart without navigation", async () => {
    const requests = [];
    const ui = setup(async (url) => {
        requests.push(url);
        return response({ labels: ["period"], orders: [requests.length], sales: [requests.length * 10] });
    });
    for (const period of ["today", "this_month", "this_year", "all_time"]) {
        ui.elements["sales-period"].value = period;
        await ui.elements["sales-period"].listeners.change();
        assert.match(requests.at(-1), new RegExp(`sales_period=${period}$`));
        assert.equal(ui.chart.updates.at(-1).series[0].data[0], requests.length);
        assert.equal(ui.chart.updates.at(-1).series[1].data[0], requests.length * 10);
        assert.equal(ui.elements["sales-period"].value, period);
        assert.equal(ui.elements.overview.textContent, "unchanged overview");
    }
    let prevented = false;
    await ui.elements["sales-period-form"].listeners.submit({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(requests.length, 4);
    assert.equal(ui.instances.length, 1);
});

test("loading, error, retry and empty data stay in the chart area", async () => {
    const first = deferred();
    let calls = 0;
    const ui = setup(() => ++calls === 1
        ? first.promise
        : Promise.resolve(response({ labels: ["Jan"], orders: [0], sales: [0] })));
    ui.elements["sales-period"].value = "today";
    const pending = ui.elements["sales-period"].listeners.change();
    assert.equal(ui.elements["sales-chart-status"].textContent, "Loading sales...");
    assert.equal(ui.elements.supplier_total_sales_chart.attributes["aria-busy"], "true");
    first.resolve(response({}, false));
    await pending;
    assert.match(ui.elements["sales-chart-status"].textContent, /Unable to load sales/);
    assert.equal(ui.elements["sales-chart-retry"].hidden, false);
    await ui.elements["sales-chart-retry"].listeners.click();
    assert.equal(ui.elements["sales-chart-status"].textContent, "No sales for this period.");
    assert.equal(ui.elements["sales-chart-retry"].hidden, true);
    assert.equal(ui.elements.supplier_total_sales_chart.attributes["aria-busy"], "false");
    assert.equal(ui.elements.overview.textContent, "unchanged overview");
});

test("returning to the previous selection recovers from an error", async () => {
    let calls = 0;
    const ui = setup(async () => ++calls === 1
        ? response({ labels: [], orders: [1], sales: [] })
        : response({ labels: ["Jan"], orders: [1], sales: [20] }));
    ui.elements["sales-period"].value = "today";
    await ui.elements["sales-period"].listeners.change();
    assert.match(ui.elements["sales-chart-status"].textContent, /Unable to load sales/);
    ui.elements["sales-period"].value = "this_year";
    await ui.elements["sales-period"].listeners.change();
    assert.equal(calls, 2);
    assert.equal(ui.elements["sales-chart-status"].textContent, "");
    assert.equal(ui.elements.supplier_total_sales_chart.style.opacity, "");
});

test("a stale response cannot overwrite a newer selection", async () => {
    const first = deferred();
    const second = deferred();
    const signals = [];
    const ui = setup((url, options) => {
        signals.push(options.signal);
        return signals.length === 1 ? first.promise : second.promise;
    });
    ui.elements["sales-period"].value = "today";
    const oldRequest = ui.elements["sales-period"].listeners.change();
    ui.elements["sales-period"].value = "all_time";
    const newRequest = ui.elements["sales-period"].listeners.change();
    assert.equal(signals[0].aborted, true);
    second.resolve(response({ labels: ["new"], orders: [2], sales: [30] }));
    await newRequest;
    first.resolve(response({ labels: ["old"], orders: [1], sales: [10] }));
    await oldRequest;
    assert.equal(ui.chart.updates.length, 1);
    assert.equal(ui.chart.updates[0].xaxis.categories[0], "new");
    assert.equal(ui.elements["sales-period"].value, "all_time");
});

test("chart updates are serialized when a previous update is still rendering", async () => {
    let calls = 0;
    const ui = setup(async () => response({
        labels: [++calls === 1 ? "old" : "new"], orders: [calls], sales: [calls * 10],
    }));
    const firstUpdate = deferred();
    const applied = [];
    ui.chart.updateOptions = (options) => {
        applied.push(options.xaxis.categories[0]);
        return applied.length === 1 ? firstUpdate.promise : Promise.resolve();
    };
    ui.elements["sales-period"].value = "today";
    const oldRequest = ui.elements["sales-period"].listeners.change();
    while (applied.length === 0) await new Promise((resolve) => setImmediate(resolve));
    ui.elements["sales-period"].value = "all_time";
    const newRequest = ui.elements["sales-period"].listeners.change();
    await new Promise((resolve) => setImmediate(resolve));
    assert.deepEqual(applied, ["old"]);
    firstUpdate.resolve();
    await Promise.all([oldRequest, newRequest]);
    assert.deepEqual(applied, ["old", "new"]);
    assert.equal(ui.elements["sales-period"].value, "all_time");
});
