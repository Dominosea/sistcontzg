<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Activos</title>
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
        <h1>Activos Fijos</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="card card-compact stack stack-compact">
            <h2>Alta De Activo No Monetario</h2>
            <p class="muted">REVISAR_CONTADOR: la depreciación es lineal, usa tasa histórica, exige meses consecutivos y la cuenta del activo debe ser no monetaria.</p>
            <form id="asset-form" class="form-compact">
                <label class="field-code">Código
                    <input id="asset_code" required>
                </label>
                <label class="field-grow">Nombre
                    <input id="asset_name" required>
                </label>
                <label class="field-code">Fecha De Adquisición
                    <input id="acquisition_date" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10" required>
                </label>
                <label class="field-select-sm">Moneda
                    <select id="currency_code" required></select>
                </label>
                <label class="field-code">Costo Original
                    <input id="cost_orig" inputmode="decimal" placeholder="0,00" required>
                </label>
                <label class="field-code">Valor Residual
                    <input id="residual_value" inputmode="decimal" placeholder="0,00" value="0,00" required>
                </label>
                <label class="field-code">Vida Útil (Meses)
                    <input id="useful_life_months" inputmode="numeric" required>
                </label>
                <label class="field-code">Tasa a VES
                    <input id="fx_rate_to_ves" inputmode="decimal" placeholder="0,000000">
                </label>
                <label class="field-grow">Cuenta Del Activo
                    <select id="asset_account_id" required></select>
                </label>
                <label class="field-grow">Depreciación Acumulada
                    <select id="accum_account_id" required></select>
                </label>
                <label class="field-grow">Cuenta De Gasto
                    <select id="expense_account_id" required></select>
                </label>
                <button class="btn" type="submit">Guardar Activo</button>
            </form>
        </section>

        <section class="card card-compact stack stack-compact">
            <h2>Depreciación Mensual</h2>
            <form id="depr-form" class="form-compact">
                <label class="field-select-sm">Período
                    <select id="period_id" required></select>
                </label>
                <button class="btn" type="submit">Ejecutar Depreciación</button>
            </form>
            <div id="depr-result" class="muted"></div>
        </section>

        <section class="card card-compact">
            <h2>Listado</h2>
            <div class="table-wrap">
                <table class="table-compact">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Nombre</th>
                            <th>Moneda</th>
                            <th>Costo</th>
                            <th>Residual</th>
                            <th>Vida</th>
                            <th>Acumulada</th>
                            <th>Monetario</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody id="assets-body"></tbody>
                </table>
            </div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/activos.js"></script>
</body>
</html>
