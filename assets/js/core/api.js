(function (global) {
    const state = {
        csrfToken: "",
        user: null,
        companies: [],
    };

    function appRoot() {
        const path = global.location.pathname;
        const marker = "/public/";
        const index = path.indexOf(marker);
        if (index >= 0) {
            return path.slice(0, index);
        }
        return "";
    }

    function apiUrl(endpoint) {
        return appRoot() + "/api/" + endpoint.replace(/^\//, "");
    }

    function publicUrl(page) {
        return appRoot() + "/public/" + page.replace(/^\//, "");
    }

    function newIdempotencyKey() {
        if (global.crypto && typeof global.crypto.randomUUID === "function") {
            return global.crypto.randomUUID();
        }
        return "idem-" + Date.now() + "-" + Math.random().toString(16).slice(2);
    }

    async function request(endpoint, options) {
        const opts = options || {};
        const method = (opts.method || "GET").toUpperCase();
        const headers = Object.assign({ Accept: "application/json" }, opts.headers || {});
        const init = {
            method: method,
            credentials: "include",
            headers: headers,
        };

        if (method !== "GET") {
            headers["Content-Type"] = "application/json";
            headers["X-CSRF-Token"] = state.csrfToken || "";
            headers["Idempotency-Key"] = opts.idempotencyKey || newIdempotencyKey();
            init.body = JSON.stringify(opts.body || {});
        }

        const response = await fetch(apiUrl(endpoint), init);
        let payload = {};
        try {
            payload = await response.json();
        } catch (error) {
            payload = { ok: false, error: "Respuesta no JSON del servidor." };
        }

        if (payload && payload.csrf_token) {
            state.csrfToken = payload.csrf_token;
        }

        return {
            ok: response.ok && payload.ok !== false,
            status: response.status,
            data: payload,
        };
    }

    async function loadSession() {
        const result = await request("auth/me.php");
        if (!result.ok) {
            state.user = null;
            state.companies = [];
            return null;
        }
        state.user = result.data.user || null;
        state.companies = result.data.companies || [];
        state.csrfToken = result.data.csrf_token || state.csrfToken;
        return result.data;
    }

    function selectedCompanyId() {
        return global.sessionStorage.getItem("contaria_company_id") || "";
    }

    function setSelectedCompanyId(companyId) {
        if (companyId) {
            global.sessionStorage.setItem("contaria_company_id", companyId);
        } else {
            global.sessionStorage.removeItem("contaria_company_id");
        }
    }

    function selectedCompany() {
        const id = selectedCompanyId();
        return state.companies.find(function (company) {
            return company.id === id;
        }) || null;
    }

    async function requireSession() {
        const session = await loadSession();
        if (!session) {
            global.location.href = publicUrl("index.php");
            return null;
        }
        return session;
    }

    global.ContariaApi = {
        state: state,
        appRoot: appRoot,
        apiUrl: apiUrl,
        publicUrl: publicUrl,
        request: request,
        loadSession: loadSession,
        requireSession: requireSession,
        selectedCompanyId: selectedCompanyId,
        setSelectedCompanyId: setSelectedCompanyId,
        selectedCompany: selectedCompany,
        newIdempotencyKey: newIdempotencyKey,
    };
})(window);
