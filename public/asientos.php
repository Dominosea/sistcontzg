<!DOCTYPE html>
<html lang="es-VE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contaría — Asientos</title>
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
        <h1>Asientos</h1>
        <p>Empresa activa: <strong id="shell-company" class="title-case"></strong></p>
        <div id="alert" class="alert hidden" role="status"></div>

        <section class="card card-compact stack stack-compact">
            <h2>Nuevo Borrador</h2>
            <form id="draft-form" class="stack stack-compact">
                <div class="form-compact journal-header">
                    <label class="field-select-sm">Período Abierto
                        <select id="period_id" required></select>
                    </label>
                    <button class="btn btn-secondary" id="period-shortcut" type="button">Alta De Período</button>
                    <label class="field-code">Fecha
                        <input id="entry_date" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10" required>
                    </label>
                    <label class="field-grow">Concepto
                        <input id="description" required>
                    </label>
                    <div id="rates-current" class="journal-rates" aria-live="polite"></div>
                </div>

                <div class="journal-lines-head" aria-hidden="true">
                    <span>Cuenta Imputable</span>
                    <span>Moneda</span>
                    <span>Monto Original</span>
                    <span>Tasa Por Fecha</span>
                    <span>Debe/Haber</span>
                    <span>Equivalente Bs</span>
                    <span>Acciones</span>
                </div>
                <div id="lines" class="journal-lines"></div>
                <p class="muted journal-preview-note">El equivalente en Bs es solo vista previa. El API calcula y guarda los montos oficiales.</p>

                <div class="toolbar">
                    <button class="btn btn-secondary" id="add-line" type="button">Agregar Línea</button>
                    <button class="btn btn-secondary" id="square-diff" type="button">Cuadrar diferencia</button>
                    <button class="btn" type="submit">Guardar Borrador</button>
                </div>
                <div id="balance-light" class="balance-light is-unbalanced" role="status">Semáforo de cuadre: complete las líneas.</div>
            </form>

            <form id="period-form" class="form-compact journal-aux hidden">
                <label class="field-code">Año
                    <input id="fiscal_year" inputmode="numeric" required>
                </label>
                <label class="field-code">Mes
                    <input id="fiscal_month" inputmode="numeric" required>
                </label>
                <button class="btn" type="submit">Crear Período Abierto</button>
            </form>

            <form id="manual-rate-form" class="form-compact journal-aux">
                <label class="field-select-sm">Moneda
                    <select id="manual_currency"></select>
                </label>
                <label class="field-code">Fecha Tasa
                    <input id="manual_rate_date" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10" required>
                </label>
                <label class="field-code">Tasa a VES
                    <input id="manual_rate_value" inputmode="decimal" placeholder="0,000000" required>
                </label>
                <button class="btn btn-secondary" type="submit">Cargar Tasa Manual</button>
            </form>
        </section>

        <section class="card card-compact">
            <h2>Borradores Y Publicados</h2>
            <div class="table-wrap">
                <table class="table-compact">
                    <thead>
                        <tr>
                            <th>Número</th>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Concepto</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="entries-body"></tbody>
                </table>
            </div>
        </section>

        <section class="card card-compact stack stack-compact hidden" id="entry-detail">
            <h2>Detalle Del Asiento</h2>
            <div id="entry-detail-body"></div>
        </section>

        <section class="card card-compact">
            <h2>Períodos</h2>
            <div class="table-wrap">
                <table class="table-compact">
                    <thead>
                        <tr>
                            <th>Período</th>
                            <th>Estado</th>
                            <th>Cierre</th>
                            <th>Reapertura</th>
                        </tr>
                    </thead>
                    <tbody id="periods-body"></tbody>
                </table>
            </div>
        </section>
    </main>
    <script src="../assets/js/core/format.js"></script>
    <script src="../assets/js/core/api.js"></script>
    <script src="../assets/js/shell.js"></script>
    <script src="../assets/js/asientos.js"></script>
</body>
</html>
