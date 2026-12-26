<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Facturas</title>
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
        <h1>Facturas</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="card card-compact stack stack-compact">
            <h2>Alta De Factura</h2>
            <p class="muted">REVISAR_CONTADOR: el IVA se toma de la regla vigente de la empresa. No hay alícuota fija en la vista. Compra genera CxP y venta genera CxC.</p>
            <form id="invoice-form" class="stack stack-compact">
                <div class="form-compact">
                    <label class="field-select-sm">Tipo
                        <select id="invoice_type">
                            <option value="VENTA">Venta</option>
                            <option value="COMPRA">Compra</option>
                        </select>
                    </label>
                    <label class="field-grow">Tercero
                        <select id="party_id" required></select>
                    </label>
                    <label class="field-select-sm">Período
                        <select id="period_id" required></select>
                    </label>
                    <label class="field-code">Número
                        <input id="invoice_number" required>
                    </label>
                    <label class="field-code">Fecha
                        <input id="invoice_date" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10" required>
                    </label>
                    <label class="field-select-sm">Moneda
                        <select id="currency_code" required></select>
                    </label>
                    <label class="field-code">Tasa a VES
                        <input id="fx_rate_to_ves" inputmode="decimal" placeholder="0,000000">
                    </label>
                </div>
                <div id="invoice-lines" class="invoice-lines"></div>
                <div class="toolbar">
                    <button class="btn btn-secondary" id="add-invoice-line" type="button">Agregar Línea</button>
                    <button class="btn" type="submit">Guardar Y Publicar</button>
                </div>
            </form>
        </section>

        <section class="card card-compact">
            <h2>CxC / CxP</h2>
            <div class="table-wrap">
                <table class="table-compact">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Número</th>
                            <th>Tercero</th>
                            <th>Moneda</th>
                            <th>Total</th>
                            <th>Saldo</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody id="invoices-body"></tbody>
                </table>
            </div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/facturas.js"></script>
</body>
</html>
