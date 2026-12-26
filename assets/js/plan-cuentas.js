(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const treeBox = document.getElementById("account-tree");
    const form = document.getElementById("account-form");
    const parentSelect = document.getElementById("parent_id");
    const currencySelect = document.getElementById("default_currency");
    const loadTemplateBtn = document.getElementById("load-template");
    let accounts = [];
    let currencies = [];
    let expandedIds = {};
    let activeRootId = null;
    let canWrite = false;

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    function escapeHtml(value) {
        return String(value == null ? "" : value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function childrenOf(parentId) {
        return accounts.filter(function (account) {
            return (account.parent_id || "") === (parentId || "");
        });
    }

    function isRootAccount(account) {
        return !account.parent_id;
    }

    function descendantGroupIds(accountId) {
        const ids = [];
        childrenOf(accountId).forEach(function (child) {
            if (childrenOf(child.id).length) {
                ids.push(child.id);
                descendantGroupIds(child.id).forEach(function (id) {
                    ids.push(id);
                });
            }
        });
        return ids;
    }

    function expandRootToDetail(rootId) {
        expandedIds = {};
        descendantGroupIds(rootId).forEach(function (id) {
            expandedIds[id] = true;
        });
    }

    function toggleRoot(rootId) {
        if (activeRootId === rootId) {
            activeRootId = null;
            return;
        }
        if (activeRootId !== null || !expandedIds[rootId]) {
            expandRootToDetail(rootId);
        }
        activeRootId = rootId;
    }

    function isNodeExpanded(account) {
        if (isRootAccount(account)) {
            return activeRootId === account.id;
        }
        return !!expandedIds[account.id];
    }

    function fillParents() {
        const selected = parentSelect.value;
        parentSelect.innerHTML = "<option value=\"\">Sin cuenta padre</option>" + accounts.map(function (account) {
            return "<option value=\"" + escapeHtml(account.id) + "\">" + escapeHtml(account.code) + " — " + escapeHtml(format.titleCase(account.name)) + "</option>";
        }).join("");
        if (selected) {
            parentSelect.value = selected;
        }
    }

    function enabledCurrencyCodes() {
        const order = { VES: 0, USD: 1, EUR: 2 };
        return currencies.filter(function (row) {
            return Number(row.is_enabled) === 1;
        }).sort(function (a, b) {
            return (order[a.currency_code] ?? 9) - (order[b.currency_code] ?? 9);
        }).map(function (row) {
            return row.currency_code;
        });
    }

    function defaultEnabledCurrency() {
        const preferred = currencies.find(function (row) {
            return Number(row.is_enabled) === 1 && Number(row.is_default_input) === 1;
        });
        if (preferred) {
            return preferred.currency_code;
        }
        const enabled = enabledCurrencyCodes();
        return enabled[0] || "VES";
    }

    function fillCurrencies(selectedCode) {
        const enabled = enabledCurrencyCodes();
        const codes = enabled.slice();
        if (selectedCode && codes.indexOf(selectedCode) === -1) {
            codes.push(selectedCode);
        }
        if (!codes.length) {
            codes.push("VES");
        }
        currencySelect.innerHTML = codes.map(function (code) {
            const historical = selectedCode === code && enabled.indexOf(code) === -1;
            const label = historical ? code + " (histórica)" : code;
            return "<option value=\"" + escapeHtml(code) + "\">" + escapeHtml(label) + "</option>";
        }).join("");
        const fallback = defaultEnabledCurrency();
        currencySelect.value = selectedCode && codes.indexOf(selectedCode) !== -1 ? selectedCode : fallback;
    }

    function setWriteEnabled(enabled) {
        canWrite = enabled;
        Array.prototype.forEach.call(form.elements, function (field) {
            field.disabled = !enabled;
        });
        loadTemplateBtn.disabled = !enabled;
    }

    function renderNode(account) {
        const kids = childrenOf(account.id);
        const expanded = isNodeExpanded(account);
        const active = Number(account.is_active) === 1;
        const root = isRootAccount(account);
        const toggle = kids.length
            ? "<button class=\"tree-toggle\" type=\"button\" data-expand=\"" + escapeHtml(account.id) + "\" aria-expanded=\"" + (expanded ? "true" : "false") + "\" aria-label=\"" + (expanded ? "Contraer " : "Expandir ") + escapeHtml(account.code) + "\">" + (expanded ? "▾" : "▸") + "</button>"
            : "<span class=\"tree-toggle tree-toggle-leaf\" aria-hidden=\"true\"></span>";
        let html = "<li class=\"account-node" + (root ? " account-node-root" : "") + "\" role=\"treeitem\" aria-expanded=\"" + (kids.length ? (expanded ? "true" : "false") : "false") + "\">";
        html += "<div class=\"account-node__row" + (active ? "" : " is-inactive") + (root && expanded ? " is-open" : "") + "\">";
        html += toggle;
        html += "<label class=\"account-check\"><input type=\"checkbox\" data-active=\"" + escapeHtml(account.id) + "\"" + (active ? " checked" : "") + (canWrite ? "" : " disabled") + "><span class=\"sr-only\">Activar " + escapeHtml(account.code) + "</span></label>";
        html += "<button class=\"tree-title" + (root ? " tree-title-root" : "") + "\" type=\"button\" data-select=\"" + escapeHtml(account.id) + "\"" + (root ? " aria-expanded=\"" + (expanded ? "true" : "false") + "\"" : "") + ">";
        html += "<span class=\"tree-code\">" + escapeHtml(account.code) + "</span> ";
        html += "<span class=\"title-case\">" + escapeHtml(format.titleCase(account.name)) + "</span>";
        html += "</button>";
        html += "<button class=\"btn btn-secondary tree-edit\" type=\"button\" data-edit=\"" + escapeHtml(account.id) + "\">Editar</button>";
        html += "</div>";
        if (kids.length) {
            html += "<ul class=\"account-tree" + (expanded ? "" : " hidden") + "\" role=\"group\">";
            kids.forEach(function (child) {
                html += renderNode(child);
            });
            html += "</ul>";
        }
        html += "</li>";
        return html;
    }

    function renderTree() {
        const roots = childrenOf("");
        if (!roots.length) {
            treeBox.innerHTML = "<p class=\"muted\">No hay cuentas. Cargue la plantilla PyME o cree una cuenta.</p>";
            return;
        }
        treeBox.innerHTML = "<ul class=\"account-tree\" role=\"tree\">" + roots.map(renderNode).join("") + "</ul>";
    }

    function fillForm(account) {
        document.getElementById("account_id").value = account.id;
        document.getElementById("code").value = account.code;
        document.getElementById("code").readOnly = true;
        document.getElementById("name").value = account.name;
        document.getElementById("account_type").value = account.account_type;
        document.getElementById("parent_id").value = account.parent_id || "";
        document.getElementById("is_postable").checked = Number(account.is_postable) === 1;
        document.getElementById("is_monetary").checked = Number(account.is_monetary) === 1;
        document.getElementById("is_active").checked = Number(account.is_active) === 1;
        fillCurrencies(account.default_currency || "VES");
        document.getElementById("form-title").textContent = "Editar Cuenta";
    }

    function resetForm() {
        form.reset();
        document.getElementById("account_id").value = "";
        document.getElementById("code").readOnly = false;
        document.getElementById("is_postable").checked = true;
        document.getElementById("is_monetary").checked = true;
        document.getElementById("is_active").checked = true;
        document.getElementById("form-title").textContent = "Alta De Cuenta";
        fillParents();
        fillCurrencies("");
        setWriteEnabled(canWrite);
    }

    async function loadAccounts() {
        const companyId = api.selectedCompanyId();
        if (!companyId) {
            showAlert("Seleccione una empresa antes de abrir el plan de cuentas.", "error");
            return;
        }
        const [accountRes, currencyRes] = await Promise.all([
            api.request("accounts/list.php?company_id=" + encodeURIComponent(companyId)),
            api.request("companies/currencies.php?company_id=" + encodeURIComponent(companyId)),
        ]);
        if (!accountRes.ok) {
            showAlert(accountRes.data.error || "No se pudo cargar el plan de cuentas.", "error");
            return;
        }
        accounts = accountRes.data.accounts || [];
        currencies = currencyRes.ok ? (currencyRes.data.currencies || []) : [];
        fillParents();
        const editingId = document.getElementById("account_id").value;
        if (editingId) {
            const current = accounts.find(function (item) {
                return item.id === editingId;
            });
            if (current) {
                fillForm(current);
            } else {
                fillCurrencies("");
            }
        } else {
            fillCurrencies("");
        }
        if (activeRootId && !accounts.some(function (item) { return item.id === activeRootId; })) {
            activeRootId = null;
        }
        renderTree();
    }

    treeBox.addEventListener("click", async function (event) {
        const checkControl = event.target.closest("[data-active], .account-check");
        if (checkControl) {
            event.stopPropagation();
            return;
        }
        const expandBtn = event.target.closest("[data-expand]");
        const selectBtn = event.target.closest("[data-select]");
        const editBtn = event.target.closest("[data-edit]");
        if (expandBtn) {
            const id = expandBtn.getAttribute("data-expand");
            const account = accounts.find(function (item) {
                return item.id === id;
            });
            if (!account) {
                return;
            }
            if (isRootAccount(account)) {
                toggleRoot(account.id);
            } else {
                expandedIds[id] = !expandedIds[id];
            }
            renderTree();
            return;
        }
        if (selectBtn) {
            const id = selectBtn.getAttribute("data-select");
            const account = accounts.find(function (item) {
                return item.id === id;
            });
            if (!account) {
                return;
            }
            if (isRootAccount(account)) {
                toggleRoot(account.id);
                renderTree();
            } else if (childrenOf(account.id).length) {
                expandedIds[account.id] = !expandedIds[account.id];
                renderTree();
            }
            fillForm(account);
            return;
        }
        if (editBtn) {
            const account = accounts.find(function (item) {
                return item.id === editBtn.getAttribute("data-edit");
            });
            if (account) {
                fillForm(account);
            }
        }
    });

    treeBox.addEventListener("change", async function (event) {
        const input = event.target.closest("[data-active]");
        if (!input) {
            return;
        }
        event.stopPropagation();
        if (!canWrite) {
            input.checked = !input.checked;
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const account = accounts.find(function (item) {
            return item.id === input.getAttribute("data-active");
        });
        if (!account) {
            return;
        }
        const nextActive = input.checked ? 1 : 0;
        const result = await api.request("accounts/update.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                account_id: account.id,
                is_active: nextActive,
            },
        });
        if (!result.ok) {
            input.checked = Number(account.is_active) === 1;
            showAlert(result.data.error || "No se pudo actualizar el estado de la cuenta.", "error");
            return;
        }
        await loadAccounts();
        showAlert(nextActive === 1 ? "Cuenta activada." : "Cuenta desactivada.", "ok");
    });

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const companyId = api.selectedCompanyId();
        const accountId = document.getElementById("account_id").value;
        const payload = {
            company_id: companyId,
            parent_id: document.getElementById("parent_id").value || null,
            code: document.getElementById("code").value.trim(),
            name: document.getElementById("name").value.trim(),
            account_type: document.getElementById("account_type").value,
            is_postable: document.getElementById("is_postable").checked ? 1 : 0,
            is_monetary: document.getElementById("is_monetary").checked ? 1 : 0,
            is_active: document.getElementById("is_active").checked ? 1 : 0,
            default_currency: document.getElementById("default_currency").value,
        };
        const endpoint = accountId ? "accounts/update.php" : "accounts/create.php";
        if (accountId) {
            payload.account_id = accountId;
        }
        const result = await api.request(endpoint, { method: "POST", body: payload });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo guardar la cuenta.", "error");
            return;
        }
        resetForm();
        await loadAccounts();
        showAlert("Cuenta guardada.", "ok");
    });

    document.getElementById("reset-form").addEventListener("click", function () {
        resetForm();
    });

    loadTemplateBtn.addEventListener("click", async function () {
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const result = await api.request("accounts/load_template.php", {
            method: "POST",
            body: { company_id: api.selectedCompanyId() },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo cargar la plantilla PyME.", "error");
            return;
        }
        expandedIds = {};
        activeRootId = null;
        await loadAccounts();
        showAlert("Plantilla PyME cargada. Cuentas nuevas: " + result.data.created + ".", "ok");
    });

    window.ContariaShell.mountShell("plan-cuentas.php").then(function (session) {
        if (!session) {
            return;
        }
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        setWriteEnabled(role === "ADMIN" || role === "CONTADOR");
        return loadAccounts();
    });
})();
