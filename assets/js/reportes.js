(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const reportBody = document.getElementById("report-body");
    const cuadreBox = document.getElementById("cuadre");
    const revisarBox = document.getElementById("revisar-contador");
    const reportType = document.getElementById("report_type");
    const REPORTS = [
        { type: "diario", group: "contables", label: "Libro Diario" },
        { type: "mayor", group: "contables", label: "Libro Mayor" },
        { type: "comprobacion", group: "contables", label: "Balance De Comprobación" },
        { type: "compras", group: "fiscales", label: "Libro De Compras" },
        { type: "ventas", group: "fiscales", label: "Libro De Ventas" },
        { type: "antiguedad_cxc", group: "fiscales", label: "Antigüedad CxC" },
        { type: "antiguedad_cxp", group: "fiscales", label: "Antigüedad CxP" },
        { type: "balance_general", group: "cierre", label: "Balance General" },
        { type: "estado_resultados", group: "cierre", label: "Estado De Resultados" },
        { type: "inventarios_balances", group: "cierre", label: "Inventarios Y Balances" },
        { type: "inpc", group: "inflacion", label: "Índices INPC" },
        { type: "exportacion", group: "inflacion", label: "Exportación" },
    ];
    let currentGroup = "contables";

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    function reportMeta(type) {
        return REPORTS.find(function (item) { return item.type === type; }) || REPORTS[0];
    }

    function companyQuery() {
        return "company_id=" + encodeURIComponent(api.selectedCompanyId());
    }

    function money(value) {
        return format.formatAmount(value, 2);
    }

    function canWriteClosing() {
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

    function fillIndexSelects(indices) {
        const options = (indices || []).map(function (row) {
            const iso = String(row.index_date || "").slice(0, 10);
            return "<option value=\"" + iso + "\">" + format.formatDate(iso) + " — " + format.formatAmount(row.inpc_value, 6) + "</option>";
        }).join("");
        document.getElementById("origin_index_date").innerHTML = options;
        document.getElementById("closing_index_date").innerHTML = options;
        const closing = document.getElementById("closing_index_date");
        if (closing.options.length) {
            closing.selectedIndex = closing.options.length - 1;
        }
    }

    function syncFilterVisibility(type) {
        const isMayor = type === "mayor";
        const isAging = type === "antiguedad_cxc" || type === "antiguedad_cxp";
        const isInflation = currentGroup === "inflacion";
        const isClosing = currentGroup === "cierre";
        document.getElementById("account-wrap").classList.toggle("hidden", !isMayor);
        document.getElementById("as-of-wrap").classList.toggle("hidden", !isAging);
        document.getElementById("origin-wrap").classList.toggle("hidden", !isInflation);
        document.getElementById("closing-wrap").classList.toggle("hidden", !isInflation);
        document.getElementById("save-snapshot").classList.toggle("hidden", !isClosing);
        document.getElementById("run-inflation").classList.toggle("hidden", !isInflation);
        document.getElementById("save-snapshot").disabled = !canWriteClosing();
        document.getElementById("run-inflation").disabled = !canWriteClosing();
    }

    function setActiveGroup(group) {
        currentGroup = group;
        document.querySelectorAll("#report-groups [data-group]").forEach(function (button) {
            const active = button.getAttribute("data-group") === group;
            button.classList.toggle("btn-secondary", !active);
            button.setAttribute("aria-selected", active ? "true" : "false");
        });
        document.querySelectorAll("#report-tabs [data-report]").forEach(function (button) {
            button.classList.toggle("hidden", button.getAttribute("data-group") !== group);
        });
        const visible = REPORTS.filter(function (item) { return item.group === group; });
        reportType.innerHTML = visible.map(function (item) {
            return "<option value=\"" + item.type + "\" data-group=\"" + item.group + "\">" + item.label + "</option>";
        }).join("");
        const current = reportMeta(reportType.value);
        const nextType = current.group === group ? current.type : visible[0].type;
        setActiveTab(nextType);
    }

    function setActiveTab(type) {
        const meta = reportMeta(type);
        if (meta.group !== currentGroup) {
            currentGroup = meta.group;
            setActiveGroup(meta.group);
            return;
        }
        reportType.value = meta.type;
        document.querySelectorAll("#report-tabs [data-report]").forEach(function (button) {
            const active = button.getAttribute("data-report") === meta.type;
            button.classList.toggle("btn-secondary", !active);
            button.setAttribute("aria-selected", active ? "true" : "false");
        });
        syncFilterVisibility(meta.type);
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
        const indicesRes = await api.request("inflation/index_list.php?" + companyQuery());
        if (indicesRes.ok) {
            fillIndexSelects(indicesRes.data.indices || []);
        }
        setActiveGroup(currentGroup || "contables");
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

    function renderInpc(data) {
        document.getElementById("report-title").textContent = "Índices INPC";
        showRevisar(data.revisar_contador || []);
        const rows = data.indices || [];
        fillIndexSelects(rows);
        cuadreBox.textContent = "Índices cargados: " + rows.length;
        let html = "<table class=\"table-compact\"><thead><tr><th>Fecha</th><th>INPC</th><th>Fuente</th><th>Notas</th></tr></thead><tbody>";
        rows.forEach(function (row) {
            html += "<tr>" +
                "<td>" + format.formatDate(row.index_date) + "</td>" +
                "<td>" + format.formatAmount(row.inpc_value, 6) + "</td>" +
                "<td>" + (row.source_ref || "") + "</td>" +
                "<td>" + (row.notes || "") + "</td>" +
                "</tr>";
        });
        html += "</tbody></table>";
        reportBody.innerHTML = html;
    }

    function renderInflacion(data) {
        document.getElementById("report-title").textContent = "Ajuste Por Inflación";
        showRevisar(data.revisar_contador || []);
        const run = data.run || {};
        cuadreBox.textContent = "Factor " + format.formatAmount(run.factor, 6) +
            " · Estado " + (run.status || "") +
            " · Origen " + format.formatDate(run.origin_index_date) +
            " · Cierre " + format.formatDate(run.closing_index_date);
        let html = "<table class=\"table-compact\"><thead><tr><th>Código</th><th>Cuenta</th><th>Monetaria</th><th>Histórico VES</th><th>Reexpresado VES</th><th>Diferencia VES</th></tr></thead><tbody>";
        (data.lines || []).forEach(function (line) {
            html += "<tr>" +
                "<td>" + (line.account_code || "") + "</td>" +
                "<td class=\"title-case\">" + format.titleCase(line.account_name || "") + "</td>" +
                "<td>" + (Number(line.is_monetary) === 1 ? "Sí" : "No") + "</td>" +
                "<td>" + money(line.historical_ves) + "</td>" +
                "<td>" + money(line.restated_ves) + "</td>" +
                "<td>" + money(line.difference_ves) + "</td>" +
                "</tr>";
        });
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
        } else if (type === "inpc") {
            result = await api.request("inflation/index_list.php?" + companyQuery());
            if (result.ok) {
                renderInpc(result.data);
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

    document.querySelectorAll("#report-groups [data-group]").forEach(function (button) {
        button.addEventListener("click", function () {
            setActiveGroup(button.getAttribute("data-group"));
        });
    });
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
    document.getElementById("run-inflation").addEventListener("click", async function () {
        if (!canWriteClosing()) {
            showAlert("El rol no autoriza ejecutar el ajuste por inflación.", "error");
            return;
        }
        const result = await api.request("inflation/run.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                period_id: document.getElementById("period_id").value,
                origin_index_date: document.getElementById("origin_index_date").value,
                closing_index_date: document.getElementById("closing_index_date").value,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo ejecutar el ajuste por inflación.", "error");
            return;
        }
        renderInflacion(result.data);
        showAlert(result.data.idempotent_replay
            ? "El ajuste por inflación de este período ya estaba calculado."
            : "Ajuste por inflación calculado.", "ok");
    });
    document.getElementById("save-snapshot").addEventListener("click", async function () {
        if (!canWriteClosing()) {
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
