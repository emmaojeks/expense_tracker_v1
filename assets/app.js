(() => {
    "use strict";

    const nairaFormatter = new Intl.NumberFormat("en-NG", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

    function formatNaira(value) {
        const num = Number(value) || 0;
        const prefix = num < 0 ? "-" : "";
        return `${prefix}₦${nairaFormatter.format(Math.abs(num))}`;
    }

    // 1. Password visibility toggles (Login & Change Password modal)
    document.querySelectorAll("[data-toggle-password]").forEach((btn) => {
        btn.addEventListener("click", () => {
            const targetId = btn.getAttribute("data-toggle-password");
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }
            const show = input.type === "password";
            input.type = show ? "text" : "password";
            btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
            const icon = btn.querySelector("i");
            if (icon) {
                icon.className = show ? "bi bi-eye-slash" : "bi bi-eye";
            }
        });
    });

    // 2. Change Password modal validation
    const changePwForm = document.getElementById("changePasswordForm");
    const changePwError = document.getElementById("changePasswordError");
    const changePwModal = document.getElementById("changePasswordModal");

    if (changePwForm && changePwError) {
        changePwForm.addEventListener("submit", (event) => {
            const newPw = document.getElementById("newPassword")?.value ?? "";
            const confirmPw = document.getElementById("confirmPassword")?.value ?? "";

            if (newPw.length < 8) {
                event.preventDefault();
                changePwError.textContent = "New password must be at least 8 characters long.";
                changePwError.classList.remove("d-none");
                return;
            }

            if (newPw !== confirmPw) {
                event.preventDefault();
                changePwError.textContent = "New password and confirmation do not match.";
                changePwError.classList.remove("d-none");
                return;
            }

            changePwError.classList.add("d-none");
        });
    }

    if (changePwModal && changePwForm && changePwError) {
        changePwModal.addEventListener("hidden.bs.modal", () => {
            changePwForm.reset();
            changePwError.classList.add("d-none");
        });
    }

    // 3. Receipt upload preview & 5 MB client-side guard
    const receiptInput = document.getElementById("expenseReceiptInput");
    const receiptPreviewWrap = document.getElementById("receiptPreviewWrap");
    const receiptPreviewImg = document.getElementById("receiptPreviewImg");
    const clearReceiptBtn = document.getElementById("clearReceiptBtn");
    const receiptClientError = document.getElementById("receiptClientError");
    const MAX_BYTES = 5 * 1024 * 1024;
    const ALLOWED_TYPES = new Set(["image/jpeg", "image/png", "image/webp"]);

    function resetReceiptPreview() {
        if (receiptInput) {
            receiptInput.value = "";
        }
        if (receiptPreviewImg) {
            receiptPreviewImg.src = "";
        }
        if (receiptPreviewWrap) {
            receiptPreviewWrap.classList.add("d-none");
        }
    }

    if (receiptInput) {
        receiptInput.addEventListener("change", () => {
            if (receiptClientError) {
                receiptClientError.classList.add("d-none");
                receiptClientError.textContent = "";
            }

            const file = receiptInput.files?.[0];
            if (!file) {
                resetReceiptPreview();
                return;
            }

            if (!ALLOWED_TYPES.has(file.type)) {
                resetReceiptPreview();
                if (receiptClientError) {
                    receiptClientError.textContent = "Please choose a JPG, PNG, or WEBP image.";
                    receiptClientError.classList.remove("d-none");
                }
                return;
            }

            if (file.size > MAX_BYTES) {
                resetReceiptPreview();
                if (receiptClientError) {
                    receiptClientError.textContent = "Receipt image must be 5 MB or smaller.";
                    receiptClientError.classList.remove("d-none");
                }
                return;
            }

            const reader = new FileReader();
            reader.onload = (ev) => {
                if (receiptPreviewImg && typeof ev.target?.result === "string") {
                    receiptPreviewImg.src = ev.target.result;
                    receiptPreviewWrap?.classList.remove("d-none");
                }
            };
            reader.readAsDataURL(file);
        });
    }

    if (clearReceiptBtn) {
        clearReceiptBtn.addEventListener("click", () => {
            resetReceiptPreview();
            if (receiptClientError) {
                receiptClientError.classList.add("d-none");
            }
        });
    }

    // 4. Receipt lightbox modal
    const receiptModal = document.getElementById("receiptModal");
    if (receiptModal) {
        receiptModal.addEventListener("show.bs.modal", (event) => {
            const trigger = event.relatedTarget;
            if (!(trigger instanceof HTMLElement)) {
                return;
            }
            const url = trigger.getAttribute("data-receipt-url") || "";
            const title = trigger.getAttribute("data-receipt-title") || "Receipt Preview";
            const meta = trigger.getAttribute("data-receipt-meta") || "";

            const titleEl = document.getElementById("receiptModalTitle");
            const metaEl = document.getElementById("receiptModalMeta");
            const imgEl = document.getElementById("receiptModalImg");
            const dlEl = document.getElementById("receiptModalDownload");

            if (titleEl) titleEl.textContent = title;
            if (metaEl) metaEl.textContent = meta;
            if (imgEl instanceof HTMLImageElement) imgEl.src = url;
            if (dlEl instanceof HTMLAnchorElement) dlEl.href = url;
        });
    }

    // 5. Delete confirmation modal (Admin)
    const deleteModal = document.getElementById("deleteModal");
    if (deleteModal) {
        deleteModal.addEventListener("show.bs.modal", (event) => {
            const trigger = event.relatedTarget;
            if (!(trigger instanceof HTMLElement)) {
                return;
            }
            const txId = trigger.getAttribute("data-tx-id") || "";
            const txDesc = trigger.getAttribute("data-tx-desc") || "";
            const txAmount = trigger.getAttribute("data-tx-amount") || "";
            const hasReceipt = trigger.getAttribute("data-tx-has-receipt") === "1";

            const idInput = document.getElementById("deleteTxId");
            const descEl = document.getElementById("deleteModalDesc");
            const amountEl = document.getElementById("deleteModalAmount");
            const receiptNoteEl = document.getElementById("deleteModalReceiptNote");

            if (idInput instanceof HTMLInputElement) idInput.value = txId;
            if (descEl) descEl.textContent = txDesc;
            if (amountEl) amountEl.textContent = txAmount;
            if (receiptNoteEl) {
                receiptNoteEl.classList.toggle("d-none", !hasReceipt);
            }
        });
    }

    // 6. Ledger filtering + Chart.js insights
    const dataScript = document.getElementById("ledger-data");
    if (!dataScript) {
        return;
    }

    let ledgerData = [];
    try {
        ledgerData = JSON.parse(dataScript.textContent || "[]");
    } catch {
        ledgerData = [];
    }

    const filterSearch = document.getElementById("filterSearch");
    const filterType = document.getElementById("filterType");
    const filterCategory = document.getElementById("filterCategory");
    const filterFrom = document.getElementById("filterFrom");
    const filterTo = document.getElementById("filterTo");
    const clearFiltersBtn = document.getElementById("clearFiltersBtn");
    const exportCsvBtn = document.getElementById("exportCsvBtn");
    const filteredCountEl = document.getElementById("filteredCount");
    const filteredTotalsEl = document.getElementById("filteredTotals");
    const ledgerRows = Array.from(document.querySelectorAll(".ledger-row"));
    const ledgerEmptyRow = document.getElementById("ledgerEmptyRow");
    const cashFlowPeriodBadge = document.getElementById("cashFlowPeriodBadge");
    const cashFlowEmpty = document.getElementById("cashFlowEmpty");
    const categoryEmpty = document.getElementById("categoryEmpty");
    const cashFlowCanvas = document.getElementById("cashFlowChart");
    const categoryCanvas = document.getElementById("categoryChart");

    let cashFlowChart = null;
    let categoryChart = null;

    function getActiveFilters() {
        return {
            q: (filterSearch?.value || "").trim().toLowerCase(),
            type: filterType?.value || "",
            category: filterCategory?.value || "",
            from: filterFrom?.value || "",
            to: filterTo?.value || "",
        };
    }

    function matchesFilters(itemDate, itemType, itemCategory, itemSearch, filters) {
        if (filters.type && itemType !== filters.type) return false;
        if (filters.category && itemCategory !== filters.category) return false;
        if (filters.from && itemDate < filters.from) return false;
        if (filters.to && itemDate > filters.to) return false;
        if (filters.q && !itemSearch.includes(filters.q)) return false;
        return true;
    }

    function syncExportLink(filters) {
        if (!(exportCsvBtn instanceof HTMLAnchorElement)) {
            return;
        }
        const params = new URLSearchParams();
        if (filters.type) params.set("type", filters.type);
        if (filters.category) params.set("category", filters.category);
        if (filters.from) params.set("from", filters.from);
        if (filters.to) params.set("to", filters.to);
        if (filters.q) params.set("q", (filterSearch?.value || "").trim());
        const qs = params.toString();
        exportCsvBtn.href = qs ? `export.php?${qs}` : "export.php";
    }

    function formatPeriodLabel(key, byDay) {
        if (byDay) {
            const dt = new Date(`${key}T00:00:00`);
            return Number.isNaN(dt.getTime())
                ? key
                : dt.toLocaleDateString("en-GB", { day: "2-digit", month: "short" });
        }
        const [year, month] = key.split("-");
        const dt = new Date(Number(year), Number(month) - 1, 1);
        return Number.isNaN(dt.getTime())
            ? key
            : dt.toLocaleDateString("en-GB", { month: "short", year: "numeric" });
    }

    function renderCharts(filteredItems) {
        const hasChartLib = typeof window.Chart === "function";

        if (!hasChartLib) {
            if (cashFlowEmpty) {
                cashFlowEmpty.textContent = "Chart library unavailable offline.";
                cashFlowEmpty.classList.remove("d-none");
            }
            if (categoryEmpty) {
                categoryEmpty.textContent = "Chart library unavailable offline.";
                categoryEmpty.classList.remove("d-none");
            }
            return;
        }

        // Determine daily vs monthly grouping based on filtered date span
        let useDaily = false;
        if (filteredItems.length > 0) {
            const dates = filteredItems.map((tx) => tx.transaction_date).sort();
            const minDate = new Date(`${dates[0]}T00:00:00`);
            const maxDate = new Date(`${dates[dates.length - 1]}T00:00:00`);
            const diffDays = (maxDate - minDate) / (1000 * 60 * 60 * 24);
            useDaily = diffDays <= 31;
        }
        if (cashFlowPeriodBadge) {
            cashFlowPeriodBadge.textContent = useDaily ? "Daily" : "Monthly";
        }

        // Cash In vs Cash Out
        if (cashFlowCanvas instanceof HTMLCanvasElement) {
            const buckets = new Map();
            for (const tx of filteredItems) {
                const key = useDaily ? tx.transaction_date : tx.transaction_date.slice(0, 7);
                if (!buckets.has(key)) {
                    buckets.set(key, { credit: 0, debit: 0 });
                }
                const entry = buckets.get(key);
                if (tx.type === "credit") {
                    entry.credit += Number(tx.amount) || 0;
                } else {
                    entry.debit += Number(tx.amount) || 0;
                }
            }

            const sortedKeys = Array.from(buckets.keys()).sort();
            const isEmpty = sortedKeys.length === 0;
            cashFlowEmpty?.classList.toggle("d-none", !isEmpty);
            cashFlowCanvas.classList.toggle("d-none", isEmpty);

            if (cashFlowChart) {
                cashFlowChart.destroy();
                cashFlowChart = null;
            }

            if (!isEmpty) {
                cashFlowChart = new window.Chart(cashFlowCanvas, {
                    type: "bar",
                    data: {
                        labels: sortedKeys.map((k) => formatPeriodLabel(k, useDaily)),
                        datasets: [
                            {
                                label: "Funds Added",
                                data: sortedKeys.map((k) => buckets.get(k).credit),
                                backgroundColor: "#0b6e4f",
                                borderRadius: 5,
                                maxBarThickness: 28,
                            },
                            {
                                label: "Expenses",
                                data: sortedKeys.map((k) => buckets.get(k).debit),
                                backgroundColor: "#b83b2a",
                                borderRadius: 5,
                                maxBarThickness: 28,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: "top",
                                align: "end",
                                labels: {
                                    boxWidth: 12,
                                    usePointStyle: true,
                                    pointStyle: "circle",
                                },
                            },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => `${ctx.dataset.label}: ${formatNaira(ctx.parsed.y)}`,
                                },
                            },
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: "#eef2f0" },
                                ticks: {
                                    callback: (val) => `₦${Number(val).toLocaleString("en-NG")}`,
                                },
                            },
                        },
                    },
                });
            }
        }

        // Expenses by Category
        if (categoryCanvas instanceof HTMLCanvasElement) {
            const catTotals = new Map();
            let totalExpenses = 0;

            for (const tx of filteredItems) {
                if (tx.type !== "debit") continue;
                const amt = Number(tx.amount) || 0;
                totalExpenses += amt;
                catTotals.set(tx.category, (catTotals.get(tx.category) || 0) + amt);
            }

            const sortedCats = Array.from(catTotals.entries()).sort((a, b) => b[1] - a[1]);
            const isEmpty = sortedCats.length === 0;
            categoryEmpty?.classList.toggle("d-none", !isEmpty);
            categoryCanvas.classList.toggle("d-none", isEmpty);

            if (categoryChart) {
                categoryChart.destroy();
                categoryChart = null;
            }

            if (!isEmpty) {
                const palette = [
                    "#0b6e4f",
                    "#2b8a6d",
                    "#54a289",
                    "#d97706",
                    "#b83b2a",
                    "#3b6ea5",
                    "#6b7280",
                ];

                categoryChart = new window.Chart(categoryCanvas, {
                    type: "bar",
                    data: {
                        labels: sortedCats.map(([cat]) => cat),
                        datasets: [
                            {
                                label: "Spent",
                                data: sortedCats.map(([, val]) => val),
                                backgroundColor: sortedCats.map((_, idx) => palette[idx % palette.length]),
                                borderRadius: 5,
                                maxBarThickness: 22,
                            },
                        ],
                    },
                    options: {
                        indexAxis: "y",
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => {
                                        const val = Number(ctx.parsed.x) || 0;
                                        const pct = totalExpenses > 0 ? ((val / totalExpenses) * 100).toFixed(1) : "0.0";
                                        return `${formatNaira(val)} (${pct}%)`;
                                    },
                                },
                            },
                        },
                        scales: {
                            x: {
                                beginAtZero: true,
                                grid: { color: "#eef2f0" },
                                ticks: {
                                    callback: (val) => `₦${Number(val).toLocaleString("en-NG")}`,
                                },
                            },
                            y: {
                                grid: { display: false },
                            },
                        },
                    },
                });
            }
        }
    }

    function applyFilters() {
        const filters = getActiveFilters();
        let visibleCount = 0;

        for (const row of ledgerRows) {
            const type = row.getAttribute("data-type") || "";
            const category = row.getAttribute("data-category") || "";
            const date = row.getAttribute("data-date") || "";
            const search = row.getAttribute("data-search") || "";
            const match = matchesFilters(date, type, category, search, filters);
            row.classList.toggle("d-none", !match);
            if (match) visibleCount += 1;
        }

        if (ledgerEmptyRow) {
            ledgerEmptyRow.classList.toggle("d-none", visibleCount > 0 || ledgerRows.length === 0);
        }

        const filteredItems = ledgerData.filter((tx) => {
            const searchBlob = `${tx.description} ${tx.notes} ${tx.category} ${tx.recorded_by}`.toLowerCase();
            return matchesFilters(tx.transaction_date, tx.type, tx.category, searchBlob, filters);
        });

        let sumIn = 0;
        let sumOut = 0;
        for (const tx of filteredItems) {
            if (tx.type === "credit") {
                sumIn += Number(tx.amount) || 0;
            } else {
                sumOut += Number(tx.amount) || 0;
            }
        }

        if (filteredCountEl) {
            filteredCountEl.textContent = `Showing ${filteredItems.length} of ${ledgerData.length} entries`;
        }
        if (filteredTotalsEl) {
            const net = sumIn - sumOut;
            filteredTotalsEl.textContent = `Net: ${net >= 0 ? "+" : ""}${formatNaira(net)}  •  In: ${formatNaira(sumIn)}  •  Out: ${formatNaira(sumOut)}`;
        }

        syncExportLink(filters);
        renderCharts(filteredItems);
    }

    [filterSearch, filterType, filterCategory, filterFrom, filterTo].forEach((el) => {
        if (!el) return;
        const eventName = el.tagName === "INPUT" && el.type === "search" ? "input" : "change";
        el.addEventListener(eventName, applyFilters);
    });

    if (clearFiltersBtn) {
        clearFiltersBtn.addEventListener("click", () => {
            if (filterSearch) filterSearch.value = "";
            if (filterType) filterType.value = "";
            if (filterCategory) filterCategory.value = "";
            if (filterFrom) filterFrom.value = "";
            if (filterTo) filterTo.value = "";
            applyFilters();
        });
    }

    applyFilters();
})();
