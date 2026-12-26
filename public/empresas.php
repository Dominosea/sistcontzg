<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Empresas</title>
    <link rel="stylesheet" href="../assets/css/base.css">
    <link rel="stylesheet" href="../assets/css/layout.css">
    <link rel="stylesheet" href="../assets/css/components.css">
</head>
<body>
    <header class="app-header">
        <div class="app-header__inner">
            <a class="brand" href="empresas.php">Contaría</a>
            <nav class="nav" aria-label="Principal">
                <a href="empresas.php">Empresas</a>
                <a href="plan-cuentas.php">Plan De Cuentas</a>
                <a href="asientos.php">Asientos</a>
                <a href="terceros.php">Terceros</a>
                <a href="facturas.php">Facturas</a>
                <a href="pagos.php">Pagos</a>
                <a href="bancos.php">Bancos</a>
                <a href="activos.php">Activos</a>
                <a href="presupuestos.php">Presupuestos</a>
                <a href="reportes.php">Reportes</a>
            </nav>
            <div>
                <span id="shell-user" class="title-case"></span>
                <button id="logout-btn" class="btn btn-secondary" type="button">Salir</button>
            </div>
        </div>
    </header>
    <main class="app-main stack stack-compact">
        <h1>Empresas</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="stack stack-compact">
            <h2>Selector De Empresa</h2>
            <div id="company-list" class="grid-2"></div>
        </section>

        <section class="card card-compact stack stack-compact">
            <h2>Alta De Empresa</h2>
            <form id="company-form" class="form-compact">
                <label class="field-rif">RIF
                    <input id="rif" required>
                </label>
                <label class="field-grow">Razón Social
                    <input id="legal_name" required>
                </label>
                <label class="field-select-sm">Régimen
                    <select id="tax_regime">
                        <option value="ORDINARIO">Ordinario</option>
                        <option value="CONTRIBUYENTE_ESPECIAL">Contribuyente Especial</option>
                    </select>
                </label>
                <label class="field-select-sm">Moneda Funcional
                    <select id="functional_currency">
                        <option value="VES">VES</option>
                        <option value="USD">USD</option>
                    </select>
                </label>
                <button class="btn" type="submit">Crear Empresa</button>
            </form>
        </section>

        <section class="stack stack-compact">
            <h2>Monedas VES / USD / EUR</h2>
            <div id="currency-list" class="grid-3"></div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/empresas.js"></script>
</body>
</html>
