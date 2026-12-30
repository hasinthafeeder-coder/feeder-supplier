(function () {
    "use strict";

    const element = document.getElementById("supplier_total_sales_chart");
    if (!element) return;

    const form = document.getElementById("sales-period-form");
    const select = document.getElementById("sales-period");
    const status = document.getElementById("sales-chart-status");
    const retry = document.getElementById("sales-chart-retry");
    const data = JSON.parse(element.dataset.chart);
    const labelStyle = { colors: "#919aa3", fontSize: "14px", fontFamily: "Outfit" };

    const chart = new ApexCharts(element, {
        series: [
            { name: "Orders", data: data.orders },
            { name: "Sales (LKR)", data: data.sales },
        ],
        chart: { height: 282, type: "line", animations: { speed: 500 }, toolbar: { show: false } },
        colors: ["#7A8494", "#EF4923"],
        dataLabels: { enabled: false },
        xaxis: {
            categories: data.labels,
            axisBorder: { show: false, color: "#e0e0e0" },
            axisTicks: { show: true, color: "#e0e0e0" },
            labels: { style: labelStyle },
        },
        yaxis: [
            { seriesName: "Orders", tickAmount: 3, min: 0, forceNiceScale: true, decimalsInFloat: 0, labels: { style: labelStyle } },
            { seriesName: "Sales (LKR)", opposite: true, tickAmount: 3, min: 0, labels: { style: labelStyle } },
        ],
        stroke: { curve: "straight", width: 2 },
        legend: {
            position: "top", fontSize: "14px", fontFamily: "Outfit",
            labels: { colors: "#919aa3" }, itemMargin: { horizontal: 12, vertical: 0 },
        },
        markers: { hover: { sizeOffset: 5 } },
        grid: { strokeDashArray: 5, borderColor: "#e0e0e0" },
        noData: { text: "No sales for this period" },
    });

    function showEmptyState(chartData) {
        status.textContent = chartData.orders.some((count) => count > 0)
            ? ""
            : "No sales for this period.";
    }

    function showError() {
        hasError = true;
        status.textContent = "Unable to load sales. Previous data may be shown.";
        retry.hidden = false;
        element.style.opacity = "0.35";
        element.setAttribute("aria-busy", "false");
    }

    showEmptyState(data);
    let lastApplied = select.value;
    let inFlight = null;
    let requestId = 0;
    let controller = null;
    let hasError = false;
    let rendered = false;
    let updateQueue = Promise.resolve(chart.render()).then(
        () => { rendered = true; },
        (error) => {
            console.error("Unable to render sales chart", error);
            if (requestId === 0) showError();
        },
    );

    async function refresh(force = false) {
        const period = select.value;
        if (!force && (period === inFlight || (inFlight === null && !hasError && period === lastApplied))) return;

        const currentId = ++requestId;
        if (controller) controller.abort();
        controller = new AbortController();
        inFlight = period;
        status.textContent = "Loading sales...";
        retry.hidden = true;
        element.style.opacity = "0.35";
        element.setAttribute("aria-busy", "true");

        try {
            const params = new URLSearchParams({ sales_period: period });
            const response = await fetch(`${element.dataset.url}?${params}`, {
                headers: { Accept: "application/json" },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error(`Sales request failed (${response.status})`);
            const next = await response.json();
            if (currentId !== requestId) return;
            if (!Array.isArray(next.labels) || !Array.isArray(next.orders) || !Array.isArray(next.sales)
                || next.labels.length !== next.orders.length || next.labels.length !== next.sales.length) {
                throw new Error("Invalid sales chart data");
            }

            const update = updateQueue.then(async () => {
                if (currentId !== requestId) return;
                if (!rendered) {
                    await chart.render();
                    rendered = true;
                }
                if (currentId !== requestId) return;
                await chart.updateOptions({
                    xaxis: { categories: next.labels },
                    series: [
                        { name: "Orders", data: next.orders },
                        { name: "Sales (LKR)", data: next.sales },
                    ],
                }, false, false);
            });
            updateQueue = update.then(() => {}, () => {});
            await update;
            if (currentId !== requestId) return;
            lastApplied = period;
            hasError = false;
            showEmptyState(next);
            element.style.opacity = "";
            element.setAttribute("aria-busy", "false");
        } catch (error) {
            if (currentId !== requestId) return;
            console.error("Unable to update sales chart", error);
            showError();
        } finally {
            if (currentId === requestId) {
                inFlight = null;
                controller = null;
            }
        }
    }

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        refresh();
    });
    select.addEventListener("change", () => refresh());
    retry.addEventListener("click", () => refresh(true));
})();
