<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Reportes</title>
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
        <h1>Reportes</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="card card-compact stack stack-compact">
            <h2>Filtros</h2>
            <div class="toolbar" id="report-tabs" role="tablist" aria-label="Reportes">
                <button class="btn btn-secondary" type="button" data-report="diario">Libro Diario</button>
                <button class="btn btn-secondary" type="button" data-report="mayor">Libro Mayor</button>
                <button class="btn btn-secondary" type="button" data-report="comprobacion">Balance De Comprobación</button>
                <button class="btn btn-secondary" type="button" data-report="compras">Libro De Compras</button>
                <button class="btn btn-secondary" type="button" data-report="ventas">Libro De Ventas</button>
                <button class="btn btn-secondary" type="button" data-report="antiguedad_cxc">Antigüedad CxC</button>
                <button class="btn btn-secondary" type="button" data-report="antiguedad_cxp">Antigüedad CxP</button>
                <button class="btn btn-secondary" type="button" data-report="balance_general">Balance General</button>
                <button class="btn btn-secondary" type="button" data-report="estado_resultados">Estado De Resultados</button>
                <button class="btn btn-secondary" type="button" data-report="inventarios_balances">Inventarios Y Balances</button>
                <button class="btn btn-secondary" type="button" data-report="exportacion">Exportación</button>
            </div>
            <div class="form-compact">
                <label class="field-select-sm">Período
                    <select id="period_id"></select>
                </label>
                <label class="field-grow">Cuenta Mayor
                    <select id="account_id"></select>
                </label>
                <label class="field-select-sm">Reporte
                    <select id="report_type">
                        <option value="diario">Libro Diario</option>
                        <option value="mayor">Libro Mayor</option>
                        <option value="comprobacion">Balance De Comprobación</option>
                        <option value="compras">Libro De Compras</option>
                        <option value="ventas">Libro De Ventas</option>
                        <option value="antiguedad_cxc">Antigüedad CxC</option>
                        <option value="antiguedad_cxp">Antigüedad CxP</option>
                        <option value="balance_general">Balance General</option>
                        <option value="estado_resultados">Estado De Resultados</option>
                        <option value="inventarios_balances">Inventarios Y Balances</option>
                        <option value="exportacion">Exportación</option>
                    </select>
                </label>
                <label class="field-code">Fecha Corte
                    <input id="as_of" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10">
                </label>
                <button class="btn" id="run-report" type="button">Consultar</button>
                <button class="btn btn-secondary" id="export-csv" type="button">Exportar CSV</button>
                <button class="btn btn-secondary" id="export-xlsx" type="button">Exportar Excel</button>
                <button class="btn btn-secondary" id="save-snapshot" type="button">Guardar Snapshot De Cierre</button>
            </div>
            <p class="muted">REVISAR_CONTADOR: Balance General, Estado de Resultados e Inventarios y Balances usan saldos publicados. Confirmar presentación, signo y formato legal.</p>
        </section>

        <section class="card card-compact stack stack-compact">
            <h2 id="report-title">Resultado</h2>
            <p id="cuadre" class="muted"></p>
            <p id="revisar-contador" class="muted hidden"></p>
            <div class="table-wrap" id="report-body"></div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/reportes.js"></script>
</body>
</html>
