(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const bankForm = document.getElementById("bank-form");
    const importForm = document.getElementById("import-form");
    const suggestBody = document.getElementById("suggest-body");
    let accounts = [];
    let currencies = [];
    let bankAccounts = [];
    let canWrite = false;

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    function companyQuery() {
        return "company_id=" + encodeURIComponent(api.selectedCompanyId());
    }

    function fillCurrencies(selectId) {
        const select = document.getElementById(selectId);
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

    function fillGlAccounts() {
        document.getElementById("gl_account_id").innerHTML = accounts.filter(function (account) {
            return Number(account.is_postable) === 1 && Number(account.is_active) === 1;
        }).map(function (account) {
            return "<option value=\"" + account.id + "\">" + account.code + " — " + format.titleCase(account.name) + "</option>";
        }).join("");
        const preferred = accounts.find(function (account) {
            return account.code === "1.1.01.003";
        });
        if (preferred) {
            document.getElementById("gl_account_id").value = preferred.id;
        }
    }

    function fillBankSelects() {
        const options = bankAccounts.map(function (row) {
            return "<option value=\"" + row.id + "\">" + format.titleCase(row.bank_name) + " — " + row.account_number + " (" + row.currency_code + ")</option>";
        }).join("");
        ["import_bank_account_id", "recon_bank_account_id"].forEach(function (id) {
            const select = document.getElementById(id);
            const selected = select.value;
            select.innerHTML = options;
            if (selected && bankAccounts.some(function (row) { return row.id === selected; })) {
                select.value = selected;
            }
        });
    }

    function setWriteEnabled() {
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        canWrite = role === "ADMIN" || role === "CONTADOR" || role === "OPERADOR";
        Array.prototype.forEach.call(bankForm.elements, function (field) {
            field.disabled = !canWrite;
        });
        Array.prototype.forEach.call(importForm.elements, function (field) {
            field.disabled = !canWrite;
        });
        Array.prototype.forEach.call(suggestBody.querySelectorAll("button, select"), function (field) {
            field.disabled = !canWrite;
        });
    }

    function readFileAsText(file) {
        return new Promise(function (resolve, reject) {
            const reader = new FileReader();
            reader.onload = function () {
                resolve(String(reader.result || ""));
            };
            reader.onerror = function () {
                reject(new Error("No se pudo leer el archivo."));
            };
            reader.readAsText(file);
        });
    }

    function readFileAsBase64(file) {
        return new Promise(function (resolve, reject) {
            const reader = new FileReader();
            reader.onload = function () {
                const result = String(reader.result || "");
                const comma = result.indexOf(",");
                resolve(comma >= 0 ? result.slice(comma + 1) : result);
            };
            reader.onerror = function () {
                reject(new Error("No se pudo leer el archivo."));
            };
            reader.readAsDataURL(file);
        });
    }

    function renderSuggestions(suggestions) {
        if (!suggestions.length) {
            suggestBody.innerHTML = "<tr><td colspan=\"7\" class=\"muted\">No hay líneas pendientes de conciliar.</td></tr>";
            return;
        }
        suggestBody.innerHTML = suggestions.map(function (item) {
            const line = item.statement_line || {};
            const candidates = item.candidates || [];
            const options = candidates.map(function (candidate) {
                return "<option value=\"" + candidate.id + "\">#" + (candidate.entry_number || "") + " · " + format.formatDate(candidate.entry_date) + " · " + format.formatAmount(candidate.amount_orig, 2) + "</option>";
            }).join("");
            return (
                "<tr data-line=\"" + line.id + "\">" +
                "<td>" + format.formatDate(line.statement_date) + "</td>" +
                "<td>" + (line.description || "") + "</td>" +
                "<td>" + (line.reference || "") + "</td>" +
                "<td>" + format.formatAmount(line.amount_orig, 2) + " " + (line.currency_code || "") + "</td>" +
                "<td>" + (line.match_status || "") + "</td>" +
                "<td><select class=\"match-candidate\">" + (options || "<option value=\"\">Sin candidato</option>") + "</select></td>" +
                "<td><button class=\"btn match-btn\" type=\"button\">Conciliar</button></td>" +
                "</tr>"
            );
        }).join("");
        setWriteEnabled();
    }

    async function loadSuggestions() {
        const bankAccountId = document.getElementById("recon_bank_account_id").value;
        if (!bankAccountId) {
            suggestBody.innerHTML = "<tr><td colspan=\"7\" class=\"muted\">Seleccione una cuenta bancaria.</td></tr>";
            return;
        }
        const result = await api.request(
            "banks/suggest.php?" + companyQuery() + "&bank_account_id=" + encodeURIComponent(bankAccountId)
        );
        if (!result.ok) {
            showAlert(result.data.error || "No se pudieron cargar las sugerencias.", "error");
            return;
        }
        renderSuggestions(result.data.suggestions || []);
    }

    async function loadAll() {
        if (!api.selectedCompanyId()) {
            showAlert("Seleccione una empresa antes de trabajar bancos.", "error");
            return;
        }
        const [accountRes, currencyRes, bankRes] = await Promise.all([
            api.request("accounts/list.php?" + companyQuery()),
            api.request("companies/currencies.php?" + companyQuery()),
            api.request("banks/accounts_list.php?" + companyQuery()),
        ]);
        if (!accountRes.ok || !bankRes.ok) {
            showAlert("No se pudieron cargar los datos de bancos.", "error");
            return;
        }
        accounts = accountRes.data.accounts || [];
        currencies = currencyRes.ok ? (currencyRes.data.currencies || []) : [];
        bankAccounts = bankRes.data.bank_accounts || [];
        fillCurrencies("currency_code");
        fillGlAccounts();
        fillBankSelects();
        setWriteEnabled();
        await loadSuggestions();
    }

    bankForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const result = await api.request("banks/accounts_create.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                gl_account_id: document.getElementById("gl_account_id").value,
                bank_name: document.getElementById("bank_name").value.trim(),
                account_number: document.getElementById("account_number").value.trim(),
                currency_code: document.getElementById("currency_code").value,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo crear la cuenta bancaria.", "error");
            return;
        }
        bankForm.reset();
        showAlert("Cuenta bancaria creada.", "ok");
        await loadAll();
    });

    importForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const fileInput = document.getElementById("import_file");
        const file = fileInput.files && fileInput.files[0];
        if (!file) {
            showAlert("Seleccione un archivo CSV o XLSX.", "error");
            return;
        }
        const formatCode = document.getElementById("import_format").value;
        const payload = {
            company_id: api.selectedCompanyId(),
            bank_account_id: document.getElementById("import_bank_account_id").value,
            format: formatCode,
            source_name: file.name,
        };
        try {
            if (formatCode === "CSV") {
                payload.content = await readFileAsText(file);
            } else {
                payload.content_base64 = await readFileAsBase64(file);
            }
        } catch (error) {
            showAlert("No se pudo leer el archivo del extracto.", "error");
            return;
        }
        const result = await api.request("banks/import.php", {
            method: "POST",
            body: payload,
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo importar el extracto.", "error");
            return;
        }
        const imported = result.data.import || {};
        showAlert(
            "Extracto importado. Nuevas: " + (imported.imported_count || 0) + ". Omitidas: " + (imported.skipped_count || 0) + ".",
            "ok"
        );
        importForm.reset();
        await loadAll();
    });

    document.getElementById("reload-suggest").addEventListener("click", loadSuggestions);
    document.getElementById("recon_bank_account_id").addEventListener("change", loadSuggestions);

    suggestBody.addEventListener("click", async function (event) {
        const button = event.target.closest(".match-btn");
        if (!button) {
            return;
        }
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const row = button.closest("tr[data-line]");
        const journalLineId = row.querySelector(".match-candidate").value;
        if (!journalLineId) {
            showAlert("No hay candidato para conciliar esta línea.", "error");
            return;
        }
        const result = await api.request("banks/match.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                statement_line_id: row.getAttribute("data-line"),
                journal_line_id: journalLineId,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo conciliar la línea.", "error");
            return;
        }
        showAlert("Línea conciliada.", "ok");
        await loadSuggestions();
    });

    window.ContariaShell.mountShell("bancos.php").then(loadAll);
})();
