(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;

    async function mountShell(currentPage) {
        const session = await api.requireSession();
        if (!session) {
            return null;
        }

        const userName = document.getElementById("shell-user");
        const companyName = document.getElementById("shell-company");
        const logoutBtn = document.getElementById("logout-btn");

        if (userName) {
            userName.textContent = format.titleCase(session.user.full_name || session.user.email);
        }

        const selected = api.selectedCompany();
        if (companyName) {
            companyName.textContent = selected
                ? format.titleCase(selected.legal_name)
                : "Sin Empresa Seleccionada";
        }

        document.querySelectorAll(".nav a").forEach(function (link) {
            if (link.getAttribute("href") === currentPage) {
                link.setAttribute("aria-current", "page");
            }
        });

        if (logoutBtn) {
            logoutBtn.addEventListener("click", async function () {
                await api.request("auth/logout.php", { method: "POST", body: {} });
                api.setSelectedCompanyId("");
                window.location.href = api.publicUrl("index.php");
            });
        }

        return session;
    }

    window.ContariaShell = { mountShell: mountShell };
})();
