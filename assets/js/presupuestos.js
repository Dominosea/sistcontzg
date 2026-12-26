(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const form = document.getElementById("budget-form");
    const compareBody = document.getElementById("compare-body");
    let accounts = [];
    let currencies = [];
    let periods = [];
    let canWrite = false;

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    function companyQuery() {
        return "company_id=" + encodeURIComponent(api.selectedCompanyId());
    }

    function fillPeriods(selectId) {
        const select = document.getElementById(selectId);
        const selected = select.value;
        select.innerHTML = periods.map(function (period) {
            return "<option value=\"" + period.id + "\">" + String(period.fiscal_month).padStart(2, "0") + "/" + period.fiscal_year + " — " + period.status + "</option>";
        }).join("");
        if (selected && periods.some(function (period) { return period.id === selected; })) {
            select.value = selected;
        }
    }

    function fillAccounts() {
        document.getElementById("account_id").innerHTML = accounts.filter(function (account) {
            return Number(account.is_postable) === 1 && Number(account.is_active) === 1;
        }).map(function (account) {
            return "<option value=\"" + account.id + "\">" + account.code + " — " + format.titleCase(account.name) + "</option>";
        }).join("");
    }

    function fillCurrencies() {
        const select = document.getElementById("currency_code");
        const selected = select.value;
        const enabled = currencies.filter(function (row) {
            return Number(row.is_enabled) === 1;
        });
        select.innerHTML = enabled.map(function (row) {
            return "<option value=\"" + row.currency_code + "\">" + row.currency_code + "</option>";
        }).join("");
        if (selected && enabled.some(function (row) { return row.currency_code === selected; })) {
            select.value = selected;
        }
    }

    function setWriteEnabled() {
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        canWrite = role === "ADMIN" || role === "CONTADOR";
        Array.prototype.forEach.call(form.elements, function (field) {
            field.disabled = !canWrite;
        });
    }

    function renderCompare(rows) {
        if (!rows.length) {
            compareBody.innerHTML = "<tr><td colspan=\"4\" class=\"muted\">No hay presupuesto cargado para este período.</td></tr>";
            return;
        }
        compareBody.innerHTML = rows.map(function (row) {
            return (
                "<tr>" +
                "<td>" + row.account_code + " — " + format.titleCase(row.account_name) + "</td>" +
                "<td>" + format.formatAmount(row.budget_amount_ves, 2) + "</td>" +
                "<td>" + format.formatAmount(row.actual_ves, 2) + "</td>" +
                "<td>" + format.formatAmount(row.variance_ves, 2) + "</td>" +
                "</tr>"
            );
        }).join("");
    }

    async function loadCompare() {
        const periodId = document.getElementById("compare_period_id").value;
        if (!periodId) {
            compareBody.innerHTML = "<tr><td colspan=\"4\" class=\"muted\">Seleccione un período.</td></tr>";
            return;
        }
        const result = await api.request(
            "budgets/compare.php?" + companyQuery() + "&period_id=" + encodeURIComponent(periodId)
        );
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo comparar el presupuesto.", "error");
            return;
        }
        renderCompare(result.data.rows || []);
    }

    async function loadAll() {
        if (!api.selectedCompanyId()) {
            showAlert("Seleccione una empresa antes de trabajar presupuestos.", "error");
            return;
        }
        const [accountRes, currencyRes, periodRes] = await Promise.all([
            api.request("accounts/list.php?" + companyQuery()),
            api.request("companies/currencies.php?" + companyQuery()),
            api.request("periods/list.php?" + companyQuery()),
        ]);
        if (!accountRes.ok || !periodRes.ok) {
            showAlert("No se pudieron cargar los datos de presupuestos.", "error");
            return;
        }
        accounts = accountRes.data.accounts || [];
        currencies = currencyRes.ok ? (currencyRes.data.currencies || []) : [];
        periods = periodRes.data.periods || [];
        fillPeriods("period_id");
        fillPeriods("compare_period_id");
        fillAccounts();
        fillCurrencies();
        setWriteEnabled();
        await loadCompare();
    }

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const amount = format.parseAmountInput(document.getElementById("budget_amount_orig").value);
        if (!amount) {
            showAlert("El monto presupuestado debe ser un decimal válido.", "error");
            return;
        }
        const payload = {
            company_id: api.selectedCompanyId(),
            period_id: document.getElementById("period_id").value,
            account_id: document.getElementById("account_id").value,
            currency_code: document.getElementById("currency_code").value,
            budget_amount_orig: amount,
            notes: document.getElementById("notes").value.trim(),
        };
        const rate = format.parseAmountInput(document.getElementById("fx_rate_to_ves").value);
        if (rate) {
            payload.fx_rate_to_ves = rate;
        }
        const result = await api.request("budgets/upsert.php", {
            method: "POST",
            body: payload,
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo guardar el presupuesto.", "error");
            return;
        }
        showAlert("Presupuesto guardado.", "ok");
        document.getElementById("compare_period_id").value = document.getElementById("period_id").value;
        await loadCompare();
    });

    document.getElementById("compare-btn").addEventListener("click", loadCompare);
    document.getElementById("compare_period_id").addEventListener("change", loadCompare);

    window.ContariaShell.mountShell("presupuestos.php").then(loadAll);
})();
