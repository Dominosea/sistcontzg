(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const assetForm = document.getElementById("asset-form");
    const deprForm = document.getElementById("depr-form");
    const body = document.getElementById("assets-body");
    const deprResult = document.getElementById("depr-result");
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

    function todayDisplay() {
        const now = new Date();
        const month = String(now.getMonth() + 1).padStart(2, "0");
        const day = String(now.getDate()).padStart(2, "0");
        return day + "/" + month + "/" + now.getFullYear();
    }

    function readIsoDate(inputId) {
        const iso = format.toIsoDate(document.getElementById(inputId).value);
        return /^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso : "";
    }

    function fillAccountSelect(selectId, predicate, preferredCode) {
        const select = document.getElementById(selectId);
        const rows = accounts.filter(predicate);
        select.innerHTML = rows.map(function (account) {
            return "<option value=\"" + account.id + "\">" + account.code + " — " + format.titleCase(account.name) + "</option>";
        }).join("");
        const preferred = rows.find(function (account) {
            return account.code === preferredCode;
        });
        if (preferred) {
            select.value = preferred.id;
        }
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

    function fillPeriods() {
        const options = periods.filter(function (period) {
            return period.status === "ABIERTO";
        }).map(function (period) {
            return "<option value=\"" + period.id + "\">" + String(period.fiscal_month).padStart(2, "0") + "/" + period.fiscal_year + " — " + period.status + "</option>";
        }).join("");
        document.getElementById("period_id").innerHTML = options;
    }

    function setWriteEnabled() {
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        canWrite = role === "ADMIN" || role === "CONTADOR" || role === "OPERADOR";
        Array.prototype.forEach.call(assetForm.elements, function (field) {
            field.disabled = !canWrite;
        });
        Array.prototype.forEach.call(deprForm.elements, function (field) {
            field.disabled = !canWrite;
        });
    }

    function render(assets) {
        if (!assets.length) {
            body.innerHTML = "<tr><td colspan=\"9\" class=\"muted\">No hay activos fijos registrados.</td></tr>";
            return;
        }
        body.innerHTML = assets.map(function (asset) {
            return (
                "<tr>" +
                "<td>" + asset.asset_code + "</td>" +
                "<td class=\"title-case\">" + format.titleCase(asset.name) + "</td>" +
                "<td>" + asset.currency_code + "</td>" +
                "<td>" + format.formatAmount(asset.cost_orig, 2) + "</td>" +
                "<td>" + format.formatAmount(asset.residual_value, 2) + "</td>" +
                "<td>" + asset.useful_life_months + "</td>" +
                "<td>" + format.formatAmount(asset.accumulated_orig, 2) + "</td>" +
                "<td>" + (Number(asset.is_monetary) === 0 ? "No" : "Sí") + "</td>" +
                "<td>" + asset.status + "</td>" +
                "</tr>"
            );
        }).join("");
    }

    async function loadAll() {
        if (!api.selectedCompanyId()) {
            showAlert("Seleccione una empresa antes de trabajar activos.", "error");
            return;
        }
        const [accountRes, currencyRes, periodRes, assetRes] = await Promise.all([
            api.request("accounts/list.php?" + companyQuery()),
            api.request("companies/currencies.php?" + companyQuery()),
            api.request("periods/list.php?" + companyQuery()),
            api.request("assets/list.php?" + companyQuery()),
        ]);
        if (!accountRes.ok || !periodRes.ok || !assetRes.ok) {
            showAlert("No se pudieron cargar los datos de activos.", "error");
            return;
        }
        accounts = accountRes.data.accounts || [];
        currencies = currencyRes.ok ? (currencyRes.data.currencies || []) : [];
        periods = periodRes.data.periods || [];
        fillCurrencies();
        fillPeriods();
        fillAccountSelect("asset_account_id", function (account) {
            return Number(account.is_postable) === 1 && Number(account.is_active) === 1 && Number(account.is_monetary) === 0;
        }, "1.2.01.001");
        fillAccountSelect("accum_account_id", function (account) {
            return Number(account.is_postable) === 1 && Number(account.is_active) === 1;
        }, "1.2.01.002");
        fillAccountSelect("expense_account_id", function (account) {
            return Number(account.is_postable) === 1 && Number(account.is_active) === 1;
        }, "6.1.01");
        setWriteEnabled();
        if (!document.getElementById("acquisition_date").value) {
            document.getElementById("acquisition_date").value = todayDisplay();
        }
        render(assetRes.data.assets || []);
    }

    assetForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const isoDate = readIsoDate("acquisition_date");
        const cost = format.parseAmountInput(document.getElementById("cost_orig").value);
        const residual = format.parseAmountInput(document.getElementById("residual_value").value);
        const life = String(document.getElementById("useful_life_months").value || "").trim();
        if (!isoDate) {
            showAlert("La fecha de adquisición debe estar en dd/mm/aaaa.", "error");
            return;
        }
        if (!cost || residual === "") {
            showAlert("Costo y valor residual deben ser decimales válidos.", "error");
            return;
        }
        if (!/^\d+$/.test(life) || Number(life) <= 0) {
            showAlert("La vida útil debe ser un entero de meses mayor que cero.", "error");
            return;
        }
        const payload = {
            company_id: api.selectedCompanyId(),
            asset_code: document.getElementById("asset_code").value.trim(),
            name: document.getElementById("asset_name").value.trim(),
            acquisition_date: isoDate,
            currency_code: document.getElementById("currency_code").value,
            cost_orig: cost,
            residual_value: residual,
            useful_life_months: Number(life),
            asset_account_id: document.getElementById("asset_account_id").value,
            accum_account_id: document.getElementById("accum_account_id").value,
            expense_account_id: document.getElementById("expense_account_id").value,
        };
        const rate = format.parseAmountInput(document.getElementById("fx_rate_to_ves").value);
        if (rate) {
            payload.fx_rate_to_ves = rate;
        }
        const result = await api.request("assets/create.php", {
            method: "POST",
            body: payload,
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo crear el activo.", "error");
            return;
        }
        assetForm.reset();
        document.getElementById("residual_value").value = "0,00";
        showAlert("Activo fijo creado.", "ok");
        await loadAll();
    });

    deprForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const result = await api.request("assets/depreciate.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                period_id: document.getElementById("period_id").value,
                publish: true,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo ejecutar la depreciación.", "error");
            return;
        }
        const created = result.data.created || [];
        const replayed = result.data.replayed || [];
        deprResult.textContent = result.data.idempotent_replay
            ? "La depreciación de este período ya estaba registrada. No se duplicó el asiento."
            : "Depreciación ejecutada. Nuevos: " + created.length + ". Ya existentes: " + replayed.length + ".";
        showAlert(deprResult.textContent, "ok");
        await loadAll();
    });

    window.ContariaShell.mountShell("activos.php").then(loadAll);
})();
