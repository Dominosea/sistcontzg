<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Presupuestos</title>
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
        <h1>Presupuestos</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="card card-compact stack stack-compact">
            <h2>Carga Y Edición</h2>
            <p class="muted">REVISAR_CONTADOR: el real se calcula como débitos menos créditos del período. Confirmar el signo por tipo de cuenta.</p>
            <form id="budget-form" class="form-compact">
                <label class="field-select-sm">Período
                    <select id="period_id" required></select>
                </label>
                <label class="field-grow">Cuenta
                    <select id="account_id" required></select>
                </label>
                <label class="field-select-sm">Moneda
                    <select id="currency_code" required></select>
                </label>
                <label class="field-code">Monto Presupuestado
                    <input id="budget_amount_orig" inputmode="decimal" placeholder="0,00" required>
                </label>
                <label class="field-code">Tasa a VES
                    <input id="fx_rate_to_ves" inputmode="decimal" placeholder="0,000000">
                </label>
                <label class="field-grow">Notas
                    <input id="notes">
                </label>
                <button class="btn" type="submit">Guardar Presupuesto</button>
            </form>
        </section>

        <section class="card card-compact stack stack-compact">
            <h2>Presupuesto Vs Real</h2>
            <div class="form-compact">
                <label class="field-select-sm">Período
                    <select id="compare_period_id"></select>
                </label>
                <button class="btn btn-secondary" id="compare-btn" type="button">Comparar</button>
            </div>
            <div class="table-wrap">
                <table class="table-compact">
                    <thead>
                        <tr>
                            <th>Cuenta</th>
                            <th>Presupuesto VES</th>
                            <th>Real VES</th>
                            <th>Variación VES</th>
                        </tr>
                    </thead>
                    <tbody id="compare-body"></tbody>
                </table>
            </div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/presupuestos.js"></script>
</body>
</html>
