(function () {
    "use strict";

    const results = document.getElementById("top-products-results");
    const search = document.getElementById("top-products-search");
    const dateFrom = document.getElementById("top-products-date-from");
    const dateTo = document.getElementById("top-products-date-to");
    const filterButton = document.querySelector(".top-products-filter-btn");
    const resetButton = document.querySelector(".top-products-reset-btn");
    const productStatus = document.getElementById("top-products-status");
    const courierBody = document.getElementById("courier-table-body");
    const courierSearch = document.getElementById("couriers-search");
    const courierShowing = document.getElementById("courier-showing");
    const courierPagination = document.getElementById("courier-pagination");

    if (results && search && dateFrom && dateTo && filterButton && resetButton) {
        let currentPage = 1;
        let requestController = null;
        let requestId = 0;
        let searchTimer = null;

        async function refreshProducts(page) {
            const currentId = ++requestId;
            if (requestController) requestController.abort();
            requestController = new AbortController();
            currentPage = page;
            results.setAttribute("aria-busy", "true");
            if (productStatus) {
                productStatus.hidden = true;
                productStatus.textContent = "";
            }

            const params = new URLSearchParams({ page: String(page) });
            if (dateFrom.value) params.set("date_from", dateFrom.value);
            if (dateTo.value) params.set("date_to", dateTo.value);
            if (search.value.trim()) params.set("search", search.value.trim());

            try {
                const response = await fetch(`${results.dataset.url}?${params.toString()}`, {
                    headers: { Accept: "application/json" },
                    signal: requestController.signal,
                });
                if (!response.ok) throw new Error(`Top products request failed (${response.status})`);
                const payload = await response.json();
                if (currentId !== requestId) return;
                if (typeof payload.html !== "string") throw new Error("Invalid top products response");

                results.innerHTML = payload.html;
                results.setAttribute("aria-busy", "false");
            } catch (error) {
                if (currentId !== requestId || error.name === "AbortError") return;
                console.error("Unable to update top selling products", error);
                results.setAttribute("aria-busy", "false");
                if (productStatus) {
                    productStatus.textContent = "Unable to load top selling products. Please try again.";
                    productStatus.hidden = false;
                }
            } finally {
                if (currentId === requestId) requestController = null;
            }
        }

        filterButton.addEventListener("click", () => refreshProducts(1));
        resetButton.addEventListener("click", () => {
            search.value = "";
            dateFrom.value = "";
            dateTo.value = "";
            refreshProducts(1);
        });
        search.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
                event.preventDefault();
                refreshProducts(1);
            }
        });
        search.addEventListener("input", () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => refreshProducts(1), 300);
        });
        results.addEventListener("click", (event) => {
            const button = event.target.closest("[data-top-products-page]");
            if (!button || button.disabled) return;
            refreshProducts(Number(button.dataset.topProductsPage));
        });
    }

    if (!courierBody || !courierSearch || !courierShowing || !courierPagination) return;

    const courierRows = Array.from(courierBody.querySelectorAll("[data-courier-row]"));
    let courierPage = 1;
    let noCourierMatches = null;

    function renderCouriers() {
        const query = courierSearch.value.trim().toLocaleLowerCase();
        const matchingRows = courierRows.filter((row) => row.textContent.toLocaleLowerCase().includes(query));
        const pageSize = 5;
        const total = matchingRows.length;
        const lastPage = Math.max(1, Math.ceil(total / pageSize));
        courierPage = Math.min(courierPage, lastPage);

        courierRows.forEach((row) => {
            const index = matchingRows.indexOf(row);
            row.hidden = index < 0 || index < (courierPage - 1) * pageSize || index >= courierPage * pageSize;
        });

        if (noCourierMatches) noCourierMatches.remove();
        noCourierMatches = null;
        if (total === 0 && courierRows.length > 0) {
            noCourierMatches = document.createElement("tr");
            const cell = document.createElement("td");
            cell.colSpan = 4;
            cell.className = "text-center text-body py-4";
            cell.textContent = "No matching courier services.";
            noCourierMatches.appendChild(cell);
            courierBody.appendChild(noCourierMatches);
        }

        courierShowing.textContent = `Showing ${total ? (courierPage - 1) * pageSize + 1 : 0} to ${Math.min(courierPage * pageSize, total)} of ${total} entries`;
        renderCourierPagination(lastPage);
    }

    function renderCourierPagination(lastPage) {
        courierPagination.hidden = lastPage <= 1;
        courierPagination.dataset.lastPage = String(lastPage);
        const list = courierPagination.querySelector("ul");
        list.replaceChildren();

        const firstLink = Math.max(1, courierPage - 1);
        const lastLink = Math.min(lastPage, courierPage + 1);
        appendCourierPage(list, "west", "Previous", Math.max(1, courierPage - 1), courierPage === 1);
        for (let page = firstLink; page <= lastLink; page++) {
            appendCourierPage(list, String(page), String(page), page, false, page === courierPage);
        }
        appendCourierPage(list, "east", "Next", Math.min(lastPage, courierPage + 1), courierPage === lastPage);
    }

    function appendCourierPage(list, label, ariaLabel, page, disabled, active) {
        const item = document.createElement("li");
        item.className = `page-item${disabled ? " disabled" : ""}`;
        const button = document.createElement("button");
        button.type = "button";
        button.className = `page-link${label === "west" || label === "east" ? " icon" : ""}${active ? " active" : ""}`;
        button.setAttribute("aria-label", ariaLabel);
        if (active) button.setAttribute("aria-current", "page");
        if (disabled) button.disabled = true;
        else button.dataset.courierPage = String(page);

        if (label === "west" || label === "east") {
            const icon = document.createElement("i");
            icon.className = "material-symbols-outlined";
            icon.textContent = label;
            button.appendChild(icon);
        } else {
            button.textContent = label;
        }

        item.appendChild(button);
        list.appendChild(item);
    }

    courierSearch.closest("form").addEventListener("submit", (event) => event.preventDefault());
    courierSearch.addEventListener("input", () => {
        courierPage = 1;
        renderCouriers();
    });
    courierPagination.addEventListener("click", (event) => {
        const button = event.target.closest("[data-courier-page]");
        if (!button || button.disabled) return;
        courierPage = Number(button.dataset.courierPage);
        renderCouriers();
    });

    renderCouriers();
})();
