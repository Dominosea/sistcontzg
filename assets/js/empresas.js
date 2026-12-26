(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const listBox = document.getElementById("company-list");
    const currencyBox = document.getElementById("currency-list");
    const createForm = document.getElementById("company-form");

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    function renderCompanies(companies) {
        if (!companies.length) {
            listBox.innerHTML = "<p class=\"muted\">No hay empresas asociadas a esta cuenta.</p>";
            return;
        }
        const selected = api.selectedCompanyId();
        listBox.innerHTML = companies.map(function (company) {
            const active = company.id === selected ? "btn" : "btn btn-secondary";
            return (
                "<article class=\"card card-compact company-card\">" +
                "<div class=\"company-card__meta\">" +
                "<h3 class=\"title-case\">" + format.titleCase(company.legal_name) + "</h3>" +
                "<p>RIF: " + company.rif + " · Rol: " + company.role + "</p>" +
                "</div>" +
                "<button class=\"" + active + "\" data-select=\"" + company.id + "\">Seleccionar</button>" +
                "</article>"
            );
        }).join("");
    }

    async function loadCurrencies() {
        const companyId = api.selectedCompanyId();
        if (!companyId) {
            currencyBox.innerHTML = "<p class=\"muted\">Seleccione una empresa para gestionar VES, USD y EUR.</p>";
            return;
        }
        const result = await api.request("companies/currencies.php?company_id=" + encodeURIComponent(companyId));
        if (!result.ok) {
            showAlert(result.data.error || "No se pudieron cargar las monedas.", "error");
            return;
        }
        const wanted = ["VES", "USD", "EUR"];
        const rows = result.data.currencies || [];
        currencyBox.innerHTML = wanted.map(function (code) {
            const row = rows.find(function (item) { return item.currency_code === code; }) || {
                currency_code: code,
                is_enabled: 0,
            };
            const enabled = Number(row.is_enabled) === 1;
            return (
                "<article class=\"card card-compact currency-card\">" +
                "<h3>" + code + "</h3>" +
                "<p>" + (enabled ? "Habilitada" : "Deshabilitada") + "</p>" +
                "<button class=\"btn\" data-currency=\"" + code + "\" data-enabled=\"" + (enabled ? "0" : "1") + "\">" +
                (enabled ? "Desactivar" : "Activar") +
                "</button>" +
                "</article>"
            );
        }).join("");
    }

    async function refresh() {
        const session = await window.ContariaShell.mountShell("empresas.php");
        if (!session) {
            return;
        }
        renderCompanies(session.companies || []);
        await loadCurrencies();
    }

    listBox.addEventListener("click", async function (event) {
        const button = event.target.closest("[data-select]");
        if (!button) {
            return;
        }
        api.setSelectedCompanyId(button.getAttribute("data-select"));
        await refresh();
        showAlert("Empresa seleccionada.", "ok");
    });

    currencyBox.addEventListener("click", async function (event) {
        const button = event.target.closest("[data-currency]");
        if (!button) {
            return;
        }
        const companyId = api.selectedCompanyId();
        const result = await api.request("companies/currencies.php", {
            method: "POST",
            body: {
                company_id: companyId,
                currency_code: button.getAttribute("data-currency"),
                is_enabled: Number(button.getAttribute("data-enabled")),
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo actualizar la moneda.", "error");
            return;
        }
        await loadCurrencies();
        showAlert("Moneda actualizada.", "ok");
    });

    createForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        const result = await api.request("companies/create.php", {
            method: "POST",
            body: {
                rif: document.getElementById("rif").value.trim(),
                legal_name: document.getElementById("legal_name").value.trim(),
                tax_regime: document.getElementById("tax_regime").value,
                functional_currency: document.getElementById("functional_currency").value,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo crear la empresa.", "error");
            return;
        }
        api.setSelectedCompanyId(result.data.company.id);
        createForm.reset();
        await api.loadSession();
        await refresh();
        showAlert("Empresa creada.", "ok");
    });

    refresh();
})();
