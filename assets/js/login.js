(function () {
    const api = window.ContariaApi;
    const format = window.ContariaFormat;
    const loginForm = document.getElementById("login-form");
    const totpForm = document.getElementById("totp-form");
    const alertBox = document.getElementById("alert");

    function showAlert(message, type) {
        alertBox.textContent = message;
        alertBox.className = "alert " + (type === "ok" ? "alert-ok" : "alert-error");
        alertBox.classList.remove("hidden");
    }

    async function boot() {
        const session = await api.loadSession();
        if (session) {
            window.location.href = api.publicUrl("empresas.php");
        }
    }

    loginForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        const email = document.getElementById("email").value.trim();
        const password = document.getElementById("password").value;
        const result = await api.request("auth/login.php", {
            method: "POST",
            body: { email: email, password: password },
        });
        if (!result.ok) {
            showAlert(result.data.error || "No se pudo iniciar sesión.", "error");
            return;
        }
        if (result.data.totp_required) {
            loginForm.classList.add("hidden");
            totpForm.classList.remove("hidden");
            showAlert("Ingrese el código TOTP de 6 dígitos.", "ok");
            return;
        }
        window.location.href = api.publicUrl("empresas.php");
    });

    totpForm.addEventListener("submit", async function (event) {
        event.preventDefault();
        const code = document.getElementById("totp-code").value.trim();
        const result = await api.request("auth/totp_verify.php", {
            method: "POST",
            body: { code: code },
        });
        if (!result.ok) {
            showAlert(result.data.error || "Código TOTP inválido.", "error");
            return;
        }
        window.location.href = api.publicUrl("empresas.php");
    });

    document.getElementById("user-preview");
    boot();
})();
