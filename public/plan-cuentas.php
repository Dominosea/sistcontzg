<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Plan De Cuentas</title>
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
        <h1>Plan De Cuentas</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <div class="plan-layout">
            <section class="card card-compact stack stack-compact plan-form-col">
                <h2 id="form-title">Alta De Cuenta</h2>
                <form id="account-form" class="form-compact">
                    <input type="hidden" id="account_id">
                    <label class="field-code">Código
                        <input id="code" required>
                    </label>
                    <label class="field-grow">Nombre
                        <input id="name" required>
                    </label>
                    <label class="field-select-sm">Tipo
                        <select id="account_type">
                            <option value="ACTIVO">ACTIVO</option>
                            <option value="PASIVO">PASIVO</option>
                            <option value="PATRIMONIO">PATRIMONIO</option>
                            <option value="INGRESO">INGRESO</option>
                            <option value="EGRESO">EGRESO</option>
                            <option value="COSTO">COSTO</option>
                            <option value="ORDEN">ORDEN</option>
                        </select>
                    </label>
                    <label class="field-select-sm">Moneda Por Defecto
                        <select id="default_currency"></select>
                    </label>
                    <label class="field-grow">Cuenta Padre
                        <select id="parent_id"></select>
                    </label>
                    <div class="form-checks">
                        <label><input type="checkbox" id="is_postable" checked> Imputable</label>
                        <label><input type="checkbox" id="is_monetary" checked> Monetaria</label>
                        <label><input type="checkbox" id="is_active" checked> Activa</label>
                    </div>
                    <div class="toolbar">
                        <button class="btn" type="submit">Guardar</button>
                        <button class="btn btn-secondary" id="reset-form" type="button">Limpiar</button>
                    </div>
                </form>
                <div class="toolbar">
                    <button class="btn btn-secondary" id="load-template" type="button">Cargar Plantilla PyME</button>
                </div>
            </section>

            <section class="card card-compact plan-tree-col">
                <h2>Árbol De Cuentas</h2>
                <p class="muted">Seleccione un título raíz para desplegar sus subcuentas. El check activa o desactiva la cuenta.</p>
                <div id="account-tree" class="account-tree-panel" role="tree" aria-label="Árbol De Cuentas"></div>
            </section>
        </div>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/plan-cuentas.js"></script>
</body>
</html>
