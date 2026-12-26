<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Ingreso</title>
    <link rel="stylesheet" href="../assets/css/base.css">
    <link rel="stylesheet" href="../assets/css/layout.css">
    <link rel="stylesheet" href="../assets/css/components.css">
</head>
<body>
    <main class="login-wrap">
        <section class="card login-card stack">
            <h1>Contaría</h1>
            <p class="muted">Ingreso al sistema contable.</p>
            <div id="alert" class="alert hidden" role="status"></div>

            <form id="login-form" class="stack">
                <label>Correo
                    <input id="email" name="email" type="email" autocomplete="username" required>
                </label>
                <label>Contraseña
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                </label>
                <button class="btn" type="submit">Entrar</button>
            </form>

            <form id="totp-form" class="stack hidden">
                <label>Código 2FA TOTP
                    <input id="totp-code" name="code" inputmode="numeric" maxlength="6" required>
                </label>
                <button class="btn" type="submit">Verificar 2FA</button>
            </form>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/login.js"></script>
</body>
</html>
