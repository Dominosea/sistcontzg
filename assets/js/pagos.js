(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const form = document.getElementById("payment-form");
    const allocBody = document.getElementById("alloc-body");
    const resultSection = document.getElementById("payment-result");
    const resultBody = document.getElementById("payment-result-body");
    let parties = [];
    let periods = [];
    let currencies = [];
    let accounts = [];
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

    function eligibleParties() {
        const type = document.getElementById("payment_type").value;
        return parties.filter(function (party) {
            if (Number(party.is_active) !== 1) {
                return false;
            }
            if (type === "COBRO") {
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
        renderAllocations();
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

    function fillCashAccounts() {
        document.getElementById("cash_account_id").innerHTML = accounts.filter(function (account) {
            return Number(account.is_postable) === 1 && Number(account.is_active) === 1;
        }).map(function (account) {
            return "<option value=\"" + account.id + "\">" + account.code + " — " + format.titleCase(account.name) + "</option>";
        }).join("");
    }

    function openInvoices() {
        const partyId = document.getElementById("party_id").value;
        const currency = document.getElementById("currency_code").value;
        const paymentType = document.getElementById("payment_type").value;
        const invoiceType = paymentType === "COBRO" ? "VENTA" : "COMPRA";
        return invoices.filter(function (invoice) {
            return invoice.party_id === partyId
                && invoice.currency_code === currency
                && invoice.invoice_type === invoiceType
                && (invoice.status === "OPEN" || invoice.status === "PARTIAL");
        });
    }

    function renderAllocations() {
        const rows = openInvoices();
        if (!rows.length) {
            allocBody.innerHTML = "<tr><td colspan=\"6\" class=\"muted\">No hay facturas abiertas para este tercero y moneda.</td></tr>";
            return;
        }
        allocBody.innerHTML = rows.map(function (invoice) {
            return (
                "<tr data-invoice=\"" + invoice.id + "\">" +
                "<td>" + invoice.invoice_number + "</td>" +
                "<td>" + format.formatAmount(invoice.balance_orig, 2) + " " + invoice.currency_code + "</td>" +
                "<td><input class=\"alloc-cash\" inputmode=\"decimal\" placeholder=\"0,00\"></td>" +
                "<td><input class=\"alloc-iva\" inputmode=\"decimal\" placeholder=\"0,00\"></td>" +
                "<td><input class=\"alloc-islr\" inputmode=\"decimal\" placeholder=\"0,00\"></td>" +
                "<td><input class=\"alloc-igtf\" inputmode=\"decimal\" placeholder=\"0,00\"></td>" +
                "</tr>"
            );
        }).join("");
    }

    function collectAllocations() {
        const allocations = [];
        Array.prototype.forEach.call(allocBody.querySelectorAll("tr[data-invoice]"), function (row) {
            const invoiceId = row.getAttribute("data-invoice");
            [
                ["alloc-cash", "cash"],
                ["alloc-iva", "withholding_iva"],
                ["alloc-islr", "withholding_islr"],
                ["alloc-igtf", "igtf"],
            ].forEach(function (pair) {
                const amount = format.parseAmountInput(row.querySelector("." + pair[0]).value);
                if (amount) {
                    allocations.push({
                        invoice_id: invoiceId,
                        allocation_type: pair[1],
                        amount_orig: amount,
                    });
                }
            });
        });
        return allocations;
    }

    function renderPayment(payment) {
        const allocations = payment.allocations || [];
        let html =
            "<p><strong>Tipo:</strong> " + payment.payment_type +
            " · <strong>Fecha:</strong> " + format.formatDate(payment.payment_date) +
            " · <strong>Monto:</strong> " + format.formatAmount(payment.amount_orig, 2) + " " + payment.currency_code + "</p>" +
            "<div class=\"table-wrap\"><table class=\"table-compact\"><thead><tr>" +
            "<th>Tipo</th><th>Monto original</th><th>Monto VES</th>" +
            "</tr></thead><tbody>";
        allocations.forEach(function (row) {
            html +=
                "<tr>" +
                "<td>" + row.allocation_type + "</td>" +
                "<td>" + format.formatAmount(row.amount_orig, 2) + "</td>" +
                "<td>" + format.formatAmount(row.amount_ves, 2) + "</td>" +
                "</tr>";
        });
        html += "</tbody></table></div>";
        resultBody.innerHTML = html;
        resultSection.classList.remove("hidden");
    }

    function setWriteEnabled() {
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        canWrite = role === "ADMIN" || role === "CONTADOR" || role === "OPERADOR";
        Array.prototype.forEach.call(form.elements, function (field) {
            field.disabled = !canWrite;
        });
    }

    async function loadAll() {
        if (!api.selectedCompanyId()) {
            showAlert("Seleccione una empresa antes de trabajar pagos.", "error");
            return;
        }
        const [partyRes, periodRes, currencyRes, accountRes, invoiceRes] = await Promise.all([
            api.request("parties/list.php?" + companyQuery()),
            api.request("periods/list.php?" + companyQuery()),
            api.request("companies/currencies.php?" + companyQuery()),
            api.request("accounts/list.php?" + companyQuery()),
            api.request("invoices/list.php?" + companyQuery()),
        ]);
        if (!partyRes.ok || !periodRes.ok || !accountRes.ok || !invoiceRes.ok) {
            showAlert("No se pudieron cargar los datos de pagos.", "error");
            return;
        }
        parties = partyRes.data.parties || [];
        periods = periodRes.data.periods || [];
        currencies = currencyRes.ok ? (currencyRes.data.currencies || []) : [];
        accounts = accountRes.data.accounts || [];
        invoices = invoiceRes.data.invoices || [];
        setWriteEnabled();
        fillParties();
        fillPeriods();
        fillCurrencies();
        fillCashAccounts();
        if (!document.getElementById("payment_date").value) {
            document.getElementById("payment_date").value = todayDisplay();
        }
        renderAllocations();
    }

    document.getElementById("payment_type").addEventListener("change", fillParties);
    document.getElementById("party_id").addEventListener("change", renderAllocations);
    document.getElementById("currency_code").addEventListener("change", renderAllocations);

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const isoDate = readIsoDate("payment_date");
        const amount = format.parseAmountInput(document.getElementById("amount_orig").value);
        if (!isoDate) {
            showAlert("La fecha del pago debe estar en dd/mm/aaaa.", "error");
            return;
        }
        if (!amount) {
            showAlert("El monto original debe ser un decimal válido.", "error");
            return;
        }
        const payload = {
            company_id: api.selectedCompanyId(),
            party_id: document.getElementById("party_id").value,
            period_id: document.getElementById("period_id").value,
            payment_type: document.getElementById("payment_type").value,
            payment_date: isoDate,
            currency_code: document.getElementById("currency_code").value,
            amount_orig: amount,
            cash_account_id: document.getElementById("cash_account_id").value,
            allocations: collectAllocations(),
        };
        const rate = format.parseAmountInput(document.getElementById("fx_rate_to_ves").value);
        if (rate) {
            payload.fx_rate_to_ves = rate;
        }
        const result = await api.request("payments/allocate.php", {
            method: "POST",
            body: payload,
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo asignar el pago.", "error");
            return;
        }
        showAlert("Pago asignado.", "ok");
        if (result.data.payment) {
            renderPayment(result.data.payment);
        }
        await loadAll();
    });

    window.ContariaShell.mountShell("pagos.php").then(loadAll);
})();
