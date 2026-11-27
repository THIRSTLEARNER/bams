(() => {
    "use strict";

    const root = document.getElementById("portal");
    const nav = document.getElementById("side-nav");
    const content = document.getElementById("page-content");
    const modal = document.getElementById("modal-backdrop");
    const modalContent = document.getElementById("modal-content");
    const toast = document.getElementById("toast");
    const sidebarTooltip = document.createElement("div");
    sidebarTooltip.className = "sidebar-tooltip";
    sidebarTooltip.setAttribute("role", "tooltip");
    sidebarTooltip.hidden = true;
    document.body.appendChild(sidebarTooltip);
    let rooms = JSON.parse(document.getElementById("room-data").textContent);
    const icons = {
        overview: "◎", revenue: "◔", invoices: "▤", expenses: "↘", reports: "▥",
        clients: "◻", projects: "▣", time: "◷", calendar: "▦", more: "⋯",
        settings: "⚙", help: "?",
        rooms: "▦", tenants: "♙", payments: "＄", cleaning: "✧",
        maintenance: "⚒", announcements: "▤", rules: "☷", inquiries: "✉",
        applications: "♧", feedback: "☆", myroom: "⌂",
        worksheet: "▤", home: "◎", history: "◷", "digital-id": "▣"
    };
    const adminNavGroups = [
        { label: "MONEY", items: [["overview", "Overview"], ["payments", "Payment"], ["history", "History"], ["reports", "Reports"]] },
        { label: "WORK", items: [["tenants", "Tenants"], ["rooms", "Rooms"], ["cleaning", "Cleaning"], ["maintenance", "Maintenance"]] },
        { label: "MORE", items: [["applications", "Applications"], ["inquiries", "Inquiries"], ["rules", "House Rules"], ["feedback", "Feedback"]] }
    ];
    const adminNav = adminNavGroups.flatMap((g) => g.items);
    const tenantNav = [
        ["home", "Home"], ["myroom", "My Room"], ["digital-id", "Digital ID"], ["worksheet", "Worksheet"],
        ["payments", "Rent & Payments"], ["cleaning", "Cleaning Schedule"], ["maintenance", "Maintenance"], ["announcements", "Announcements"],
        ["rules", "House Rules"], ["feedback", "Feedback"]
    ];
    const tenants = [];
    const cleaningRows = [];
    const maintenanceRows = [];
    const announcements = [];
    const rules = [];
    const inquiries = [];
    const applications = [];
    const reviews = [];
    let role = root.dataset.initialRole || "admin";
    let activePage = role === "tenant" ? "home" : "overview";
    let activeFilter = "All";
    let selectedStars = 0;
    let toastTimer;
    let paymentRecords = [];
    let paymentTenants = [];
    let applicationRecords = [];
    let paymentFilterTimer;
    let quoteRequestId = 0;
    let paymentRequestId = 0;
    let reportRequestId = 0;

    const esc = (value) => String(value).replace(/[&<>"']/g, (char) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
    })[char]);
    // Dashboard is dark-mode only; no toggle and no persisted theme preference.
    function setTheme() {
        document.documentElement.dataset.theme = "dark";
        try { localStorage.removeItem("bamstay-theme"); } catch {}
    }
    const badge = (value) => `<span class="status ${value.toLowerCase().replace(/[^a-z]+/g, "-")}">${esc(value)}</span>`;
    const featureStatusLabel = (value) => ({
        assigned: "Assigned", submitted: "Submitted", verified: "Verified",
        pending: "Pending", in_progress: "In progress", resolved: "Resolved"
    }[value] || value);
    const avatar = (name, small = false) => `<span class="${small ? "tiny-avatar" : "avatar"}">${esc(name.split(" ").map((part) => part[0]).slice(0, 2).join(""))}</span>`;
    const pageTitle = (title, subtitle, action = "") => `<div class="page-heading"><div><p class="eyebrow">${role === "admin" ? "PROPERTY MANAGEMENT" : "YOUR BAMSTAY HOME"}</p><h1>${title}</h1><p class="page-subtitle">${subtitle}</p></div><div class="heading-actions">${action}</div></div>`;
    const panel = (title, body, note = "", link = "", className = "") => `<section class="panel ${className}"><div class="panel-head"><div><h2>${title}</h2>${note ? `<p>${note}</p>` : ""}</div>${link}</div><div class="panel-body">${body}</div></section>`;
    const stat = (label, value, icon, note = "") => `<article class="stat-card"><div class="stat-top"><span>${label}</span><span class="stat-icon">${icon}</span></div><div class="stat-value">${value}</div><div class="stat-note">${note}</div></article>`;
    const initialsName = (name) => `<span class="tenant-cell">${avatar(name, true)}<strong>${esc(name)}</strong></span>`;
    const actionButton = (label, action, cls = "btn-light") => `<button class="btn ${cls} btn-sm" type="button" data-action="${action}">${label}</button>`;
    

    function renderNav() {
        if (!nav) return;
        if (role === "admin") {
            nav.innerHTML = adminNavGroups.map((group) => {
                const groupItems = group.items.map(([id, label]) => {
                    const count = id === "applications" ? '<span class="nav-count">3</span>' : id === "inquiries" ? '<span class="nav-count">2</span>' : "";
                    return `<button type="button" class="side-link ${activePage === id ? "active" : ""}" data-page="${id}" data-label="${esc(label)}" aria-label="${esc(label)}" title="${esc(label)}"><span class="nav-icon">${icons[id] || "•"}</span><span class="side-link-label">${label}</span>${count}</button>`;
                }).join("");
                const labelHtml = group.label ? `<div class="nav-group-label">${group.label}</div>` : "";
                return `<div class="nav-group">${labelHtml}${groupItems}</div>`;
            }).join("");
            const label = adminNav.find(([id]) => id === activePage)?.[1] || "Dashboard";
            const crumb = document.getElementById("crumb-label");
            if (crumb) crumb.textContent = label;
            const winTitle = document.getElementById("window-title");
            if (winTitle) winTitle.textContent = "BAMStay — " + label;
        } else {
            const items = tenantNav;
            nav.innerHTML = `<div class="nav-group"><div class="nav-group-label">TENANT</div>${items.map(([id, label]) => {
                const key = id === "home" ? "home" : id;
                return `<button type="button" class="side-link ${activePage === key ? "active" : ""}" data-page="${key}" data-label="${esc(label)}" aria-label="${esc(label)}" title="${esc(label)}"><span class="nav-icon">${icons[id] || "•"}</span><span class="side-link-label">${label}</span></button>`;
            }).join("")}</div>`;
            const label = tenantNav.find(([id]) => id === activePage)?.[1] || "Dashboard";
            const crumb = document.getElementById("crumb-label");
            if (crumb) crumb.textContent = label;
            const winTitle = document.getElementById("window-title");
            if (winTitle) winTitle.textContent = "BAMStay — " + label;
        }
        syncSideLinkTitles();
    }

    function roomOccupancy() {
        return rooms.map((room) => {
            const percent = room.counts.total ? Math.round(room.counts.occupied / room.counts.total * 100) : 0;
            return `<div class="occupancy-row"><strong>${esc(room.name)}</strong><div class="progress-track"><div class="progress-fill" style="width:${percent}%"></div></div><small>${room.counts.occupied} / ${room.counts.total} beds</small></div>`;
        }).join("");
    }

    function renderOverview() {
        const totalBeds = rooms.reduce((sum, room) => sum + room.counts.total, 0);
        const occupiedBeds = rooms.reduce((sum, room) => sum + room.counts.occupied, 0);
        const availableBeds = rooms.reduce((sum, room) => sum + room.counts.available, 0);
        queueMicrotask(() => { loadRecentPayments(); loadOverviewData(); });

        const chart = `
            <div class="mac-chart-wrap">
                <svg class="mac-chart-svg" viewBox="0 0 800 260" role="img" aria-label="Rent collection trend">
                    <defs>
                        <linearGradient id="lineGlow" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="rgba(255,122,69,0.28)"/>
                            <stop offset="100%" stop-color="rgba(255,122,69,0)"/>
                        </linearGradient>
                    </defs>
                    <g stroke="rgba(255,255,255,0.07)" stroke-width="1">
                        <line x1="40" y1="30" x2="760" y2="30"/><line x1="40" y1="75" x2="760" y2="75"/><line x1="40" y1="120" x2="760" y2="120"/><line x1="40" y1="165" x2="760" y2="165"/><line x1="40" y1="210" x2="760" y2="210"/>
                    </g>
                    <path d="M40,185 L106,175 L172,160 L238,165 L304,140 L370,145 L436,120 L502,125 L568,95 L634,105 L700,70 L760,55 L760,210 L40,210 Z" fill="url(#lineGlow)"/>
                    <path d="M40,185 L106,175 L172,160 L238,165 L304,140 L370,145 L436,120 L502,125 L568,95 L634,105 L700,70 L760,55" fill="none" stroke="#FF7A45" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                    <circle cx="760" cy="55" r="7" fill="rgba(255,122,69,0.2)"/>
                    <circle cx="760" cy="55" r="4" fill="#FF7A45" stroke="#171518" stroke-width="2"/>
                    <g fill="rgba(255,255,255,0.45)" font-size="11" font-family="Inter, sans-serif" letter-spacing="0.5">
                        <text x="40" y="235" text-anchor="middle">DEC</text><text x="172" y="235" text-anchor="middle">FEB</text><text x="304" y="235" text-anchor="middle">APR</text><text x="436" y="235" text-anchor="middle">JUN</text><text x="568" y="235" text-anchor="middle">AUG</text><text x="700" y="235" text-anchor="middle">OCT</text>
                    </g>
                </svg>
            </div>`;

        const pills = [
            ["＋", "Add payment", "add-payment"], ["⌂", "Rooms", "rooms"], ["⚒", "Maintenance", "maintenance"], ["✉", "Inquiries", "inquiries"]
        ].map(([ico, label, page]) => `<button type="button" class="mac-pill-btn" data-page="${page}"><span class="mac-pill-icon">${ico}</span>${label}</button>`).join("");

        const collapse = (title, meta, body) => `
            <details class="mac-collapse">
                <summary class="mac-collapse-head">
                    <span class="mac-collapse-title">${title}</span>
                    <span class="mac-collapse-meta">${meta}</span>
                    <span class="mac-collapse-chev" aria-hidden="true">▾</span>
                </summary>
                <div class="mac-collapse-body">${body}</div>
            </details>`;

        return `
            <div data-overview-error class="form-error" hidden></div>
            ${role === "admin" ? `<div class="overview-actions flex items-center justify-between gap-2" style="margin-bottom:12px">
                <div class="flex items-center gap-2">
                    <button class="btn btn-ghost btn-sm inline-flex items-center justify-center rounded-[10px] px-3 py-2 text-[11px] font-medium" type="button" data-action="export-overview">Export</button>
                    <button class="btn btn-ghost btn-sm inline-flex items-center justify-center rounded-[10px] px-3 py-2 text-[11px] font-medium" type="button" data-action="share-overview">Share</button>
                </div>
                <div class="flex items-center gap-2">
                    <button class="btn btn-primary btn-sm inline-flex items-center justify-center gap-2 rounded-[10px] px-3.5 py-2 text-[11px] font-semibold" type="button" data-action="send-outstanding-invoices"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5"><path d="M3 6h18v12H3zM3 6l9 7 9-7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Send invoices</span></button>
                    <button class="icon-button notification-button inline-flex h-9 w-9 items-center justify-center rounded-lg" type="button" aria-label="Notifications" title="Notifications"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"></path></svg><i hidden></i></button>
                </div>
            </div>` : ""}
            <div class="mac-stats-row">
                <article class="mac-stat-card">
                    <div class="mac-stat-label">REVENUE</div>
                    <div class="mac-stat-value" data-overview-revenue>—</div>
                    <div class="mac-stat-note mac-stat-note--up"><span class="mac-stat-arrow">↑</span> Collected rent</div>
                </article>
                <article class="mac-stat-card">
                    <div class="mac-stat-label">OCCUPIED BEDS</div>
                    <div class="mac-stat-value">${totalBeds ? ((occupiedBeds / totalBeds) * 100).toFixed(1) : "0.0"}%</div>
                    <div class="mac-stat-note"><span class="mac-stat-arrow">●</span> ${occupiedBeds} of ${totalBeds} beds assigned</div>
                </article>
                <article class="mac-stat-card">
                    <div class="mac-stat-label">UNPAID PAYMENTS</div>
                    <div class="mac-stat-value" data-overview-unpaid>—</div>
                    <div class="mac-stat-note mac-stat-note--warn"><span class="mac-stat-arrow">●</span> Loading rent balances</div>
                </article>
            </div>

            <section class="mac-panel">
                <div class="mac-panel-head">
                    <div><h2 class="mac-panel-title">Revenue</h2><p class="mac-panel-sub">Last 12 months</p></div>
                </div>
                <div data-overview-chart>${chart}</div>
            </section>

            <section class="mac-panel">
                <div class="mac-panel-head">
                    <div><h2 class="mac-panel-title">Action items</h2></div>
                    <span class="mac-panel-badge mac-panel-badge--count" data-overview-action-count>—</span>
                </div>
                <div class="mac-action-list" data-overview-actions>
                    <div class="empty-state">Loading action items…</div>
                </div>
            </section>

            <div class="mac-pill-row">${pills}</div>

            <div class="mac-collapse-stack">
                ${collapse("Room occupancy", `${occupiedBeds}/${totalBeds} beds occupied`, `<div data-overview-room-occupancy>${roomOccupancy()}</div>`)}
                ${collapse("Recent payments", "Latest recorded payments", `<div data-recent-payments class="table-wrap">Loading payment activity…</div>`)}
                ${collapse("Recent maintenance", "Latest requests", `<div data-overview-maintenance class="table-wrap"><div class="empty-state">Loading maintenance requests…</div></div>`)}
            </div>
        `;
    }

    async function loadOverviewData() {
        if (role !== "admin" || activePage !== "overview") return;
        const errorBox = content.querySelector("[data-overview-error]");
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=overview`);
            if (activePage !== "overview") return;
            const unpaid = content.querySelector("[data-overview-unpaid]");
            if (unpaid) unpaid.textContent = String(result.stats.unpaidPayments ?? "—");
            const actionCount = content.querySelector("[data-overview-action-count]");
            const actions = content.querySelector("[data-overview-actions]");
            const items = [];
            if (result.stats.cleaningSubmitted > 0) items.push({ text: "Verify cleaning tasks", meta: `${result.stats.cleaningSubmitted} awaiting verification`, page: "cleaning" });
            if (result.stats.maintenancePending > 0) items.push({ text: "Review maintenance requests", meta: `${result.stats.maintenancePending} open or in progress`, page: "maintenance" });
            if (result.stats.pendingInquiries > 0) items.push({ text: "Follow up inquiries", meta: `${result.stats.pendingInquiries} awaiting follow-up`, page: "inquiries" });
            if (actionCount) actionCount.textContent = String(items.length);
            if (actions) actions.innerHTML = items.length ? items.map((item) => `
                <label class="mac-action-item" style="grid-template-columns:20px 1fr auto;cursor:pointer" data-page="${item.page}">
                    <span style="width:16px;height:16px;border-radius:50%;border:1.5px solid rgba(255,255,255,.3);display:inline-block"></span>
                    <span class="mac-action-label">${esc(item.text)}</span>
                    <span class="mac-action-detail">${esc(item.meta)}</span>
                </label>`).join("") : `<div class="empty-state">No pending action items.</div>`;
            const maintenance = content.querySelector("[data-overview-maintenance]");
            if (maintenance) maintenance.innerHTML = result.maintenance.length
                ? `<table><thead><tr><th>Tenant</th><th>Issue</th><th>Room</th><th>Assigned staff</th><th>Status</th></tr></thead><tbody>${result.maintenance.map((item) => `<tr><td>${initialsName(item.full_name)}</td><td>${esc(item.title)}</td><td>${esc([item.room_name, item.bed_label].filter(Boolean).join(" · ") || "—")}</td><td>${esc(item.assigned_staff || "Unassigned")}</td><td>${badge(featureStatusLabel(item.status))}</td></tr>`).join("")}</tbody></table>`
                : `<div class="empty-state">No maintenance requests have been submitted.</div>`;
            if (errorBox) errorBox.hidden = true;
        } catch (error) {
            if (activePage !== "overview") return;
            if (errorBox) { errorBox.textContent = error.message; errorBox.hidden = false; }
        }
        try {
            const toDate = new Date();
            const fromDate = new Date(toDate.getFullYear(), toDate.getMonth() - 11, 1);
            const monthValue = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}`;
            const from = monthValue(fromDate);
            const to = monthValue(toDate);
            const report = await requestJson(`${paymentApi}?op=report&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`);
            if (activePage !== "overview") return;
            const chartEl = content.querySelector("[data-overview-chart]");
            if (chartEl && report.monthly) {
                chartEl.innerHTML = renderCollectionChart(reportMonths(from, to, report.monthly));
                animateCollectionChart(chartEl.querySelector(".collection-chart-wrap"));
            }
            const revenueEl = content.querySelector("[data-overview-revenue]");
            if (revenueEl && report.totals) revenueEl.textContent = formatMoney(report.totals.collected);
            const unpaidEl = content.querySelector("[data-overview-unpaid]");
            if (unpaidEl && report.obligations) {
                const pending = (report.obligations.pending || 0) + (report.obligations.partial || 0) + (report.obligations.overdue || 0);
                unpaidEl.textContent = String(pending);
                const note = unpaidEl.closest(".mac-stat-card")?.querySelector(".mac-stat-note");
                if (note) note.innerHTML = `<span class="mac-stat-arrow">●</span> ${report.obligations.pending || 0} pending · ${report.obligations.overdue || 0} overdue`;
            }
        } catch (error) {
            console.error("Overview report load failed", error);
        }
    }

    function renderRooms() {
        const cards = rooms.map((room) => {
            const percent = room.counts.total ? Math.round(room.counts.occupied / room.counts.total * 100) : 0;
            const status = room.status === "inactive" ? "Inactive" : "Active";
            const nextStatus = room.status === "inactive" ? "active" : "inactive";
            const toggleLabel = room.status === "inactive" ? "Activate" : "Deactivate";
            const matchesFilter = activeFilter === "All" || activeFilter.toLowerCase() === room.status;
            return `<article class="room-card" data-room-card data-room-status="${esc(room.status)}" data-search="${esc(`${room.room_number} ${room.name}`.toLowerCase())}" ${matchesFilter ? "" : "hidden"}><div class="room-photo"><img src="${esc(room.image)}" alt="${esc(room.name)}" loading="lazy">${badge(status)}</div><div class="room-content"><div class="room-title-row"><h3>${esc(room.room_number)}</h3><span>${room.counts.total} bedspaces</span></div><p class="room-subtitle">${esc(room.name)} · ${room.counts.occupied} occupied · ${room.counts.available} available</p><div class="progress-track"><div class="progress-fill" style="width:${percent}%"></div></div><div class="room-progress-label"><span>Occupancy</span><span>${percent}%</span></div><div class="feature-tags">${room.features.slice(0, 3).map((feature) => `<span class="feature-tag">${esc(feature)}</span>`).join("")}</div><div class="room-actions">${actionButton("View room", "room-detail", "btn-soft").replace('data-action="room-detail"', `data-action="room-detail" data-room="${esc(room.id)}"`)} ${actionButton("Edit room", "edit-room").replace('data-action="edit-room"', `data-action="edit-room" data-room="${esc(room.id)}"`)} ${actionButton(toggleLabel, "toggle-room").replace('data-action="toggle-room"', `data-action="toggle-room" data-room="${esc(room.id)}" data-status="${nextStatus}"`)}</div></div></article>`;
        }).join("");
        return `${pageTitle("Rooms & Bedspaces", "Manage room details, occupancy, and tenant assignments.", actionButton("＋ Add room", "add-room", "btn-primary"))}<div class="toolbar"><label class="search-box">⌕ <input type="search" placeholder="Search room number or name" data-search-input></label><div class="filter-group">${["All", "Active", "Inactive"].map((item) => `<button class="filter-button ${activeFilter === item ? "active" : ""}" type="button" data-filter="${item}">${item}</button>`).join("")}</div></div><div class="grid room-grid">${cards}</div>`;
    }

    async function loadRooms() {
        try {
            const result = await requestJson(roomsApi);
            rooms = result.rooms;
            if (activePage === "rooms") content.innerHTML = renderRooms();
            if (activePage === "overview") {
                const totalBeds = rooms.reduce((sum, room) => sum + room.counts.total, 0);
                const occupiedBeds = rooms.reduce((sum, room) => sum + room.counts.occupied, 0);
                const availableBeds = rooms.reduce((sum, room) => sum + room.counts.available, 0);
                const percent = totalBeds ? ((occupiedBeds / totalBeds) * 100).toFixed(1) : "0.0";

                // Current overview uses the three macOS stat cards.
                const macCards = content.querySelectorAll(".mac-stats-row .mac-stat-card");
                if (macCards[1]) {
                    macCards[1].querySelector(".mac-stat-value").textContent = `${percent}%`;
                    const note = macCards[1].querySelector(".mac-stat-note");
                    if (note) note.innerHTML = `<span class="mac-stat-arrow">●</span> ${occupiedBeds} of ${totalBeds} beds assigned`;
                }

                // Legacy four-card layout, if present.
                const cards = content.querySelectorAll(".stats-grid .stat-card");
                if (cards.length >= 4) {
                    cards[0].querySelector(".stat-value").textContent = String(rooms.length);
                    cards[2].querySelector(".stat-value").textContent = `${percent}%`;
                    cards[2].querySelector(".stat-note").textContent = `${occupiedBeds} of ${totalBeds} beds assigned`;
                    cards[3].querySelector(".stat-value").textContent = String(availableBeds);
                    cards[3].querySelector(".stat-note").textContent = `Across ${rooms.length} rooms`;
                }
                const occupancy = content.querySelector("[data-overview-room-occupancy]");
                if (occupancy) occupancy.innerHTML = roomOccupancy();
            }
        } catch (error) {
            if (activePage === "rooms") {
                const errorNotice = `<div class="form-error">${esc(error.message)} Import the room management migration if this is the first installation.</div>`;
                content.insertAdjacentHTML("afterbegin", errorNotice);
            }
        }
    }

    function renderTenants() {
        queueMicrotask(() => loadTenants());
        return `${pageTitle("Tenants", "Manage tenant accounts and room assignments.", actionButton("＋ Add tenant", "add-tenant", "btn-primary"))}<div class="toolbar"><label class="search-box">⌕ <input type="search" placeholder="Filter by name or contact" data-tenant-search></label></div><div data-tenant-error class="form-error" hidden></div>${panel("Tenant directory", `<div class="table-wrap"><table><thead><tr><th>Name</th><th>Contact</th><th>Email</th><th>Room</th><th>Bedspace</th><th>Move-in Date</th><th>Status</th><th>Actions</th></tr></thead><tbody data-tenant-rows><tr><td colspan="8">Loading tenant records…</td></tr></tbody></table></div>`)}`;
    }

    function renderPayments() {
        const headingActions = role === "admin"
            ? actionButton("＋ Record payment", "add-payment", "btn-primary")
            : actionButton("＋ Add payment", "tenant-add-payment", "btn-primary");
        const stats = `<div class="grid columns-3 payment-stats" data-payment-stats><div class="stat-card"><div class="stat-top"><span>${role === "admin" ? "Total Collected" : "Confirmed Payments"}</span><span class="stat-icon">₱</span></div><div class="stat-value">—</div><div class="stat-note">All confirmed receipts</div></div><div class="stat-card"><div class="stat-top"><span>${role === "admin" ? "Outstanding Balance" : "Outstanding Balance"}</span><span class="stat-icon">◷</span></div><div class="stat-value">—</div><div class="stat-note">Unsettled rent obligations</div></div><div class="stat-card"><div class="stat-top"><span>${role === "admin" ? "Overdue Amount" : "Overdue Amount"}</span><span class="stat-icon">!</span></div><div class="stat-value">—</div><div class="stat-note" data-overdue-count>Server-calculated</div></div></div>`;
        // Labels stay friendly; values must match the API's displayStatus list.
        const statuses = [
            ["All", "All"], ["Paid", "Fully Paid"], ["Partially Paid", "Partially Paid"],
            ["Pending", "Pending"], ["Overdue", "Overdue"], ["Due", "Unpaid"]
        ];
        const statusFilters = statuses.map(([label, value]) => `<button class="filter-button ${activeFilter === value ? "active" : ""}" data-payment-status="${esc(value)}" type="button">${esc(label)}</button>`).join("");
        const adminFilters = role === "admin" ? `<label class="form-field payment-month-filter">Billing month<input type="month" data-payment-month></label><label class="form-field payment-method-filter">Method<select data-payment-method><option value="">All methods</option><option>Cash</option><option>GCash</option><option>Maya</option><option>Bank Transfer</option><option>Other</option></select></label>` : "";
        const header = role === "admin"
            ? `<thead><tr><th>Receipt</th><th>Tenant</th><th>Room / Bed</th><th>Billing period</th><th>Amount due</th><th>Received</th><th>Balance</th><th>Method / Reference</th><th>Payment date</th><th>Due date</th><th>Status</th><th>Actions</th></tr></thead>`
            : `<thead><tr><th>Receipt</th><th>Billing period</th><th>Amount due</th><th>Amount received</th><th>Remaining</th><th>Method</th><th>Reference</th><th>Payment date</th><th>Due date</th><th>Status</th><th>Receipt</th></tr></thead>`;
        const policy = role === "tenant" ? `<div class="policy-banner">ⓘ Rent is due on the first day of each billing month. Any late fee must be recorded as an authorized obligation adjustment.</div>` : "";
        const contentHtml = `<div class="toolbar payment-toolbar"><label class="search-box">⌕ <input type="search" placeholder="Search tenant, receipt, reference, or billing period" data-payment-search></label><div class="filter-group payment-status-filters">${statusFilters}</div>${adminFilters}</div><div data-payment-error class="form-error" hidden></div><div class="table-wrap payment-table-wrap"><table class="payment-management-table">${header}<tbody data-payment-rows><tr><td colspan="12">Loading payment records…</td></tr></tbody></table></div>`;
        const submissionTable = role === "admin"
            ? `<div data-submission-error class="form-error" hidden></div><div class="table-wrap"><table class="payment-submissions-table"><thead><tr><th>Tenant</th><th>Billing period</th><th>Amount</th><th>Method / Reference</th><th>Payment date</th><th>Submitted</th><th>Status</th><th>Review</th></tr></thead><tbody data-payment-submissions><tr><td colspan="8">Loading tenant payment requests…</td></tr></tbody></table></div>`
            : `<div data-submission-error class="form-error" hidden></div><div class="table-wrap"><table class="payment-submissions-table"><thead><tr><th>Billing period</th><th>Amount</th><th>Method / Reference</th><th>Payment date</th><th>Submitted</th><th>Status</th><th>Review note</th></tr></thead><tbody data-payment-submissions><tr><td colspan="7">Loading your payment requests…</td></tr></tbody></table></div>`;
        queueMicrotask(() => loadPayments());
        return `${pageTitle(role === "admin" ? "Payments" : "Rent & Payments", role === "admin" ? "Record verified receipts and monitor outstanding rent obligations." : "Review your rent balance, submit a payment, and track its verification.", headingActions)}${stats}${policy}${role === "admin" ? `${panel("Tenant payment requests", submissionTable, "Requests remain pending and do not count as collected rent until reviewed.")}${panel("Payment records", contentHtml, "Amounts due are compared with confirmed payments; pending transfers are not counted as collections.")}` : `${panel("My payment requests", submissionTable, "Requests remain pending until an administrator verifies the payment.")}${panel("Payment history", contentHtml, "Only verified payments count toward your rent balance.")}`}`;
    }

    const paymentApi = root.dataset.paymentApi;
    const tenantApi = root.dataset.tenantApi;
    const tenantPortalApi = root.dataset.tenantPortalApi;
    const digitalIdPhotoApi = root.dataset.digitalIdPhotoApi;
    const tenantProfilePhotoApi = root.dataset.tenantProfilePhotoApi;
    const roomsApi = root.dataset.roomsApi;
    const roomPhotoApi = root.dataset.roomPhotoApi;
    const propertyFeaturesApi = root.dataset.propertyFeaturesApi;
    const tenantWorksheetApi = root.dataset.tenantWorksheetApi;
    const registrationRequestsApi = root.dataset.registrationRequestsApi;
    const gcashQrUrl = root.dataset.gcashQrUrl || "";
    const csrfToken = root.dataset.csrfToken;
    const formatMoney = (value) => new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP", minimumFractionDigits: 2 }).format(Number(value) || 0);
    const localDate = () => {
        const now = new Date();
        return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
    };
    const formatDate = (value) => {
        if (!value) return "—";
        // API timestamps can be "2026-11-21 17:52:14" — take just the date part.
        const date = new Date(`${String(value).slice(0, 10)}T00:00:00`);
        if (Number.isNaN(date.getTime())) return "—";
        return date.toLocaleDateString("en-PH", { year: "numeric", month: "short", day: "numeric" });
    };

    async function requestJson(url, options = {}) {
        const headers = new Headers(options.headers || {});
        headers.set("Accept", "application/json");
        if (options.body) {
            headers.set("Content-Type", "application/json");
            headers.set("X-CSRF-Token", csrfToken);
        }
        const response = await fetch(url, { ...options, headers, cache: "no-store" });
        let payload;
        try {
            payload = await response.json();
        } catch {
            throw new Error("The server returned an unreadable response. Please try again.");
        }
        if (!response.ok) {
            const error = new Error(payload.error || "The request could not be completed.");
            error.field = payload.field;
            throw error;
        }
        return payload;
    }

    async function apiPost(endpoint, payload) {
        return requestJson(endpoint, { method: "POST", body: JSON.stringify(payload) });
    }

    async function postCleaningProof(id, file, notes) {
        const payload = new FormData();
        payload.append("action", "submit-cleaning-task");
        payload.append("id", String(id));
        payload.append("notes", notes);
        payload.append("photo", file);
        const response = await fetch(propertyFeaturesApi, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
            body: payload,
            credentials: "same-origin",
            cache: "no-store"
        });
        let result;
        try { result = await response.json(); } catch { throw new Error("The server returned an unreadable response."); }
        if (!response.ok) throw new Error(result.error || "The proof photo could not be submitted.");
        return result;
    }

    function showFormError(form, error) {
        const general = form.querySelector("[data-form-error]");
        if (error.field && form.elements.namedItem(error.field)) {
            const control = form.elements.namedItem(error.field);
            const wrapper = control.closest(".form-field");
            let fieldError = wrapper?.querySelector("[data-field-error]");
            if (wrapper && !fieldError) {
                fieldError = document.createElement("small");
                fieldError.dataset.fieldError = "";
                fieldError.className = "field-error";
                wrapper.append(fieldError);
            }
            if (fieldError) {
                fieldError.textContent = error.message;
                control.setAttribute("aria-invalid", "true");
                return;
            }
        }
        if (general) {
            general.textContent = error.message;
            general.hidden = false;
        }
    }

    function clearFormErrors(form) {
        const general = form.querySelector("[data-form-error]");
        if (general) {
            general.textContent = "";
            general.hidden = true;
        }
        form.querySelectorAll("[data-field-error]").forEach((fieldError) => fieldError.remove());
        form.querySelectorAll('[aria-invalid="true"]').forEach((control) => control.removeAttribute("aria-invalid"));
    }

    function renderPaymentRows(records) {
        if (!records.length) return `<tr><td class="empty-state" colspan="${role === "admin" ? 12 : 11}">No payment records match these filters.</td></tr>`;
        return records.map((record) => {
            const actions = role === "admin"
                ? `<button class="btn btn-light btn-sm" type="button" data-action="receipt" data-payment-id="${esc(record.id)}">Receipt</button>${record.canVerify ? ` <button class="btn btn-primary btn-sm" type="button" data-action="verify-payment" data-payment-id="${esc(record.id)}">Verify</button>` : ""}${record.canEdit ? ` <button class="icon-action" type="button" aria-label="Edit pending payment" data-action="edit-payment" data-payment-id="${esc(record.id)}">✎</button><button class="icon-action" type="button" aria-label="Void pending payment" data-action="void-payment" data-payment-id="${esc(record.id)}">×</button>` : ""}${record.canReverse ? ` <button class="btn btn-light btn-sm" type="button" data-action="reverse-payment" data-payment-id="${esc(record.id)}">Reverse</button>` : ""}`
                : `<button class="icon-action" type="button" aria-label="View receipt" data-action="receipt" data-payment-id="${esc(record.id)}">▤</button>`;
            const common = `<td><strong>${esc(record.receiptNumber)}</strong></td>`;
            if (role === "tenant") {
                return `<tr>${common}<td>${formatDate(record.billingMonth)}</td><td>${formatMoney(record.amountDue)}</td><td>${formatMoney(record.amountReceived)}</td><td>${formatMoney(record.remainingBalance)}</td><td>${esc(record.paymentMethod)}</td><td>${esc(record.referenceNumber || "—")}</td><td>${formatDate(record.paymentDate)}</td><td>${formatDate(record.dueDate)}</td><td>${badge(record.displayStatus)}</td><td>${actions}</td></tr>`;
            }
            return `<tr>${common}<td>${initialsName(record.tenantName)}</td><td>${esc(record.roomId)} · ${esc(record.bedspaceId)}</td><td>${formatDate(record.billingMonth)}</td><td>${formatMoney(record.amountDue)}</td><td>${formatMoney(record.amountReceived)}</td><td>${formatMoney(record.remainingBalance)}</td><td>${esc(record.paymentMethod)}<small class="table-subtext">${esc(record.referenceNumber || "No reference")}</small></td><td>${formatDate(record.paymentDate)}</td><td>${formatDate(record.dueDate)}</td><td>${badge(record.displayStatus)}</td><td class="payment-actions">${actions}</td></tr>`;
        }).join("");
    }

    function showPaymentError(message, selector = "[data-payment-error]") {
        const element = document.querySelector(selector);
        if (!element) return;
        element.textContent = message;
        element.hidden = false;
    }

    async function loadPayments() {
        if (activePage !== "payments") return;
        const requestId = ++paymentRequestId;
        const errorBox = content.querySelector("[data-payment-error]");
        if (errorBox) errorBox.hidden = true;
        const tableBody = content.querySelector("[data-payment-rows]");
        if (!tableBody) return;
        tableBody.innerHTML = `<tr><td colspan="${role === "admin" ? 12 : 11}">Loading payment records…</td></tr>`;
        try {
            if (role === "admin") {
                await requestJson(paymentApi, { method: "POST", body: JSON.stringify({ action: "initialize" }) });
            }
            const params = new URLSearchParams({ op: "list" });
            const search = content.querySelector("[data-payment-search]")?.value.trim();
            const month = content.querySelector("[data-payment-month]")?.value;
            const method = content.querySelector("[data-payment-method]")?.value;
            if (search) params.set("q", search);
            if (month) params.set("month", month);
            if (method) params.set("method", method);
            if (activeFilter !== "All") params.set("status", activeFilter);
            const result = await requestJson(`${paymentApi}?${params.toString()}`);
            if (requestId !== paymentRequestId || activePage !== "payments") return;
            paymentRecords = result.records;
            tableBody.innerHTML = renderPaymentRows(paymentRecords);
            const cards = content.querySelectorAll("[data-payment-stats] .stat-card");
            if (result.summary && cards.length === 3) {
                cards[0].querySelector(".stat-value").textContent = formatMoney(result.summary.totalCollected);
                cards[0].querySelector(".stat-note").textContent = role === "admin" ? "All confirmed receipts" : "Your confirmed payments";
                cards[1].querySelector(".stat-value").textContent = formatMoney(result.summary.outstandingBalance);
                cards[2].querySelector(".stat-value").textContent = formatMoney(result.summary.overdueAmount);
                cards[2].querySelector(".stat-note").textContent = role === "admin"
                    ? `${result.summary.overdueTenantCount} tenant${result.summary.overdueTenantCount === 1 ? "" : "s"} with overdue rent`
                    : "Past-due rent balance";
            }
            await loadPaymentSubmissions();
        } catch (error) {
            if (requestId !== paymentRequestId || activePage !== "payments") return;
            tableBody.innerHTML = `<tr><td class="empty-state" colspan="${role === "admin" ? 12 : 11}">Payment data could not be loaded.</td></tr>`;
            showPaymentError(`${error.message} If this is the first installation, import the payment migration and sign in with an administrator account.`);
        }
    }

    function renderPaymentSubmissions(items) {
        const tableBody = content.querySelector("[data-payment-submissions]");
        if (!tableBody) return;
        const columns = role === "admin" ? 8 : 7;
        if (!items.length) {
            tableBody.innerHTML = `<tr><td class="empty-state" colspan="${columns}">No payment requests have been submitted.</td></tr>`;
            return;
        }
        tableBody.innerHTML = items.map((item) => {
            const method = `${esc(item.paymentMethod)}${item.referenceNumber ? `<small class="table-subtext">${esc(item.referenceNumber)}</small>` : ""}`;
            const submitted = item.createdAt ? formatDate(item.createdAt.slice(0, 10)) : "—";
            if (role === "admin") {
                const actions = item.status === "Pending"
                    ? `<div class="submission-actions"><button class="btn btn-primary btn-sm" type="button" data-action="accept-submission" data-submission-id="${esc(item.id)}">Verify &amp; accept</button><button class="btn btn-light btn-sm" type="button" data-action="decline-submission" data-submission-id="${esc(item.id)}">Decline</button></div>`
                    : `<span class="table-subtext">${esc(item.reviewedBy || "Reviewed")}${item.reviewNote ? `<br>${esc(item.reviewNote)}` : ""}</span>`;
                return `<tr><td><strong>${esc(item.tenantName)}</strong><small class="table-subtext">${esc(item.roomId)} · ${esc(item.bedspaceId)}</small></td><td>${formatDate(item.billingMonth)}</td><td>${formatMoney(item.amount)}</td><td>${method}</td><td>${formatDate(item.paymentDate)}</td><td>${submitted}</td><td>${badge(item.status)}</td><td>${actions}</td></tr>`;
            }
            return `<tr><td>${formatDate(item.billingMonth)}</td><td>${formatMoney(item.amount)}</td><td>${method}</td><td>${formatDate(item.paymentDate)}</td><td>${submitted}</td><td>${badge(item.status)}</td><td>${esc(item.reviewNote || item.reviewedBy || "Awaiting administrator review")}</td></tr>`;
        }).join("");
    }

    async function loadPaymentSubmissions() {
        const tableBody = content.querySelector("[data-payment-submissions]");
        if (!tableBody) return;
        const errorBox = content.querySelector("[data-submission-error]");
        if (errorBox) errorBox.hidden = true;
        try {
            const result = await requestJson(`${paymentApi}?op=submissions`);
            if (activePage !== "payments") return;
            renderPaymentSubmissions(result.submissions);
        } catch (error) {
            tableBody.innerHTML = `<tr><td class="empty-state" colspan="${role === "admin" ? 8 : 7}">Payment requests could not be loaded.</td></tr>`;
            if (errorBox) {
                errorBox.textContent = error.message;
                errorBox.hidden = false;
            }
        }
    }

    async function loadRecentPayments() {
        if (role !== "admin" || activePage !== "overview") return;
        const container = content.querySelector("[data-recent-payments]");
        if (!container) return;
        try {
            await requestJson(paymentApi, { method: "POST", body: JSON.stringify({ action: "initialize" }) });
            const result = await requestJson(`${paymentApi}?op=list`);
            container.innerHTML = result.records.length
                ? `<table><thead><tr><th>Receipt</th><th>Tenant</th><th>Billing period</th><th>Amount</th><th>Status</th></tr></thead><tbody>${result.records.slice(0, 3).map((record) => `<tr><td>${esc(record.receiptNumber)}</td><td>${esc(record.tenantName)}</td><td>${formatDate(record.billingMonth)}</td><td>${formatMoney(record.amountReceived)}</td><td>${badge(record.displayStatus)}</td></tr>`).join("")}</tbody></table>`
                : `<div class="empty-state">No payments have been recorded.</div>`;
            const revenueEl = content.querySelector("[data-overview-revenue]");
            if (revenueEl) {
                const collected = result.summary?.collectedAmount ?? result.records.filter(r => (r.displayStatus || "").toLowerCase().includes("paid")).reduce((s,r)=>s + (Number(r.amountReceived)||0), 0);
                revenueEl.textContent = typeof collected === "number" ? formatMoney(collected) : String(collected);
            }
            const unpaidEl = content.querySelector("[data-overview-unpaid]");
            if (unpaidEl && result.summary) {
                unpaidEl.textContent = String((result.summary.pendingCount || 0) + (result.summary.overdueTenantCount || 0));
                const note = unpaidEl.closest(".mac-stat-card")?.querySelector(".mac-stat-note");
                if (note) note.innerHTML = `<span class="mac-stat-arrow">●</span> ${result.summary.pendingCount || 0} pending · ${result.summary.overdueTenantCount || 0} overdue`;
            }
        } catch (error) {
            container.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    function tenantTableRows(items) {
        if (!items.length) return `<tr><td class="empty-state" colspan="8">No tenant accounts are set up yet. Add a tenant to create their account and assign a bed.</td></tr>`;
        return items.map((tenant) => `<tr data-tenant-row data-search="${esc(`${tenant.full_name} ${tenant.phone} ${tenant.email}`.toLowerCase())}"><td>${initialsName(tenant.full_name)}</td><td>${esc(tenant.phone)}</td><td>${esc(tenant.email)}</td><td>${esc(tenant.room_name)}</td><td>${esc(tenant.bed_label)}</td><td>${formatDate(tenant.move_in_date)}</td><td>${badge(tenant.status)}</td><td><div class="tenant-row-actions">
                    <button class="btn btn-light btn-sm tenant-icon-action" type="button" data-action="toggle-tenant-status" data-id="${esc(tenant.id)}" data-next="${tenant.status === "active" ? "inactive" : "active"}" aria-label="${tenant.status === "active" ? "Deactivate" : "Activate"} tenant" title="${tenant.status === "active" ? "Deactivate" : "Activate"}"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3v9m5.66-6.66a8 8 0 1 1-11.32 0" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
                    <button class="btn btn-light btn-sm tenant-icon-action" type="button" data-action="send-tenant-reset-code" data-id="${esc(tenant.id)}" data-name="${esc(tenant.full_name)}" aria-label="Email a password reset code" title="Email a password reset code"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="8" cy="15" r="4" stroke="currentColor" stroke-width="1.8"/><path d="m10.8 12.2 8-8m-3 3 2 2m-4-4 2 2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                    <button class="btn btn-danger btn-sm tenant-icon-action" type="button" data-action="delete-tenant" data-id="${esc(tenant.id)}" data-name="${esc(tenant.full_name)}" aria-label="Delete tenant" title="Delete tenant"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6m4-6v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                </div></td></tr>`).join("");
    }

    async function loadTenants() {
        if (activePage !== "tenants") return;
        const rows = content.querySelector("[data-tenant-rows]");
        const error = content.querySelector("[data-tenant-error]");
        if (!rows) return;
        error.hidden = true;
        try {
            const result = await requestJson(tenantApi);
            rows.innerHTML = tenantTableRows(result.tenants);
        } catch (exception) {
            rows.innerHTML = `<tr><td colspan="8">Tenant records could not be loaded.</td></tr>`;
            error.textContent = exception.message;
            error.hidden = false;
        }
    }

    async function loadTenantPortal() {
        if (role !== "tenant" || !["home", "myroom"].includes(activePage)) return;
        const errorBox = content.querySelector("[data-tenant-profile-error]");
        if (errorBox) errorBox.hidden = true;
        try {
            const result = await requestJson(tenantPortalApi);
            const tenant = result.tenant;
            const firstName = tenant.fullName.trim().split(/\s+/)[0];
            if (activePage === "home") {
                const heading = content.querySelector("h1");
                if (heading) heading.textContent = `Welcome back, ${firstName}`;
                const values = content.querySelectorAll(".tenant-home-stats .stat-value");
                const notes = content.querySelectorAll(".tenant-home-stats .stat-note");
                values[0].textContent = tenant.roomName;
                values[1].textContent = tenant.bedspaceLabel;
                values[2].textContent = result.latestPayment
                    ? `${result.latestPayment.paymentStatus === "pending" ? "Pending" : formatMoney(result.latestPayment.confirmedAmount)}`
                    : "No payments";
                values[3].textContent = formatDate(tenant.moveInDate);
                notes[0].textContent = "Assigned room";
                notes[1].textContent = "Assigned bedspace";
                notes[2].textContent = result.latestPayment ? `Billing ${formatDate(result.latestPayment.billingMonth)}` : "No payment recorded";
                notes[3].textContent = "Move-in date";
            } else {
                const room = result.room;
                const beds = room.beds.map((bed) => `<div class="bed-tile ${bed.isYou ? "you" : ""}">${bed.image ? `<img class="bedspace-photo" src="${esc(bed.image)}" alt="${esc(bed.label)}" loading="lazy">` : ""}<strong>${esc(bed.label)}</strong><small>${bed.isYou ? `${esc(tenant.fullName)} · You` : esc(bed.tenantName || bed.status)}</small>${badge(bed.status)}</div>`).join("");
                const roommateBeds = room.beds.filter((bed) => bed.tenantName && !bed.isYou);
                const roommateCount = roommateBeds.length;
                const roommates = roommateBeds.map((bed) => `<div class="task-item">${avatar(bed.tenantName, true)}<div class="task-copy"><strong>${esc(bed.tenantName)}</strong><small>${esc(bed.label)}</small></div>${badge("Active")}</div>`).join("");
                const billing = result.currentBilling || {};
                const lastPayment = result.latestPayment;
                const snapshot = `<section class="panel" style="margin-top:15px"><div class="panel-head"><div><h2>Payment snapshot</h2><p>Your current billing at a glance</p></div>${billing.status ? badge(billing.status) : ""}</div><div class="panel-body"><div class="grid columns-3"><div class="stat-card"><div class="stat-top"><span>Next due date</span><span class="stat-icon">◷</span></div><div class="stat-value">${billing.dueDate ? esc(formatDate(billing.dueDate)) : "—"}</div><div class="stat-note">Billing ${esc(billing.billingPeriod ? formatDate(billing.billingPeriod) : "—")}</div></div><div class="stat-card"><div class="stat-top"><span>Outstanding balance</span><span class="stat-icon">₱</span></div><div class="stat-value">${formatMoney(billing.remainingBalance || 0)}</div><div class="stat-note">${esc(billing.status || "No billing")}</div></div><div class="stat-card"><div class="stat-top"><span>Latest receipt</span><span class="stat-icon">✓</span></div><div class="stat-value snapshot-value--receipt" title="${lastPayment ? esc(lastPayment.receiptNumber) : ""}">${lastPayment ? esc(lastPayment.receiptNumber) : "—"}</div><div class="stat-note">${lastPayment ? `${formatMoney(lastPayment.confirmedAmount)} · ${esc(formatDate(lastPayment.paymentDate))}` : "No confirmed payment yet"}</div></div></div><div class="modal-actions" style="justify-content:flex-start"><button class="btn btn-primary btn-sm" type="button" data-page="payments">Pay now →</button><button class="btn btn-light btn-sm" type="button" data-page="payments">View payment history</button></div></div></section>`;
                const roomInfo = `<section class="panel"><img src="${esc(room.image)}" alt="${esc(room.name)}" style="width:100%;height:230px;object-fit:cover"><div class="panel-body" style="padding-top:15px"><div class="card-top"><div><h2 class="section-title">${esc(room.name)}</h2><p class="page-subtitle">${esc(room.description)}</p></div>${badge("Active")}</div><div class="feature-tags" style="margin-top:14px">${room.features.map((feature) => `<span class="feature-tag">${esc(feature)}</span>`).join("")}</div><div class="detail-list" style="margin-top:18px"><div class="detail-item"><small>Bedspace</small><strong>${esc(tenant.bedspaceLabel)} · Occupied</strong></div><div class="detail-item"><small>Move-in date</small><strong>${formatDate(tenant.moveInDate)}</strong></div><div class="detail-item"><small>Monthly rent</small><strong>${formatMoney(tenant.monthlyRent)}</strong></div><div class="detail-item"><small>Roommates</small><strong>${roommateCount}</strong></div></div></div></section>`;
                const roommatesPanel = panel("Your roommates", roommateCount ? `<div class="task-list">${roommates}</div>` : `<div class="empty-state">No other active tenants are assigned to this room.</div>`);
                content.querySelector("[data-myroom-content]").innerHTML = `<div class="grid columns-2" style="align-items:start"><div class="grid" style="align-content:start">${roomInfo}${roommatesPanel}</div><div class="grid" style="align-content:start">${panel("Room layout", `<div class="room-layout">${beds}</div>`, "Your bedspace is highlighted")}</div></div>${snapshot}`;
            }
        } catch (error) {
            if (errorBox) {
                errorBox.textContent = error.message;
                errorBox.hidden = false;
            }
        }
    }

    async function openTenantModal() {
        try {
            const result = await requestJson(tenantApi);
            const roomsWithBeds = result.rooms;
            const roomOptions = roomsWithBeds.map((room) => `<option value="${esc(room.id)}" data-rent="${esc(room.monthlyRent ?? "")}">${esc(room.name)}</option>`).join("");
            const bedOptions = (room) => room ? room.beds.map((bed) => `<option value="${esc(bed.id)}">${esc(bed.label)}</option>`).join("") : "";
            openModal("Add tenant account", `<form data-tenant-form><div class="form-grid"><label class="form-field">Full name<input name="fullName" required maxlength="150" autocomplete="name"></label><label class="form-field">Contact number<input name="phone" required autocomplete="tel" placeholder="09171234567"></label><label class="form-field">Emergency contact<input name="emergencyContact" maxlength="150" placeholder="Name · contact number"></label><label class="form-field">Login email<input name="email" type="email" required maxlength="254" autocomplete="email"></label><label class="form-field">Room<select name="roomId" data-tenant-room required><option value="">Select available room</option>${roomOptions}</select></label><label class="form-field">Bedspace<select name="bedspaceId" data-tenant-bed required><option value="">Select available bed</option>${bedOptions(roomsWithBeds[0])}</select></label><label class="form-field">Move-in date<input name="moveInDate" type="date" value="${localDate()}" required></label><label class="form-field">Monthly rent<input name="monthlyRent" type="number" min="0.01" step="0.01" value="${esc(roomsWithBeds[0]?.monthlyRent ?? "1800.00")}" required></label></div><p class="form-hint">A temporary password will be generated. The tenant will be required to change it at first sign-in.</p><div data-form-error class="form-error" hidden></div><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Create tenant</button></div></form>`, true);
            modalContent.querySelector("[data-tenant-room]")?.addEventListener("change", (event) => {
                const room = roomsWithBeds.find((item) => item.id === event.target.value);
                const bedSelect = modalContent.querySelector("[data-tenant-bed]");
                bedSelect.innerHTML = `<option value="">Select available bed</option>${bedOptions(room)}`;
                const rentInput = modalContent.querySelector('[name="monthlyRent"]');
                if (room && room.monthlyRent !== null) rentInput.value = room.monthlyRent;
            });
        } catch (error) {
            openModal("Tenant accounts unavailable", `<div class="form-error">${esc(error.message)}</div>`);
        }
    }

    async function updatePaymentQuote() {
        const form = modalContent.querySelector("[data-payment-form]");
        if (!form) return;
        const tenantId = form.elements.tenantId.value;
        const month = form.elements.billingMonth.value;
        if (!tenantId || !month) return;
        const quoteError = form.querySelector("[data-quote-error]");
        const requestId = ++quoteRequestId;
        quoteError.hidden = true;
        form.querySelector('[type="submit"]').disabled = true;
        try {
            const quote = await requestJson(`${paymentApi}?op=quote&tenantId=${encodeURIComponent(tenantId)}&month=${encodeURIComponent(month)}`);
            if (requestId !== quoteRequestId || !form.isConnected) return;
            form.dataset.available = quote.availableToRecord;
            form.querySelector("[data-rent-due]").textContent = formatMoney(quote.rentDue);
            form.querySelector("[data-previous-balance]").textContent = formatMoney(quote.previousBalance);
            form.querySelector("[data-payment-due-date]").textContent = formatDate(quote.dueDate);
            form.querySelector('[name="amountReceived"]').value = quote.availableToRecord;
            const hasBalance = Math.round(Number(quote.availableToRecord) * 100) > 0;
            form.querySelector('[type="submit"]').disabled = !hasBalance;
            if (!hasBalance) {
                quoteError.textContent = "There is no unreserved balance available to record for this billing month.";
                quoteError.hidden = false;
            }
            updatePaymentEstimate(form);
        } catch (error) {
            if (requestId !== quoteRequestId || !form.isConnected) return;
            quoteError.textContent = error.message;
            quoteError.hidden = false;
        }
    }

    function updatePaymentEstimate(form) {
        const amount = Math.round((Number(form.elements.amountReceived.value) || 0) * 100);
        const available = Math.round((Number(form.dataset.available) || 0) * 100);
        const remaining = Math.max(0, available - amount);
        form.querySelector("[data-estimated-remaining]").textContent = formatMoney((remaining / 100).toFixed(2));
        const method = form.elements.paymentMethod.value;
        const confirmedCash = method === "Cash" && form.elements.confirmCashReceived.checked;
        const status = amount <= 0 ? "—" : method === "Cash" && confirmedCash
            ? remaining === 0 ? "Paid after confirmation" : "Partially paid after confirmation"
            : "Pending verification";
        form.querySelector("[data-estimated-status]").textContent = status;
    }

    async function openPaymentModal() {
        try {
            const result = await requestJson(tenantApi);
            paymentTenants = result.tenants.filter((tenant) => tenant.status === "active");
            if (paymentTenants.length === 0) {
                openModal("No active tenants", `<p class="card-copy">Add an active tenant account and assign a bedspace before recording rent.</p><div class="modal-actions"><button class="btn btn-light" type="button" data-close>Close</button><button class="btn btn-primary" type="button" data-action="add-tenant">Add tenant</button></div>`);
                return;
            }
            const options = paymentTenants.map((tenant) => `<option value="${tenant.id}">${esc(tenant.full_name)} · ${esc(tenant.room_name)} · ${esc(tenant.bed_label)}</option>`).join("");
            const month = localDate().slice(0, 7);
            openModal("Record rent payment", `<form data-payment-form data-available="0" data-idempotency-key="${crypto.randomUUID()}"><div class="payment-form-section"><h3>Tenant & billing</h3><div class="form-grid"><label class="form-field full">Tenant<select name="tenantId" required>${options}</select></label><label class="form-field">Billing month<input name="billingMonth" type="month" value="${month}" required></label><div class="payment-quote-item"><small>Due date</small><strong data-payment-due-date>—</strong></div><div class="payment-quote-item"><small>Rent due</small><strong data-rent-due>—</strong></div><div class="payment-quote-item"><small>Previous unpaid balance</small><strong data-previous-balance>—</strong></div></div><p class="form-hint">This payment applies only to the selected billing month. Select an earlier month to record a payment for a previous balance.</p></div><div class="payment-form-section"><h3>Payment received</h3><div class="form-grid"><label class="form-field">Amount received<input name="amountReceived" type="number" min="0.01" step="0.01" required></label><label class="form-field">Payment method<select name="paymentMethod" required><option>Cash</option><option>GCash</option><option>Maya</option><option>Bank Transfer</option><option>Other</option></select></label><label class="form-field" data-reference-field>Reference number<input name="referenceNumber" maxlength="100"></label><label class="form-field">Payment date<input name="paymentDate" type="date" value="${localDate()}" max="${localDate()}" required></label><label class="form-field full">Payment notes<textarea name="notes" maxlength="1000" placeholder="Optional details"></textarea></label><label class="form-check full" data-cash-check><input type="checkbox" name="confirmCashReceived"><span>Cash was physically received and verified. Confirm this payment now.</span></label></div></div><div class="payment-summary"><h3>Payment summary</h3><div><span>Remaining after this payment (if confirmed)</span><strong data-estimated-remaining>—</strong></div><div><span>Status</span><strong data-estimated-status>—</strong></div></div><p class="form-hint">GCash, Maya, and bank transfers remain pending until an administrator verifies the transaction. Pending payments are not counted as collected.</p><div data-quote-error class="form-error" hidden></div><div data-form-error class="form-error" hidden></div><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Save payment</button></div></form>`, true);
            const form = modalContent.querySelector("[data-payment-form]");
            form.elements.paymentMethod.addEventListener("change", () => {
                const electronic = ["GCash", "Maya", "Bank Transfer"].includes(form.elements.paymentMethod.value);
                form.querySelector("[data-reference-field]").classList.toggle("required-field", electronic);
                form.elements.referenceNumber.required = electronic;
                form.querySelector("[data-cash-check]").hidden = form.elements.paymentMethod.value !== "Cash";
                updatePaymentEstimate(form);
            });
            form.elements.confirmCashReceived.addEventListener("change", () => updatePaymentEstimate(form));
            form.elements.amountReceived.addEventListener("input", () => updatePaymentEstimate(form));
            form.elements.tenantId.addEventListener("change", updatePaymentQuote);
            form.elements.billingMonth.addEventListener("change", updatePaymentQuote);
            await updatePaymentQuote();
        } catch (error) {
            showToast(error.message);
        }
    }

    async function openTenantPaymentModal() {
        const month = localDate().slice(0, 7);
        try {
            const quote = await requestJson(`${paymentApi}?op=quote&month=${encodeURIComponent(month)}`);
            const available = Number(quote.availableToRecord);
            const hasBalance = Number.isFinite(available) && available > 0;
            const qrPanel = gcashQrUrl
                ? `<div class="gcash-payment-instructions" data-gcash-instructions hidden><div class="gcash-qr-frame"><img src="${esc(gcashQrUrl)}" alt="Scan this BAMStay GCash QR code" width="612" height="806"></div><div><strong>Scan to pay with GCash</strong><p>Open your GCash app and scan the QR. Complete the transfer, then enter the GCash transaction reference. Requests stay pending until verified by the property team.</p></div></div>`
                : `<div class="gcash-payment-unavailable" data-gcash-instructions hidden><strong>GCash QR not available</strong><p>The administrator has not added the payment QR yet. Please use Cash or contact the property team.</p></div>`;
            const paymentForm = `
                <form data-tenant-payment-form data-submission-id="${crypto.randomUUID()}">
                    <div class="tenant-payment-balance">
                        <div><small>Billing period</small><strong>${formatDate(quote.billingMonth)}</strong></div>
                        <div><small>Amount available</small><strong>${formatMoney(quote.availableToRecord)}</strong></div>
                        <div><small>Current rent balance</small><strong>${formatMoney(quote.remainingBalance)}</strong></div>
                    </div>
                    <div class="tenant-payment-layout">
                        <div class="tenant-payment-main">
                            <div class="form-grid">
                                <label class="form-field">Billing month<input name="billingMonth" type="month" value="${esc(month)}" max="${esc(month)}" min="${esc(quote.earliestBillingMonth || month)}" required></label>
                                <label class="form-field">Amount<input name="amount" type="number" min="0.01" max="${esc(quote.availableToRecord)}" step="0.01" value="${esc(quote.availableToRecord)}" required ${hasBalance ? "" : "disabled"}></label>
                                <label class="form-field">Payment method<select name="paymentMethod" required><option value="Cash">Cash</option>${gcashQrUrl ? '<option value="GCash">GCash</option>' : '<option value="GCash" disabled>GCash (QR not configured)</option>'}</select></label>
                                <label class="form-field" data-gcash-reference hidden>GCash transaction reference<input name="referenceNumber" maxlength="100" autocomplete="off"></label>
                                <label class="form-field">Payment date<input name="paymentDate" type="date" value="${localDate()}" max="${localDate()}" required></label>
                            </div>
                            <p class="tenant-payment-no-balance" data-no-balance ${hasBalance ? "hidden" : ""} role="status">There is no amount due for this billing month. Choose another month to review its balance.</p>
                            <p class="form-hint tenant-payment-note">Cash requests are verified by staff after you hand over payment. GCash requests are not receipts and will not count as paid until verified.</p>
                        </div>
                        <aside class="tenant-payment-sidebar">
                            <div class="gcash-payment-prompt" data-gcash-prompt><strong>Payment instructions</strong><p>Select GCash to display the official payment QR. For Cash, submit this request after handing payment to property staff.</p></div>
                            ${qrPanel}
                        </aside>
                    </div>
                    <div data-form-error class="form-error" hidden></div>
                    <div class="modal-actions">
                        <button type="button" class="btn btn-light" data-close>Cancel</button>
                        <button type="submit" class="btn btn-primary" ${hasBalance ? "" : "disabled"}>Submit payment request</button>
                    </div>
                </form>`;
            openModal("Add a rent payment", paymentForm, true);
            modal.querySelector(".modal-panel").classList.add("tenant-payment-modal");
            const form = modalContent.querySelector("[data-tenant-payment-form]");
            const method = form.elements.paymentMethod;
            const referenceField = form.querySelector("[data-gcash-reference]");
            const qrInstructions = form.querySelector("[data-gcash-instructions]");
            const qrPrompt = form.querySelector("[data-gcash-prompt]");
            const updateMethodFields = () => {
                const gcashSelected = method.value === "GCash";
                referenceField.hidden = !gcashSelected;
                form.elements.referenceNumber.required = gcashSelected;
                qrInstructions.hidden = !gcashSelected;
                qrPrompt.hidden = gcashSelected;
            };
            updateMethodFields();
            method.addEventListener("change", updateMethodFields);
            form.elements.billingMonth.addEventListener("change", async () => {
                const selectedMonth = form.elements.billingMonth.value;
                if (!selectedMonth) return;
                const amount = form.elements.amount;
                amount.disabled = true;
                try {
                    const updatedQuote = await requestJson(`${paymentApi}?op=quote&month=${encodeURIComponent(selectedMonth)}`);
                    amount.max = updatedQuote.availableToRecord;
                    amount.value = updatedQuote.availableToRecord;
                    amount.disabled = Number(updatedQuote.availableToRecord) <= 0;
                    form.querySelector(".tenant-payment-balance").innerHTML = `<div><small>Billing period</small><strong>${formatDate(updatedQuote.billingMonth)}</strong></div><div><small>Amount available</small><strong>${formatMoney(updatedQuote.availableToRecord)}</strong></div><div><small>Current rent balance</small><strong>${formatMoney(updatedQuote.remainingBalance)}</strong></div>`;
                    const updatedHasBalance = Number(updatedQuote.availableToRecord) > 0;
                    form.querySelector("[data-no-balance]").hidden = updatedHasBalance;
                    form.querySelector('[type="submit"]').disabled = !updatedHasBalance;
                } catch (error) {
                    showFormError(form, error);
                    form.querySelector('[type="submit"]').disabled = true;
                }
            });
        } catch (error) {
            showToast(error.message);
        }
    }

    async function reviewTenantPayment(submissionId, decision, reviewNote = "") {
        try {
            const result = await requestJson(paymentApi, {
                method: "POST",
                body: JSON.stringify({ action: "review-submission", submissionId, decision, reviewNote })
            });
            modal.hidden = true;
            showToast(decision === "accept" ? `Payment verified. Receipt ${result.receiptNumber} created.` : "Payment request declined.");
            await loadPayments();
        } catch (error) {
            showToast(error.message);
        }
    }

    async function showReceipt(paymentId) {
        try {
            const result = await requestJson(`${paymentApi}?op=receipt&id=${encodeURIComponent(paymentId)}`);
            const item = result.receipt;
            openModal("Payment acknowledgment", `<article class="receipt-paper"><p class="eyebrow">BISTRO BAM · BAMSTAY</p><h2>Payment receipt</h2><p class="receipt-number">${esc(item.receiptNumber)}</p><div class="receipt-divider"></div><div class="detail-list"><div class="detail-item"><small>Tenant</small><strong>${esc(item.tenantName)}</strong></div><div class="detail-item"><small>Room / Bedspace</small><strong>${esc(item.roomId)} · ${esc(item.bedspaceId)}</strong></div><div class="detail-item"><small>Billing period</small><strong>${formatDate(item.billingMonth)}</strong></div><div class="detail-item"><small>Payment date</small><strong>${formatDate(item.paymentDate)}</strong></div><div class="detail-item"><small>Due date</small><strong>${formatDate(item.dueDate)}</strong></div><div class="detail-item"><small>Payment method</small><strong>${esc(item.paymentMethod)}</strong></div><div class="detail-item"><small>Reference number</small><strong>${esc(item.referenceNumber || "—")}</strong></div><div class="detail-item"><small>Rent due</small><strong>${formatMoney(item.rentDue)}</strong></div><div class="detail-item"><small>Late fee</small><strong>${formatMoney(item.lateFee)}</strong></div><div class="detail-item"><small>Amount received</small><strong>${formatMoney(item.amountReceived)}</strong></div><div class="detail-item"><small>Remaining balance</small><strong>${formatMoney(item.remainingBalance)}</strong></div></div><div class="receipt-status">${badge(item.status)}</div><p class="receipt-disclaimer">${item.status === "Paid" || item.status === "Fully Paid" ? "This receipt acknowledges payment and the billed obligation is settled." : "This receipt acknowledges only the amount received. It does not indicate that the full rental obligation has been settled."}</p><small class="receipt-generated">Generated ${esc(new Date(item.createdAt.replace(" ", "T")).toLocaleString())}</small></article><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Close</button><button type="button" class="btn btn-primary" data-action="print">Print receipt</button></div>`, true);
            const details = modalContent.querySelector(".receipt-paper .detail-list");
            for (const [label, value] of [["Transaction no.", item.id], ["Processed by", item.processedBy]]) {
                const detail = document.createElement("div");
                const caption = document.createElement("small");
                const content = document.createElement("strong");
                detail.className = "detail-item";
                caption.textContent = label;
                content.textContent = value;
                detail.append(caption, content);
                details.append(detail);
            }
        } catch (error) {
            showToast(error.message);
        }
    }

    async function changePaymentStatus(action, paymentId, reason = "", onError = null) {
        try {
            await requestJson(paymentApi, { method: "POST", body: JSON.stringify({ action, paymentId, reason }) });
            modal.hidden = true;
            showToast(action === "confirm" ? "Payment verified and recorded as received." : action === "reverse" ? "Payment reversed with an audit record." : "Pending payment voided.");
            await loadPayments();
        } catch (error) {
            if (onError) onError(error);
            else showToast(error.message);
        }
    }

    function openPendingPaymentEdit(paymentId) {
        const record = paymentRecords.find((item) => item.id === paymentId && item.canEdit);
        if (!record) return showToast("Only a pending payment can be edited.");
        openModal("Edit pending payment", `<form data-edit-payment-form data-payment-id="${esc(record.id)}"><div class="form-grid"><label class="form-field">Tenant<input value="${esc(record.tenantName)}" disabled></label><label class="form-field">Billing month<input value="${esc(record.billingMonth.slice(0, 7))}" disabled></label><label class="form-field">Amount received<input name="amountReceived" type="number" min="0.01" step="0.01" value="${esc(record.amountReceived)}" required></label><label class="form-field">Payment method<select name="paymentMethod" required>${["Cash", "GCash", "Maya", "Bank Transfer", "Other"].map((item) => `<option ${item === record.paymentMethod ? "selected" : ""}>${item}</option>`).join("")}</select></label><label class="form-field">Reference number<input name="referenceNumber" maxlength="100" value="${esc(record.referenceNumber || "")}"></label><label class="form-field">Payment date<input name="paymentDate" type="date" value="${esc(record.paymentDate)}" max="${localDate()}" required></label><label class="form-field full">Notes<textarea name="notes" maxlength="1000"></textarea></label></div><div data-form-error class="form-error" hidden></div><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Save changes</button></div></form>`, true);
    }

    function exportReport() {
        const from = content.querySelector("[data-report-from]").value;
        const to = content.querySelector("[data-report-to]").value;
        if (!reportData || reportData.from !== from || reportData.to !== to) {
            return showToast("Apply the current report range before exporting.");
        }
        const rows = [
            ["Month", "Expected", "Collected", "Pending", "Overdue", "Collection Rate"],
            ...reportData.monthly.map((item) => [
                item.month,
                item.expected,
                item.collected,
                item.pending,
                item.overdue,
                `${item.collectionRate}%`
            ]),
            ["Total", reportData.totals.expected, reportData.totals.collected, reportData.totals.pending, reportData.totals.overdue, `${reportData.totals.collectionRate}%`]
        ];
        const csv = rows.map((row) => row.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(",")).join("\r\n");
        const url = URL.createObjectURL(new Blob(["\uFEFF", csv], { type: "text/csv;charset=utf-8" }));
        const link = document.createElement("a");
        link.href = url;
        link.download = `bamstay-rent-report-${from}-to-${to}.csv`;
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    async function exportOverview() {
        try {
            const toDate = new Date();
            const fromDate = new Date(toDate.getFullYear(), toDate.getMonth() - 11, 1);
            const monthValue = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}`;
            const from = monthValue(fromDate);
            const to = monthValue(toDate);
            const report = await requestJson(`${paymentApi}?op=report&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`);
            const rows = [
                ["BAMStay overview"],
                ["Generated", new Date().toLocaleString()],
                [],
                ["Summary", "Value"],
                ["Revenue collected", formatMoney(report.totals?.collected || 0)],
                ["Total beds", rooms.reduce((sum, room) => sum + room.counts.total, 0)],
                ["Occupied beds", rooms.reduce((sum, room) => sum + room.counts.occupied, 0)],
                ["Available beds", rooms.reduce((sum, room) => sum + room.counts.available, 0)],
                ["Pending obligations", report.obligations?.pending || 0],
                ["Overdue obligations", report.obligations?.overdue || 0],
                [],
                ["Month", "Expected", "Collected", "Pending", "Overdue", "Collection Rate"],
                ...(report.monthly || []).map((item) => [
                    item.month, item.expected, item.collected, item.pending, item.overdue, `${item.collectionRate}%`
                ])
            ];
            const csv = rows.map((row) => row.map((cell) => `"${String(cell ?? "").replace(/"/g, '""')}"`).join(",")).join("\r\n");
            const url = URL.createObjectURL(new Blob(["\uFEFF", csv], { type: "text/csv;charset=utf-8" }));
            const link = document.createElement("a");
            link.href = url;
            link.download = `bamstay-overview-${from}-to-${to}.csv`;
            link.click();
            window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            showToast("Overview exported as CSV.");
        } catch (error) {
            showToast(error.message);
        }
    }

    async function shareOverview() {
        const url = location.href;
        if (navigator.share) {
            try {
                await navigator.share({ title: "BAMStay Overview", text: "BAMStay property overview", url });
                return;
            } catch (error) {
                if (error.name === "AbortError") return;
            }
        }
        let copied = false;
        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(url);
                copied = true;
            }
        } catch {}
        if (!copied) {
            try {
                const field = document.createElement("textarea");
                field.value = url;
                field.setAttribute("readonly", "");
                field.style.position = "fixed";
                field.style.top = "0";
                field.style.opacity = "0";
                document.body.appendChild(field);
                field.focus();
                field.select();
                copied = document.execCommand("copy");
                field.remove();
            } catch {}
        }
        showToast(copied ? "Overview link copied." : "Could not share the overview link.");
    }

    function renderCleaning() {
        queueMicrotask(() => loadCleaning());
        if (role === "tenant") return `${pageTitle("Cleaning Schedule", "Your assigned tasks and submissions.")}<div data-cleaning-list><div class="empty-state">Loading cleaning tasks…</div></div>`;
        return `${pageTitle("Cleaning", "Assign shared-space tasks and verify submitted proof.", actionButton("＋ Assign task", "assign-cleaning", "btn-primary"))}<div class="grid columns-3" style="margin-bottom:15px" data-cleaning-stats>${stat("Assigned", "0", "✧", "Tasks in progress")}${stat("Submitted", "0", "◷", "Waiting for verification")}${stat("Verified", "0", "✓", "Completed this month")}</div><div data-cleaning-list><div class="empty-state">Loading cleaning assignments…</div></div>`;
    }

    async function loadCleaning() {
        if (activePage !== "cleaning") return;
        const container = content.querySelector("[data-cleaning-list]");
        if (!container) return;
        if (role !== "admin") {
            try {
                const result = await requestJson(`${propertyFeaturesApi}?resource=my-cleaning`);
                if (activePage !== "cleaning") return;
                const tasks = result.tasks || [];
                if (!tasks.length) {
                    container.innerHTML = panel("Cleaning tasks", `<div class="empty-state">No cleaning tasks are assigned to your room yet. Assigned areas and due dates will appear here once the property team adds them.</div>`, "Tasks for your assigned room");
                    return;
                }
                const rows = tasks.map((t) => {
                    const status = String(t.status || "pending");
                    const canSubmit = status === "pending" || status === "in_progress";
                    return `<tr>
                        <td><strong>${esc(t.title || "—")}</strong>${t.notes ? `<small class="table-subtext">${esc(t.notes)}</small>` : ""}</td>
                        <td>${badge(status.replace("_", "-"))}</td>
                        <td>${t.due_date ? esc(formatDate(t.due_date)) : "—"}</td>
                        <td>${t.completed_at ? esc(formatDate(t.completed_at)) : "—"}</td>
                        <td>${canSubmit
                            ? `<button class="btn btn-primary btn-sm" type="button" data-action="submit-cleaning" data-id="${esc(t.id)}" data-title="${esc(t.title || "Cleaning task")}">${status === "in_progress" ? "Update submission" : "Submit"}</button>`
                            : "—"}</td>
                    </tr>`;
                }).join("");
                container.innerHTML = panel("Cleaning tasks", `<div class="table-wrap"><table><thead><tr><th>Task</th><th>Status</th><th>Due</th><th>Completed</th><th>Submission</th></tr></thead><tbody>${rows}</tbody></table></div>`, "Tasks assigned to your room");
            } catch (error) {
                container.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
            }
            return;
        }
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=cleaning`);
            if (activePage !== "cleaning") return;
            const tasks = result.tasks || [];
            const proofs = result.records || [];
            const statsEl = content.querySelector("[data-cleaning-stats]");
            if (statsEl && role === "admin") {
                const pending = tasks.filter((t) => t.status === "pending").length;
                const inProgress = tasks.filter((t) => t.status === "in_progress").length;
                const completed = tasks.filter((t) => t.status === "completed").length;
                statsEl.innerHTML = `${stat("Assigned", String(pending + inProgress), "✧", "Tasks in progress")}${stat("Submitted", String(inProgress), "◷", "Waiting for verification")}${stat("Verified", String(completed), "✓", "Completed this month")}`;
            }
            if (!tasks.length && !proofs.length) { container.innerHTML = `<div class="empty-state">No cleaning assignments found.</div>`; return; }
            const taskRows = tasks.map((t) => `<tr>
                    <td><strong>${esc(t.title || "—")}</strong>${t.notes ? `<small class="table-subtext">${esc(t.notes)}</small>` : ""}</td>
                    <td>${esc(t.room_name || "—")}</td>
                    <td>${badge((t.status || "pending").replace("_", "-"))}</td>
                    <td>${t.due_date ? esc(formatDate(t.due_date)) : "—"}</td>
                    <td>${esc(t.completed_by_name || t.created_by_name || "—")}</td>
                    ${role === "admin" ? `<td>${t.status === "completed" ? "✓" : `<button class="btn btn-light btn-sm" type="button" data-action="verify-cleaning" data-id="${esc(t.id)}" data-title="${esc(t.title || "")}" data-notes="${esc(t.notes || "")}" data-due="${esc(t.due_date || "")}">Verify</button>`}</td>` : ""}
                </tr>`).join("");
            container.innerHTML = panel("Cleaning tasks", `<div class="table-wrap"><table><thead><tr><th>Task</th><th>Room</th><th>Status</th><th>Due</th><th>${role === "admin" ? "By" : "Assigned"}</th>${role === "admin" ? "<th></th>" : ""}</tr></thead><tbody>${taskRows || `<tr><td colspan="${role === "admin" ? 6 : 5}"><div class="empty-state">No cleaning tasks assigned yet.</div></td></tr>`}</tbody></table></div>`, "Review task progress and verify resident submissions");
        } catch (error) {
            container.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    function renderMaintenance() {
        queueMicrotask(() => loadMaintenance());
        if (role === "tenant") {
            return `${pageTitle("Maintenance", "Report an issue and follow its status.", actionButton("＋ Report issue", "report-issue", "btn-primary"))}<div data-maintenance-list><div class="empty-state">Loading maintenance requests…</div></div>`;
        }
        return `${pageTitle("Maintenance", "Track property issues and coordinate repairs.")}<div class="toolbar"><div class="filter-group">${["All", "Pending", "In-Progress", "Resolved"].map((item) => `<button class="filter-button ${activeFilter === item ? "active" : ""}" data-filter="${item}" type="button">${item}</button>`).join("")}</div></div><div data-maintenance-list><div class="empty-state">Loading maintenance requests…</div></div>`;
    }

    async function loadMaintenance() {
        if (activePage !== "maintenance") return;
        const container = content.querySelector("[data-maintenance-list]");
        if (!container) return;
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=maintenance`);
            if (activePage !== "maintenance") return;
            const records = result.records || [];
            if (!records.length) { container.innerHTML = `<div class="empty-state">No maintenance requests found.</div>`; return; }
            container.innerHTML = `<div class="table-wrap"><table><thead><tr><th>Tenant</th><th>Issue</th><th>Room / Bed</th><th>Status</th><th>Submitted</th>${role === "admin" ? "<th>Assigned staff</th><th>Resolution</th><th></th>" : ""}</tr></thead><tbody>${records.map((r) => `
                <tr>
                    <td>${esc(r.full_name || "—")}</td>
                    <td><strong>${esc(r.title || "—")}</strong>${r.description ? `<small class="table-subtext">${esc(r.description)}</small>` : ""}</td>
                    <td>${esc([r.room_name, r.bed_label].filter(Boolean).join(" · ") || "—")}</td>
                    <td>${badge((r.status || "pending").replace("_", "-"))}</td>
                    <td>${esc(formatDate(r.created_at))}</td>
                    ${role === "admin" ? `<td>${esc(r.assigned_staff || "—")}</td><td>${esc(r.resolution || "—")}</td><td><button class="btn btn-light btn-sm" type="button" data-action="update-maintenance" data-id="${esc(r.id)}" data-status="${esc(r.status)}" data-assigned="${esc(r.assigned_staff || "")}" data-resolution="${esc(r.resolution || "")}">Update</button></td>` : ""}
                </tr>`).join("")}</tbody></table></div>`;
        } catch (error) {
            container.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    function renderAnnouncements() {
        queueMicrotask(() => loadAnnouncements());
        return `${pageTitle("Announcements", role === "admin" ? "Keep residents informed with timely updates." : "Updates and notices from the BAMStay team.", role === "admin" ? actionButton("＋ New announcement", "add-announcement", "btn-primary") : "")}<div data-announcements-list><div class="empty-state">Loading announcements…</div></div>`;
    }

    async function loadAnnouncements() {
        if (activePage !== "announcements") return;
        const container = content.querySelector("[data-announcements-list]");
        if (!container) return;
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=announcements`);
            if (activePage !== "announcements") return;
            const records = result.records || [];
            if (!records.length) { container.innerHTML = `<div class="empty-state">No announcements yet.</div>`; return; }
            container.innerHTML = `<div class="grid columns-2">${records.map((item) => `
                <article class="announcement-card ${esc(item.type || 'info')}">
                    <div class="card-top"><div class="card-heading"><h3>${esc(item.title || '—')}</h3><span class="card-meta">${esc(formatDate(item.created_at))}${item.author ? ` · ${esc(item.author)}` : ''}</span></div>${badge(item.is_active ? 'Active' : 'Inactive')}</div>
                    <p class="card-copy">${esc(item.body || '')}</p>
                    ${role === 'admin' ? `<div class="card-actions">
                        <button class="btn btn-light btn-sm" type="button" data-action="edit-announcement" data-id="${esc(item.id)}" data-title="${esc(item.title)}" data-body="${esc(item.body)}" data-type="${esc(item.type)}" data-active="${esc(item.is_active)}">Edit</button>
                        <button class="btn btn-light btn-sm" type="button" data-action="toggle-announcement" data-id="${esc(item.id)}">${item.is_active ? 'Deactivate' : 'Activate'}</button>
                        <button class="btn btn-light btn-sm" type="button" data-action="delete-announcement" data-id="${esc(item.id)}">Delete</button>
                    </div>` : ''}
                </article>`).join("")}</div>`;
        } catch (error) {
            container.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    function renderRules() {
        queueMicrotask(() => loadRules());
        return `${pageTitle("House Rules", role === "admin" ? "Set clear expectations for a welcoming shared home." : "A few shared agreements help make BAMStay feel like home.", role === "admin" ? actionButton("＋ Add rule", "add-rule", "btn-primary") : "")}<div data-rules-list><div class="empty-state">Loading house rules…</div></div>`;
    }

    async function loadRules() {
        if (activePage !== "rules") return;
        const container = content.querySelector("[data-rules-list]");
        if (!container) return;
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=rules`);
            if (activePage !== "rules") return;
            const records = result.records || [];
            if (!records.length) { container.innerHTML = `<div class="empty-state">No house rules added yet.</div>`; return; }
            container.innerHTML = `<div class="grid columns-2">${records.map((item) => `
                <article class="rule-card">
                    <div class="card-top"><div class="card-heading"><h3>${esc(item.title || '—')}</h3></div>${badge(item.is_active ? 'Active' : 'Inactive')}</div>
                    <p class="card-copy">${esc(item.body || '')}</p>
                    ${role === 'admin' ? `<div class="card-actions">
                        <button class="btn btn-light btn-sm" type="button" data-action="edit-rule" data-id="${esc(item.id)}" data-title="${esc(item.title)}" data-body="${esc(item.body)}" data-active="${esc(item.is_active)}">Edit</button>
                        <button class="btn btn-light btn-sm" type="button" data-action="toggle-rule" data-id="${esc(item.id)}">${item.is_active ? 'Deactivate' : 'Activate'}</button>
                        <button class="btn btn-light btn-sm" type="button" data-action="delete-rule" data-id="${esc(item.id)}">Delete</button>
                    </div>` : ''}
                </article>`).join("")}</div>`;
        } catch (error) {
            container.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    function renderInquiries() {
        queueMicrotask(() => loadInquiries());
        return `${pageTitle("Inquiries", "Follow up with prospective residents and answer their questions.")}<div data-inquiries-list class="inquiry-list"><div class="empty-state">Loading inquiries…</div></div>`;
    }

    async function loadInquiries() {
        if (role !== "admin" || activePage !== "inquiries") return;
        const container = content.querySelector("[data-inquiries-list]");
        if (!container) return;
        try {
            const result = await requestJson(registrationRequestsApi);
            if (activePage !== "inquiries") return;
            const rows = (result.requests || []).filter((r) => r.request_type === "inquiry");
            if (!rows.length) { container.innerHTML = `<div class="empty-state">No inquiries found.</div>`; return; }
            container.innerHTML = rows.map((r) => `
                <article class="inquiry-card">
                    <div class="card-top">
                        <div>
                            <h3>${esc(r.full_name || "—")}</h3>
                            <div class="card-meta" style="margin-top:5px"><span>${esc(r.phone || "—")}</span><span>Submitted ${esc(formatDate(r.created_at))}</span></div>
                        </div>
                        ${badge((r.status || "pending").charAt(0).toUpperCase() + (r.status || "pending").slice(1))}
                    </div>
                    <p class="card-meta" style="margin-top:10px">Room interest: ${esc([r.preferred_room_name, r.preferred_bed_label].filter(Boolean).join(" · ") || r.preferred_room || "Not specified")}</p>
                    <p class="card-copy">${esc(r.message || "No message provided.")}</p>
                    <div class="card-actions"><button class="btn btn-primary btn-sm" type="button" data-action="reply-inquiry" data-id="${esc(r.id)}" data-email="${esc(r.email || "")}">Reply</button><button class="btn btn-light btn-sm" type="button" data-action="delete-inquiry" data-id="${esc(r.id)}">Delete inquiry</button></div>
                </article>`).join("");
        } catch (error) {
            container.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    function renderApplications() {
        queueMicrotask(() => loadApplications());
        return `${pageTitle("Applications", "Review applicant details and identity verification.")}<div data-applications-list><div class="empty-state">Loading applications…</div></div>`;
    }

    async function loadApplications() {
        if (role !== "admin" || activePage !== "applications") return;
        const container = content.querySelector("[data-applications-list]");
        if (!container) return;
        try {
            const result = await requestJson(registrationRequestsApi);
            if (activePage !== "applications") return;
            const rows = (result.requests || []).filter((r) => r.request_type === "registration");
            applicationRecords = rows;
            if (!rows.length) { container.innerHTML = `<div class="empty-state">No applications found.</div>`; return; }
            container.innerHTML = panel("Applicant queue", `<div class="table-wrap"><table><thead><tr><th>Applicant</th><th>Contact</th><th>Room Preference</th><th>Submitted</th><th>Status</th><th></th></tr></thead><tbody>${rows.map((r) => `<tr><td>${esc(r.full_name || "—")}<small style="display:block;color:#a09799">${esc(r.email || "")}</small></td><td>${esc(r.phone || "—")}</td><td>${esc([r.preferred_room_name, r.preferred_bed_label].filter(Boolean).join(" · ") || r.preferred_room || "—")}</td><td>${esc(formatDate(r.created_at))}</td><td>${badge((r.status || "pending").charAt(0).toUpperCase() + (r.status || "pending").slice(1))}</td><td><button class="btn btn-primary btn-sm" type="button" data-action="review-application" data-request-id="${esc(r.id)}">Review</button></td></tr>`).join("")}</tbody></table></div>`);
        } catch (error) {
            container.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    function openInquiryReply(requestId, email) {
        if (!requestId) return;
        const form = `<form data-inquiry-reply-form data-request-id="${esc(requestId)}">
            <p class="card-copy">Your reply will be emailed to <strong>${esc(email || "the inquirer")}</strong>.</p>
            <label class="form-field full">Message<textarea name="message" rows="6" minlength="2" maxlength="2000" placeholder="Write your reply to this inquiry..." required></textarea></label>
            <p class="form-hint">The message is sent to the email address this inquiry was submitted with.</p>
            <div data-form-error class="form-error" hidden></div>
            <div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Send reply</button></div>
        </form>`;
        openModal("Reply to inquiry", form);
    }

    async function openApplicationReview(requestId) {
        const record = applicationRecords.find((item) => String(item.id) === String(requestId));
        if (!record) return showToast("That application could not be found.");
        let roomsWithBeds = [];
        try {
            const result = await requestJson(tenantApi);
            roomsWithBeds = Array.isArray(result.rooms) ? result.rooms : [];
        } catch {}
        if (!roomsWithBeds.length) {
            roomsWithBeds = rooms.map((room) => ({
                id: room.id, name: room.name, monthlyRent: room.monthlyRate,
                beds: (room.beds || []).map((bed) => ({ id: bed.id, label: bed.label }))
            }));
        }
        const roomOptions = roomsWithBeds.map((room) => `<option value="${esc(room.id)}" data-rent="${esc(room.monthlyRent ?? "")}"${String(room.id) === String(record.preferred_room) ? " selected" : ""}>${esc(room.name)}</option>`).join("");
        const selectedRoom = roomsWithBeds.find((room) => String(room.id) === String(record.preferred_room)) || roomsWithBeds[0];
        const bedOptionsHtml = selectedRoom ? selectedRoom.beds.map((bed) => `<option value="${esc(bed.id)}"${String(bed.id) === String(record.preferred_bedspace) ? " selected" : ""}>${esc(bed.label)}</option>`).join("") : "";
        const verified = record.deposit_verified_at !== null && record.deposit_verified_at !== undefined;
        const images = Array.isArray(record.verification_images) ? record.verification_images : [];
        const selfie = images.find((img) => img.image_type === "selfie");
        const documentImg = images.find((img) => img.image_type === "document");
        const photoUrl = (img) => `${registrationRequestsApi}?image=${encodeURIComponent(record.id)}&photo=${encodeURIComponent(img.id)}`;
        const photoCard = (img, label) => img
            ? `<button type="button" class="verification-photo" data-action="id-preview" data-src="${esc(photoUrl(img))}" aria-label="View ${esc(label)}"><img src="${esc(photoUrl(img))}" alt="${esc(label)}"><span>${esc(label)}</span></button>`
            : `<div class="verification-photo verification-photo--empty"><span>${esc(label)}</span><small>Not submitted</small></div>`;
        const verification = `<div class="verification-gallery">
            ${photoCard(documentImg, "Valid ID")}
            ${photoCard(selfie, "Live capture")}
        </div>`;
        const detail = `<div class="detail-list">
            <div class="detail-item"><small>Full name</small><strong>${esc(record.full_name || "—")}</strong></div>
            <div class="detail-item"><small>Email</small><strong>${esc(record.email || "—")}</strong></div>
            <div class="detail-item"><small>Contact</small><strong>${esc(record.phone || "—")}</strong></div>
            <div class="detail-item"><small>Room preference</small><strong>${esc([record.preferred_room_name, record.preferred_bed_label].filter(Boolean).join(" · ") || "—")}</strong></div>
            <div class="detail-item"><small>Move-in date</small><strong>${esc(formatDate(record.move_in_date))}</strong></div>
            <div class="detail-item"><small>Submitted</small><strong>${esc(formatDate(record.created_at))}</strong></div>
            <div class="detail-item"><small>Deposit</small><strong>${verified ? "Verified" : "Not verified"}</strong></div>
            <div class="detail-item"><small>Deposit reference</small><strong>${esc(record.deposit_payment_reference || record.deposit_receipt_number || "—")}</strong></div>
            ${record.gcash_number ? `<div class="detail-item"><small>GCash number</small><strong>${esc(record.gcash_number)}</strong></div>` : ""}
        </div>`;
        const status = String(record.status || "pending").toLowerCase();
        if (status !== "pending") {
            openModal(record.full_name || "Application", `${verification}${detail}<div class="policy-banner">This application is ${esc(status)} and cannot be activated again.</div><div class="modal-actions"><button class="btn btn-light" type="button" data-close>Close</button></div>`, true);
            return;
        }
        const depositNote = verified
            ? ""
            : `<div class="policy-banner">The deposit has not been verified. As an administrator you may still approve this applicant after manually reviewing their details and payment.</div>`;
        const form = `<form data-application-activate-form data-request-id="${esc(record.id)}">
            ${verification}
            ${detail}
            ${depositNote}
            <div class="form-grid" style="margin-top:14px">
                <label class="form-field">Emergency contact<input name="emergencyContact" maxlength="150" placeholder="Name · contact number" value="${esc(record.guardian_name || "")}"></label>
                <label class="form-field">Room<select name="roomId" data-tenant-room required>${roomOptions}</select></label>
                <label class="form-field">Bedspace<select name="bedspaceId" data-tenant-bed required>${bedOptionsHtml}</select></label>
                <label class="form-field">Move-in date<input name="moveInDate" type="date" value="${esc(record.move_in_date || localDate())}" required></label>
                <label class="form-field full">Monthly rent<input name="monthlyRent" type="number" min="0.01" step="0.01" value="${esc(selectedRoom?.monthlyRent || "1800.00")}" required></label>
            </div>
            <label class="tenant-identity-review"><input type="checkbox" name="identityVerified" required><span>I reviewed the applicant's ID and selfie and confirmed the face comparison.</span></label>
            <p class="form-hint">Creating the account will send temporary credentials to the applicant and mark this application as converted.</p>
            <div data-form-error class="form-error" hidden></div>
            <div class="modal-actions"><button type="button" class="btn btn-danger" data-action="decline-application" data-request-id="${esc(record.id)}">Decline application</button><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Create tenant account</button></div>
        </form>`;
        openModal("Activate " + (record.full_name || "applicant"), form, true);
        modalContent.querySelector("[data-tenant-room]")?.addEventListener("change", (event) => {
            const room = roomsWithBeds.find((item) => String(item.id) === String(event.target.value));
            const bedSelect = modalContent.querySelector("[data-tenant-bed]");
            if (bedSelect) bedSelect.innerHTML = room ? room.beds.map((bed) => `<option value="${esc(bed.id)}">${esc(bed.label)}</option>`).join("") : "";
            const rentInput = modalContent.querySelector('[name="monthlyRent"]');
            if (room && room.monthlyRent) rentInput.value = room.monthlyRent;
        });
    }
    function renderFeedback() {
        queueMicrotask(() => loadFeedback());
        if (role === "tenant") {
            const form = `<section class="panel"><div class="panel-head"><div><h2 data-feedback-title>Leave a review</h2><p data-feedback-sub>Share your experience with the BAMStay community.</p></div></div><div class="panel-body"><p class="page-subtitle" id="rating-label">Choose a rating</p><div class="stars-input">${[1, 2, 3, 4, 5].map((num) => `<button class="star-button" type="button" data-star="${num}" aria-label="${num} stars">★</button>`).join("")}</div><label class="form-field">Your comment<textarea data-feedback-comment placeholder="Tell us what you enjoy about living here..."></textarea></label><div class="modal-actions"><button class="btn btn-primary" type="button" data-action="submit-feedback" data-feedback-submit>Submit feedback</button></div></div></section>`;
            return `${pageTitle("Feedback", "Your voice helps make BAMStay feel even more like home.")}<div class="grid columns-even">${form}${panel("Your previous reviews", `<div data-feedback-list><div class="empty-state">Loading reviews…</div></div>`)}</div>`;
        }
        return `${pageTitle("Feedback", "Listen to resident experiences and celebrate what is working.")}<div data-feedback-list><div class="empty-state">Loading feedback…</div></div>`;
    }

    async function loadFeedback() {
        if (activePage !== "feedback") return;
        const box = content.querySelector("[data-feedback-list]");
        if (!box) return;
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=feedback`);
            if (activePage !== "feedback") return;
            const records = result.records || [];
            const stats = result.stats || {};
            if (role === "tenant") {
                const own = records[0] || null;
                const labels = ["", "Poor", "Fair", "Good", "Very Good", "Excellent"];
                selectedStars = own ? Number(own.rating) || 0 : 0;
                content.querySelectorAll("[data-star]").forEach((star) => star.classList.toggle("selected", Number(star.dataset.star) <= selectedStars));
                const label = document.getElementById("rating-label");
                if (label) label.textContent = selectedStars ? labels[selectedStars] : "Choose a rating";
                const comment = content.querySelector("[data-feedback-comment]");
                if (comment) comment.value = own?.comment || "";
                const title = content.querySelector("[data-feedback-title]");
                if (title) title.textContent = own ? "Your review" : "Leave a review";
                const sub = content.querySelector("[data-feedback-sub]");
                if (sub) sub.textContent = own ? "You can update your single rating at any time." : "Share your experience with the BAMStay community.";
                const submit = content.querySelector("[data-feedback-submit]");
                if (submit) submit.textContent = own ? "Update feedback" : "Submit feedback";
            }
            if (!records.length) {
                box.innerHTML = `<div class="empty-state">No feedback found.</div>`;
                return;
            }
            const summary = role === "admin"
                ? `<div class="feedback-summary"><span><strong>${esc(stats.count ?? records.length)}</strong> reviews</span><span><strong>${esc(stats.average ?? "—")}</strong> average rating</span></div>`
                : "";
            box.innerHTML = summary + `<div class="feedback-list">${records.map((r) => `
                <article class="feedback-item">
                    <div class="feedback-item-head">
                        <span class="feedback-stars" aria-label="${esc(r.rating)} out of 5">${"★".repeat(Number(r.rating) || 0)}${"☆".repeat(5 - (Number(r.rating) || 0))}</span>
                        ${role === "admin" && r.full_name ? `<strong>${esc(r.full_name)}</strong>` : ""}
                        <small>${esc(formatDate(r.created_at))}</small>
                    </div>
                    <p class="card-copy">${esc(r.comment || "")}</p>
                </article>`).join("")}</div>`;
        } catch (error) {
            box.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    function animatePaymentDonut(wrap) {
        if (!wrap || wrap.dataset.donutAnimated === "true") return;
        wrap.dataset.donutAnimated = "true";
        const target = Number(wrap.querySelector(".donut-value")?.dataset.value || 0);
        const valueEl = wrap.querySelector(".donut-value");
        if (valueEl) valueEl.textContent = `${target.toFixed(1)}%`;
        if (window.matchMedia("(prefers-reduced-motion: reduce)").matches || typeof Element.prototype.animate !== "function") return;

        const ease = "cubic-bezier(.16, 1, .3, 1)";
        const segments = [...wrap.querySelectorAll(".donut-segment")];
        segments.forEach((segment, index) => {
            const length = Number(segment.dataset.length || 0);
            if (length <= 0) return;
            const base = Number(segment.dataset.offset || 0);
            segment.style.strokeDasharray = segment.dataset.dasharray || "";
            segment.style.strokeDashoffset = String(base + length);
            const animation = segment.animate(
                [{ strokeDashoffset: base + length }, { strokeDashoffset: base }],
                { duration: 900, delay: 120 + index * 130, easing: ease, fill: "forwards" }
            );
            animation.onfinish = () => { segment.style.strokeDashoffset = ""; };
        });

        const ring = wrap.querySelector(".donut-ring");
        if (ring) {
            ring.animate(
                [{ opacity: 0, transform: "scale(.82) rotate(-18deg)" }, { opacity: 1, transform: "scale(1) rotate(0)" }],
                { duration: 900, easing: ease, fill: "backwards" }
            );
        }

        if (valueEl) {
            valueEl.animate(
                [{ opacity: 0, transform: "scale(.7)" }, { opacity: 1, transform: "scale(1)" }],
                { duration: 600, delay: 350, easing: "cubic-bezier(.34, 1.56, .64, 1)", fill: "backwards" }
            );
        }

        [...wrap.querySelectorAll(".payment-legend-row")].forEach((row, index) => {
            row.animate(
                [{ opacity: 0, transform: "translateX(12px)" }, { opacity: 1, transform: "translateX(0)" }],
                { duration: 460, delay: 260 + index * 110, easing: "ease-out", fill: "backwards" }
            );
        });
    }

    function renderPaymentDonut(segments = [], totalCollected = 0, expectedTotal = 0) {
        const total = segments.reduce((sum, segment) => sum + segment.value, 0);
        const radius = 52;
        const circumference = 2 * Math.PI * radius;
        let offset = 0;
        const arcs = segments.map((segment) => {
            const raw = total > 0 ? circumference * segment.value / total : 0;
            const length = raw > 2 ? raw - 2 : 0;
            const arc = `<circle class="donut-segment" data-dasharray="${length} ${circumference - length}" data-length="${length}" data-offset="${-offset}" cx="70" cy="70" r="${radius}" fill="none" stroke="${segment.color}" stroke-width="12" stroke-linecap="round" stroke-dasharray="${length} ${circumference - length}" stroke-dashoffset="${-offset}"><title>${segment.label}: ${segment.value}</title></circle>`;
            offset += raw;
            return arc;
        }).join("");
        const legend = segments.map((segment) => `<div class="payment-legend-row"><span><i class="legend-swatch" style="--swatch:${segment.color}"></i>${esc(segment.label)}</span><strong>${segment.value}</strong><small>${(total > 0 ? segment.value / total * 100 : 0).toFixed(1)}%</small></div>`).join("");
        const collectionRate = expectedTotal > 0 ? (totalCollected / expectedTotal * 100).toFixed(1) : "0.0";
        const label = segments.map((segment) => `${segment.value} ${segment.label.toLowerCase()}`).join(", ");
        return `<div class="donut-layout" data-donut-animate><div class="donut-visual"><div class="donut-ring"><svg viewBox="0 0 140 140" role="img" aria-label="Payment obligations: ${esc(label || "no obligations")}"><circle class="donut-track" cx="70" cy="70" r="${radius}" fill="none" stroke-width="12"></circle><g transform="rotate(-90 70 70)">${arcs}</g></svg><div class="donut-center"><strong class="donut-value" data-value="${collectionRate}">0.0%</strong><span class="donut-caption">Collected</span></div></div></div><div class="payment-legend"><div class="payment-legend-heading"><span>STATUS</span><span>COUNT</span><span>SHARE</span></div>${legend || `<p class="empty-state">No obligations in this period.</p>`}<div class="payment-period-total"><span>Confirmed collected</span><strong>${formatMoney((totalCollected / 100).toFixed(2))}</strong></div></div></div>`;
    }

    function renderMaintenanceChart(rows = []) {
        const months = rows.map((row) => {
            const pending = Number(row.pending || 0);
            const inProgress = Number(row.in_progress || 0);
            const resolved = Number(row.resolved || 0);
            return {
                key: String(row.month || "").slice(0, 7),
                month: new Date(`${String(row.month || "2000-01").slice(0, 7)}-01T00:00:00`).toLocaleDateString("en-PH", { month: "short" }),
                pending, inProgress, resolved,
                total: pending + inProgress + resolved,
            };
        });
        const total = months.reduce((sum, row) => sum + row.total, 0);
        if (total === 0) {
            return `<div class="empty-state">No maintenance requests were submitted in this period.</div>`;
        }
        const max = Math.max(1, ...months.map((row) => row.total));
        const pct = (value) => `${Math.max(0, Math.min(100, value / max * 100))}%`;
        const bars = months.map((row) => `<div class="maintenance-bar-row">
            <span>${esc(row.month)}</span>
            <div class="stacked-track">
                ${row.pending ? `<span style="width:${pct(row.pending)};background:#762a42"></span>` : ""}
                ${row.inProgress ? `<span style="width:${pct(row.inProgress)};background:#d49a3a"></span>` : ""}
                ${row.resolved ? `<span style="width:${pct(row.resolved)};background:#3f7c6a"></span>` : ""}
            </div>
            <strong>${row.total}</strong>
        </div>`).join("");
        const resolvedTotal = months.reduce((sum, row) => sum + row.resolved, 0);
        const openTotal = total - resolvedTotal;
        return `<div class="maintenance-chart">
            <div class="maintenance-chart-total"><strong>${total}</strong><span>requests this period</span></div>
            <div class="maintenance-bars">${bars}</div>
            <div class="chart-legend chart-legend-center"><span><i class="legend-dot"></i>Pending</span><span><i class="legend-dot" style="background:#d49a3a"></i>In progress</span><span><i class="legend-dot" style="background:#3f7c6a"></i>Resolved</span></div>
            <div class="maintenance-foot">${resolvedTotal} resolved · ${openTotal} still open</div>
        </div>`;
    }

    function renderCollectionChart(series = []) {
        if (series.length === 0) return `<div class="empty-state">No rental obligations exist in this date range.</div>`;
        const months = series.map((item) => new Date(`${item.month}T00:00:00`).toLocaleDateString("en-PH", { month: "short" }));
        const expected = series.map((item) => Number(item.expected));
        const collected = series.map((item) => Number(item.collected));
        const plot = { left: 70, right: 870, top: 38, bottom: 285 };
        // Scale the axis to the data so the line uses the full plot height
        const dataMax = Math.max(1, ...expected, ...collected);
        const rawStep = dataMax / 4;
        const magnitude = Math.pow(10, Math.floor(Math.log10(rawStep)));
        const stepFactor = rawStep / magnitude;
        const niceFactor = stepFactor <= 1 ? 1 : stepFactor <= 2 ? 2 : stepFactor <= 2.5 ? 2.5 : stepFactor <= 5 ? 5 : 10;
        const maxValue = niceFactor * magnitude * 4;
        const axisLabel = (value) => value === 0 ? "₱0" : value < 1000 ? `₱${value}` : `₱${(value / 1000).toFixed(value % 1000 ? 1 : 0)}k`;
        const plotHeight = plot.bottom - plot.top;
        const xAt = (index) => plot.left + index * (plot.right - plot.left) / Math.max(months.length - 1, 1);
        const yAt = (value) => plot.bottom - value / maxValue * plotHeight;
        // Connect points with straight segments. A smoothed spline overshoots
        // between equal values and can dip below the zero baseline.
        const linePath = (points) => points.map((point, index) => `${index === 0 ? "M" : "L"} ${point.x} ${point.y}`).join(" ");
        const lines = [0, 1, 2, 3, 4].map((step) => {
            const value = maxValue * step / 4;
            const y = yAt(value);
            return `<g><line x1="${plot.left}" y1="${y}" x2="${plot.right}" y2="${y}" class="chart-gridline"></line><text x="${plot.left - 12}" y="${y + 4}" text-anchor="end" class="chart-axis-label">${axisLabel(value)}</text></g>`;
        }).join("");
        const collectedPoints = collected.map((value, index) => ({ x: xAt(index), y: yAt(value) }));
        const expectedPoints = expected.map((value, index) => ({ x: xAt(index), y: yAt(value) }));
        const collectedLine = linePath(collectedPoints);
        const expectedLine = linePath(expectedPoints);
        const areaPath = `${collectedLine} L ${plot.right} ${plot.bottom} L ${plot.left} ${plot.bottom} Z`;
        const labels = months.map((month, index) => `<text x="${xAt(index)}" y="${plot.bottom + 25}" text-anchor="middle" class="chart-month-label">${month}</text>`).join("");
        const points = collectedPoints.map((point, index) => {
            const item = series[index];
            return `<circle cx="${point.x}" cy="${point.y}" r="4" class="chart-data-point" data-chart-point data-month="${esc(formatDate(item.month))}" data-collected="${esc(formatMoney(item.collected))}" data-expected="${esc(formatMoney(item.expected))}"><title>${esc(item.month)} · ${formatMoney(item.collected)} collected</title></circle>`;
        }).join("");
        return `<div class="collection-chart-wrap"><svg class="collection-chart" viewBox="0 0 900 345" role="img" aria-label="Monthly rent collected compared with expected for selected months"><defs><linearGradient id="collection-area-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#762a42" stop-opacity=".28"></stop><stop offset="100%" stop-color="#762a42" stop-opacity=".025"></stop></linearGradient></defs>${lines}<text x="${plot.left}" y="20" class="chart-axis-title">RENT COLLECTION · PHP</text><path d="${areaPath}" class="chart-area-fill"></path><path d="${collectedLine}" class="chart-collected-line"></path><path d="${expectedLine}" class="chart-expected-line"></path>${points}${labels}</svg><div class="chart-tooltip" data-chart-tooltip hidden></div></div><div class="chart-legend chart-legend-center"><span><i class="legend-dot"></i>Collected</span><span><i class="legend-dot pale"></i>Expected</span></div>`;
    }

    function animateCollectionChart(wrap) {
        if (!wrap || wrap.dataset.chartAnimated === "true") return;
        wrap.dataset.chartAnimated = "true";
        if (window.matchMedia("(prefers-reduced-motion: reduce)").matches || typeof Element.prototype.animate !== "function") return;

        const ease = "cubic-bezier(.16, 1, .3, 1)";
        const lines = [...wrap.querySelectorAll(".chart-collected-line, .chart-expected-line")];
        lines.forEach((path, index) => {
            const length = typeof path.getTotalLength === "function" ? path.getTotalLength() : 0;
            if (!length) return;
            path.style.strokeDasharray = String(length);
            path.style.strokeDashoffset = String(length);
            const animation = path.animate(
                [{ strokeDashoffset: length }, { strokeDashoffset: 0 }],
                { duration: 1300, delay: 140 + index * 180, easing: ease, fill: "forwards" }
            );
            animation.onfinish = () => {
                path.style.strokeDasharray = "";
                path.style.strokeDashoffset = "";
            };
        });

        const area = wrap.querySelector(".chart-area-fill");
        if (area) {
            area.animate(
                [{ opacity: 0, transform: "scaleY(.6)" }, { opacity: 1, transform: "scaleY(1)" }],
                { duration: 1100, delay: 300, easing: ease, fill: "backwards" }
            );
        }

        const grid = [...wrap.querySelectorAll(".chart-gridline")];
        grid.forEach((line, index) => {
            line.animate(
                [{ opacity: 0 }, { opacity: 1 }],
                { duration: 500, delay: index * 60, easing: "ease-out", fill: "backwards" }
            );
        });

        const points = [...wrap.querySelectorAll(".chart-data-point")];
        points.forEach((point, index) => {
            point.animate(
                [{ opacity: 0, transform: "scale(0)" }, { opacity: 1, transform: "scale(1)" }],
                { duration: 520, delay: 700 + index * 120, easing: "cubic-bezier(.34, 1.56, .64, 1)", fill: "backwards" }
            );
        });

        const labels = [...wrap.querySelectorAll(".chart-month-label, .chart-axis-label, .chart-axis-title")];
        labels.forEach((label, index) => {
            label.animate(
                [{ opacity: 0, transform: "translateY(6px)" }, { opacity: 1, transform: "translateY(0)" }],
                { duration: 450, delay: 900 + index * 40, easing: "ease-out", fill: "backwards" }
            );
        });
    }

    let reportData = null;

    function renderReports() {
        const toDate = new Date();
        const fromDate = new Date(toDate.getFullYear(), toDate.getMonth() - 5, 1);
        const monthValue = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}`;
        const kpis = `<div class="grid reports-kpis"><article class="report-kpi"><span class="report-kpi-icon wine">₱</span><div><small>Total Expected Rent</small><strong data-kpi="expected">—</strong><span>For selected period</span></div></article><article class="report-kpi"><span class="report-kpi-icon wine">✓</span><div><small>Total Collected</small><strong data-kpi="collected">—</strong><span data-kpi="collection-rate">Confirmed payments only</span></div></article><article class="report-kpi"><span class="report-kpi-icon wine">◷</span><div><small>Outstanding Balance</small><strong data-kpi="outstanding">—</strong><span>Across recorded obligations</span></div></article><article class="report-kpi"><span class="report-kpi-icon wine">▣</span><div><small>Overdue Amount</small><strong data-kpi="overdue">—</strong><span data-kpi="overdue-tenants">Server-calculated</span></div></article><article class="report-kpi"><span class="report-kpi-icon wine">⌂</span><div><small>Occupancy Rate</small><strong data-kpi="occupancy">—</strong><span data-kpi="occupancy-count">Active tenant accounts</span></div></article></div>`;
        const table = `<div class="table-wrap report-table-wrap"><table class="report-table"><thead><tr><th>Month</th><th>Expected</th><th>Collected</th><th>Pending</th><th>Late / Unpaid</th><th>Collection Rate</th></tr></thead><tbody data-report-rows><tr><td colspan="6">Loading rental obligations…</td></tr></tbody></table></div>`;
        const attention = `<div class="report-side-stack"><section class="panel report-insights"><div class="report-side-heading"><span class="report-side-icon">♧</span><h2>Quick insights</h2></div><div data-report-insights class="empty-state">Loading payment insights…</div></section><section class="panel report-attention"><div class="report-side-heading"><span class="attention-mark">!</span><h2>Need attention</h2></div><div data-report-attention class="empty-state">Loading obligations…</div></section></div>`;
        const contentHtml = `${pageTitle("Reports", "A clear view of rent collection and property operations.")}<div class="toolbar report-toolbar"><div class="filter-group"><label class="form-field">From month<input type="month" data-report-from value="${monthValue(fromDate)}"></label><label class="form-field">To month<input type="month" data-report-to value="${monthValue(toDate)}"></label><button class="btn btn-primary btn-sm" type="button" data-action="apply-report">Apply</button>${actionButton(`<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5"><path d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Export report</span>`, "export-report", "btn-light")}</div></div><div data-report-error class="form-error" hidden></div>${kpis}<div class="grid reports-row reports-primary-row">${panel("Monthly Collection Trend", `<div data-report-trend>${renderCollectionChart()}</div>`, "Confirmed receipts compared with expected rent", "", "report-trend-panel")}${panel("Payment Completion", `<div data-report-donut>${renderPaymentDonut()}</div>`, "Obligations in the selected period", "", "report-donut-panel")}</div><div class="grid reports-lower-row">${panel("Maintenance This Period", `<div data-report-maintenance>${renderMaintenanceChart()}</div>`, "Requests submitted during the selected period", "", "report-maintenance-panel")}${panel("Monthly Rental Summary", table, "Pending and overdue amounts are outstanding balances categorized by due date.", "", "report-table-panel")}${attention}</div>`;
        queueMicrotask(() => loadReports());
        return contentHtml;
    }

    function reportMonths(from, to, items) {
        const byMonth = new Map(items.map((item) => [item.month.slice(0, 7), item]));
        const result = [];
        const start = new Date(`${from}-01T00:00:00`);
        const end = new Date(`${to}-01T00:00:00`);
        for (const cursor = new Date(start); cursor <= end; cursor.setMonth(cursor.getMonth() + 1)) {
            const key = `${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, "0")}`;
            result.push(byMonth.get(key) || { month: `${key}-01`, expected: "0.00", collected: "0.00", pending: "0.00", overdue: "0.00", collectionRate: 0 });
        }
        return result;
    }

    async function loadReports() {
        if (role !== "admin" || activePage !== "reports") return;
        const requestId = ++reportRequestId;
        reportData = null;
        const errorBox = content.querySelector("[data-report-error]");
        errorBox.hidden = true;
        const from = content.querySelector("[data-report-from]").value;
        const to = content.querySelector("[data-report-to]").value;
        if (!from || !to || from > to) {
            errorBox.textContent = "Choose a valid date range with the start month no later than the end month.";
            errorBox.hidden = false;
            return;
        }
        try {
            await requestJson(paymentApi, { method: "POST", body: JSON.stringify({ action: "initialize" }) });
            const result = await requestJson(`${paymentApi}?op=report&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`);
            if (requestId !== reportRequestId || activePage !== "reports") return;
            result.monthly = reportMonths(from, to, result.monthly);
            reportData = { ...result, from, to };
            content.querySelector("[data-report-rows]").innerHTML = `${result.monthly.map((item) => `<tr><td><strong>${formatDate(item.month)}</strong></td><td>${formatMoney(item.expected)}</td><td>${formatMoney(item.collected)}</td><td>${formatMoney(item.pending)}</td><td>${formatMoney(item.overdue)}</td><td><div class="collection-rate-cell"><div class="progress-track"><div class="progress-fill" style="width:${Math.max(0, Math.min(100, item.collectionRate))}%"></div></div><strong>${item.collectionRate}%</strong></div></td></tr>`).join("")}<tr><td><strong>Total</strong></td><td><strong>${formatMoney(result.totals.expected)}</strong></td><td><strong>${formatMoney(result.totals.collected)}</strong></td><td><strong>${formatMoney(result.totals.pending)}</strong></td><td><strong>${formatMoney(result.totals.overdue)}</strong></td><td><strong>${result.totals.collectionRate}%</strong></td></tr>`;
            content.querySelector('[data-kpi="expected"]').textContent = formatMoney(result.totals.expected);
            content.querySelector('[data-kpi="collected"]').textContent = formatMoney(result.totals.collected);
            content.querySelector('[data-kpi="collection-rate"]').textContent = `${result.totals.collectionRate}% of expected rent`;
            content.querySelector('[data-kpi="outstanding"]').textContent = formatMoney(result.summary.outstandingBalance);
            content.querySelector('[data-kpi="overdue"]').textContent = formatMoney(result.summary.overdueAmount);
            content.querySelector('[data-kpi="overdue-tenants"]').textContent = `${result.summary.overdueTenantCount} tenant${result.summary.overdueTenantCount === 1 ? "" : "s"} overdue`;
            content.querySelector('[data-kpi="occupancy"]').textContent = `${result.occupancy.rate}%`;
            content.querySelector('[data-kpi="occupancy-count"]').textContent = `${result.occupancy.activeTenants} of ${result.occupancy.totalBeds} beds assigned`;
            const segments = [
                { label: "Paid", value: result.obligations.paid, color: "#762a42" },
                { label: "Pending", value: result.obligations.pending, color: "#d8bac4" },
                { label: "Partially paid", value: result.obligations.partial, color: "#a76078" },
                { label: "Overdue", value: result.obligations.overdue, color: "#d49a3a" }
            ];
            content.querySelector("[data-report-donut]").innerHTML = renderPaymentDonut(segments, Number(result.totals.collected) * 100, Number(result.totals.expected) * 100);
            animatePaymentDonut(content.querySelector("[data-report-donut] .donut-layout"));
            content.querySelector("[data-report-trend]").innerHTML = renderCollectionChart(result.monthly);
            animateCollectionChart(content.querySelector("[data-report-trend] .collection-chart-wrap"));
            try {
                const maintenance = await requestJson(`${propertyFeaturesApi}?resource=maintenance-summary&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`);
                if (requestId !== reportRequestId || activePage !== "reports") return;
                const maintenanceEl = content.querySelector("[data-report-maintenance]");
                if (maintenanceEl) maintenanceEl.innerHTML = renderMaintenanceChart(maintenance.monthly || []);
            } catch (maintenanceError) {
                if (requestId !== reportRequestId || activePage !== "reports") return;
                const maintenanceEl = content.querySelector("[data-report-maintenance]");
                if (maintenanceEl) maintenanceEl.innerHTML = `<div class="empty-state">${esc(maintenanceError.message)}</div>`;
            }
            const insights = [];
            if (result.summary.overdueTenantCount > 0) insights.push(`<div class="insight-row"><span class="insight-icon alert">!</span><p><strong>${result.summary.overdueTenantCount} tenants have overdue balances</strong><small>${formatMoney(result.summary.overdueAmount)} currently overdue</small></p></div>`);
            if (result.summary.pendingCount > 0) insights.push(`<div class="insight-row"><span class="insight-icon calendar">◷</span><p><strong>${result.summary.pendingCount} payment${result.summary.pendingCount === 1 ? "" : "s"} await verification</strong><small>Pending payments are excluded from collections</small></p></div>`);
            if (insights.length === 0) insights.push(`<div class="empty-state">No overdue balances or pending confirmations were found.</div>`);
            content.querySelector("[data-report-insights]").innerHTML = insights.join("");
            const attentionRows = [];
            if (result.summary.overdueTenantCount > 0) attentionRows.push(`<button type="button" class="attention-link" data-page="payments" data-payment-status="Overdue"><span>₱</span><span>Overdue rent (${result.summary.overdueTenantCount} tenants)</span><b>›</b></button>`);
            if (result.summary.pendingCount > 0) attentionRows.push(`<button type="button" class="attention-link" data-page="payments"><span>◷</span><span>Pending payment verification (${result.summary.pendingCount})</span><b>›</b></button>`);
            if (attentionRows.length === 0) attentionRows.push(`<div class="empty-state">Nothing needs attention for rent payments.</div>`);
            content.querySelector("[data-report-attention]").innerHTML = attentionRows.join("");
        } catch (error) {
            if (requestId !== reportRequestId || activePage !== "reports") return;
            errorBox.textContent = error.message;
            errorBox.hidden = false;
        }
    }

    function renderTenantHome() {
        queueMicrotask(() => { loadTenantPortal(); loadHomeCards(); });
        const bell = `<button class="icon-button notification-button inline-flex h-9 w-9 items-center justify-center rounded-lg" type="button" data-action="open-notifications" aria-label="Notifications" title="Notifications"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"></path></svg><i class="notification-count" data-bell-count hidden></i></button>`;
        return `${pageTitle("Welcome home", "Your resident information and payment status.", bell)}<section class="cleaning-overview-card" aria-labelledby="home-cleaning-title"><span class="cleaning-overview-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m4 13 8-8 8 8M6.5 11v8h11v-8M9.5 19v-5h5v5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="m17.5 4 .5-1.5.5 1.5 1.5.5-1.5.5-.5 1.5-.5-1.5-1.5-.5 1.5-.5Z" fill="currentColor"/></svg></span><div class="cleaning-overview-copy"><p class="eyebrow">CLEANING SCHEDULE</p><h2 id="home-cleaning-title">Your cleaning assignments</h2><p data-home-cleaning-copy>Loading your cleaning assignments…</p></div><div class="cleaning-overview-actions"><button class="btn btn-light btn-sm" type="button" data-page="cleaning">View schedule <span aria-hidden="true">→</span></button></div></section><div class="grid stats-grid tenant-home-stats">${stat("Room", "Loading…", "⌂", "Assigned room")}${stat("Bedspace", "Loading…", "▦", "Assigned bed")}${stat("Latest Payment", "Loading…", "✓", "Confirmed payment record")}${stat("Move-in Date", "Loading…", "♡", "Resident record")}</div><div data-tenant-profile-error class="form-error" hidden></div><div class="grid columns-even tenant-home-sections">${panel("Recent announcements", `<div data-home-announcements><div class="empty-state">Loading announcements…</div></div>`, "Updates from your property team.", '<a class="text-link" href="#" data-page="announcements">View announcements →</a>', "tenant-home-panel")}${panel("House rules", `<div data-home-rules><div class="empty-state">Loading house rules…</div></div>`, "Guidelines for a safe, comfortable home.", '<a class="text-link" href="#" data-page="rules">View house rules →</a>', "tenant-home-panel")}</div>`;
    }

    let worksheetData = null;
    const worksheetPaperCss = `
        .ws-paper,.ws-paper *{-webkit-text-fill-color:initial!important}
        .ws-paper{background:#fff;color:#33282c!important;font-family:Poppins,Arial,sans-serif;padding:38px 42px;border-radius:4px;box-shadow:0 18px 50px -24px rgba(0,0,0,.55);max-width:760px;margin:0 auto}
        .ws-head{display:flex;align-items:center;gap:12px;border-bottom:2px solid #762a42;padding-bottom:16px;margin-bottom:22px}
        .ws-mark{display:grid;place-items:center;width:42px;height:42px;border-radius:50%;background:#762a42;color:#fff!important;-webkit-text-fill-color:#fff!important;font:600 19px Georgia,serif}
        .ws-brand strong{display:block;font:600 17px Georgia,serif;color:#762a42!important}
        .ws-brand small{display:block;font-size:8px;letter-spacing:.18em;text-transform:uppercase;color:#8b7e83!important;margin-top:3px}
        .ws-title{font:600 26px Georgia,serif;margin:0 0 4px;color:#33282c!important}
        .ws-sub{margin:0 0 24px;font-size:10px;color:#8b7e83!important}
        .ws-section{margin-bottom:22px;break-inside:avoid}
        .ws-section h3{margin:0 0 10px;font:600 12px Poppins,Arial,sans-serif;text-transform:uppercase;letter-spacing:.14em;color:#762a42!important;border-bottom:1px solid #ead9df;padding-bottom:6px}
        .ws-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 26px}
        .ws-field small{display:block;font-size:8px;text-transform:uppercase;letter-spacing:.09em;color:#9a8f94!important}
        .ws-field strong{display:block;margin-top:3px;font-size:11px;font-weight:500;color:#3a2f34!important;overflow-wrap:anywhere}
        .ws-field.full{grid-column:1/-1}
        .ws-stamp{display:inline-block;margin-left:auto;padding:5px 12px;border:1px solid #762a42;border-radius:999px;color:#762a42!important;font-size:9px;text-transform:uppercase;letter-spacing:.12em}
        .ws-foot{margin-top:26px;border-top:1px dashed #d9c5cc;padding-top:12px;display:flex;justify-content:space-between;gap:12px;font-size:8px;color:#9a8f94!important}
        body.macos-portal .ws-paper strong,
        body.macos-portal .ws-paper h2,
        body.macos-portal .ws-paper h3,
        body.macos-portal .ws-paper .ws-field strong{color:#3a2f34!important;-webkit-text-fill-color:#3a2f34!important}
        body.macos-portal .ws-paper .ws-brand strong,
        body.macos-portal .ws-paper .ws-stamp,
        body.macos-portal .ws-paper .ws-section h3{color:#762a42!important;-webkit-text-fill-color:#762a42!important}
        body.macos-portal .ws-paper .ws-mark{color:#fff!important;-webkit-text-fill-color:#fff!important}
        @media print{body{background:#fff!important}.ws-paper{box-shadow:none;max-width:none;padding:0}}
    `;

    function worksheetPaperHtml(data) {
        const tenant = data?.tenant || {};
        const ws = data?.worksheet || {};
        const val = (key, fallback = "—") => esc(String(ws[key] ?? fallback ?? "") || fallback);
        const yes = (key) => Number(ws[key] ?? 0) === 1 ? "Yes" : "No";
        const status = String(ws.worksheet_status || "Draft");
        const field = (label, value, full = false) => `<div class="ws-field${full ? " full" : ""}"><small>${label}</small><strong>${value}</strong></div>`;
        return `<article class="ws-paper">
            <div class="ws-head"><span class="ws-mark">B</span><span class="ws-brand"><strong>BAMStay</strong><small>Ladies' Dormitory · Resident Worksheet</small></span><span class="ws-stamp">${esc(status.replace("_", " "))}</span></div>
            <h2 class="ws-title">Resident Worksheet</h2>
            <p class="ws-sub">Application details for ${esc(tenant.fullName || "resident")} · Room ${esc(tenant.room || "—")}</p>
            <section class="ws-section"><h3>Personal details</h3><div class="ws-grid">
                ${field("Resident", esc(tenant.fullName || "—"))}
                ${field("Email", esc(tenant.email || "—"))}
                ${field("Contact", esc(tenant.phone || "—"))}
                ${field("Room / Bedspace", esc(tenant.room || "—"))}
                ${field("Birth date", val("birth_date"))}
                ${field("Gender", val("gender"))}
                ${field("Religion", val("religion"))}
                ${field("Permanent address", val("permanent_address"), true)}
                ${field("School", val("school"))}
                ${field("Course", val("course"))}
                ${field("School year", val("school_year"))}
                ${field("Facebook account", val("facebook_account"))}
            </div></section>
            <section class="ws-section"><h3>Guardian &amp; stay</h3><div class="ws-grid">
                ${field("Guardian name", val("guardian_name"))}
                ${field("Guardian age", val("guardian_age"))}
                ${field("Guardian birth date", val("guardian_birth_date"))}
                ${field("Guardian phone", val("guardian_phone"))}
                ${field("Guardian occupation", val("guardian_occupation"))}
                ${field("Stay type", val("stay_type"))}
                ${field("Valid ID submitted", yes("valid_id_submitted"))}
                ${field("Barangay clearance", yes("barangay_clearance_submitted"))}
                ${field("Rules agreed", yes("rules_agreed"))}
            </div></section>
            <section class="ws-section"><h3>Payment setup</h3><div class="ws-grid">
                ${field("Advance deposit", val("advance_deposit", "1800"))}
                ${field("Payment due day", val("payment_due_day"))}
                ${field("Move-in date", esc(tenant.moveInDate || "—"))}
                ${field("Monthly rent", esc(tenant.monthlyRent || "—"))}
            </div></section>
            <div class="ws-foot"><span>Generated ${esc(new Date().toLocaleString())}</span><span>BAMStay · Nasugbu, Batangas</span></div>
        </article>`;
    }

    function renderWorksheet() {
        queueMicrotask(() => loadWorksheet());
        return `${pageTitle("Resident Worksheet", "Your application details, ready to download.", actionButton("Download worksheet", "download-worksheet", "btn-primary"))}<div data-worksheet-error class="form-error" hidden></div><div data-worksheet-wrap><div class="empty-state">Loading your worksheet…</div></div>`;
    }

    async function loadWorksheet() {
        if (activePage !== "worksheet" || role !== "tenant") return;
        const wrap = content.querySelector("[data-worksheet-wrap]");
        if (!wrap) return;
        try {
            const result = await requestJson(tenantWorksheetApi);
            if (activePage !== "worksheet") return;
            worksheetData = result;
            wrap.innerHTML = `<style>${worksheetPaperCss}</style>${worksheetPaperHtml(result)}`;
        } catch (error) {
            const box = content.querySelector("[data-worksheet-error]");
            if (box) { box.textContent = error.message; box.hidden = false; }
            wrap.innerHTML = `<div class="empty-state">Worksheet could not be loaded.</div>`;
        }
    }

    function downloadWorksheet() {
        if (!worksheetData) return showToast("The worksheet is still loading.");
        const html = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>BAMStay Resident Worksheet</title><style>body{margin:0;padding:28px;background:#f3eeef}${worksheetPaperCss}</style></head><body>${worksheetPaperHtml(worksheetData)}</body></html>`;
        const url = URL.createObjectURL(new Blob([html], { type: "text/html;charset=utf-8" }));
        const link = document.createElement("a");
        link.href = url;
        link.download = `BAMStay-Worksheet-${String(worksheetData.tenant?.fullName || "resident").replace(/[^a-z0-9]+/gi, "-").toLowerCase()}.html`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        showToast("Worksheet downloaded.");
    }

    function homeFeedItem(title, meta, body) {
        return `<div class="home-feed-item"><div class="home-feed-top"><strong>${esc(title || "Untitled")}</strong>${meta ? `<small>${esc(meta)}</small>` : ""}</div>${body ? `<p>${esc(String(body).slice(0, 150))}</p>` : ""}</div>`;
    }

    async function loadHomeCards() {
        if (activePage !== "home" || role !== "tenant") return;
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=my-cleaning`);
            if (activePage !== "home") return;
            const tasks = result.tasks || [];
            const copy = content.querySelector("[data-home-cleaning-copy]");
            if (copy) copy.textContent = tasks.length
                ? `${tasks.length} task${tasks.length === 1 ? "" : "s"} assigned for your room. Check due dates and proof details in your schedule.`
                : "No cleaning assignments for your room yet. Assigned areas and due dates will appear here.";
        } catch {
            const copy = content.querySelector("[data-home-cleaning-copy]");
            if (copy) copy.textContent = "Cleaning assignments are unavailable right now.";
        }
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=announcements`);
            if (activePage !== "home") return;
            const box = content.querySelector("[data-home-announcements]");
            const records = (result.records || []).slice(0, 3);
            if (box) box.innerHTML = records.length
                ? records.map((item) => homeFeedItem(item.title, formatDate(item.created_at), item.body)).join("")
                : `<div class="tenant-module-state"><span class="tenant-module-icon" aria-hidden="true">i</span><div><strong>No announcements yet</strong><p>Updates from your property team will appear here.</p></div></div>`;
        } catch {
            const box = content.querySelector("[data-home-announcements]");
            if (box) box.innerHTML = `<div class="empty-state">Announcements could not be loaded.</div>`;
        }
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=rules`);
            if (activePage !== "home") return;
            const box = content.querySelector("[data-home-rules]");
            const records = (result.records || []).slice(0, 3);
            if (box) box.innerHTML = records.length
                ? records.map((item) => homeFeedItem(item.title, "", item.body)).join("")
                : `<div class="tenant-module-state"><span class="tenant-module-icon" aria-hidden="true">✓</span><div><strong>No house rules yet</strong><p>Published guidelines will appear here.</p></div></div>`;
        } catch {
            const box = content.querySelector("[data-home-rules]");
            if (box) box.innerHTML = `<div class="empty-state">House rules could not be loaded.</div>`;
        }
    }

    let notificationItems = [];

    async function loadNotifications() {
        try {
            const result = await requestJson(`${propertyFeaturesApi}?resource=notifications`);
            notificationItems = result.items || [];
            const total = Number(result.total || 0);
            document.querySelectorAll("[data-bell-count]").forEach((badge) => {
                badge.hidden = total < 1;
                badge.textContent = total > 99 ? "99+" : String(total);
            });
        } catch {
            notificationItems = [];
        }
    }

    function openNotifications() {
        const list = notificationItems.length
            ? notificationItems.map((item) => `<button class="notification-item" type="button" data-action="notification-page" data-page="${esc(item.page)}"><span class="notification-item-title">${esc(item.title)}</span><span class="notification-item-count">${esc(item.count)}</span></button>`).join("")
            : `<div class="empty-state">You're all caught up.</div>`;
        openModal("Notifications", `<div class="notification-list">${list}</div><div class="modal-actions"><button class="btn btn-light" type="button" data-close>Close</button></div>`, true);
    }

    let profilePhotoVersion = Date.now();
    const profilePhotoUrl = () => `${tenantProfilePhotoApi}?photo=1&t=${profilePhotoVersion}`;

    function openProfilePhotoModal() {
        if (role !== "tenant") return;
        const current = root.dataset.profilePhotoUrl || "";
        openModal("Change profile picture", `<div class="profile-photo-preview" data-profile-photo-preview>${current
            ? `<img src="${esc(current)}" alt="Current profile photo">`
            : `<div class="empty-state">No profile photo uploaded yet.</div>`}</div>
            <p class="card-copy digital-id-note">Used as your avatar across the portal. JPG, PNG or WebP, at least 160 × 160 pixels, up to 5 MB.</p>
            <div data-profile-photo-error class="form-error" hidden></div>
            <div class="modal-actions">
                <button class="btn btn-light" type="button" data-action="remove-profile-photo" ${current ? "" : "hidden"}>Remove</button>
                <label class="btn btn-primary digital-id-photo-picker"><span>Choose photo</span><input type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-profile-photo-file hidden></label>
                <button class="btn btn-light" type="button" data-close>Cancel</button>
            </div>`);
    }

    async function postProfilePhoto(action, file) {
        const payload = new FormData();
        payload.append("action", action);
        if (file) payload.append("photo", file);
        const response = await fetch(tenantProfilePhotoApi, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
            body: payload,
            credentials: "same-origin",
            cache: "no-store"
        });
        let result;
        try { result = await response.json(); } catch { throw new Error("The server returned an unreadable response."); }
        if (!response.ok) throw new Error(result.error || "The photo could not be saved.");
        return result;
    }

    function syncProfileAvatar(url) {
        root.dataset.profilePhotoUrl = url || "";
        document.querySelectorAll("[data-avatar-slot]").forEach((slot) => {
            slot.innerHTML = url
                ? `<img class="avatar-image h-full w-full object-cover" src="${esc(url)}" alt="Your profile photo">`
                : esc(slot.dataset.avatarInitial || "");
        });
        const box = modalContent.querySelector("[data-profile-photo-preview]");
        if (box) box.innerHTML = url
            ? `<img src="${esc(url)}" alt="Current profile photo">`
            : `<div class="empty-state">No profile photo uploaded yet.</div>`;
        const remove = modalContent.querySelector('[data-action="remove-profile-photo"]');
        if (remove) remove.hidden = !url;
    }

    function renderMyRoom() {
        queueMicrotask(() => loadTenantPortal());
        return `${pageTitle("My Room", "Your assigned room, bedspace, and active roommates.")}<div data-tenant-profile-error class="form-error" hidden></div><div data-myroom-content class="empty-state">Loading your room information…</div>`;
    }

    let digitalIdImageUrl = `${tenantPortalApi}?qr_code=1`;
    let digitalIdHasPhoto = root.dataset.digitalIdPhoto === "1";
    let digitalIdTenant = null;
    let reflectiveCard = null;
    let digitalIdPhotoVersion = Date.now();
    const digitalIdCardUrl = () => `${tenantPortalApi}?digital_id_card=1`;
    const digitalIdPhotoUrl = () => `${digitalIdPhotoApi}?photo=1&t=${digitalIdPhotoVersion}`;

    function renderDigitalId() {
        if (role !== "tenant") return `${pageTitle("Digital ID", "Your resident credential and sign-in QR.")}<div class="empty-state">Digital ID is available to tenants only.</div>`;
        queueMicrotask(() => { loadDigitalId(); loadDigitalIdPhoto(); });
        return `${pageTitle("Digital ID", "Your resident credential and private sign-in QR.")}
            <div data-digital-id-error class="form-error" hidden></div>
            <div class="grid columns-even digital-id-layout">
                ${panel("Your resident card", `<div data-reflective-card><div data-digital-id-content><div class="empty-state">Loading your Digital ID…</div></div></div>
                    <p class="card-copy digital-id-note">Front: your photo, room assignment and private sign-in QR. Back: emergency contact. Keep the QR private.</p>
                    <div class="modal-actions"><button class="btn btn-primary" type="button" data-action="show-qr">Show QR</button><button class="btn btn-light" type="button" data-action="flip-digital-id">View back</button><a class="btn btn-light" href="${esc(digitalIdImageUrl)}&download=1" download="bamstay-tenant-qr.svg">Download QR</a><button class="btn btn-light" type="button" data-action="print-digital-id">Print</button></div>`, "Opened automatically with your sign-in QR")}
                ${panel("Card photo", `<div data-digital-id-photo-preview class="digital-id-photo-preview"><div class="empty-state">Checking your photo…</div></div>
                    <p class="card-copy digital-id-note">Upload a clear front-facing photo for your Digital ID. JPG, PNG or WebP, up to 5 MB.</p>
                    <div class="modal-actions"><label class="btn btn-primary btn-sm digital-id-photo-picker"><span data-digital-id-photo-label>${digitalIdHasPhoto ? "Change photo" : "Add photo"}</span><input type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-digital-id-photo-file hidden></label><button class="btn btn-light btn-sm" type="button" data-action="remove-digital-id-photo" ${digitalIdHasPhoto ? "" : "hidden"}>Remove photo</button></div>`, "Your uploaded photo replaces the registration selfie on the card")}
            </div>`;
    }

    async function postDigitalIdPhoto(action, file) {
        const payload = new FormData();
        payload.append("action", action);
        if (file) payload.append("photo", file);
        const response = await fetch(digitalIdPhotoApi, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
            body: payload,
            credentials: "same-origin",
            cache: "no-store"
        });
        let result;
        try { result = await response.json(); } catch { throw new Error("The server returned an unreadable response."); }
        if (!response.ok) throw new Error(result.error || "The photo could not be saved.");
        return result;
    }

    function syncDigitalIdPhotoControls() {
        const label = content.querySelector("[data-digital-id-photo-label]");
        if (label) label.textContent = digitalIdHasPhoto ? "Change photo" : "Add photo";
        const remove = content.querySelector('[data-action="remove-digital-id-photo"]');
        if (remove) remove.hidden = !digitalIdHasPhoto;
    }

    async function loadDigitalIdPhoto() {
        if (activePage !== "digital-id" || role !== "tenant") return;
        const box = content.querySelector("[data-digital-id-photo-preview]");
        if (!box) return;
        if (!digitalIdHasPhoto) {
            box.innerHTML = `<div class="empty-state">No custom photo yet — your verified registration photo is used on the card.</div>`;
            return;
        }
        const img = new Image();
        img.src = digitalIdPhotoUrl();
        img.alt = "Your Digital ID photo";
        img.className = "digital-id-photo-img";
        img.onload = () => { if (box.isConnected) { box.innerHTML = ""; box.appendChild(img); } };
        img.onerror = () => { if (box.isConnected) box.innerHTML = `<div class="empty-state">Your photo could not be loaded.</div>`; };
    }

    async function fetchDigitalId() {
        const response = await fetch(digitalIdCardUrl(), { cache: "no-store" });
        const type = response.headers.get("content-type") || "";
        if (!response.ok || !type.includes("image/svg+xml")) {
            let message = "Your Digital ID is not available yet.";
            try {
                const payload = await response.json();
                if (payload && payload.error) message = payload.error;
            } catch {}
            throw new Error(message);
        }
        return response.blob();
    }

    async function loadDigitalId() {
        if (activePage !== "digital-id" || role !== "tenant") return;
        const mount = content.querySelector("[data-reflective-card]");
        if (!mount) return;
        try {
            const portal = await requestJson(tenantPortalApi);
            if (activePage !== "digital-id") return;
            const tenant = portal.tenant || {};
            digitalIdTenant = tenant;
            const escapeHtml = (value) => esc(String(value ?? ""));
            const nameParts = String(tenant.fullName || "").trim().split(/\s+/).filter(Boolean);
            const initials = escapeHtml(((nameParts[0]?.[0] || "") + (nameParts[nameParts.length - 1]?.[0] || "") || "B").toUpperCase());
            const photoUrl = digitalIdHasPhoto ? digitalIdPhotoUrl() : (portal.profilePhotoUrl || "");
            const portrait = photoUrl
                ? `<div class="rc-portrait rc-portrait--photo" style="background-image:url('${esc(photoUrl)}')"></div>`
                : `<div class="rc-portrait"><span>${initials}</span></div>`;
            const front = `<div class="reflective-card__header"><span class="reflective-card__badge">Verified resident</span><span class="reflective-card__status"><i class="reflective-card__dot"></i>Active</span></div>
                ${portrait}
                <div class="rc-qr-wrap"><img class="rc-qr-code" src="${digitalIdImageUrl}" alt="Your BAMStay sign-in QR code"></div>
                <div class="reflective-card__identity"><h3 class="reflective-card__name">${escapeHtml(tenant.fullName)}</h3><p class="reflective-card__role">${escapeHtml(tenant.roomName)} · ${escapeHtml(tenant.bedspaceLabel)}</p></div>
                <div class="reflective-card__footer"><div class="reflective-card__id"><span class="reflective-card__label">Tenant ID</span><span class="reflective-card__value">${escapeHtml(tenant.userNumber)}</span></div></div>`;
            const back = `<div class="reflective-card__header"><span class="reflective-card__badge">Emergency</span><span class="reflective-card__status">Keep this handy</span></div>
                <h2 class="rc-emergency-title">In case of emergency</h2>
                <p class="rc-emergency-copy">Contact the person below if you need help while at BAMStay.</p>
                <div class="rc-emergency-item"><span class="reflective-card__label">Primary contact</span><strong>${escapeHtml(tenant.emergencyContact || "Not provided")}</strong></div>
                <div class="rc-emergency-item"><span class="reflective-card__label">Resident</span><strong>${escapeHtml(tenant.fullName)}</strong></div>
                <div class="rc-emergency-item"><span class="reflective-card__label">Room / Bedspace</span><strong>${escapeHtml(tenant.roomName)} · ${escapeHtml(tenant.bedspaceLabel)}</strong></div>
                <div class="rc-emergency-item"><span class="reflective-card__label">Contact number</span><strong>${escapeHtml(tenant.phone)}</strong></div>
                <div class="rc-emergency-foot">BAMStay Ladies' Dormitory · Nasugbu, Batangas</div>`;
            mount.innerHTML = "";
            if (window.BamstayReflectiveCard?.createReflectiveCard) {
                reflectiveCard = window.BamstayReflectiveCard.createReflectiveCard(mount, {
                    front, back, theme: "dark", width: 320, height: 500,
                    tint: "#8f3d5c", metalness: .7, roughness: .45, blurStrength: 6,
                    shine: 1, glare: .5, tiltStrength: 12, radius: 24,
                });
            } else {
                mount.innerHTML = `<div class="digital-id-card"><img src="${digitalIdImageUrl}" alt="Your BAMStay Digital ID card with sign-in QR"></div>`;
            }
        } catch (error) {
            mount.innerHTML = `<div class="empty-state">${esc(error.message)}</div>`;
        }
    }

    async function openPaymentHistoryModal(paymentId) {
        if (role !== "admin" || !paymentId) return;
        openModal("Payment change history", `<div data-payment-history-error class="form-error" hidden></div><div class="table-wrap tw-table-wrap overflow-x-auto rounded-xl"><table><thead><tr><th>Date &amp; time</th><th>Action</th><th>Changed by</th><th>Details</th></tr></thead><tbody data-payment-history-rows><tr><td colspan="4">Loading change history&#8230;</td></tr></tbody></table></div>`, true);
        const errorBox = modalContent.querySelector("[data-payment-history-error]");
        const rows = modalContent.querySelector("[data-payment-history-rows]");
        try {
            const result = await requestJson(`${paymentApi}?op=history&paymentId=${encodeURIComponent(paymentId)}`);
            const events = Array.isArray(result.events) ? result.events : [];
            if (!rows) return;
            if (!events.length) {
                rows.innerHTML = `<tr><td class="empty-state" colspan="4">No change history recorded for this payment.</td></tr>`;
                return;
            }
            rows.innerHTML = events.map((event) => `<tr>
                <td>${formatHistoryDateTime(event.createdAt)}</td>
                <td>${badge(event.action || "Change")}</td>
                <td>${esc(event.actorEmail || "-")}</td>
                <td>${esc(historyChangeSummary(event))}</td>
            </tr>`).join("");
        } catch (error) {
            if (rows) rows.innerHTML = `<tr><td class="empty-state" colspan="4">History could not be loaded.</td></tr>`;
            if (errorBox) { errorBox.textContent = error.message; errorBox.hidden = false; }
        }
    }

    function formatHistoryDateTime(value) {
        if (!value) return "-";
        const d = new Date(String(value).replace(" ", "T"));
        if (Number.isNaN(d.getTime())) return esc(String(value));
        return d.toLocaleString(undefined, { year: "numeric", month: "short", day: "numeric", hour: "numeric", minute: "2-digit" });
    }

    function historyChangeSummary(event) {
        const before = event.before && typeof event.before === "object" ? event.before : {};
        const after = event.after && typeof event.after === "object" ? event.after : {};
        const changes = [];
        const labels = { status: "Status", amountReceived: "Amount", paymentMethod: "Method", billingMonth: "Billing month" };
        Object.keys(labels).forEach((key) => {
            const a = before[key] ?? "";
            const b = after[key] ?? "";
            if (b !== a) changes.push(`${labels[key]}: ${a || "-"} → ${b || "-"}`);
        });
        if (after.amountReceived != null) changes.push(`Amount: ${after.amountReceived}`);
        if (after.paymentMethod) changes.push(`Method: ${after.paymentMethod}`);
        if (after.status) changes.push(`Status: ${after.status}`);
        if (event.reason) changes.push(`Reason: ${event.reason}`);
        return changes.length ? changes.join(" • ") : "-";
    }

    function renderHistoryRows(events) {
        if (!Array.isArray(events) || !events.length) {
            return `<tr><td class="empty-state" colspan="7">No recorded changes yet. Payment actions such as edits, verification, reversal, and voiding will appear here.</td></tr>`;
        }
        return events.map((event) => `<tr>
            <td>${formatHistoryDateTime(event.createdAt)}</td>
            <td>${badge(event.action || "Change")}</td>
            <td><strong>${esc(event.receiptNumber || event.paymentId || "-")}</strong><span class="table-subtext">${esc(event.roomId || "")} ${esc(event.bedspaceId || "")}</span></td>
            <td><strong>${esc(event.tenantName || "-")}</strong><span class="table-subtext">Billing: ${esc(event.billingMonth || "-")}</span></td>
            <td>${esc(event.actorEmail || "-")}</td>
            <td>${esc(historyChangeSummary(event))}</td>
            <td><button class="btn tw-btn inline-flex items-center justify-center btn-light btn-sm" type="button" data-action="payment-history" data-payment-id="${esc(event.paymentId)}">View payment history</button></td>
        </tr>`).join("");
    }

    async function loadHistory() {
        if (role !== "admin" || activePage !== "history") return;
        const errorBox = content.querySelector("[data-history-error]");
        const body = content.querySelector("[data-history-rows]");
        try {
            const result = await requestJson(`${paymentApi}?op=history&limit=150`);
            const events = Array.isArray(result.events) ? result.events : [];
            if (body) body.innerHTML = renderHistoryRows(events);
            const count = content.querySelector("[data-history-count]");
            if (count) count.textContent = String(events.length);
        } catch (error) {
            if (body) body.innerHTML = `<tr><td class="empty-state" colspan="7">History could not be loaded.</td></tr>`;
            if (errorBox) { errorBox.textContent = error.message; errorBox.hidden = false; }
        }
    }

    function renderHistory(load = true) {
        if (role !== "admin") return renderOverview();
        if (load) queueMicrotask(() => loadHistory());
        const table = `<div data-history-error class="form-error" hidden></div><div class="table-wrap tw-table-wrap overflow-x-auto rounded-xl history-table-wrap"><table class="history-table"><thead><tr><th>Date &amp; time</th><th>Action</th><th>Payment</th><th>Tenant</th><th>Changed by</th><th>Details</th><th></th></tr></thead><tbody data-history-rows><tr><td colspan="7" class="empty-state">Loading change history&#8230;</td></tr></tbody></table></div>`;
        return `${pageTitle("History", "Review recorded payment changes in the admin dashboard.", '<button class="btn tw-btn inline-flex items-center justify-center btn-light" type="button" data-action="refresh-history">Refresh</button>')}<div class="grid stats-grid"><div class="stat-card stat-card--secondary"><div class="stat-top"><span class="stat-label">Recent changes</span></div><div class="stat-value" data-history-count>&#8212;</div><div class="stat-note">Latest payment audit events</div></div></div>${panel("Change history", table, "Edits, verifications, reversals, and voided payments are recorded for audit purposes.")}`;
    }

    function renderHome() { return role === "tenant" ? renderTenantHome() : renderOverview(); }

    function renderPage() {
        renderNav();
        if (!content) return;
        const pages = {
            overview: renderOverview, home: renderHome, rooms: renderRooms, tenants: renderTenants,
            payments: renderPayments, cleaning: renderCleaning, maintenance: renderMaintenance,
            announcements: renderAnnouncements, rules: renderRules, inquiries: renderInquiries,
            applications: renderApplications, feedback: renderFeedback, reports: renderReports,
            worksheet: renderWorksheet, myroom: renderMyRoom, history: renderHistory, "digital-id": renderDigitalId
        };
        activeFilter = "All";
        content.innerHTML = (pages[activePage] || (role === "admin" ? renderOverview : renderHome))();
        content.classList.toggle("reports-page", activePage === "reports");
        content.classList.remove("page-enter");
        void content.offsetWidth;
        content.classList.add("page-enter");
        if (["rooms", "overview"].includes(activePage) && role === "admin") queueMicrotask(() => loadRooms());
        queueMicrotask(() => loadNotifications());
        document.getElementById("sidebar").classList.remove("open");
    }

    function showToast(message) {
        toast.textContent = message;
        toast.classList.add("show");
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => toast.classList.remove("show"), 2800);
    }

    function openModal(title, body, wide = false) {
        modalContent.innerHTML = `<p class="eyebrow">BAMSTAY PORTAL</p><h2 id="modal-title">${esc(String(title ?? ""))}</h2><p class="modal-intro">Review the details below.</p>${body}`;
        modal.querySelector(".modal-panel").classList.toggle("wide", wide);
        modal.hidden = false;
        modal.querySelector(".modal-close").focus();
    }

    function formModal(title, fields) {
        const controls = fields.map(([label, type = "text", placeholder = ""]) => {
            if (type === "textarea") return `<label class="form-field full">${label}<textarea placeholder="${placeholder}"></textarea></label>`;
            if (type === "select") {
                let options = ["Active", "Inactive"];
                if (label === "Select tenant") options = tenants.map((tenant) => tenant.name);
                if (label === "Assign room") options = rooms.map((room) => room.name);
                if (label === "Assign bedspace") options = rooms.find((room) => room.name === "Room 2").beds.map((bed) => bed.label);
                if (label === "Payment type") options = ["Cash", "GCash", "Bank Transfer"];
                if (label === "Type") options = ["Info", "Warning", "Success"];
                if (label === "Status" && title.toLowerCase().includes("payment")) options = ["Paid", "Pending", "Overdue"];
                return `<label class="form-field">${label}<select><option value="">Select ${label.toLowerCase()}</option>${options.map((option) => `<option>${esc(option)}</option>`).join("")}</select></label>`;
            }
            if (type === "file") return `<label class="form-field">${label}<input type="file" accept="image/*"></label>`;
            const value = label === "Amount" ? ' value="1800"' : "";
            return `<label class="form-field">${label}<input type="${type}" placeholder="${placeholder}"${value}></label>`;
        }).join("");
        openModal(title, `<form data-demo-form><div class="form-grid">${controls}</div><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Save changes</button></div></form>`);
    }

    // Generic form that POSTs to a real API endpoint and reloads the page on success.
    function apiFormModal({ title, endpoint, action, fields = [], record = null, reload = "", success = "Saved." }) {
        const controls = fields.map((field) => {
            const name = field.name;
            const label = field.label || name;
            const value = record && record[name] !== undefined && record[name] !== null ? String(record[name]) : (field.value ?? "");
            const required = field.required ? " required" : "";
            if (field.type === "textarea") {
                return `<label class="form-field full">${esc(label)}<textarea name="${esc(name)}" rows="${field.rows || 4}" placeholder="${esc(field.placeholder || '')}"${required}>${esc(value)}</textarea></label>`;
            }
            if (field.type === "select") {
                const options = (field.options || []).map(([optValue, optLabel]) => `<option value="${esc(optValue)}"${String(optValue) === value ? " selected" : ""}>${esc(optLabel)}</option>`).join("");
                return `<label class="form-field">${esc(label)}<select name="${esc(name)}"${required}>${options}</select></label>`;
            }
            return `<label class="form-field">${esc(label)}<input type="${esc(field.type || 'text')}" name="${esc(name)}" value="${esc(value)}" placeholder="${esc(field.placeholder || '')}"${required}></label>`;
        }).join("");
        const hiddenId = record && record.id !== undefined ? `<input type="hidden" name="id" value="${esc(record.id)}">` : "";
        const hiddenRequestId = record && record.requestId !== undefined ? `<input type="hidden" name="requestId" value="${esc(record.requestId)}">` : "";
        openModal(title, `<form data-api-form data-endpoint="${esc(endpoint)}" data-action-name="${esc(action)}" data-reload="${esc(reload)}" data-success="${esc(success)}">${hiddenId}${hiddenRequestId}<div class="form-grid">${controls}</div><div data-form-error class="form-error" hidden></div><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Save changes</button></div></form>`);
    }

    function roomDetailModal(roomId) {
        const room = rooms.find((item) => item.id === roomId) || rooms[0];
        const beds = room.beds.map((bed) => {
            const occupied = bed.status === "occupied";
            const statusLabel = occupied ? "Occupied" : bed.status === "maintenance" ? "Maintenance" : "Available";
            return `<div class="bed-tile">${bed.image ? `<img class="bedspace-photo" src="${esc(bed.image)}" alt="${esc(bed.label)}" loading="lazy">` : ""}<strong>${esc(bed.label)}</strong><small>${esc(bed.tenantName || statusLabel)}</small>${badge(statusLabel)}<div class="room-bed-actions"><button class="btn btn-light btn-sm" type="button" data-action="edit-bedspace" data-room="${esc(room.id)}" data-bedspace="${esc(bed.id)}">Edit</button>${bed.hasTenantRecord ? "" : `<button class="btn btn-light btn-sm" type="button" data-action="delete-bedspace" data-bedspace="${esc(bed.id)}">Remove</button>`}</div></div>`;
        }).join("");
        const imageActions = `<div class="card-actions"><button class="btn btn-light btn-sm" type="button" data-action="change-room-photo" data-room="${esc(room.id)}">Change photo</button><button class="btn btn-light btn-sm" type="button" data-action="edit-room" data-room="${esc(room.id)}">Edit room details</button></div>`;
        openModal(room.name, `<img src="${esc(room.image)}" alt="${esc(room.name)}" class="room-detail-image"><div class="room-detail-actions">${imageActions}</div><p class="card-copy">${esc(room.description)}</p><div class="feature-tags">${room.features.map((feature) => `<span class="feature-tag">${esc(feature)}</span>`).join("")}</div><div class="panel-head room-bedspace-heading"><div><h2>Bedspaces</h2><p>${room.beds.length} bedspaces · ${room.counts.occupied} occupied</p></div><button class="btn btn-light btn-sm" type="button" data-action="add-bedspace" data-room="${esc(room.id)}">＋ Add bedspace</button></div><div class="room-layout">${beds || '<div class="empty-state">No bedspaces added yet. Add a bedspace to make this room available for tenant assignment.</div>'}</div>`, true);
    }

    function roomFormModal(roomId = "") {
        const room = roomId ? rooms.find((item) => item.id === roomId) : null;
        if (roomId && !room) {
            showToast("That room could not be found.");
            return;
        }
        openModal(room ? "Edit room details" : "Add room", `
            <form data-room-form data-room-id="${esc(room?.id || "")}">
                <div class="form-grid">
                    <label class="form-field">Room number<input name="roomNumber" maxlength="60" value="${esc(room?.room_number || "")}" placeholder="e.g. Room 6" required></label>
                    <label class="form-field">Room name<input name="name" maxlength="100" value="${esc(room?.name || "")}" placeholder="e.g. Garden Room" required></label>
                    <label class="form-field full">Description<textarea name="description" maxlength="2000" placeholder="Describe the room">${esc(room?.description || "")}</textarea></label>
                    <label class="form-field full">Features <small>Separate features with commas</small><input name="features" maxlength="1200" value="${esc((room?.features || []).join(", "))}" placeholder="Ceiling Fan, Study Table"></label>
                    <label class="form-field">Monthly rent (₱)<input name="monthlyRate" type="number" min="0.01" step="0.01" value="${esc(room?.monthlyRate || "1800.00")}" required><small>Used as the default for new tenant assignments; current tenants’ rent is unchanged.</small></label>
                    <label class="form-field">Status<select name="status" required><option value="active" ${!room || room.status === "active" ? "selected" : ""}>Active</option><option value="inactive" ${room?.status === "inactive" ? "selected" : ""}>Inactive</option></select></label>
                    <div class="form-field full catalog-photo-field"><span>Room photo <small>(optional)</small></span><div class="room-photo-preview"><img src="${esc(room?.image || "")}" alt="${esc(room?.name || "New room")} photo preview" data-catalog-photo-preview ${room?.image ? "" : "hidden"}><span data-photo-placeholder ${room?.image ? "hidden" : ""}>Choose a room photo to preview</span></div><label class="room-photo-picker"><input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-catalog-photo-file><small>JPG, PNG, or WebP · maximum 5 MB</small></label></div>
                </div>
                <div data-form-error class="form-error" hidden></div>
                <div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">${room ? "Save room" : "Add room"}</button></div>
            </form>`, true);
    }

    function bedspaceFormModal(roomId, bedspaceId = "") {
        const room = rooms.find((item) => item.id === roomId);
        const bed = room?.beds.find((item) => item.id === bedspaceId);
        if (!room || (bedspaceId && !bed)) {
            showToast("That room or bedspace could not be found.");
            return;
        }
        const occupied = bed?.status === "occupied";
        openModal(bed ? "Edit bedspace" : "Add bedspace", `
            <form data-bedspace-form data-room-id="${esc(room.id)}" data-bedspace-id="${esc(bed?.id || "")}">
                <p class="card-copy">${esc(room.room_number)} · ${esc(room.name)}</p>
                <div class="form-grid">
                    <label class="form-field">Bedspace label<input name="label" maxlength="60" value="${esc(bed?.label || "")}" placeholder="e.g. Bed I" required></label>
                    <label class="form-field">Status<select name="status" ${occupied ? "disabled" : ""} required><option value="available" ${!bed || bed.status === "available" || occupied ? "selected" : ""}>Available</option><option value="maintenance" ${bed?.status === "maintenance" ? "selected" : ""}>Maintenance</option></select>${occupied ? '<small>Occupied status is managed by the tenant assignment.</small>' : ""}</label>
                    <div class="form-field full catalog-photo-field"><span>Bedspace photo <small>(optional)</small></span><div class="room-photo-preview bedspace-photo-preview"><img src="${esc(bed?.image || room.image)}" alt="${esc(bed?.label || "New bedspace")} photo preview" data-catalog-photo-preview><span data-photo-placeholder hidden>Choose a bedspace photo to preview</span></div><label class="room-photo-picker"><input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-catalog-photo-file><small>JPG, PNG, or WebP · maximum 5 MB. Without a photo, the room photo is used.</small></label></div>
                </div>
                <div data-form-error class="form-error" hidden></div>
                <div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">${bed ? "Save bedspace" : "Add bedspace"}</button></div>
            </form>`);
    }

    function applyRoomList(result) {
        rooms = result.rooms;
        if (activePage === "rooms") content.innerHTML = renderRooms();
    }

    async function saveRoomForm(form) {
        const isNewRoom = !form.dataset.roomId;
        const result = await requestJson(roomsApi, {
            method: "POST",
            body: JSON.stringify({
                action: "save-room",
                id: form.dataset.roomId,
                roomNumber: form.elements.roomNumber.value.trim(),
                name: form.elements.name.value.trim(),
                description: form.elements.description.value.trim(),
                features: form.elements.features.value.split(",").map((feature) => feature.trim()).filter(Boolean),
                monthlyRate: form.elements.monthlyRate.value,
                status: form.elements.status.value
            })
        });
        form.dataset.roomId = result.savedRoomId;
        applyRoomList(result);
        const file = form.elements.photo.files[0];
        if (file) {
            try {
                const uploaded = await uploadCatalogPhoto(file, "room", result.savedRoomId);
                const room = rooms.find((item) => item.id === result.savedRoomId);
                if (room) room.image = uploaded.image;
            } catch (error) {
                throw new Error(`Room details were saved, but the photo could not be uploaded: ${error.message}`);
            }
        }
        modal.hidden = true;
        if (activePage === "rooms") content.innerHTML = renderRooms();
        showToast(isNewRoom ? "Room added." : "Room details saved.");
    }

    async function saveBedspaceForm(form) {
        const result = await requestJson(roomsApi, {
            method: "POST",
            body: JSON.stringify({
                action: "save-bedspace",
                id: form.dataset.bedspaceId,
                roomId: form.dataset.roomId,
                label: form.elements.label.value.trim(),
                status: form.elements.status.value
            })
        });
        const isNewBedspace = !form.dataset.bedspaceId;
        form.dataset.bedspaceId = result.savedBedspaceId;
        applyRoomList(result);
        const file = form.elements.photo.files[0];
        if (file) {
            try {
                const uploaded = await uploadCatalogPhoto(file, "bedspace", result.savedBedspaceId);
                const room = rooms.find((item) => item.id === form.dataset.roomId);
                const bed = room?.beds.find((item) => item.id === result.savedBedspaceId);
                if (bed) bed.image = uploaded.image;
            } catch (error) {
                throw new Error(`Bedspace details were saved, but the photo could not be uploaded: ${error.message}`);
            }
        }
        modal.hidden = true;
        roomDetailModal(form.dataset.roomId);
        showToast(isNewBedspace ? "Bedspace added." : "Bedspace updated.");
    }

    async function toggleRoom(roomId, status) {
        try {
            const result = await requestJson(roomsApi, {
                method: "POST",
                body: JSON.stringify({ action: "toggle-room", roomId, status })
            });
            applyRoomList(result);
            showToast(status === "active" ? "Room activated." : "Room deactivated.");
        } catch (error) {
            showToast(error.message);
        }
    }

    async function deleteBedspace(bedspaceId) {
        const roomId = rooms.find((room) => room.beds.some((bed) => bed.id === bedspaceId))?.id;
        if (!roomId || !window.confirm("Remove this bedspace? This cannot be undone.")) return;
        try {
            const result = await requestJson(roomsApi, {
                method: "POST",
                body: JSON.stringify({ action: "delete-bedspace", bedspaceId })
            });
            applyRoomList(result);
            roomDetailModal(roomId);
            showToast("Bedspace removed.");
        } catch (error) {
            showToast(error.message);
        }
    }

    function roomPhotoModal(roomId) {
        const room = rooms.find((item) => item.id === roomId);
        if (!room) {
            showToast("That room could not be found.");
            return;
        }
        openModal("Edit room photo", `<form data-room-photo-form data-room-id="${esc(room.id)}"><div class="room-photo-preview"><img src="${esc(room.image)}" alt="${esc(room.name)} photo preview" data-room-photo-preview><span>Current room photo</span></div><label class="form-field room-photo-picker">Upload photo<input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-room-photo-file required><small>JPG, PNG, or WebP · at least 300 × 200 pixels · maximum 5 MB</small></label><div data-form-error class="form-error" hidden></div><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary" disabled>Save room photo</button></div></form>`);
    }

    async function uploadCatalogPhoto(file, targetType, targetId) {
        if (!file) throw new Error("Choose a photo to upload.");
        if (file.size > 5 * 1024 * 1024) throw new Error("Choose an image under 5 MB.");
        const payload = new FormData();
        payload.append("targetType", targetType);
        payload.append(targetType === "room" ? "roomId" : "bedspaceId", targetId);
        payload.append("photo", file);
        const response = await fetch(roomPhotoApi, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-Token": csrfToken },
            body: payload,
            credentials: "same-origin",
            cache: "no-store"
        });
        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error("The server returned an unreadable response. Please try again.");
        }
        if (!response.ok) throw new Error(result.error || "The photo could not be uploaded.");
        return result;
    }

    async function uploadRoomPhoto(form) {
        const result = await uploadCatalogPhoto(form.elements.photo.files[0], "room", form.dataset.roomId);
        const room = rooms.find((item) => item.id === result.targetId);
        if (!room) throw new Error("The photo uploaded, but the room could not be refreshed. Reload the page to see it.");
        room.image = result.image;
        modal.hidden = true;
        renderPage();
        showToast("Room photo updated.");
    }

    function detailModal(action, roomId) {
        if (action === "room-detail") return roomDetailModal(roomId);
        const templates = {
            "tenant-detail": ["Tenant details", `<p class="card-copy">Payment history is available in the secured Payments section.</p>`],
            "cleaning-detail": ["Cleaning task details", "<div class='empty-state'>No cleaning task details available.</div>"],
            "application-detail": ["Application · Applicant", "<div class='grid columns-even'><div class='detail-list'><div class='detail-item'><small>Full name</small><strong>Applicant</strong></div><div class='detail-item'><small>Email</small><strong></strong></div><div class='detail-item'><small>Contact</small><strong>0917 221 0931</strong></div><div class='detail-item'><small>Room preference</small><strong>Room 2</strong></div><div class='detail-item'><small>Move-in date</small><strong>November 01, 2026</strong></div><div class='detail-item'><small>Emergency contact</small><strong>Rosa Flores · 0920 100 0400</strong></div><div class='detail-item'><small>Submitted date</small><strong>October 27, 2026</strong></div><div class='detail-item'><small>About</small><strong>Student looking for a safe, quiet place near campus.</strong></div></div><div><div class='upload-box' style='height:140px' data-action='id-preview'>▧<span><strong>Government ID</strong>Valid ID · Click to enlarge</span></div><p class='card-meta' style='margin:5px 0'>ID type: Government-issued photo ID</p><div class='upload-box' style='height:120px;margin-top:10px' data-action='id-preview'>▧<span><strong>Live capture</strong>Face verification photo</span></div><div class='face-result' style='margin-top:10px'>✓ Match passed <strong>87% similarity</strong></div></div></div><div class='modal-actions'><button class='btn btn-danger' type='button' data-action='reject-application'>Reject</button><button class='btn btn-light' type='button' data-action='approve-application'>Approve</button><button class='btn btn-primary' type='button' data-action='activate-account'>Activate account</button></div>"],
            "inquiry-detail": ["Inquiry · Applicant", "<div class='detail-list'><div class='detail-item'><small>Visitor name</small><strong>Applicant</strong></div><div class='detail-item'><small>Contact number</small><strong>0917 123 4400</strong></div><div class='detail-item'><small>Submitted</small><strong>October 27, 2026</strong></div><div class='detail-item'><small>Room interest</small><strong>Room 2 · Bed B</strong></div></div><p class='card-copy'>Hi! I would like to know if this bed is available for November.</p><label class='form-field'>Reply<textarea placeholder='Write a response...'></textarea></label><div class='modal-actions'><button class='btn btn-primary' type='button' data-action='reply-inquiry'>Send reply</button></div>"]
        };
        const data = templates[action];
        if (data) openModal(data[0], data[1], action === "application-detail");
    }

    function onAction(action, actionElement) {
        if (action === "apply-report") return loadReports();
        if (action === "export-report") return exportReport();
        if (action === "send-outstanding-invoices") {
            if (!window.confirm("Email overdue and outstanding invoices to all affected tenants?")) return;
            apiPost(paymentApi, { action: "send-outstanding-invoices" })
                .then((result) => showToast(`Invoices sent to ${result.sent} tenant${result.sent === 1 ? "" : "s"}${result.failed ? `, ${result.failed} failed` : ""}.`))
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "export-overview") return exportOverview();
        if (action === "share-overview") return shareOverview();
        if (action === "reply-inquiry") return openInquiryReply(actionElement?.dataset.id, actionElement?.dataset.email);
        if (action === "add-room") return roomFormModal();
        if (action === "edit-room") return roomFormModal(actionElement.dataset.room);
        if (action === "toggle-room") return toggleRoom(actionElement.dataset.room, actionElement.dataset.status);
        if (action === "add-bedspace") return bedspaceFormModal(actionElement.dataset.room);
        if (action === "edit-bedspace") return bedspaceFormModal(actionElement.dataset.room, actionElement.dataset.bedspace);
        if (action === "delete-bedspace") return deleteBedspace(actionElement.dataset.bedspace);
        if (action === "add-payment") return openPaymentModal();
        if (action === "tenant-add-payment") return openTenantPaymentModal();
        if (action === "accept-submission") {
            if (window.confirm("Confirm that you verified this payment with the tenant or GCash transaction. This will post it as a confirmed payment and create a receipt.")) {
                return reviewTenantPayment(actionElement.dataset.submissionId, "accept");
            }
            return;
        }
        if (action === "decline-submission") {
            const submissionId = actionElement.dataset.submissionId;
            return openModal("Decline payment request", `<form data-review-submission-form data-submission-id="${esc(submissionId)}" data-decision="decline"><p class="card-copy">Declining leaves the rent balance unchanged. Add a short note so the tenant understands what to do next.</p><label class="form-field">Note for tenant<textarea name="reviewNote" maxlength="500" placeholder="For example: Reference number could not be verified." required></textarea></label><div data-form-error class="form-error" hidden></div><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-danger">Decline request</button></div></form>`);
        }
        if (action === "add-tenant") return openTenantModal();
        if (action === "review-application") return openApplicationReview(actionElement.dataset.requestId);
        if (action === "verify-application-deposit") {
            const requestId = actionElement.dataset.requestId;
            apiPost(registrationRequestsApi, { action: "verify_deposit", requestId: Number(requestId) })
                .then((result) => {
                    modal.hidden = true;
                    showToast(result.message || "Deposit verified. You can now create the tenant account.");
                    if (activePage === "applications") loadApplications();
                })
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "receipt") return showReceipt(actionElement.dataset.paymentId);
        if (action === "refresh-history") return loadHistory();
        if (action === "payment-history") return openPaymentHistoryModal(actionElement.dataset.paymentId);
        if (action === "verify-payment") {
            if (window.confirm("Verify that this payment has been received?")) return changePaymentStatus("confirm", actionElement.dataset.paymentId);
            return;
        }
        if (action === "void-payment") {
            if (window.confirm("Void this pending payment? This action will be recorded in the audit history.")) return changePaymentStatus("void", actionElement.dataset.paymentId);
            return;
        }
        if (action === "reverse-payment") {
            const paymentId = actionElement.dataset.paymentId;
            return openModal("Reverse confirmed payment", `<form data-reverse-payment-form data-payment-id="${esc(paymentId)}"><p class="card-copy">Confirmed payment values cannot be edited. Reversing preserves the original transaction and records a correction reason.</p><label class="form-field">Reason for reversal<textarea name="reason" minlength="5" maxlength="500" required></textarea></label><div data-form-error class="form-error" hidden></div><div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-danger">Reverse payment</button></div></form>`);
        }
        if (action === "edit-payment") return openPendingPaymentEdit(actionElement.dataset.paymentId);
        const activeOptions = [["true", "Active"], ["false", "Inactive"]];
        const apiForms = {
            "add-announcement": {
                title: "New announcement", endpoint: propertyFeaturesApi, action: "save-announcement", reload: "announcements", success: "Announcement saved.",
                fields: [
                    { name: "title", label: "Title", type: "text", placeholder: "Announcement title", required: true },
                    { name: "body", label: "Content", type: "textarea", placeholder: "Write your announcement", required: true },
                    { name: "type", label: "Type", type: "select", options: [["info", "Info"], ["warning", "Warning"], ["success", "Success"]], value: "info" },
                    { name: "active", label: "Status", type: "select", options: activeOptions, value: "true" }
                ]
            },
            "edit-announcement": {
                title: "Edit announcement", endpoint: propertyFeaturesApi, action: "save-announcement", reload: "announcements", success: "Announcement saved.",
                fields: [
                    { name: "title", label: "Title", type: "text", required: true },
                    { name: "body", label: "Content", type: "textarea", required: true },
                    { name: "type", label: "Type", type: "select", options: [["info", "Info"], ["warning", "Warning"], ["success", "Success"]] },
                    { name: "active", label: "Status", type: "select", options: activeOptions }
                ]
            },
            "add-rule": {
                title: "Add house rule", endpoint: propertyFeaturesApi, action: "save-rule", reload: "rules", success: "House rule saved.",
                fields: [
                    { name: "title", label: "Rule title", type: "text", placeholder: "Rule title", required: true },
                    { name: "body", label: "Description", type: "textarea", placeholder: "Describe the rule", required: true },
                    { name: "active", label: "Status", type: "select", options: activeOptions, value: "true" }
                ]
            },
            "edit-rule": {
                title: "Edit house rule", endpoint: propertyFeaturesApi, action: "save-rule", reload: "rules", success: "House rule saved.",
                fields: [
                    { name: "title", label: "Rule title", type: "text", required: true },
                    { name: "body", label: "Description", type: "textarea", required: true },
                    { name: "active", label: "Status", type: "select", options: activeOptions }
                ]
            },
            "assign-cleaning": {
                title: "Assign cleaning task", endpoint: propertyFeaturesApi, action: "add-cleaning-task", reload: "cleaning", success: "Cleaning task assigned.",
                fields: [
                    { name: "roomId", label: "Room", type: "select", options: rooms.map((room) => [room.id, room.name]), required: true },
                    { name: "title", label: "Task name", type: "text", placeholder: "Kitchen, CR 1 & CR 2, Living Area", required: true },
                    { name: "notes", label: "Notes", type: "textarea" },
                    { name: "dueDate", label: "Due date", type: "date" }
                ]
            },
            "report-issue": {
                title: "Report a maintenance issue", endpoint: propertyFeaturesApi, action: "create-maintenance", reload: "maintenance", success: "Maintenance request submitted.",
                fields: [
                    { name: "title", label: "Issue title", type: "text", placeholder: "Brief issue title", required: true },
                    { name: "description", label: "Description", type: "textarea", placeholder: "Describe the issue", required: true }
                ]
            },
            "update-maintenance": {
                title: "Update maintenance request", endpoint: propertyFeaturesApi, action: "update-maintenance", reload: "maintenance", success: "Maintenance request updated.",
                fields: [
                    { name: "status", label: "Status", type: "select", options: [["pending","Pending"],["in_progress","In Progress"],["resolved","Resolved"]] },
                    { name: "assignedStaff", label: "Assigned staff", type: "text", placeholder: "Staff name" },
                    { name: "resolution", label: "Resolution", type: "textarea", placeholder: "Describe how it was resolved" }
                ]
            },
            "decline-application": {
                title: "Decline application", endpoint: registrationRequestsApi, action: "decline", reload: "applications", success: "Application declined.",
                fields: [
                    { name: "refundAmount", label: "Refund amount (₱)", type: "text", value: "0.00", placeholder: "0.00" },
                    { name: "refundReference", label: "Refund reference", type: "text", placeholder: "Required only when a refund amount is entered" }
                ]
            }
        };
        if (action === "edit-room" || action === "change-room-photo") return roomPhotoModal(actionElement.dataset.room);
        if (apiForms[action]) {
            const cfg = apiForms[action];
            const ds = actionElement?.dataset || {};
            const record = {};
            if (ds.id) record.id = ds.id;
            if (ds.assigned !== undefined) record.assignedStaff = ds.assigned;
            ["title", "body", "type", "active", "status", "assignedStaff", "resolution", "requestId"].forEach((key) => {
                if (ds[key] === undefined) return;
                record[key] = key === "active" ? (ds[key] === "1" || ds[key] === "true" ? "true" : "false") : ds[key];
            });
            return apiFormModal({ ...cfg, record: Object.keys(record).length ? record : null });
        }
        const demoForms = {
            "edit-tenant": ["Edit tenant", [["Full name", "text", "Full name"], ["Contact number", "tel", "09xx xxx xxxx"], ["Emergency contact", "text", "Emergency contact"], ["Login email", "email", ""], ["Assign room", "select"], ["Assign bedspace", "select"], ["Move-in date", "date"], ["Status", "select"]]],
            "reply-inquiry": ["Reply to inquiry", [["Response", "textarea", "Write your response"]]]
        };
        if (demoForms[action]) return formModal(...demoForms[action]);
        if (["room-detail", "tenant-detail", "cleaning-detail", "application-detail", "inquiry-detail"].includes(action)) return detailModal(action, actionElement.dataset.room);
        if (action === "activate-account") {
            openModal("Tenant account created", "<div class='policy-banner'>Deliver temporary credentials securely and ask the tenant to change the password after their first sign-in.</div><div class='detail-list'><div class='detail-item'><small>Email address</small><strong></strong></div><div class='detail-item'><small>Temporary password</small><strong>Hannah-2026-Temp!</strong></div></div><div class='modal-actions'><button class='btn btn-primary' type='button' data-close>Done</button></div>");
            return;
        }
        if (action === "application-guide") return openModal("Application review", "<p class='card-copy'>Review the applicant details and uploaded ID. Check the live capture and face match result. Approve or reject pending applications. Activate an account only after successful verification.</p>");
        if (action === "submit-cleaning") {
            const id = actionElement?.dataset.id;
            const title = actionElement?.dataset.title || "Cleaning task";
            if (!id) return showToast("Choose a valid cleaning task.");
            openModal(`Submit · ${title}`, `<form data-cleaning-submit-form data-id="${esc(id)}">
                <p class="card-copy">Upload a photo of the completed work so the property team can verify this task. JPG, PNG, or WebP up to 5 MB.</p>
                <label class="form-field full">Proof photo<input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-cleaning-photo required></label>
                <label class="form-field full">Note (optional)<textarea name="notes" maxlength="500" rows="3" placeholder="For example: Kitchen area cleaned and wiped down."></textarea></label>
                <div data-form-error class="form-error" hidden></div>
                <div class="modal-actions"><button type="button" class="btn btn-light" data-close>Cancel</button><button type="submit" class="btn btn-primary">Submit proof</button></div>
            </form>`);
            return;
        }
        if (action === "verify-cleaning") {
            const id = actionElement?.dataset.id;
            if (!id) return showToast("Choose a valid cleaning task.");
            const label = window.confirm("Mark this cleaning task as completed and verified?") ? "completed" : null;
            if (!label) return;
            const ds = actionElement.dataset;
            apiPost(propertyFeaturesApi, { action: "update-cleaning-task", id: Number(id), status: "completed", title: ds.title || "Cleaning task", notes: ds.notes || "", dueDate: ds.due || "" })
                .then(() => { showToast("Cleaning task verified."); loadCleaning(); })
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "submit-proof") return showToast("Proof submission is not connected yet.");
        if (action === "toggle-tenant-status") {
            const id = actionElement?.dataset.id;
            const next = actionElement?.dataset.next;
            if (!id || !next) return;
            apiPost(tenantApi, { action: next === "active" ? "activate" : "deactivate", tenantId: Number(id) })
                .then(() => { showToast(next === "active" ? "Tenant activated." : "Tenant deactivated."); loadTenants(); })
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "send-tenant-reset-code") {
            const id = actionElement?.dataset.id;
            const name = actionElement?.dataset.name || "this tenant";
            if (!id || !window.confirm(`Email a password reset code to ${name}? The code lets them choose their own password even if they are still on temporary credentials.`)) return;
            apiPost(tenantApi, { action: "send-reset-code", tenantId: Number(id) })
                .then(() => showToast("Password reset code emailed to tenant."))
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "delete-tenant") {
            const id = actionElement?.dataset.id;
            const name = actionElement?.dataset.name || "";
            if (!id) return;
            openModal("Delete tenant", `<div class="policy-banner">This permanently removes ${esc(name)} and their room, payment, and maintenance history. This cannot be undone. If you only want to stop access, deactivate the account instead.</div>
                <label class="form-field">Type the tenant's full name to confirm<input data-delete-tenant-confirm placeholder="${esc(name)}" autocomplete="off"></label>
                <div class="modal-actions"><button class="btn btn-light" type="button" data-action="toggle-tenant-status" data-id="${esc(id)}" data-next="inactive">Deactivate instead</button><button class="btn btn-danger" type="button" data-action="confirm-delete-tenant" data-id="${esc(id)}" data-name="${esc(name)}">Delete permanently</button></div>`);
            return;
        }
        if (action === "confirm-delete-tenant") {
            const id = actionElement?.dataset.id;
            const expected = actionElement?.dataset.name || "";
            const typed = modalContent.querySelector("[data-delete-tenant-confirm]")?.value.trim() || "";
            if (!id) return;
            if (typed !== expected) return showToast("The name does not match. Deletion cancelled.");
            apiPost(tenantApi, { action: "delete", tenantId: Number(id) })
                .then(() => { modal.hidden = true; showToast("Tenant deleted."); loadTenants(); })
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "approve-application") return showToast("Application approval is not connected yet.");
        if (action === "reject-application") return showToast("Application rejection is not connected yet.");
        if (action === "submit-feedback") {
            if (!selectedStars) return showToast("Choose a star rating first.");
            const comment = (content.querySelector("[data-feedback-comment]") || modalContent.querySelector("textarea"))?.value.trim() || "";
            apiPost(propertyFeaturesApi, { action: "submit-feedback", rating: selectedStars, comment })
                .then(() => {
                    const field = content.querySelector("[data-feedback-comment]");
                    if (field) field.value = "";
                    selectedStars = 0;
                    content.querySelectorAll("[data-star]").forEach((star) => star.classList.toggle("selected", false));
                    const label = document.getElementById("rating-label");
                    if (label) label.textContent = "Choose a rating";
                    showToast("Thank you for your feedback.");
                    loadFeedback();
                })
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "print") return window.print();
        if (action === "change-profile-photo") {
            closeAccountMenu();
            return openProfilePhotoModal();
        }
        if (action === "remove-profile-photo") {
            (async () => {
                try {
                    await postProfilePhoto("remove");
                    profilePhotoVersion = Date.now();
                    syncProfileAvatar("");
                    showToast("Profile photo removed.");
                } catch (error) { showToast(error.message); }
            })();
            return;
        }
        if (action === "delete-inquiry") {
            const id = actionElement?.dataset.id;
            if (!id || !window.confirm("Delete this inquiry? This cannot be undone.")) return;
            apiPost(registrationRequestsApi, { action: "delete", requestId: Number(id) })
                .then(() => { showToast("Inquiry deleted."); loadInquiries(); })
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "download-worksheet") return downloadWorksheet();
        if (action === "open-notifications") return openNotifications();
        if (action === "notification-page") {
            modal.hidden = true;
            activePage = actionElement?.dataset.page || "home";
            activeFilter = "All";
            renderPage();
            return;
        }
        if (action === "flip-digital-id") {
            if (!reflectiveCard) return showToast("Your Digital ID is still loading.");
            const cardRoot = content.querySelector("[data-reflective-card]");
            const flipped = !cardRoot?.classList.contains("is-flipped");
            reflectiveCard.flip(flipped);
            if (actionElement) actionElement.textContent = flipped ? "View front" : "View back";
            return;
        }
        if (action === "print-digital-id") {
            const tenant = digitalIdTenant || {};
            const printWindow = window.open("", "_blank");
            if (!printWindow) return showToast("Allow pop-ups to print your card.");
            const name = esc(String(tenant.fullName || "Resident"));
            const id = esc(String(tenant.userNumber || "—"));
            const room = esc(`${tenant.roomName || ""} · ${tenant.bedspaceLabel || ""}`);
            printWindow.document.write(`<!doctype html><html lang="en"><head><meta charset="utf-8"><title>BAMStay Digital ID</title>
                <style>
                    body{margin:0;padding:32px;font-family:Poppins,Arial,sans-serif;color:#2b1f25;background:#fff}
                    .sheet{max-width:520px;margin:auto;border:1px solid #d9c5cc;border-radius:16px;padding:28px;text-align:center}
                    .brand{font:600 22px Georgia,serif;color:#762a42;letter-spacing:.08em}
                    .sub{font-size:10px;letter-spacing:.18em;text-transform:uppercase;color:#8b7e83;margin-top:4px}
                    h1{font:600 26px Georgia,serif;margin:22px 0 4px}
                    p{color:#6f6368;font-size:12px;margin:0 0 20px}
                    img.qr{width:260px;height:260px;display:block;margin:0 auto 22px}
                    .row{display:flex;justify-content:space-between;gap:16px;border-top:1px solid #ead9df;padding:9px 0;font-size:12px}
                    .row span:first-child{color:#8b7e83;letter-spacing:.06em;text-transform:uppercase;font-size:10px}
                    @media print{body{padding:0}.sheet{border:0}}
                </style></head><body>
                <div class="sheet"><div class="brand">BAMStay</div><div class="sub">Ladies' Dormitory · Digital ID</div>
                <h1>${name}</h1><p>${room}</p>
                <img class="qr" src="${esc(digitalIdImageUrl)}" alt="Sign-in QR">
                <div class="row"><span>Tenant ID</span><strong>${id}</strong></div>
                <div class="row"><span>Emergency contact</span><strong>${esc(String(tenant.emergencyContact || "—"))}</strong></div>
                </div></body></html>`);
            printWindow.document.close();
            printWindow.addEventListener("load", () => {
                try { printWindow.focus(); printWindow.print(); } catch {}
            });
            return;
        }
        if (action === "remove-digital-id-photo") {
            (async () => {
                try {
                    await postDigitalIdPhoto("remove");
                    digitalIdHasPhoto = false;
                    digitalIdPhotoVersion = Date.now();
                    showToast("Digital ID photo removed.");
                    syncDigitalIdPhotoControls();
                    loadDigitalIdPhoto();
                    loadDigitalId();
                } catch (error) { showToast(error.message); }
            })();
            return;
        }
        if (action === "show-qr") {
            openModal("Your sign-in QR", `<div class="qr-showcase"><img src="${esc(digitalIdImageUrl)}" alt="Your BAMStay sign-in QR code"></div><p class="card-copy">Scan this QR to sign in. Keep it private and never share it.</p><div class="modal-actions"><a class="btn btn-light" href="${esc(digitalIdImageUrl)}&download=1" download="bamstay-tenant-qr.svg">Download QR</a><button class="btn btn-primary" type="button" data-close>Done</button></div>`, true);
            return;
        }
        if (action === "photo-detail" || action === "id-preview") {
            const src = actionElement?.dataset.src;
            if (src) return openModal("Verification photo", `<div class="verification-photo-large"><img src="${esc(src)}" alt="Verification photo"></div><div class="modal-actions"><button class="btn btn-light" type="button" data-close>Close</button></div>`);
            return openModal(action === "photo-detail" ? "Cleaning proof photo" : "Photo details", "<div class='upload-box' style='min-height:220px'><span class='proof-icon'>▧</span><span><strong>Photo unavailable</strong>No uploaded photo is attached to this record.</span></div>");
        }
        if (action === "assign-bed") return showToast("Bed assignment updates are not connected yet.");
        const toggleDelete = {
            "toggle-announcement": "toggle-announcement",
            "delete-announcement": "delete-announcement",
            "toggle-rule": "toggle-rule",
            "delete-rule": "delete-rule"
        };
        if (toggleDelete[action]) {
            const id = actionElement?.dataset.id;
            if (!id) return showToast("Choose a valid record.");
            const label = action.startsWith("delete") ? "delete" : "update";
            if (!window.confirm(`Are you sure you want to ${label} this record?`)) return;
            apiPost(propertyFeaturesApi, { action: toggleDelete[action], id })
                .then(() => {
                    showToast(action.startsWith("delete") ? "Record deleted." : "Record updated.");
                    if (action.includes("rule")) loadRules(); else loadAnnouncements();
                })
                .catch((error) => showToast(error.message));
            return;
        }
        if (action === "maintenance-detail") return openModal("Maintenance request", "<p class='card-copy'>This request is assigned to the property team. Status and resolution details can be edited in the maintenance card.</p>");
        showToast("This action is not connected yet.");
    }

    document.addEventListener("click", (event) => {
        const interactive = event.target.closest(".btn, .side-link, .icon-button, .icon-action, .filter-button, .theme-toggle, .star-button");
        if (interactive && !interactive.disabled) {
            const bounds = interactive.getBoundingClientRect();
            interactive.style.setProperty("--click-x", `${event.clientX ? event.clientX - bounds.left : bounds.width / 2}px`);
            interactive.style.setProperty("--click-y", `${event.clientY ? event.clientY - bounds.top : bounds.height / 2}px`);
            interactive.classList.remove("click-ripple");
            void interactive.offsetWidth;
            interactive.classList.add("click-ripple");
            window.setTimeout(() => interactive.classList.remove("click-ripple"), 460);
        }
        const action = event.target.closest("[data-action]");
        if (action) return onAction(action.dataset.action, action);
        const pageButton = event.target.closest("[data-page]");
        if (pageButton) {
            event.preventDefault();
            activePage = pageButton.dataset.page;
            activeFilter = "All";
            renderPage();
            return;
        }
        const paymentStatus = event.target.closest("[data-payment-status]");
        if (paymentStatus) {
            activeFilter = paymentStatus.dataset.paymentStatus;
            content.querySelectorAll("[data-payment-status]").forEach((button) => button.classList.toggle("active", button === paymentStatus));
            loadPayments();
            return;
        }
        const filterButton = event.target.closest("[data-filter]");
        if (filterButton) {
            activeFilter = filterButton.dataset.filter;
            content.querySelectorAll("[data-filter]").forEach((button) => button.classList.toggle("active", button === filterButton));
            if (activePage === "rooms") {
                content.querySelectorAll("[data-room-card]").forEach((card) => {
                    card.hidden = activeFilter !== "All" && card.dataset.roomStatus !== activeFilter.toLowerCase();
                });
                return;
            }
            const filter = activeFilter.toLowerCase();
            content.querySelectorAll("tbody tr, .room-card, .inquiry-card, .announcement-card, .maintenance-card").forEach((item) => {
                item.hidden = filter !== "all" && !item.textContent.toLowerCase().includes(filter);
            });
            return;
        }
        const star = event.target.closest("[data-star]");
        if (star) {
            selectedStars = Number(star.dataset.star);
            content.querySelectorAll("[data-star]").forEach((button) => button.classList.toggle("selected", Number(button.dataset.star) <= selectedStars));
            const labels = ["", "Poor", "Fair", "Good", "Very Good", "Excellent"];
            document.getElementById("rating-label").textContent = labels[selectedStars];
            return;
        }
        if (event.target.closest("[data-close]") || event.target.classList.contains("modal-close") || event.target === modal) modal.hidden = true;
    });

    document.addEventListener("input", (event) => {
        if (event.target.matches("[data-payment-search]")) {
            window.clearTimeout(paymentFilterTimer);
            paymentFilterTimer = window.setTimeout(() => loadPayments(), 250);
            return;
        }
        if (event.target.matches("[data-tenant-search]")) {
            const term = event.target.value.toLowerCase().trim();
            content.querySelectorAll("[data-tenant-row]").forEach((row) => { row.hidden = !row.dataset.search.includes(term); });
            return;
        }
        if (!event.target.matches("[data-search-input]")) return;
        const term = event.target.value.toLowerCase().trim();
        content.querySelectorAll("[data-search]").forEach((item) => { item.hidden = !item.dataset.search.includes(term); });
        content.querySelectorAll("tbody tr").forEach((item) => { item.hidden = !item.textContent.toLowerCase().includes(term); });
    });
    document.addEventListener("change", (event) => {
        if (event.target.matches("[data-profile-photo-file]")) {
            const file = event.target.files[0];
            if (!file) return;
            const errorBox = modalContent.querySelector("[data-profile-photo-error]");
            if (errorBox) errorBox.hidden = true;
            (async () => {
                try {
                    await postProfilePhoto("upload", file);
                    profilePhotoVersion = Date.now();
                    syncProfileAvatar(profilePhotoUrl());
                    showToast("Profile photo updated.");
                } catch (error) {
                    if (errorBox) { errorBox.textContent = error.message; errorBox.hidden = false; }
                    else showToast(error.message);
                } finally {
                    event.target.value = "";
                }
            })();
            return;
        }
        if (event.target.matches("[data-digital-id-photo-file]")) {
            const file = event.target.files[0];
            if (!file) return;
            const picker = event.target.closest(".digital-id-photo-picker");
            if (picker) picker.classList.add("is-loading");
            (async () => {
                try {
                    await postDigitalIdPhoto("upload", file);
                    digitalIdHasPhoto = true;
                    digitalIdPhotoVersion = Date.now();
                    showToast("Digital ID photo updated.");
                    syncDigitalIdPhotoControls();
                    loadDigitalIdPhoto();
                    loadDigitalId();
                } catch (error) { showToast(error.message); }
                finally {
                    if (picker) picker.classList.remove("is-loading");
                    event.target.value = "";
                }
            })();
            return;
        }
        if (event.target.matches("[data-payment-month], [data-payment-method]")) {
            loadPayments();
            return;
        }
        if (event.target.matches("[data-room-photo-file], [data-catalog-photo-file]")) {
            const form = event.target.form;
            const file = event.target.files[0];
            const submit = form.querySelector('[type="submit"]');
            const preview = form.querySelector("[data-room-photo-preview], [data-catalog-photo-preview]");
            const placeholder = form.querySelector("[data-photo-placeholder]");
            clearFormErrors(form);
            if (!file) {
                if (event.target.matches("[data-room-photo-file]")) submit.disabled = true;
                return;
            }
            if ((file.type && !["image/jpeg", "image/png", "image/webp"].includes(file.type)) || file.size > 5 * 1024 * 1024) {
                showFormError(form, new Error("Choose a JPG, PNG, or WebP image under 5 MB."));
                if (event.target.matches("[data-room-photo-file]")) submit.disabled = true;
                return;
            }
            if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl);
            preview.dataset.objectUrl = URL.createObjectURL(file);
            preview.src = preview.dataset.objectUrl;
            preview.hidden = false;
            if (placeholder) placeholder.hidden = true;
            if (event.target.matches("[data-room-photo-file]")) submit.disabled = false;
            return;
        }
        if (event.target.matches("[data-inline]")) showToast("Updates are not connected yet.");
        if (event.target.matches("[data-demo-upload]") && event.target.files.length) showToast("Photo uploads are not connected yet.");
    });
    document.addEventListener("submit", (event) => {
        const form = event.target;
        if (form.matches("[data-room-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            saveRoomForm(form)
                .catch((error) => showFormError(form, error))
                .finally(() => {
                    if (form.isConnected) submit.disabled = false;
                });
            return;
        }
        if (form.matches("[data-bedspace-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            saveBedspaceForm(form)
                .catch((error) => showFormError(form, error))
                .finally(() => {
                    if (form.isConnected) submit.disabled = false;
                });
            return;
        }
        if (form.matches("[data-room-photo-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            uploadRoomPhoto(form)
                .catch((error) => showFormError(form, error))
                .finally(() => {
                    if (form.isConnected) submit.disabled = !form.elements.photo.files.length;
                });
            return;
        }
        if (form.matches("[data-tenant-payment-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            const payload = {
                action: "submit-tenant-payment",
                submissionId: form.dataset.submissionId,
                billingMonth: form.elements.billingMonth.value,
                amount: form.elements.amount.value,
                paymentMethod: form.elements.paymentMethod.value,
                referenceNumber: form.elements.referenceNumber.value.trim(),
                paymentDate: form.elements.paymentDate.value
            };
            requestJson(paymentApi, { method: "POST", body: JSON.stringify(payload) })
                .then(async () => {
                    modal.hidden = true;
                    showToast("Payment request submitted. It will remain pending until an administrator verifies it.");
                    await loadPayments();
                })
                .catch((requestError) => showFormError(form, requestError))
                .finally(() => { submit.disabled = false; });
            return;
        }
        if (form.matches("[data-review-submission-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            requestJson(paymentApi, { method: "POST", body: JSON.stringify({
                action: "review-submission",
                submissionId: form.dataset.submissionId,
                decision: form.dataset.decision,
                reviewNote: form.elements.reviewNote.value.trim()
            }) }).then(async () => {
                modal.hidden = true;
                showToast("Payment request declined.");
                await loadPayments();
            }).catch((requestError) => showFormError(form, requestError))
                .finally(() => { submit.disabled = false; });
            return;
        }
        if (form.matches("[data-payment-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            const payload = {
                action: "create",
                tenantId: Number(form.elements.tenantId.value),
                billingMonth: form.elements.billingMonth.value,
                amountReceived: form.elements.amountReceived.value,
                paymentMethod: form.elements.paymentMethod.value,
                referenceNumber: form.elements.referenceNumber.value.trim(),
                paymentDate: form.elements.paymentDate.value,
                notes: form.elements.notes.value.trim(),
                confirmCashReceived: form.elements.paymentMethod.value === "Cash" && form.elements.confirmCashReceived.checked,
                idempotencyKey: form.dataset.idempotencyKey
            };
            requestJson(paymentApi, { method: "POST", body: JSON.stringify(payload) })
                .then(async (result) => {
                    modal.hidden = true;
                    showToast(`Payment ${result.receiptNumber} recorded as ${result.status || "Pending"}.`);
                    await loadPayments();
                    await showReceipt(result.id);
                })
                .catch((requestError) => {
                    showFormError(form, requestError);
                })
                .finally(() => { submit.disabled = Math.round(Number(form.dataset.available) * 100) <= 0; });
            return;
        }
        if (form.matches("[data-cleaning-submit-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            const photo = form.querySelector("[data-cleaning-photo]")?.files?.[0];
            if (!photo) {
                showFormError(form, { field: "photo", message: "Choose a proof photo." });
                submit.disabled = false;
                return;
            }
            postCleaningProof(Number(form.dataset.id), photo, form.elements.notes.value.trim())
                .then(() => {
                    modal.hidden = true;
                    showToast("Cleaning proof submitted for verification.");
                    loadCleaning();
                })
                .catch((requestError) => showFormError(form, requestError))
                .finally(() => { if (form.isConnected) submit.disabled = false; });
            return;
        }
        if (form.matches("[data-inquiry-reply-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            apiPost(registrationRequestsApi, {
                action: "reply",
                requestId: Number(form.dataset.requestId),
                message: form.elements.message.value.trim(),
            })
                .then((result) => {
                    modal.hidden = true;
                    showToast(`Reply emailed to ${result.recipient || "the inquirer"}.`);
                })
                .catch((requestError) => showFormError(form, requestError))
                .finally(() => { if (form.isConnected) submit.disabled = false; });
            return;
        }
        if (form.matches("[data-application-activate-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            const record = applicationRecords.find((item) => String(item.id) === String(form.dataset.requestId));
            const payload = {
                fullName: record?.full_name || "",
                email: record?.email || "",
                phone: record?.phone || "",
                emergencyContact: form.elements.emergencyContact.value.trim(),
                roomId: form.elements.roomId.value,
                bedspaceId: form.elements.bedspaceId.value,
                moveInDate: form.elements.moveInDate.value,
                monthlyRent: form.elements.monthlyRent.value,
                registrationRequestId: Number(form.dataset.requestId),
                identityVerified: form.elements.identityVerified.checked,
                adminApproval: true
            };
            requestJson(tenantApi, { method: "POST", body: JSON.stringify(payload) })
                .then(async (result) => {
                    modal.hidden = true;
                    showToast("Tenant account created and application converted.");
                    if (activePage === "applications") await loadApplications();
                    if (activePage === "tenants") await loadTenants();
                    openModal("Tenant account created", `<div class="policy-banner">Share this temporary password with the tenant through a secure channel. It will only be shown once; the tenant must change it at first sign-in.</div><div class="detail-list"><div class="detail-item"><small>Email address</small><strong>${esc(result.tenant?.email || payload.email)}</strong></div><div class="detail-item"><small>Temporary password</small><strong class="temporary-password">${esc(result.temporaryPassword || "—")}</strong></div></div><div class="modal-actions"><button class="btn btn-primary" type="button" data-close>Done</button></div>`);
                })
                .catch((requestError) => showFormError(form, requestError))
                .finally(() => { if (form.isConnected) submit.disabled = false; });
            return;
        }
        if (form.matches("[data-tenant-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            const payload = {
                fullName: form.elements.fullName.value.trim(),
                phone: form.elements.phone.value.trim(),
                emergencyContact: form.elements.emergencyContact.value.trim(),
                email: form.elements.email.value.trim(),
                roomId: form.elements.roomId.value,
                bedspaceId: form.elements.bedspaceId.value,
                moveInDate: form.elements.moveInDate.value,
                monthlyRent: form.elements.monthlyRent.value
            };
            requestJson(tenantApi, { method: "POST", body: JSON.stringify(payload) })
                .then(async (result) => {
                    modal.hidden = true;
                    showToast("Tenant account created. Share the temporary password securely.");
                    if (activePage === "tenants") await loadTenants();
                    if (activePage === "payments") await loadPayments();
                    openModal("Tenant account created", `<div class="policy-banner">Share this temporary password with the tenant through a secure channel. It will only be shown once; the tenant must change it at first sign-in.</div><div class="detail-list"><div class="detail-item"><small>Email address</small><strong>${esc(result.tenant.email)}</strong></div><div class="detail-item"><small>Temporary password</small><strong class="temporary-password">${esc(result.temporaryPassword)}</strong></div></div><div class="modal-actions"><button class="btn btn-primary" type="button" data-close>Done</button></div>`);
                })
                .catch((requestError) => {
                    showFormError(form, requestError);
                })
                .finally(() => { submit.disabled = false; });
            return;
        }
        if (form.matches("[data-edit-payment-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            requestJson(paymentApi, { method: "POST", body: JSON.stringify({
                action: "edit-pending",
                paymentId: form.dataset.paymentId,
                amountReceived: form.elements.amountReceived.value,
                paymentMethod: form.elements.paymentMethod.value,
                referenceNumber: form.elements.referenceNumber.value.trim(),
                paymentDate: form.elements.paymentDate.value,
                notes: form.elements.notes.value.trim()
            }) }).then(async () => {
                modal.hidden = true;
                showToast("Pending payment updated and audit logged.");
                await loadPayments();
            }).catch((requestError) => {
                showFormError(form, requestError);
            }).finally(() => { submit.disabled = false; });
            return;
        }
        if (form.matches("[data-reverse-payment-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            changePaymentStatus("reverse", form.dataset.paymentId, form.elements.reason.value.trim(), (requestError) => showFormError(form, requestError))
                .finally(() => { submit.disabled = false; });
            return;
        }
        if (form.matches("[data-api-form]")) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            clearFormErrors(form);
            submit.disabled = true;
            const data = {};
            new FormData(form).forEach((value, key) => { data[key] = value; });
            apiPost(form.dataset.endpoint, { action: form.dataset.actionName, ...data })
                .then(() => {
                    modal.hidden = true;
                    showToast(form.dataset.success || "Saved.");
                    const reload = form.dataset.reload;
                    if (reload === "rules") loadRules();
                    else if (reload === "announcements") loadAnnouncements();
                    else if (reload === "maintenance") loadMaintenance();
                    else if (reload === "cleaning") loadCleaning();
                    else if (reload === "applications") loadApplications();
                    else renderPage();
                })
                .catch((error) => showFormError(form, error))
                .finally(() => { if (form.isConnected) submit.disabled = false; });
            return;
        }
        if (!form.matches("[data-demo-form]")) return;
        event.preventDefault();
        modal.hidden = true;
        showToast("Form submission is not connected yet.");
    });
    function closeMobileSidebar() {
        const sidebarEl = document.getElementById("sidebar");
        const sidebarOverlay = document.getElementById("sidebar-overlay");
        if (sidebarEl) sidebarEl.classList.remove("open");
        document.body.classList.remove("nav-open");
        if (sidebarOverlay) sidebarOverlay.hidden = true;
        const menuToggle = document.getElementById("menu-toggle");
        if (menuToggle) menuToggle.setAttribute("aria-expanded", "false");
    }
    function toggleMobileSidebar() {
        const sidebarEl = document.getElementById("sidebar");
        const sidebarOverlay = document.getElementById("sidebar-overlay");
        if (!sidebarEl) return;
        const willOpen = !sidebarEl.classList.contains("open");
        sidebarEl.classList.toggle("open", willOpen);
        document.body.classList.toggle("nav-open", willOpen);
        if (sidebarOverlay) sidebarOverlay.hidden = !willOpen;
        const menuToggle = document.getElementById("menu-toggle");
        if (menuToggle) menuToggle.setAttribute("aria-expanded", String(willOpen));
    }
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            if (modal && !modal.hidden) { modal.hidden = true; return; }
            closeAccountMenu();
            closeMobileSidebar();
        }
    });
    setTheme();
    const menuToggle = document.getElementById("menu-toggle");
    const sidebarEl = document.getElementById("sidebar");
    const sidebarOverlay = document.getElementById("sidebar-overlay");
    if (menuToggle && sidebarEl) menuToggle.addEventListener("click", toggleMobileSidebar);
    if (sidebarOverlay) sidebarOverlay.addEventListener("click", closeMobileSidebar);
    if (sidebarEl) sidebarEl.addEventListener("click", (event) => {
        if (event.target.closest(".side-link, .sidebar-utility-link, a[href]")) closeMobileSidebar();
    });
    window.addEventListener("resize", () => {
        hideSidebarTooltip();
        if (window.innerWidth <= 900) {
            if (document.documentElement.dataset.sidebarCollapsed === "true") updateSidebarCollapsedState(false);
        } else {
            closeMobileSidebar();
        }
    });
    if (nav) nav.addEventListener("scroll", hideSidebarTooltip, { passive: true });
    const sidebarCollapseToggle = document.getElementById("sidebar-collapse-toggle");
    function syncSideLinkTitles() {
        const collapsed = document.documentElement.dataset.sidebarCollapsed === "true";
        document.querySelectorAll(".side-link").forEach((link) => {
            const label = link.getAttribute("data-label") || link.getAttribute("aria-label");
            if (collapsed && label) link.setAttribute("title", label);
            else link.removeAttribute("title");
        });
    }

    function updateSidebarCollapsedState(isCollapsed) {
        hideSidebarTooltip();
        // Mobile is always a full slide-in drawer — no collapsed icon rail.
        const collapsed = window.innerWidth <= 900 ? false : !!isCollapsed;
        document.documentElement.dataset.sidebarCollapsed = String(collapsed);
        syncSideLinkTitles();
        if (sidebarCollapseToggle) {
            sidebarCollapseToggle.setAttribute("aria-expanded", String(!collapsed));
            sidebarCollapseToggle.setAttribute("aria-label", `${collapsed ? "Expand" : "Collapse"} sidebar`);
            sidebarCollapseToggle.title = `${collapsed ? "Expand" : "Collapse"} sidebar`;
        }
        try { localStorage.setItem("bamstay-sidebar-collapsed", String(collapsed)); } catch {}
    }
    updateSidebarCollapsedState(document.documentElement.dataset.sidebarCollapsed === "true");
    if (sidebarCollapseToggle) sidebarCollapseToggle.addEventListener("click", () => {
        updateSidebarCollapsedState(document.documentElement.dataset.sidebarCollapsed !== "true");
    });
    const modalClose = modal ? modal.querySelector(".modal-close") : null;
    if (modalClose) modalClose.addEventListener("click", () => { modal.hidden = true; });

    /* ---- Quick action palette (click widget or Cmd/Ctrl + K) ------------ */
    const quickPalette = document.getElementById("quick-palette");
    const quickPaletteInput = document.getElementById("quick-palette-input");
    const quickPaletteList = document.getElementById("quick-palette-list");
    const quickSearchTrigger = document.getElementById("quick-search-trigger");
    const quickSearchKbd = document.getElementById("quick-search-kbd");
    let quickResults = [];
    let quickIndex = 0;

    const isMacPlatform = /Mac|iPhone|iPad|iPod/.test(navigator.platform || navigator.userAgent || "");
    if (quickSearchKbd) quickSearchKbd.textContent = isMacPlatform ? "⌘K" : "Ctrl K";

    function goToPage(page) {
        activePage = page;
        activeFilter = "All";
        renderPage();
    }

    function quickCommands() {
        const pages = role === "admin" ? adminNav : tenantNav;
        const list = pages.map(([id, label]) => ({
            group: "Go to", label, icon: icons[id] || "•", run: () => goToPage(id)
        }));
        const actions = [];
        if (role === "admin") {
            actions.push(
                { label: "Add payment", icon: "＄", run: () => onAction("add-payment") },
                { label: "Add tenant", icon: "♙", run: () => onAction("add-tenant") },
                { label: "Add room", icon: "▦", run: () => onAction("add-room") }
            );
        }
        return list.concat(actions.map((action) => Object.assign({ group: "Action" }, action)));
    }

    function renderQuickResults(query = "") {
        if (!quickPaletteList) return;
        const q = query.trim().toLowerCase();
        const all = quickCommands();
        quickResults = q
            ? all.filter((item) => item.label.toLowerCase().includes(q) || item.group.toLowerCase().includes(q))
            : all;
        if (quickIndex >= quickResults.length) quickIndex = 0;
        if (!quickResults.length) {
            quickPaletteList.innerHTML = '<div class="quick-palette-empty">No matching commands</div>';
            return;
        }
        let lastGroup = "";
        quickPaletteList.innerHTML = quickResults.map((item, index) => {
            let heading = "";
            if (item.group !== lastGroup) {
                heading = `<div class="quick-palette-group">${esc(item.group)}</div>`;
                lastGroup = item.group;
            }
            return `${heading}<button type="button" class="quick-palette-item ${index === quickIndex ? "selected" : ""}" data-quick-index="${index}"><span class="quick-palette-item-icon">${item.icon}</span><span class="quick-palette-item-label">${esc(item.label)}</span><span class="quick-palette-item-enter">↵</span></button>`;
        }).join("");
    }

    function openQuickPalette() {
        if (!quickPalette) return;
        quickPalette.hidden = false;
        if (quickSearchTrigger) quickSearchTrigger.classList.add("is-active");
        quickIndex = 0;
        if (quickPaletteInput) { quickPaletteInput.value = ""; }
        renderQuickResults("");
        if (quickPaletteInput) window.setTimeout(() => quickPaletteInput.focus(), 0);
    }

    function closeQuickPalette() {
        if (quickPalette) quickPalette.hidden = true;
        if (quickSearchTrigger) quickSearchTrigger.classList.remove("is-active");
    }

    function runQuickCommand(index) {
        const command = quickResults[index];
        if (!command) return;
        closeQuickPalette();
        command.run();
    }

    function sidebarIsCollapsed() {
        return document.documentElement.dataset.sidebarCollapsed === "true";
    }
    function hideSidebarTooltip() {
        sidebarTooltip.hidden = true;
    }
    function showSidebarTooltip(element) {
        if (!sidebarIsCollapsed()) return;
        const label = element.getAttribute("data-label") || element.getAttribute("aria-label") || element.textContent.trim();
        if (!label) return;
        sidebarTooltip.textContent = label;
        sidebarTooltip.hidden = false;
        const rect = element.getBoundingClientRect();
        const height = sidebarTooltip.offsetHeight;
        let top = rect.top + rect.height / 2 - height / 2;
        top = Math.max(8, Math.min(top, window.innerHeight - height - 8));
        sidebarTooltip.style.top = `${top}px`;
        sidebarTooltip.style.left = `${rect.right + 12}px`;
    }
    document.addEventListener("mouseover", (event) => {
        const link = event.target.closest(".side-link");
        if (link) showSidebarTooltip(link);
    });
    document.addEventListener("mouseout", (event) => {
        const link = event.target.closest(".side-link");
        if (link && !link.contains(event.relatedTarget)) hideSidebarTooltip();
    });
    document.addEventListener("focusin", (event) => {
        const link = event.target.closest(".side-link");
        if (link) showSidebarTooltip(link);
    });
    document.addEventListener("focusout", hideSidebarTooltip);

    // Chart hover tooltip — show month / collected / expected on data points
    function hideChartTooltip() {
        document.querySelectorAll("[data-chart-tooltip]").forEach((tip) => { tip.hidden = true; });
    }
    document.addEventListener("mouseover", (event) => {
        const point = event.target.closest("[data-chart-point]");
        if (!point) return;
        const wrap = point.closest(".collection-chart-wrap");
        const tip = wrap?.querySelector("[data-chart-tooltip]");
        if (!wrap || !tip) return;
        tip.innerHTML = `<strong>${esc(point.dataset.month || "")}</strong><span>Collected · ${esc(point.dataset.collected || "—")}</span><span>Expected · ${esc(point.dataset.expected || "—")}</span>`;
        const wr = wrap.getBoundingClientRect();
        const pr = point.getBoundingClientRect();
        tip.hidden = false;
        // Keep the tooltip inside the chart wrapper — the last point sits at the
        // right edge, where a centred tooltip would be clipped.
        const tipWidth = tip.offsetWidth;
        const pointX = pr.left - wr.left + pr.width / 2;
        const minX = Math.min(tipWidth / 2 + 4, wr.width / 2);
        const maxX = Math.max(wr.width - tipWidth / 2 - 4, wr.width / 2);
        tip.style.left = `${Math.max(minX, Math.min(pointX, maxX))}px`;
        // Flip below the point when the tooltip would be clipped by the top edge.
        const tipHeight = tip.offsetHeight;
        const spaceAbove = pr.top - wr.top - tipHeight - 12;
        const flip = spaceAbove < 4;
        tip.classList.toggle("below", flip);
        tip.style.top = flip
            ? `${pr.bottom - wr.top + 12}px`
            : `${pr.top - wr.top}px`;
    });
    document.addEventListener("mouseout", (event) => {
        const point = event.target.closest("[data-chart-point]");
        if (point && !point.contains(event.relatedTarget)) hideChartTooltip();
    });

    const accountMenuTrigger = document.getElementById("account-menu-trigger");
    const accountMenu = document.getElementById("account-menu");
    function closeAccountMenu() {
        if (!accountMenu) return;
        accountMenu.hidden = true;
        if (accountMenuTrigger) accountMenuTrigger.setAttribute("aria-expanded", "false");
    }
    if (accountMenuTrigger && accountMenu) {
        accountMenuTrigger.addEventListener("click", (event) => {
            event.stopPropagation();
            const willOpen = accountMenu.hidden;
            accountMenu.hidden = !willOpen;
            accountMenuTrigger.setAttribute("aria-expanded", String(willOpen));
        });
        document.addEventListener("click", (event) => {
            if (!event.target.closest("#account-menu-wrap")) closeAccountMenu();
        });
    }

    if (quickSearchTrigger) quickSearchTrigger.addEventListener("click", openQuickPalette);
    if (quickPalette) quickPalette.addEventListener("mousedown", (event) => {
        if (event.target === quickPalette) closeQuickPalette();
    });
    if (quickPaletteInput) quickPaletteInput.addEventListener("input", () => {
        quickIndex = 0;
        renderQuickResults(quickPaletteInput.value);
    });
    if (quickPaletteList) quickPaletteList.addEventListener("click", (event) => {
        const item = event.target.closest("[data-quick-index]");
        if (item) runQuickCommand(Number(item.dataset.quickIndex));
    });
    document.addEventListener("keydown", (event) => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "k") {
            event.preventDefault();
            if (quickPalette && quickPalette.hidden) openQuickPalette(); else closeQuickPalette();
            return;
        }
        if (!quickPalette || quickPalette.hidden) return;
        if (event.key === "Escape") { event.preventDefault(); closeQuickPalette(); return; }
        if (event.key === "ArrowDown") {
            event.preventDefault();
            if (quickResults.length) quickIndex = (quickIndex + 1) % quickResults.length;
            renderQuickResults(quickPaletteInput ? quickPaletteInput.value : "");
            return;
        }
        if (event.key === "ArrowUp") {
            event.preventDefault();
            if (quickResults.length) quickIndex = (quickIndex - 1 + quickResults.length) % quickResults.length;
            renderQuickResults(quickPaletteInput ? quickPaletteInput.value : "");
            return;
        }
        if (event.key === "Enter") { event.preventDefault(); runQuickCommand(quickIndex); }
    });

    try { renderPage(); } catch (e) {
        console.error(e);
        const el = document.getElementById("page-content");
        if (el && !el.textContent.trim()) el.innerHTML = '<div class="empty-state">The dashboard could not be loaded. Please refresh the page.</div>';
    }
    // The shell is on screen — reveal it. The loader is honest: it stays until
    // this point rather than making anyone wait through a fixed choreography.
    if (typeof window.bamstayDismissBootLoader === "function") window.bamstayDismissBootLoader();
})();
