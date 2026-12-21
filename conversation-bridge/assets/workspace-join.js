(() => {
    "use strict";
    const join = document.querySelector("[data-workspace-join]");
    const status = document.querySelector("[data-workspace-status]");
    const token = location.hash.slice(1);
    if (!join || !status || !/^[a-f0-9]{64}$/.test(token)) return;
    history.replaceState(null, "", location.pathname + location.search);
    status.textContent = "Opening the team workspace…";
    fetch(join.dataset.url, {
        method: "POST",
        body: new URLSearchParams({ invite: token }),
        credentials: "same-origin",
        referrerPolicy: "same-origin"
    }).then(response => response.json()).then(result => {
        if (result.success) location.replace(result.data.url);
        else status.textContent = result.data.message;
    }).catch(() => {
        status.textContent = "The workspace could not be opened. Reopen the private link to try again.";
    });
})();
