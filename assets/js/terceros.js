(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const alertBox = document.getElementById("alert");
    const form = document.getElementById("party-form");
    const body = document.getElementById("parties-body");
    let canWrite = false;

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    function companyQuery() {
        return "company_id=" + encodeURIComponent(api.selectedCompanyId());
    }

    function setWriteEnabled() {
        const company = api.selectedCompany();
        const role = company ? company.role : "";
        canWrite = role === "ADMIN" || role === "CONTADOR" || role === "OPERADOR";
        Array.prototype.forEach.call(form.elements, function (field) {
            field.disabled = !canWrite;
        });
    }

    function render(parties) {
        if (!parties.length) {
            body.innerHTML = "<tr><td colspan=\"5\" class=\"muted\">No hay terceros registrados.</td></tr>";
            return;
        }
        body.innerHTML = parties.map(function (party) {
            return (
                "<tr>" +
                "<td>" + party.rif + "</td>" +
                "<td class=\"title-case\">" + format.titleCase(party.legal_name) + "</td>" +
                "<td>" + party.party_type + "</td>" +
                "<td>" + party.tax_condition + "</td>" +
                "<td>" + (Number(party.is_active) === 1 ? "Activo" : "Inactivo") + "</td>" +
                "</tr>"
            );
        }).join("");
    }

    async function loadParties() {
        if (!api.selectedCompanyId()) {
            showAlert("Seleccione una empresa antes de trabajar terceros.", "error");
            return;
        }
        setWriteEnabled();
        const result = await api.request("parties/list.php?" + companyQuery());
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo cargar el listado de terceros.", "error");
            return;
        }
        render(result.data.parties || []);
    }

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (!canWrite) {
            showAlert("Acceso denegado: el rol no autoriza esta operación.", "error");
            return;
        }
        const result = await api.request("parties/create.php", {
            method: "POST",
            body: {
                company_id: api.selectedCompanyId(),
                rif: document.getElementById("rif").value.trim(),
                legal_name: document.getElementById("legal_name").value.trim(),
                party_type: document.getElementById("party_type").value,
                tax_condition: document.getElementById("tax_condition").value,
            },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo crear el tercero.", "error");
            return;
        }
        form.reset();
        showAlert("Tercero creado.", "ok");
        await loadParties();
    });

    window.ContariaShell.mountShell("terceros.php").then(loadParties);
})();
