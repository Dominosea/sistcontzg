<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Bancos</title>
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
        <h1>Bancos</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="card card-compact stack stack-compact">
            <h2>Alta De Cuenta Bancaria</h2>
            <p class="muted">REVISAR_CONTADOR: el extracto usa monto con signo. Positivo = entrada al banco; negativo = salida. Confirmar la convención del archivo del banco.</p>
            <form id="bank-form" class="form-compact">
                <label class="field-grow">Banco
                    <input id="bank_name" required>
                </label>
                <label class="field-code">Número De Cuenta
                    <input id="account_number" required>
                </label>
                <label class="field-select-sm">Moneda
                    <select id="currency_code" required></select>
                </label>
                <label class="field-grow">Cuenta Contable
                    <select id="gl_account_id" required></select>
                </label>
                <button class="btn" type="submit">Guardar Cuenta</button>
            </form>
        </section>

        <section class="card card-compact stack stack-compact">
            <h2>Importación De Extracto</h2>
            <form id="import-form" class="form-compact">
                <label class="field-grow">Cuenta Bancaria
                    <select id="import_bank_account_id" required></select>
                </label>
                <label class="field-select-sm">Formato
                    <select id="import_format">
                        <option value="CSV">CSV</option>
                        <option value="XLSX">XLSX</option>
                    </select>
                </label>
                <label class="field-grow">Archivo
                    <input id="import_file" type="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                </label>
                <button class="btn" type="submit">Importar Extracto</button>
            </form>
        </section>

        <section class="card card-compact stack stack-compact">
            <h2>Conciliación Asistida</h2>
            <div class="form-compact">
                <label class="field-grow">Cuenta Bancaria
                    <select id="recon_bank_account_id"></select>
                </label>
                <button class="btn btn-secondary" id="reload-suggest" type="button">Actualizar Sugerencias</button>
            </div>
            <div class="table-wrap">
                <table class="table-compact">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Descripción</th>
                            <th>Referencia</th>
                            <th>Monto</th>
                            <th>Estado</th>
                            <th>Candidato</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody id="suggest-body"></tbody>
                </table>
            </div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/bancos.js"></script>
</body>
</html>
