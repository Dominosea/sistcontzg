<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Pagos</title>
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
        <h1>Pagos</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="card card-compact stack stack-compact">
            <h2>Asignación A Facturas</h2>
            <p class="muted">REVISAR_CONTADOR: retenciones IVA/ISLR, IGTF y el signo del diferencial cambiario dependen de reglas vigentes y de la política contable. En cobro, el IGTF debita 2.1.02.003 y acredita CxC una sola vez por esa asignación. El pago cruzado entre monedas distintas no está habilitado.</p>
            <form id="payment-form" class="stack stack-compact">
                <div class="form-compact">
                    <label class="field-select-sm">Tipo
                        <select id="payment_type">
                            <option value="COBRO">Cobro</option>
                            <option value="PAGO">Pago</option>
                        </select>
                    </label>
                    <label class="field-grow">Tercero
                        <select id="party_id" required></select>
                    </label>
                    <label class="field-select-sm">Período
                        <select id="period_id" required></select>
                    </label>
                    <label class="field-code">Fecha
                        <input id="payment_date" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10" required>
                    </label>
                    <label class="field-select-sm">Moneda
                        <select id="currency_code" required></select>
                    </label>
                    <label class="field-code">Monto Original
                        <input id="amount_orig" inputmode="decimal" placeholder="0,00" required>
                    </label>
                    <label class="field-code">Tasa a VES
                        <input id="fx_rate_to_ves" inputmode="decimal" placeholder="0,000000">
                    </label>
                    <label class="field-grow">Cuenta De Caja
                        <select id="cash_account_id" required></select>
                    </label>
                </div>
                <div class="table-wrap">
                    <table class="table-compact">
                        <thead>
                            <tr>
                                <th>Factura</th>
                                <th>Saldo</th>
                                <th>Efectivo</th>
                                <th>Ret. IVA</th>
                                <th>Ret. ISLR</th>
                                <th>IGTF</th>
                            </tr>
                        </thead>
                        <tbody id="alloc-body"></tbody>
                    </table>
                </div>
                <div class="toolbar">
                    <button class="btn" type="submit">Asignar Pago</button>
                </div>
            </form>
        </section>

        <section class="card card-compact stack stack-compact hidden" id="payment-result">
            <h2>Resultado De La Asignación</h2>
            <div id="payment-result-body"></div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/pagos.js"></script>
</body>
</html>
