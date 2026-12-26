(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const reportBody = document.getElementById("report-body");
    const cuadreBox = document.getElementById("cuadre");
    const revisarBox = document.getElementById("revisar-contador");
    const reportType = document.getElementById("report_type");

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    function companyQuery() {
        return "company_id=" + encodeURIComponent(api.selectedCompanyId());
    }

    function money(value) {
        return format.formatAmount(value, 2);
    }

    function canWriteSnapshot() {
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        return role === "ADMIN" || role === "CONTADOR";
    }

    function showRevisar(notes) {
        if (!notes || !notes.length) {
            revisarBox.classList.add("hidden");
            revisarBox.textContent = "";
            return;
        }
        revisarBox.classList.remove("hidden");
        revisarBox.textContent = notes.join(" ");
    }

    function setActiveTab(type) {
        reportType.value = type;
        document.querySelectorAll("#report-tabs [data-report]").forEach(function (button) {
            const active = button.getAttribute("data-report") === type;
            button.classList.toggle("btn-secondary", !active);
            button.setAttribute("aria-selected", active ? "true" : "false");
        });
        document.getElementById("save-snapshot").disabled = !canWriteSnapshot();
    }

    async function loadFilters() {
        const companyId = api.selectedCompanyId();
        if (!companyId) {
            showAlert("Seleccione una empresa antes de consultar reportes.", "error");
            return;
        }
        const [periodRes, accountRes] = await Promise.all([
            api.request("periods/list.php?" + companyQuery()),
            api.request("accounts/list.php?" + companyQuery()),
        ]);
        if (!periodRes.ok || !accountRes.ok) {
            showAlert("No se pudieron cargar los filtros.", "error");
            return;
        }
        document.getElementById("period_id").innerHTML = (periodRes.data.periods || []).map(function (period) {
            return "<option value=\"" + period.id + "\">" + period.fiscal_month + "/" + period.fiscal_year + " — " + period.status + "</option>";
        }).join("");
        document.getElementById("account_id").innerHTML = (accountRes.data.accounts || [])
            .filter(function (account) { return Number(account.is_postable) === 1; })
            .map(function (account) {
                return "<option value=\"" + account.id + "\">" + account.code + " — " + format.titleCase(account.name) + "</option>";
            }).join("");
        if (!document.getElementById("as_of").value) {
            const now = new Date();
            document.getElementById("as_of").value =
                String(now.getDate()).padStart(2, "0") + "/" +
                String(now.getMonth() + 1).padStart(2, "0") + "/" +
                now.getFullYear();
        }
        setActiveTab(reportType.value || "diario");
    }

    function renderDiario(data) {
        document.getElementById("report-title").textContent = "Libro Diario";
        showRevisar([]);
        cuadreBox.textContent = "Débitos " + money(data.debit_total_ves) + " · Créditos " + money(data.credit_total_ves) +
            " · Cuadre: " + (data.balanced ? "Sí" : "No");
        let html = "<table class=\"table-compact\"><thead><tr><th>Fecha</th><th>Número</th><th>Cuenta</th><th>Moneda</th><th>Tasa</th><th>Débito VES</th><th>Crédito VES</th></tr></thead><tbody>";
        (data.entries || []).forEach(function (entry) {
            (entry.lines || []).forEach(function (line) {
                html += "<tr>" +
                    "<td>" + format.formatDate(entry.entry_date) + "</td>" +
                    "<td>" + (entry.entry_number || "—") + "</td>" +
                    "<td>" + line.account_code + " " + format.titleCase(line.account_name) + "</td>" +
                    "<td>" + line.currency_code + " " + money(line.amount_orig) + "</td>" +
                    "<td>" + format.formatAmount(line.fx_rate_to_ves, 6) + "</td>" +
                    "<td>" + money(line.debit_ves) + "</td>" +
                    "<td>" + money(line.credit_ves) + "</td>" +
                    "</tr>";
            });
        });
        html += "</tbody></table>";
        reportBody.innerHTML = html;
    }

    function renderMayor(data) {
        document.getElementById("report-title").textContent = "Libro Mayor";
        showRevisar([]);
        cuadreBox.textContent = "Débitos " + money(data.debit_total_ves) + " · Créditos " + money(data.credit_total_ves) +
            " · Saldo " + money(data.balance_ves);
        let html = "<table class=\"table-compact\"><thead><tr><th>Fecha</th><th>Número</th><th>Descripción</th><th>Débito VES</th><th>Crédito VES</th><th>Saldo VES</th></tr></thead><tbody>";
        (data.movements || []).forEach(function (row) {
            html += "<tr>" +
                "<td>" + format.formatDate(row.entry_date) + "</td>" +
                "<td>" + (row.entry_number || "—") + "</td>" +
                "<td>" + (row.entry_description || "") + "</td>" +
                "<td>" + money(row.debit_ves) + "</td>" +
                "<td>" + money(row.credit_ves) + "</td>" +
                "<td>" + money(row.balance_ves) + "</td>" +
                "</tr>";
        });
        html += "</tbody></table>";
        reportBody.innerHTML = html;
    }

    function renderComprobacion(data) {
        document.getElementById("report-title").textContent = "Balance De Comprobación";
        showRevisar([]);
        cuadreBox.textContent = "Débitos " + money(data.debit_total_ves) + " · Créditos " + money(data.credit_total_ves) +
            " · Cuadre: " + (data.balanced ? "Sí" : "No");
        let html = "<table class=\"table-compact\"><thead><tr><th>Código</th><th>Cuenta</th><th>Débitos</th><th>Créditos</th><th>Saldo</th></tr></thead><tbody>";
        (data.rows || []).forEach(function (row) {
            html += "<tr>" +
                "<td>" + row.code + "</td>" +
                "<td class=\"title-case\">" + format.titleCase(row.name) + "</td>" +
                "<td>" + money(row.debit_total_ves) + "</td>" +
                "<td>" + money(row.credit_total_ves) + "</td>" +
                "<td>" + money(row.balance_ves) + "</td>" +
                "</tr>";
        });
        html += "</tbody></table>";
        reportBody.innerHTML = html;
    }

    function renderLibro(data, title) {
        document.getElementById("report-title").textContent = title;
        showRevisar(data.revisar_contador || []);
        cuadreBox.textContent =
            "Base " + money(data.subtotal_ves) +
            " · IVA " + money(data.tax_ves) +
            " · Total " + money(data.total_ves);
        let html = "<table class=\"table-compact\"><thead><tr><th>Fecha</th><th>Número</th><th>RIF</th><th>Tercero</th><th>Moneda</th><th>Base</th><th>IVA</th><th>Total</th><th>Saldo</th><th>Estado</th></tr></thead><tbody>";
        (data.rows || []).forEach(function (row) {
            html += "<tr>" +
                "<td>" + format.formatDate(row.invoice_date) + "</td>" +
                "<td>" + row.invoice_number + "</td>" +
                "<td>" + row.rif + "</td>" +
                "<td class=\"title-case\">" + format.titleCase(row.legal_name) + "</td>" +
                "<td>" + row.currency_code + "</td>" +
                "<td>" + money(row.subtotal_ves) + "</td>" +
                "<td>" + money(row.tax_ves) + "</td>" +
                "<td>" + money(row.total_ves) + "</td>" +
                "<td>" + money(row.balance_orig) + "</td>" +
                "<td>" + row.status + "</td>" +
                "</tr>";
        });
        html += "</tbody></table>";
        reportBody.innerHTML = html;
    }

    function renderAntiguedad(data, title) {
        document.getElementById("report-title").textContent = title;
        showRevisar(data.revisar_contador || []);
        cuadreBox.textContent = "Corte " + format.formatDate(data.as_of) + " · Saldo VES " + money(data.balance_ves);
        let html = "<table class=\"table-compact\"><thead><tr><th>Fecha</th><th>Número</th><th>RIF</th><th>Tercero</th><th>Días</th><th>Tramo</th><th>Saldo original</th><th>Saldo VES</th><th>Estado</th></tr></thead><tbody>";
        (data.rows || []).forEach(function (row) {
            html += "<tr>" +
                "<td>" + format.formatDate(row.invoice_date) + "</td>" +
                "<td>" + row.invoice_number + "</td>" +
                "<td>" + row.rif + "</td>" +
                "<td class=\"title-case\">" + format.titleCase(row.legal_name) + "</td>" +
                "<td>" + row.days + "</td>" +
                "<td>" + row.bucket + "</td>" +
                "<td>" + money(row.balance_orig) + " " + row.currency_code + "</td>" +
                "<td>" + money(row.balance_ves) + "</td>" +
                "<td>" + row.status + "</td>" +
                "</tr>";
        });
        html += "</tbody></table>";
        reportBody.innerHTML = html;
    }

    function renderCierre(data, title, amountKey) {
        document.getElementById("report-title").textContent = title;
        showRevisar(data.revisar_contador || []);
        if (title === "Balance General") {
            cuadreBox.textContent = "Activo " + money(data.activo_ves) +
                " · Pasivo y patrimonio " + money(data.pasivo_patrimonio_ves) +
                " · Resultado " + money(data.resultado_ves) +
                " · Cuadre: " + (data.balanced ? "Sí" : "No") +
                " · Corte " + format.formatDate(data.as_of);
        } else if (title === "Estado De Resultados") {
            cuadreBox.textContent = "Ingresos " + money(data.ingresos_ves) +
                " · Costos " + money(data.costos_ves) +
                " · Gastos " + money(data.egresos_ves) +
                " · Resultado " + money(data.resultado_ves);
        } else {
            cuadreBox.textContent = "Débitos " + money(data.debit_total_ves) +
                " · Créditos " + money(data.credit_total_ves) +
                " · Cuadre: " + (data.balanced ? "Sí" : "No") +
                " · Corte " + format.formatDate(data.as_of);
        }
        let html = "<table class=\"table-compact\"><thead><tr><th>Código</th><th>Cuenta</th><th>Tipo</th>";
        if (amountKey === "inventario") {
            html += "<th>Débitos</th><th>Créditos</th><th>Saldo</th></tr></thead><tbody>";
            (data.rows || []).forEach(function (row) {
                html += "<tr>" +
                    "<td>" + row.code + "</td>" +
                    "<td class=\"title-case\">" + format.titleCase(row.name) + "</td>" +
                    "<td>" + row.account_type + "</td>" +
                    "<td>" + money(row.debit_total_ves) + "</td>" +
                    "<td>" + money(row.credit_total_ves) + "</td>" +
                    "<td>" + money(row.balance_ves) + "</td>" +
                    "</tr>";
            });
        } else {
            html += "<th>Monto VES</th></tr></thead><tbody>";
            (data.rows || []).forEach(function (row) {
                html += "<tr>" +
                    "<td>" + row.code + "</td>" +
                    "<td class=\"title-case\">" + format.titleCase(row.name) + "</td>" +
                    "<td>" + row.account_type + "</td>" +
                    "<td>" + money(row.amount_ves) + "</td>" +
                    "</tr>";
            });
        }
        html += "</tbody></table>";
        reportBody.innerHTML = html;
    }

    function renderExportacion(data) {
        document.getElementById("report-title").textContent = "Exportación De La Empresa";
        showRevisar(data.revisar_contador || []);
        const counts = [
            ["Cuentas", (data.accounts || []).length],
            ["Asientos", (data.journal_entries || []).length],
            ["Terceros", (data.parties || []).length],
            ["Facturas", (data.invoices || []).length],
            ["Pagos", (data.payments || []).length],
            ["Bancos", (data.bank_accounts || []).length],
            ["Activos", (data.fixed_assets || []).length],
            ["Presupuestos", (data.budgets || []).length],
        ];
        cuadreBox.textContent = "Empresa " + ((data.company && data.company.legal_name) || "");
        let html = "<table class=\"table-compact\"><thead><tr><th>Sección</th><th>Registros</th></tr></thead><tbody>";
        counts.forEach(function (row) {
            html += "<tr><td>" + row[0] + "</td><td>" + row[1] + "</td></tr>";
        });
        html += "</tbody></table>";
        reportBody.innerHTML = html;
    }

    function reportEndpoint(type, formatName) {
        const periodId = document.getElementById("period_id").value;
        const formatQuery = formatName ? "&format=" + encodeURIComponent(formatName) : "";
        if (type === "balance_general") {
            return "reports/balance_general.php?" + companyQuery() + "&period_id=" + encodeURIComponent(periodId) + formatQuery;
        }
        if (type === "estado_resultados") {
            return "reports/estado_resultados.php?" + companyQuery() + "&period_id=" + encodeURIComponent(periodId) + formatQuery;
        }
        if (type === "inventarios_balances") {
            return "reports/inventarios_balances.php?" + companyQuery() + "&period_id=" + encodeURIComponent(periodId) + formatQuery;
        }
        if (type === "exportacion") {
            return "reports/export_company.php?" + companyQuery() + (formatName ? "&format=" + encodeURIComponent(formatName) : "");
        }
        return "";
    }

    async function downloadReport(formatName) {
        const type = reportType.value;
        const endpoint = reportEndpoint(type, formatName);
        if (!endpoint) {
            showAlert("La exportación CSV/Excel está disponible para Balance General, Estado de Resultados, Inventarios y Balances y Exportación.", "error");
            return;
        }
        const response = await fetch(api.apiUrl(endpoint), { credentials: "include" });
        if (!response.ok) {
            showAlert("No se pudo exportar el reporte.", "error");
            return;
        }
        const blob = await response.blob();
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.download = type + (formatName === "CSV" ? ".csv" : ".xlsx");
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    }

    async function runReport() {
        const type = reportType.value;
        const periodId = document.getElementById("period_id").value;
        let result;
        if (type === "diario") {
            result = await api.request("reports/diario.php?" + companyQuery() + "&period_id=" + encodeURIComponent(periodId));
            if (result.ok) {
                renderDiario(result.data);
            }
        } else if (type === "mayor") {
            const accountId = document.getElementById("account_id").value;
            result = await api.request(
                "reports/mayor.php?" + companyQuery() +
                "&period_id=" + encodeURIComponent(periodId) +
                "&account_id=" + encodeURIComponent(accountId)
            );
            if (result.ok) {
                renderMayor(result.data);
            }
        } else if (type === "comprobacion") {
            result = await api.request("reports/comprobacion.php?" + companyQuery() + "&period_id=" + encodeURIComponent(periodId));
            if (result.ok) {
                renderComprobacion(result.data);
            }
        } else if (type === "compras" || type === "ventas") {
            const endpoint = type === "compras" ? "reports/libro_compras.php" : "reports/libro_ventas.php";
            result = await api.request(endpoint + "?" + companyQuery() + "&period_id=" + encodeURIComponent(periodId));
            if (result.ok) {
                renderLibro(result.data, type === "compras" ? "Libro De Compras" : "Libro De Ventas");
            }
        } else if (type === "balance_general") {
            result = await api.request(reportEndpoint(type));
            if (result.ok) {
                renderCierre(result.data, "Balance General", "cierre");
            }
        } else if (type === "estado_resultados") {
            result = await api.request(reportEndpoint(type));
            if (result.ok) {
                renderCierre(result.data, "Estado De Resultados", "cierre");
            }
        } else if (type === "inventarios_balances") {
            result = await api.request(reportEndpoint(type));
            if (result.ok) {
                renderCierre(result.data, "Inventarios Y Balances", "inventario");
            }
        } else if (type === "exportacion") {
            result = await api.request(reportEndpoint(type));
            if (result.ok) {
                renderExportacion(result.data);
            }
        } else {
            const asOf = format.toIsoDate(document.getElementById("as_of").value);
            const ledger = type === "antiguedad_cxp" ? "CXP" : "CXC";
            result = await api.request(
                "reports/antiguedad.php?" + companyQuery() +
                "&ledger=" + encodeURIComponent(ledger) +
                "&as_of=" + encodeURIComponent(asOf)
            );
            if (result.ok) {
                renderAntiguedad(result.data, ledger === "CXP" ? "Antigüedad CxP" : "Antigüedad CxC");
            }
        }
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo consultar el reporte.", "error");
        }
    }

    document.querySelectorAll("#report-tabs [data-report]").forEach(function (button) {
        button.addEventListener("click", function () {
            setActiveTab(button.getAttribute("data-report"));
        });
    });
    reportType.addEventListener("change", function () {
        setActiveTab(reportType.value);
    });
    document.getElementById("run-report").addEventListener("click", runReport);
    document.getElementById("export-csv").addEventListener("click", function () {
        downloadReport("CSV");
    });
    document.getElementById("export-xlsx").addEventListener("click", function () {
        downloadReport("XLSX");
    });
    document.getElementById("save-snapshot").addEventListener("click", async function () {
        if (!canWriteSnapshot()) {
            showAlert("El rol no autoriza guardar el snapshot de cierre.", "error");
            return;
        }
        const result = await api.request("reports/closing_snapshot.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                period_id: document.getElementById("period_id").value,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo guardar el snapshot.", "error");
            return;
        }
        showAlert(result.data.idempotent_replay
            ? "El snapshot de este período ya estaba guardado."
            : "Snapshot de cierre guardado.", "ok");
    });

    window.ContariaShell.mountShell("reportes.php").then(loadFilters);
})();
