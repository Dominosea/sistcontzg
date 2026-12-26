(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const form = document.getElementById("invoice-form");
    const linesBox = document.getElementById("invoice-lines");
    const invoicesBody = document.getElementById("invoices-body");
    let parties = [];
    let periods = [];
    let currencies = [];
    let invoices = [];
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

    function partyName(partyId) {
        const party = parties.find(function (row) {
            return row.id === partyId;
        });
        return party ? party.rif + " — " + format.titleCase(party.legal_name) : partyId;
    }

    function eligibleParties() {
        const type = document.getElementById("invoice_type").value;
        return parties.filter(function (party) {
            if (Number(party.is_active) !== 1) {
                return false;
            }
            if (type === "VENTA") {
                return party.party_type === "CLIENTE" || party.party_type === "AMBOS";
            }
            return party.party_type === "PROVEEDOR" || party.party_type === "AMBOS";
        });
    }

    function fillParties() {
        const select = document.getElementById("party_id");
        const selected = select.value;
        const rows = eligibleParties();
        select.innerHTML = rows.map(function (party) {
            return "<option value=\"" + party.id + "\">" + party.rif + " — " + format.titleCase(party.legal_name) + "</option>";
        }).join("");
        if (selected && rows.some(function (party) { return party.id === selected; })) {
            select.value = selected;
        } else if (rows.length) {
            select.value = rows[0].id;
        }
    }

    function fillPeriods() {
        document.getElementById("period_id").innerHTML = periods.filter(function (period) {
            return period.status === "ABIERTO";
        }).map(function (period) {
            return "<option value=\"" + period.id + "\">" + String(period.fiscal_month).padStart(2, "0") + "/" + period.fiscal_year + " — " + period.status + "</option>";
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

    function addLine() {
        const row = document.createElement("div");
        row.className = "invoice-line";
        row.innerHTML =
            "<label>Descripción<input class=\"line-desc\" required></label>" +
            "<label>Cantidad<input class=\"line-qty\" inputmode=\"decimal\" placeholder=\"0,00\" value=\"1,00\"></label>" +
            "<label>Precio<input class=\"line-price\" inputmode=\"decimal\" placeholder=\"0,00\"></label>" +
            "<label>IVA<select class=\"line-tax\"><option value=\"\">Sin IVA</option><option value=\"IVA\">IVA</option></select></label>" +
            "<button class=\"btn btn-secondary line-remove\" type=\"button\">Quitar</button>";
        linesBox.appendChild(row);
        if (!canWrite) {
            Array.prototype.forEach.call(row.querySelectorAll("input, select, button"), function (field) {
                field.disabled = true;
            });
        }
    }

    function collectLines() {
        return Array.from(linesBox.querySelectorAll(".invoice-line")).map(function (row) {
            const tax = row.querySelector(".line-tax").value;
            const line = {
                description: row.querySelector(".line-desc").value.trim(),
                quantity: format.parseAmountInput(row.querySelector(".line-qty").value),
                unit_price_orig: format.parseAmountInput(row.querySelector(".line-price").value),
            };
            if (tax) {
                line.tax_code = tax;
            }
            return line;
        });
    }

    function renderInvoices() {
        if (!invoices.length) {
            invoicesBody.innerHTML = "<tr><td colspan=\"8\" class=\"muted\">No hay facturas registradas.</td></tr>";
            return;
        }
        invoicesBody.innerHTML = invoices.map(function (invoice) {
            return (
                "<tr>" +
                "<td>" + format.formatDate(invoice.invoice_date) + "</td>" +
                "<td>" + invoice.invoice_type + "</td>" +
                "<td>" + invoice.invoice_number + "</td>" +
                "<td>" + partyName(invoice.party_id) + "</td>" +
                "<td>" + invoice.currency_code + "</td>" +
                "<td>" + format.formatAmount(invoice.total_orig, 2) + "</td>" +
                "<td>" + format.formatAmount(invoice.balance_orig, 2) + "</td>" +
                "<td><span class=\"badge\">" + invoice.status + "</span></td>" +
                "</tr>"
            );
        }).join("");
    }

    function setWriteEnabled() {
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        canWrite = role === "ADMIN" || role === "CONTADOR" || role === "OPERADOR";
        Array.prototype.forEach.call(form.elements, function (field) {
            field.disabled = !canWrite;
        });
        document.getElementById("add-invoice-line").disabled = !canWrite;
    }

    async function loadAll() {
        if (!api.selectedCompanyId()) {
            showAlert("Seleccione una empresa antes de trabajar facturas.", "error");
            return;
        }
        const [partyRes, periodRes, currencyRes, invoiceRes] = await Promise.all([
            api.request("parties/list.php?" + companyQuery()),
            api.request("periods/list.php?" + companyQuery()),
            api.request("companies/currencies.php?" + companyQuery()),
            api.request("invoices/list.php?" + companyQuery()),
        ]);
        if (!partyRes.ok || !periodRes.ok || !invoiceRes.ok) {
            showAlert("No se pudieron cargar los datos de facturas.", "error");
            return;
        }
        parties = partyRes.data.parties || [];
        periods = periodRes.data.periods || [];
        currencies = currencyRes.ok ? (currencyRes.data.currencies || []) : [];
        invoices = invoiceRes.data.invoices || [];
        setWriteEnabled();
        fillParties();
        fillPeriods();
        fillCurrencies();
        if (!document.getElementById("invoice_date").value) {
            document.getElementById("invoice_date").value = todayDisplay();
        }
        if (!linesBox.children.length) {
            addLine();
        }
        setWriteEnabled();
        renderInvoices();
    }

    document.getElementById("invoice_type").addEventListener("change", fillParties);
    document.getElementById("add-invoice-line").addEventListener("click", addLine);
    linesBox.addEventListener("click", function (event) {
        if (event.target.classList.contains("line-remove") && linesBox.children.length > 1) {
            event.target.closest(".invoice-line").remove();
        }
    });

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const isoDate = readIsoDate("invoice_date");
        if (!isoDate) {
            showAlert("La fecha de la factura debe estar en dd/mm/aaaa.", "error");
            return;
        }
        const payload = {
            company_id: api.selectedCompanyId(),
            party_id: document.getElementById("party_id").value,
            period_id: document.getElementById("period_id").value,
            invoice_type: document.getElementById("invoice_type").value,
            invoice_number: document.getElementById("invoice_number").value.trim(),
            invoice_date: isoDate,
            currency_code: document.getElementById("currency_code").value,
            publish: true,
            lines: collectLines(),
        };
        const rate = format.parseAmountInput(document.getElementById("fx_rate_to_ves").value);
        if (rate) {
            payload.fx_rate_to_ves = rate;
        }
        const result = await api.request("invoices/create.php", {
            method: "POST",
            body: payload,
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo crear la factura.", "error");
            return;
        }
        showAlert("Factura publicada.", "ok");
        document.getElementById("invoice_number").value = "";
        linesBox.innerHTML = "";
        addLine();
        await loadAll();
    });

    window.ContariaShell.mountShell("facturas.php").then(loadAll);
})();
