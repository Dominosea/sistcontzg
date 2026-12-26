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

        <section class="card card-compact stack stack-compact report-panel">
            <h2>Filtros</h2>
            <div class="report-groups" id="report-groups" role="tablist" aria-label="Grupos De Reportes">
                <button class="btn" type="button" role="tab" id="group-tab-contables" data-group="contables" aria-selected="true" aria-controls="report-tabs">Contables</button>
                <button class="btn btn-secondary" type="button" role="tab" id="group-tab-fiscales" data-group="fiscales" aria-selected="false" aria-controls="report-tabs">Fiscales Y Cartera</button>
                <button class="btn btn-secondary" type="button" role="tab" id="group-tab-cierre" data-group="cierre" aria-selected="false" aria-controls="report-tabs">Cierre Y Estados Financieros</button>
                <button class="btn btn-secondary" type="button" role="tab" id="group-tab-inflacion" data-group="inflacion" aria-selected="false" aria-controls="report-tabs">Inflación Y Exportación</button>
            </div>
            <div class="toolbar report-tabs" id="report-tabs" role="tablist" aria-label="Reportes">
                <button class="btn" type="button" data-report="diario" data-group="contables">Libro Diario</button>
                <button class="btn btn-secondary" type="button" data-report="mayor" data-group="contables">Libro Mayor</button>
                <button class="btn btn-secondary" type="button" data-report="comprobacion" data-group="contables">Balance De Comprobación</button>
                <button class="btn btn-secondary hidden" type="button" data-report="compras" data-group="fiscales">Libro De Compras</button>
                <button class="btn btn-secondary hidden" type="button" data-report="ventas" data-group="fiscales">Libro De Ventas</button>
                <button class="btn btn-secondary hidden" type="button" data-report="antiguedad_cxc" data-group="fiscales">Antigüedad CxC</button>
                <button class="btn btn-secondary hidden" type="button" data-report="antiguedad_cxp" data-group="fiscales">Antigüedad CxP</button>
                <button class="btn btn-secondary hidden" type="button" data-report="balance_general" data-group="cierre">Balance General</button>
                <button class="btn btn-secondary hidden" type="button" data-report="estado_resultados" data-group="cierre">Estado De Resultados</button>
                <button class="btn btn-secondary hidden" type="button" data-report="inventarios_balances" data-group="cierre">Inventarios Y Balances</button>
                <button class="btn btn-secondary hidden" type="button" data-report="inpc" data-group="inflacion">Índices INPC</button>
                <button class="btn btn-secondary hidden" type="button" data-report="exportacion" data-group="inflacion">Exportación</button>
            </div>
            <div class="form-compact">
                <label class="field-select-sm">Período
                    <select id="period_id"></select>
                </label>
                <label class="field-grow hidden" id="account-wrap">Cuenta Mayor
                    <select id="account_id"></select>
                </label>
                <label class="field-select-sm">Reporte
                    <select id="report_type">
                        <option value="diario" data-group="contables">Libro Diario</option>
                        <option value="mayor" data-group="contables">Libro Mayor</option>
                        <option value="comprobacion" data-group="contables">Balance De Comprobación</option>
                        <option value="compras" data-group="fiscales">Libro De Compras</option>
                        <option value="ventas" data-group="fiscales">Libro De Ventas</option>
                        <option value="antiguedad_cxc" data-group="fiscales">Antigüedad CxC</option>
                        <option value="antiguedad_cxp" data-group="fiscales">Antigüedad CxP</option>
                        <option value="balance_general" data-group="cierre">Balance General</option>
                        <option value="estado_resultados" data-group="cierre">Estado De Resultados</option>
                        <option value="inventarios_balances" data-group="cierre">Inventarios Y Balances</option>
                        <option value="inpc" data-group="inflacion">Índices INPC</option>
                        <option value="exportacion" data-group="inflacion">Exportación</option>
                    </select>
                </label>
                <label class="field-code hidden" id="as-of-wrap">Fecha Corte
                    <input id="as_of" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10">
                </label>
                <label class="field-select-sm hidden" id="origin-wrap">INPC Origen
                    <select id="origin_index_date"></select>
                </label>
                <label class="field-select-sm hidden" id="closing-wrap">INPC Cierre
                    <select id="closing_index_date"></select>
                </label>
                <button class="btn" id="run-report" type="button">Consultar</button>
                <button class="btn btn-secondary" id="export-csv" type="button">Exportar CSV</button>
                <button class="btn btn-secondary" id="export-xlsx" type="button">Exportar Excel</button>
                <button class="btn btn-secondary hidden" id="save-snapshot" type="button">Guardar Snapshot De Cierre</button>
                <button class="btn btn-secondary hidden" id="run-inflation" type="button">Ejecutar Ajuste Por Inflación</button>
            </div>
            <p class="muted">REVISAR_CONTADOR: Balance General, Estado de Resultados e Inventarios y Balances usan saldos publicados. Confirmar presentación, signo y formato legal.</p>
            <p class="muted">REVISAR_CONTADOR: confirmar fuente, periodicidad y fecha de publicación del INPC BCV. La corrida calcula la reexpresión y no publica asiento.</p>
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
