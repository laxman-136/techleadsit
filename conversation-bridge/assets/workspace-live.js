(() => {
    "use strict";
    const results = document.querySelector("[data-workspace-live]");
    const status = document.querySelector("[data-workspace-update-status]");
    const sources = document.querySelector("[data-workspace-sources]");
    if (!results || !status) return;

    const interval = 10000;
    const normalStatus = status.textContent;
    let timer;
    let active = false;
    let stopped = false;

    function schedule() {
        clearTimeout(timer);
        if (!document.hidden && !stopped) timer = setTimeout(refresh, interval);
    }

    function refreshSources(html) {
        if (!sources || document.hidden || document.activeElement === sources) return;
        const updated = html.querySelector("[data-workspace-sources]");
        if (!updated || updated.hasAttribute("data-workspace-source-error")) return;
        const pending = sources.value;
        const savedOption = Array.from(sources.options).find(option => option.value === pending);
        if (savedOption && !Array.from(updated.options).some(option => option.value === pending)) {
            updated.add(savedOption.cloneNode(true));
        }
        if (sources.innerHTML === updated.innerHTML) return;
        sources.replaceChildren(...updated.childNodes);
        sources.value = pending;
    }

    async function refresh() {
        if (document.hidden || active || stopped) return;
        active = true;
        const request = new AbortController();
        const deadline = setTimeout(() => request.abort(), 8000);
        try {
            const response = await fetch(location.href, {
                credentials: "same-origin", cache: "no-store", signal: request.signal
            });
            if ([401, 403, 404].includes(response.status)) {
                // Let the existing workspace route show the expired-session or missing-lead page.
                stopped = true;
                results.replaceChildren();
                location.reload();
                return;
            }
            if (!response.ok) throw new Error("Workspace refresh failed");
            const html = new DOMParser().parseFromString(await response.text(), "text/html");
            const updated = html.querySelector("[data-workspace-live]");
            if (!updated || updated.querySelector("[data-workspace-error]")) throw new Error("Workspace content unavailable");
            refreshSources(html);
            // Keep the search form outside the refreshed content and leave focused controls in place.
            if (!document.hidden && !results.contains(document.activeElement) && results.innerHTML !== updated.innerHTML) {
                const table = results.querySelector(".table-wrap");
                const scrollLeft = table ? table.scrollLeft : 0;
                results.replaceChildren(...updated.childNodes);
                const newTable = results.querySelector(".table-wrap");
                if (newTable) newTable.scrollLeft = scrollLeft;
            }
            if (status.textContent !== normalStatus) status.textContent = normalStatus;
        } catch {
            status.textContent = "Updates are temporarily unavailable. Retrying…";
        } finally {
            clearTimeout(deadline);
            active = false;
            schedule();
        }
    }

    document.addEventListener("visibilitychange", () => {
        if (document.hidden) clearTimeout(timer);
        else refresh();
    });
    schedule();
})();
