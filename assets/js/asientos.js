(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const linesBox = document.getElementById("lines");
    const entriesBody = document.getElementById("entries-body");
    const periodsBody = document.getElementById("periods-body");
    const ratesBox = document.getElementById("rates-current");
    const detailSection = document.getElementById("entry-detail");
    const detailBody = document.getElementById("entry-detail-body");
    const balanceLight = document.getElementById("balance-light");
    const draftForm = document.getElementById("draft-form");
    const periodForm = document.getElementById("period-form");
    const rateForm = document.getElementById("manual-rate-form");
    let accounts = [];
    let periods = [];
    let rates = [];
    let currencies = [];
    let canJournalWrite = false;
    let canAdminWrite = false;

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    function companyQuery() {
        return "company_id=" + encodeURIComponent(api.selectedCompanyId());
    }

    function todayIso() {
        const now = new Date();
        const month = String(now.getMonth() + 1).padStart(2, "0");
        const day = String(now.getDate()).padStart(2, "0");
        return now.getFullYear() + "-" + month + "-" + day;
    }

    function readIsoDate(inputId) {
        const iso = format.toIsoDate(document.getElementById(inputId).value);
        return /^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso : "";
    }

    function postableAccounts() {
        return accounts.filter(function (account) {
            return Number(account.is_postable) === 1 && Number(account.is_active) === 1;
        });
    }

    function enabledCurrencies() {
        const order = { VES: 0, USD: 1, EUR: 2 };
        return currencies.filter(function (row) {
            return Number(row.is_enabled) === 1;
        }).sort(function (a, b) {
            return (order[a.currency_code] ?? 9) - (order[b.currency_code] ?? 9);
        });
    }

    function defaultCurrency() {
        const preferred = currencies.find(function (row) {
            return Number(row.is_enabled) === 1 && Number(row.is_default_input) === 1;
        });
        if (preferred) {
            return preferred.currency_code;
        }
        const enabled = enabledCurrencies();
        return enabled[0] ? enabled[0].currency_code : "VES";
    }

    function rateForDate(currency, isoDate) {
        if (currency === "VES") {
            return { rate_to_ves: "1.000000", rate_date: isoDate, source: "VES" };
        }
        if (!isoDate) {
            return null;
        }
        const matches = rates.filter(function (rate) {
            return rate.currency_code === currency && String(rate.rate_date) <= isoDate;
        }).sort(function (a, b) {
            const companyA = a.company_id ? 0 : 1;
            const companyB = b.company_id ? 0 : 1;
            if (companyA !== companyB) {
                return companyA - companyB;
            }
            if (a.rate_date === b.rate_date) {
                return String(b.created_at || "").localeCompare(String(a.created_at || ""));
            }
            return String(b.rate_date).localeCompare(String(a.rate_date));
        });
        return matches[0] || null;
    }

    function accountLabel(accountId) {
        const account = accounts.find(function (row) {
            return row.id === accountId;
        });
        return account ? account.code + " — " + format.titleCase(account.name) : accountId;
    }

    function accountOptions(selectedId) {
        return postableAccounts().map(function (account) {
            const selected = account.id === selectedId ? " selected" : "";
            return "<option value=\"" + account.id + "\"" + selected + ">" + account.code + " — " + format.titleCase(account.name) + "</option>";
        }).join("");
    }

    function currencyOptions(selectedCode) {
        return enabledCurrencies().map(function (row) {
            const selected = row.currency_code === selectedCode ? " selected" : "";
            return "<option value=\"" + row.currency_code + "\"" + selected + ">" + row.currency_code + "</option>";
        }).join("");
    }

    function normalizeDecimal(value) {
        const raw = String(value || "").trim();
        if (!raw) {
            return "";
        }
        if (raw.indexOf(",") >= 0) {
            return format.parseAmountInput(raw);
        }
        if (/^-?\d+(\.\d+)?$/.test(raw)) {
            return raw;
        }
        return format.parseAmountInput(raw);
    }

    function padScale(value, scale) {
        const raw = String(value || "0");
        const negative = raw.charAt(0) === "-";
        const absolute = negative ? raw.slice(1) : raw;
        const parts = absolute.split(".");
        const integerPart = parts[0] || "0";
        const fraction = ((parts[1] || "") + "0".repeat(scale)).slice(0, scale);
        return {
            negative: negative,
            digits: (integerPart + fraction).replace(/^0+(?=\d)/, "") || "0",
            scale: scale,
        };
    }

    function fromScaled(digits, scale, negative) {
        const padded = String(digits).padStart(scale + 1, "0");
        const integerPart = padded.slice(0, padded.length - scale) || "0";
        const fraction = scale ? padded.slice(padded.length - scale) : "";
        const value = scale ? integerPart + "." + fraction : integerPart;
        return negative && value !== "0." + "0".repeat(scale) && value !== "0" ? "-" + value : value;
    }

    function previewMul(amount, rate) {
        const parsedAmount = normalizeDecimal(amount);
        const parsedRate = normalizeDecimal(rate);
        if (!parsedAmount || !parsedRate) {
            return "";
        }
        const left = padScale(parsedAmount, 4);
        const right = padScale(parsedRate, 6);
        const product = (BigInt(left.digits) * BigInt(right.digits)).toString();
        const extra = 6;
        const padded = product.padStart(4 + extra + 1, "0");
        const head = padded.slice(0, padded.length - extra);
        const nextDigit = padded.charAt(padded.length - extra);
        let rounded = BigInt(head);
        if (nextDigit >= "5") {
            rounded += 1n;
        }
        return fromScaled(rounded.toString(), 4, left.negative !== right.negative);
    }

    function previewAdd(left, right) {
        const a = padScale(left || "0", 4);
        const b = padScale(right || "0", 4);
        const signedA = (a.negative ? -1n : 1n) * BigInt(a.digits);
        const signedB = (b.negative ? -1n : 1n) * BigInt(b.digits);
        const sum = signedA + signedB;
        return fromScaled((sum < 0n ? -sum : sum).toString(), 4, sum < 0n);
    }

    function previewSub(left, right) {
        const b = padScale(right || "0", 4);
        return previewAdd(left, fromScaled(b.digits, 4, !b.negative));
    }

    function previewCompare(left, right) {
        const a = padScale(left || "0", 4);
        const b = padScale(right || "0", 4);
        const signedA = (a.negative ? -1n : 1n) * BigInt(a.digits);
        const signedB = (b.negative ? -1n : 1n) * BigInt(b.digits);
        if (signedA === signedB) {
            return 0;
        }
        return signedA > signedB ? 1 : -1;
    }

    function absAmount(value) {
        return String(value || "0").replace(/^-/, "");
    }

    function lineRateValue(row) {
        const typed = normalizeDecimal(row.querySelector(".line-rate").value);
        if (typed) {
            return typed;
        }
        const isoDate = readIsoDate("entry_date");
        const resolved = rateForDate(row.querySelector(".line-currency").value, isoDate);
        return resolved ? resolved.rate_to_ves : "";
    }

    function addLine(preset) {
        const data = preset || {};
        const wrapper = document.createElement("div");
        wrapper.className = "journal-line line-row";
        const side = data.side === "CREDIT" ? "CREDIT" : "DEBIT";
        wrapper.innerHTML =
            "<label>Cuenta Imputable<select class=\"line-account\">" + accountOptions(data.account_id || "") + "</select></label>" +
            "<label>Moneda<select class=\"line-currency\">" + currencyOptions(data.currency_code || defaultCurrency()) + "</select></label>" +
            "<label>Monto Original<input class=\"line-amount\" inputmode=\"decimal\" placeholder=\"0,00\" value=\"" + (data.amount || "") + "\"></label>" +
            "<label>Tasa Por Fecha<input class=\"line-rate\" inputmode=\"decimal\" placeholder=\"0,000000\" value=\"" + (data.rate || "") + "\"></label>" +
            "<label>Debe/Haber<select class=\"line-side\"><option value=\"DEBIT\"" + (side === "DEBIT" ? " selected" : "") + ">Debe</option><option value=\"CREDIT\"" + (side === "CREDIT" ? " selected" : "") + ">Haber</option></select></label>" +
            "<label>Equivalente Bs<input class=\"line-ves\" readonly tabindex=\"-1\" value=\"\"></label>" +
            "<div class=\"journal-line__actions\">" +
            "<button type=\"button\" class=\"btn btn-secondary line-dup\">Duplicar</button>" +
            "<button type=\"button\" class=\"btn btn-secondary line-remove\">Borrar</button>" +
            "</div>";
        linesBox.appendChild(wrapper);
        refreshLine(wrapper, !data.rate);
        return wrapper;
    }

    function refreshLine(row, fillRate) {
        const isoDate = readIsoDate("entry_date");
        const currency = row.querySelector(".line-currency").value;
        const rateInput = row.querySelector(".line-rate");
        const resolved = rateForDate(currency, isoDate);
        if (fillRate) {
            rateInput.value = resolved ? format.formatAmount(resolved.rate_to_ves, 6) : "";
        }
        const amount = row.querySelector(".line-amount").value;
        const ves = previewMul(amount, lineRateValue(row));
        row.querySelector(".line-ves").value = ves ? format.formatAmount(ves, 2) : "";
        refreshBalance();
    }

    function refreshAllLines(fillRate) {
        linesBox.querySelectorAll(".line-row").forEach(function (row) {
            refreshLine(row, fillRate);
        });
    }

    function previewTotals() {
        let debit = "0.0000";
        let credit = "0.0000";
        linesBox.querySelectorAll(".line-row").forEach(function (row) {
            const ves = previewMul(row.querySelector(".line-amount").value, lineRateValue(row));
            if (!ves) {
                return;
            }
            if (row.querySelector(".line-side").value === "CREDIT") {
                credit = previewAdd(credit, ves);
            } else {
                debit = previewAdd(debit, ves);
            }
        });
        return { debit: debit, credit: credit, diff: previewSub(debit, credit) };
    }

    function refreshBalance() {
        const totals = previewTotals();
        const balanced = previewCompare(totals.debit, totals.credit) === 0 && previewCompare(totals.debit, "0") > 0;
        balanceLight.className = "balance-light " + (balanced ? "is-balanced" : "is-unbalanced");
        balanceLight.textContent =
            (balanced ? "Cuadrado" : "Descuadrado") +
            " · Debe " + format.formatAmount(totals.debit, 2) +
            " · Haber " + format.formatAmount(totals.credit, 2) +
            " · Diferencia " + format.formatAmount(absAmount(totals.diff), 2) +
            " · Vista previa, no es fuente de verdad.";
    }

    function readLine(row) {
        return {
            account_id: row.querySelector(".line-account").value,
            currency_code: row.querySelector(".line-currency").value,
            amount: row.querySelector(".line-amount").value,
            rate: row.querySelector(".line-rate").value,
            side: row.querySelector(".line-side").value,
        };
    }

    function collectLines() {
        return Array.from(linesBox.querySelectorAll(".line-row")).map(function (row) {
            const amount = normalizeDecimal(row.querySelector(".line-amount").value);
            const typedRate = normalizeDecimal(row.querySelector(".line-rate").value);
            const isoDate = readIsoDate("entry_date");
            const resolved = rateForDate(row.querySelector(".line-currency").value, isoDate);
            const line = {
                account_id: row.querySelector(".line-account").value,
                currency_code: row.querySelector(".line-currency").value,
                amount_orig: amount,
                side: row.querySelector(".line-side").value,
            };
            if (typedRate && (!resolved || String(resolved.rate_to_ves) !== typedRate)) {
                line.fx_rate_to_ves = typedRate;
            }
            return line;
        }).filter(function (line) {
            return line.amount_orig;
        });
    }

    function squareDifference() {
        const totals = previewTotals();
        if (previewCompare(totals.diff, "0") === 0) {
            showAlert("El asiento ya está cuadrado en la vista previa.", "ok");
            return;
        }
        const pending = absAmount(totals.diff);
        const side = previewCompare(totals.diff, "0") > 0 ? "CREDIT" : "DEBIT";
        let target = Array.from(linesBox.querySelectorAll(".line-row")).find(function (row) {
            return !normalizeDecimal(row.querySelector(".line-amount").value);
        });
        if (!target) {
            target = addLine({
                currency_code: "VES",
                side: side,
            });
        }
        target.querySelector(".line-currency").value = "VES";
        target.querySelector(".line-side").value = side;
        target.querySelector(".line-amount").value = format.formatAmount(pending, 2);
        target.querySelector(".line-rate").value = format.formatAmount("1", 6);
        refreshLine(target, false);
        showAlert("Contrapartida ajustada con el saldo pendiente en Bs. Revise la cuenta antes de guardar.", "ok");
    }

    function renderRates() {
        const isoDate = readIsoDate("entry_date") || todayIso();
        const enabled = enabledCurrencies();
        ratesBox.innerHTML = enabled.map(function (row) {
            const resolved = rateForDate(row.currency_code, isoDate);
            if (!resolved) {
                return "<div><strong>" + row.currency_code + "</strong> Sin tasa</div>";
            }
            const source = resolved.source && resolved.source !== "VES" ? " · " + resolved.source : "";
            const dateText = resolved.rate_date ? " · " + format.formatDate(resolved.rate_date) : "";
            return "<div><strong>" + row.currency_code + "</strong> " + format.formatAmount(resolved.rate_to_ves, 6) + dateText + source + "</div>";
        }).join("");
        const manualSelect = document.getElementById("manual_currency");
        const selected = manualSelect.value;
        manualSelect.innerHTML = enabled.filter(function (row) {
            return row.currency_code !== "VES";
        }).map(function (row) {
            return "<option value=\"" + row.currency_code + "\">" + row.currency_code + "</option>";
        }).join("");
        if (selected) {
            manualSelect.value = selected;
        }
    }

    function openPeriods() {
        return periods.filter(function (period) {
            return period.status === "ABIERTO";
        });
    }

    function renderPeriods() {
        periodsBody.innerHTML = periods.map(function (period) {
            return (
                "<tr>" +
                "<td>" + String(period.fiscal_month).padStart(2, "0") + "/" + period.fiscal_year + "</td>" +
                "<td>" + period.status + "</td>" +
                "<td>" + format.formatDate(period.closed_at) + "</td>" +
                "<td>" + format.formatDate(period.reopened_at) + "</td>" +
                "</tr>"
            );
        }).join("");
        const select = document.getElementById("period_id");
        const selected = select.value;
        const open = openPeriods();
        const options = (open.length ? open : periods).map(function (period) {
            return "<option value=\"" + period.id + "\">" + String(period.fiscal_month).padStart(2, "0") + "/" + period.fiscal_year + " — " + period.status + "</option>";
        }).join("");
        select.innerHTML = options;
        if (selected) {
            select.value = selected;
        }
        matchPeriodToDate();
    }

    function matchPeriodToDate() {
        const isoDate = readIsoDate("entry_date");
        if (!isoDate) {
            return;
        }
        const year = Number(isoDate.slice(0, 4));
        const month = Number(isoDate.slice(5, 7));
        const match = periods.find(function (period) {
            return Number(period.fiscal_year) === year && Number(period.fiscal_month) === month && period.status === "ABIERTO";
        });
        if (match) {
            document.getElementById("period_id").value = match.id;
        }
    }

    function renderEntries(entries) {
        entriesBody.innerHTML = entries.map(function (entry) {
            const canPublish = canJournalWrite && entry.status === "DRAFT";
            const canReverse = canJournalWrite && entry.status === "PUBLISHED";
            return (
                "<tr>" +
                "<td>" + (entry.entry_number || "—") + "</td>" +
                "<td>" + format.formatDate(entry.entry_date) + "</td>" +
                "<td>" + entry.entry_type + "</td>" +
                "<td>" + entry.description + "</td>" +
                "<td><span class=\"badge\">" + entry.status + "</span></td>" +
                "<td class=\"journal-entry-actions\">" +
                "<button class=\"btn btn-secondary\" data-detail=\"" + entry.id + "\">Detalle</button> " +
                (canPublish ? "<button class=\"btn\" data-post=\"" + entry.id + "\">Publicar</button> " : "") +
                (canReverse ? "<button class=\"btn btn-danger\" data-reverse=\"" + entry.id + "\">Revertir</button>" : "") +
                "</td>" +
                "</tr>"
            );
        }).join("");
    }

    function detailTotals(lines) {
        let debit = "0.0000";
        let credit = "0.0000";
        lines.forEach(function (line) {
            debit = previewAdd(debit, String(line.debit_ves || "0"));
            credit = previewAdd(credit, String(line.credit_ves || "0"));
        });
        return { debit: debit, credit: credit };
    }

    function renderDetail(entry) {
        const lines = entry.lines || [];
        const totals = detailTotals(lines);
        const balanced = previewCompare(totals.debit, totals.credit) === 0 && previewCompare(totals.debit, "0") > 0;
        const published = entry.status === "PUBLISHED" || entry.status === "REVERSED";
        let html =
            "<p><strong>Concepto:</strong> " + (entry.description || "") + "</p>" +
            "<p><strong>Fecha:</strong> " + format.formatDate(entry.entry_date) +
            " · <strong>Estado:</strong> " + entry.status +
            " · <strong>Número:</strong> " + (entry.entry_number || "—") + "</p>";
        if (published) {
            html += "<p class=\"muted\">Los asientos publicados son inmutables. No se pueden editar.</p>";
        }
        if (entry.status === "DRAFT") {
            html +=
                "<div class=\"balance-light " + (balanced ? "is-balanced" : "is-unbalanced") + "\" role=\"status\">" +
                (balanced ? "Cuadrado" : "Descuadrado") +
                " · Debe " + format.formatAmount(totals.debit, 2) +
                " · Haber " + format.formatAmount(totals.credit, 2) +
                "</div>";
            if (canJournalWrite) {
                html += "<div class=\"toolbar\"><button class=\"btn\" data-post=\"" + entry.id + "\"" + (balanced ? "" : " disabled") + ">Publicar</button></div>";
            }
        }
        if (canJournalWrite && entry.status === "PUBLISHED") {
            html += "<div class=\"toolbar\"><button class=\"btn btn-danger\" data-reverse=\"" + entry.id + "\">Revertir</button></div>";
        }
        html +=
            "<div class=\"table-wrap\"><table class=\"table-compact\"><thead><tr>" +
            "<th>Cuenta</th><th>Moneda original</th><th>Monto original</th><th>Tasa</th><th>Debe VES</th><th>Haber VES</th>" +
            "</tr></thead><tbody>";
        lines.forEach(function (line) {
            html +=
                "<tr>" +
                "<td>" + accountLabel(line.account_id) + "</td>" +
                "<td>" + line.currency_code + "</td>" +
                "<td>" + format.formatAmount(line.amount_orig, 2) + "</td>" +
                "<td>" + format.formatAmount(line.fx_rate_to_ves, 6) + "</td>" +
                "<td>" + format.formatAmount(line.debit_ves, 2) + "</td>" +
                "<td>" + format.formatAmount(line.credit_ves, 2) + "</td>" +
                "</tr>";
        });
        html += "</tbody></table></div>";
        detailBody.innerHTML = html;
        detailSection.classList.remove("hidden");
    }

    function setWriteEnabled() {
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        canJournalWrite = role === "ADMIN" || role === "CONTADOR" || role === "OPERADOR";
        canAdminWrite = role === "ADMIN" || role === "CONTADOR";
        Array.prototype.forEach.call(draftForm.elements, function (field) {
            field.disabled = !canJournalWrite;
        });
        document.getElementById("add-line").disabled = !canJournalWrite;
        document.getElementById("square-diff").disabled = !canJournalWrite;
        document.getElementById("period-shortcut").disabled = !canAdminWrite;
        Array.prototype.forEach.call(periodForm.elements, function (field) {
            field.disabled = !canAdminWrite;
        });
        Array.prototype.forEach.call(rateForm.elements, function (field) {
            field.disabled = !canAdminWrite;
        });
    }

    function resetDraftLines() {
        linesBox.innerHTML = "";
        addLine({ side: "DEBIT" });
        addLine({ side: "CREDIT" });
    }

    async function loadAll() {
        const companyId = api.selectedCompanyId();
        if (!companyId) {
            showAlert("Seleccione una empresa antes de trabajar asientos.", "error");
            return;
        }
        const [accountRes, periodRes, rateRes, currencyRes, journalRes] = await Promise.all([
            api.request("accounts/list.php?" + companyQuery()),
            api.request("periods/list.php?" + companyQuery()),
            api.request("rates/list.php?" + companyQuery()),
            api.request("companies/currencies.php?" + companyQuery()),
            api.request("journal/list.php?" + companyQuery()),
        ]);
        if (!accountRes.ok || !periodRes.ok || !journalRes.ok) {
            showAlert("No se pudieron cargar los datos de asientos.", "error");
            return;
        }
        accounts = accountRes.data.accounts || [];
        periods = periodRes.data.periods || [];
        rates = rateRes.ok ? (rateRes.data.rates || []) : [];
        currencies = currencyRes.ok ? (currencyRes.data.currencies || []) : [];
        setWriteEnabled();
        if (!document.getElementById("entry_date").value) {
            document.getElementById("entry_date").value = format.formatDate(todayIso());
        }
        if (!document.getElementById("manual_rate_date").value) {
            document.getElementById("manual_rate_date").value = format.formatDate(todayIso());
        }
        if (!document.getElementById("fiscal_year").value) {
            document.getElementById("fiscal_year").value = String(new Date().getFullYear());
        }
        if (!document.getElementById("fiscal_month").value) {
            document.getElementById("fiscal_month").value = String(new Date().getMonth() + 1);
        }
        renderRates();
        renderPeriods();
        renderEntries(journalRes.data.entries || []);
        if (!linesBox.children.length) {
            resetDraftLines();
        } else {
            linesBox.querySelectorAll(".line-account").forEach(function (select) {
                const current = select.value;
                select.innerHTML = accountOptions(current);
            });
            linesBox.querySelectorAll(".line-currency").forEach(function (select) {
                const current = select.value;
                select.innerHTML = currencyOptions(current);
            });
            refreshAllLines(false);
        }
        if (!periods.length) {
            showAlert("No hay períodos fiscales. Cree un período abierto para registrar asientos.", "error");
        } else if (alertBox.classList.contains("alert-error") && alertBox.textContent.indexOf("No hay períodos") === 0) {
            alertBox.classList.add("hidden");
        }
    }

    async function publishEntry(entryId) {
        const result = await api.request("journal/post.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                entry_id: entryId,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo publicar.", "error");
            return;
        }
        showAlert("Asiento publicado.", "ok");
        if (result.data.entry) {
            renderDetail(result.data.entry);
        }
        await loadAll();
    }

    async function reverseEntry(entryId) {
        const description = window.prompt("Descripción del reverso", "Reverso de asiento");
        if (!description) {
            return;
        }
        const isoDate = readIsoDate("entry_date");
        if (!isoDate) {
            showAlert("La fecha del reverso debe estar en dd/mm/aaaa.", "error");
            return;
        }
        const result = await api.request("journal/reverse.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                entry_id: entryId,
                period_id: document.getElementById("period_id").value,
                entry_date: isoDate,
                description: description,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo revertir.", "error");
            return;
        }
        showAlert("Asiento revertido.", "ok");
        if (result.data.entry) {
            const detail = await api.request(
                "journal/detail.php?" + companyQuery() + "&entry_id=" + encodeURIComponent(result.data.entry.id)
            );
            if (detail.ok) {
                renderDetail(detail.data.entry || result.data.entry);
            }
        }
        await loadAll();
    }

    document.getElementById("add-line").addEventListener("click", function () {
        addLine({ side: "DEBIT" });
    });
    document.getElementById("square-diff").addEventListener("click", squareDifference);
    document.getElementById("period-shortcut").addEventListener("click", function () {
        periodForm.classList.remove("hidden");
        document.getElementById("fiscal_year").focus();
    });
    document.getElementById("entry_date").addEventListener("change", function () {
        matchPeriodToDate();
        renderRates();
        refreshAllLines(true);
    });
    document.getElementById("entry_date").addEventListener("blur", function () {
        matchPeriodToDate();
        renderRates();
        refreshAllLines(true);
    });
    linesBox.addEventListener("input", function (event) {
        const row = event.target.closest(".line-row");
        if (row) {
            refreshLine(row, false);
        }
    });
    linesBox.addEventListener("change", function (event) {
        const row = event.target.closest(".line-row");
        if (!row) {
            return;
        }
        refreshLine(row, event.target.classList.contains("line-currency"));
    });
    linesBox.addEventListener("click", function (event) {
        const row = event.target.closest(".line-row");
        if (!row) {
            return;
        }
        if (event.target.classList.contains("line-remove")) {
            if (linesBox.querySelectorAll(".line-row").length <= 2) {
                row.querySelector(".line-amount").value = "";
                refreshLine(row, false);
                return;
            }
            row.remove();
            refreshBalance();
            return;
        }
        if (event.target.classList.contains("line-dup")) {
            addLine(readLine(row));
        }
    });

    rateForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        const rate = format.parseAmountInput(document.getElementById("manual_rate_value").value);
        const isoDate = readIsoDate("manual_rate_date");
        if (!rate) {
            showAlert("La tasa manual debe ser un decimal válido.", "error");
            return;
        }
        if (!isoDate) {
            showAlert("La fecha de la tasa debe estar en dd/mm/aaaa.", "error");
            return;
        }
        const result = await api.request("rates/create_manual.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                currency_code: document.getElementById("manual_currency").value,
                rate_date: isoDate,
                rate_to_ves: rate,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo cargar la tasa manual.", "error");
            return;
        }
        showAlert("Tasa manual de respaldo registrada.", "ok");
        await loadAll();
        refreshAllLines(true);
    });

    periodForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        const result = await api.request("periods/create.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                fiscal_year: Number(document.getElementById("fiscal_year").value),
                fiscal_month: Number(document.getElementById("fiscal_month").value),
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo crear el período.", "error");
            return;
        }
        showAlert("Período abierto creado.", "ok");
        periodForm.classList.add("hidden");
        await loadAll();
    });

    draftForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        const isoDate = readIsoDate("entry_date");
        if (!isoDate) {
            showAlert("La fecha del asiento debe estar en dd/mm/aaaa.", "error");
            return;
        }
        const lines = collectLines();
        if (lines.length < 2) {
            showAlert("Un asiento requiere al menos dos líneas.", "error");
            return;
        }
        const result = await api.request("journal/create_draft.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                period_id: document.getElementById("period_id").value,
                entry_date: isoDate,
                description: document.getElementById("description").value.trim(),
                lines: lines,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo crear el borrador.", "error");
            return;
        }
        showAlert("Borrador creado.", "ok");
        document.getElementById("description").value = "";
        resetDraftLines();
        if (result.data.entry) {
            renderDetail(result.data.entry);
        }
        await loadAll();
    });

    entriesBody.addEventListener("click", async function (event) {
        const detailBtn = event.target.closest("[data-detail]");
        const postBtn = event.target.closest("[data-post]");
        const reverseBtn = event.target.closest("[data-reverse]");
        if (detailBtn) {
            const result = await api.request(
                "journal/detail.php?" + companyQuery() + "&entry_id=" + encodeURIComponent(detailBtn.getAttribute("data-detail"))
            );
            if (!result.ok) {
                showAlert(result.data.error || "No se pudo consultar el detalle.", "error");
                return;
            }
            renderDetail(result.data.entry || {});
            return;
        }
        if (postBtn) {
            await publishEntry(postBtn.getAttribute("data-post"));
        }
        if (reverseBtn) {
            await reverseEntry(reverseBtn.getAttribute("data-reverse"));
        }
    });

    detailBody.addEventListener("click", async function (event) {
        const postBtn = event.target.closest("[data-post]");
        const reverseBtn = event.target.closest("[data-reverse]");
        if (postBtn) {
            await publishEntry(postBtn.getAttribute("data-post"));
        }
        if (reverseBtn) {
            await reverseEntry(reverseBtn.getAttribute("data-reverse"));
        }
    });

    window.ContariaShell.mountShell("asientos.php").then(loadAll);
})();
