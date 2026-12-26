<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Terceros</title>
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
        <h1>Terceros</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="card card-compact stack stack-compact">
            <h2>Alta De Tercero</h2>
            <p class="muted">REVISAR_CONTADOR: el RIF se valida por formato L-12345678-9. El dígito verificador SENIAT no se exige todavía. La condición fiscal puede requerir más valores.</p>
            <form id="party-form" class="form-compact">
                <label class="field-rif">RIF
                    <input id="rif" required placeholder="J-12345678-9">
                </label>
                <label class="field-grow">Razón Social
                    <input id="legal_name" required>
                </label>
                <label class="field-select-sm">Tipo
                    <select id="party_type">
                        <option value="CLIENTE">Cliente</option>
                        <option value="PROVEEDOR">Proveedor</option>
                        <option value="AMBOS">Ambos</option>
                    </select>
                </label>
                <label class="field-select-sm">Condición Fiscal
                    <select id="tax_condition">
                        <option value="ORDINARIO">Ordinario</option>
                        <option value="CONTRIBUYENTE_ESPECIAL">Contribuyente Especial</option>
                    </select>
                </label>
                <button class="btn" type="submit">Guardar Tercero</button>
            </form>
        </section>

        <section class="card card-compact">
            <h2>Listado</h2>
            <div class="table-wrap">
                <table class="table-compact">
                    <thead>
                        <tr>
                            <th>RIF</th>
                            <th>Razón Social</th>
                            <th>Tipo</th>
                            <th>Condición Fiscal</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody id="parties-body"></tbody>
                </table>
            </div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/terceros.js"></script>
</body>
</html>
