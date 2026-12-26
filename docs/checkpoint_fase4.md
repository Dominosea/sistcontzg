# Checkpoint de cierre — Fase 4A

Fecha: 25/12/2026  
Base: `contaria_db` en `127.0.0.1:3307`  
Motor: MariaDB 11.3.2  
Aplicación: `http://localhost/sistcontzg/`

Este documento cierra la Fase 4A: inflación, reportes de cierre, snapshot y exportación de empresa. Consolida las 7 suites CLI, las métricas verificadas en navegador y el listado íntegro de notas `REVISAR_CONTADOR`.

No se modificaron `database/migrations/001_phase1_core.sql`, `002_seed_catalogs.sql`, `003_phase2_taxes_ap_ar.sql`, `004_phase3_banking_assets.sql`, `005_phase4_inflation_reports.sql`, `src/Domain/Money.php`, `src/Services/LedgerService.php` ni `src/Services/PaymentService.php`. Tampoco se alteraron los contratos existentes de `api/*`.

## Hashes SHA-256 verificados

Fuente: `docs/SHA256SUMS_fase4.txt`.

| Archivo | SHA-256 |
|---|---|
| `database/migrations/001_phase1_core.sql` | `FB8F03265FEE86D74B7DBEC36268CA7EE981B31F5DD0880360D54B581B9D9F1C` |
| `database/migrations/002_seed_catalogs.sql` | `DA4727B264FB8108C9B4B86A2661475B0DDC5C79EF9565E4AA3471359FF36EC1` |
| `database/migrations/003_phase2_taxes_ap_ar.sql` | `3252AD102C410AE3BDEC3D653F5C85016240668BA21B9643B1D8E8A6B6EB70C9` |
| `database/migrations/004_phase3_banking_assets.sql` | `3F891FCC7994F67CC77F2020E04903C21B72DB159089FB194E2E16E419BE093F` |
| `database/migrations/005_phase4_inflation_reports.sql` | `630FD21BE8D2697D6AF2B77718D819A842029ED2AB60E2612BE5FF6AC1705325` |
| `src/Domain/Money.php` | `DB86234161812EA615D3C485FEF04225EB3E697EA2507D011013DA78F59C0F8A` |
| `src/Services/LedgerService.php` | `40F057E234FAEC2027FB7CFBB52C4520E107C9C4AA91FF3ED859AEF7496B9187` |
| `src/Services/PaymentService.php` | `72A88C6E96A774C9D348D17C7D76AA1DB5A770D1B59080EAF07A80F530CBDD68` |

Quedan fuera de este cierre: imprenta digital autorizada por el SENIAT, API pública y webhooks.

## Pruebas CLI

Suma de las 7 suites: **106 PASS, 0 FAIL**.

| Prueba | Resultado |
|---|---|
| `database/tests/test_ledger_cli.php` | 11 PASS, 0 FAIL |
| `database/tests/test_api_rbac_cli.php` | 12 PASS, 0 FAIL |
| `database/tests/test_phase1_gaps_cli.php` | 11 PASS, 0 FAIL |
| `database/tests/test_phase2_core_cli.php` | 17 PASS, 0 FAIL |
| `database/tests/test_igtf_cli.php` | 12 PASS, 0 FAIL |
| `database/tests/test_phase3_banking_assets_cli.php` | 21 PASS, 0 FAIL |
| `database/tests/test_phase4_inflation_reports_cli.php` | 22 PASS, 0 FAIL |

### `test_ledger_cli.php` — 11 PASS

- Cuadre VES y publicación correlativa
- Cuadre USD/EUR con tasa vigente o manual
- Rechazo de desbalance, período cerrado y acceso cross-tenant
- Reverso, saldos de período y `audit_logs` append-only

### `test_api_rbac_cli.php` — 12 PASS

- Login, alta de empresas A/B y denegación cross-tenant
- AUDITOR lee asientos y no escribe
- Idempotencia en creación y publicación

### `test_phase1_gaps_cli.php` — 11 PASS

- Alta de período, borrador, detalle y publicación
- Balance de comprobación, libro diario y libro mayor cuadrados

### `test_phase2_core_cli.php` — 17 PASS

- Terceros, RIF, ventas/compras multimoneda, abonos, retenciones
- Aislamiento cross-tenant en terceros, facturas y pagos

### `test_igtf_cli.php` — 12 PASS

- Cobro USD/EUR con IGTF que cuadra en VES
- El IGTF de cobro debita `2.1.02.003` y acredita CxC una sola vez por asignación
- Pago EUR con IGTF que debita CxP una vez por caja y una por IGTF

### `test_phase3_banking_assets_cli.php` — 21 PASS

- Alta de cuenta bancaria VES, importación CSV/XLSX, idempotencia y reimportación por hash
- Sugerencia y conciliación asistida
- Alta de activo fijo USD no monetario
- Depreciación mensual publicada e idempotente
- Presupuesto vs real
- AUDITOR no importa extractos y sí lista activos
- Depreciación sin CSRF rechazada

### `test_phase4_inflation_reports_cli.php` — 22 PASS

- Balance General, Estado de Resultados e Inventarios y Balances
- Exportación CSV es-VE y Excel
- Exportación completa de empresa y aislamiento cross-tenant
- Snapshot de cierre e idempotencia
- Carga de INPC de prueba
- Bloqueo de ajuste por inflación en empresa USD
- Corrida VES que reexpresa partida no monetaria
- AUDITOR consulta Balance General y no ejecuta ajuste
- Snapshot sin CSRF rechazado

## Métricas verificadas en navegador

Servidor de humo: `http://localhost/sistcontzg/public/`  
Usuario: `viajacontrino@gmail.com`  
Empresa: `Empresa Pruebas Contaria` (`J-PRUEBA-001-1`)  
Rol: `CONTADOR`  
Anchos: 1280 px y 1440 px, sin desbordamiento horizontal.

### Fase 3

| Vista | Métrica |
|---|---|
| `public/bancos.php` | Cuenta `Banco Mercantil UI` / `0102-UI-001` / VES; `DEP-UI-1` 1.500,00 VES conciliado; `COM-UI-1` -15,00 VES pendiente |
| `public/activos.php` | `AF-UI-001` Mobiliario UI, USD 1.200,00, acumulada 100,00, no monetario; segunda depreciación idempotente |
| `public/presupuestos.php` | `6.1.01`: presupuesto 4.000,00, real 3.650,00, variación -350,00 |
| `public/pagos.php` | Aviso IGTF visible |

RBAC de escritura con `auditor.pruebas@contaria.local`: Guardar, Importar, Conciliar, Ejecutar Depreciación y Guardar Presupuesto deshabilitados. La comparativa de presupuestos siguió legible.

### Fase 4A — `public/reportes.php`

| Consulta | Métrica verificada |
|---|---|
| Balance General | Activo 4.545,00 · Pasivo y patrimonio 4.545,00 · Resultado 125,00 · Cuadre: Sí · Corte 31/12/2026 |
| Estado de Resultados | Ingresos 3.775,00 · Costos 0,00 · Gastos 3.650,00 · Resultado 125,00 |
| Inventarios y Balances | Débitos 13.786,00 · Créditos 13.786,00 · Cuadre: Sí · Corte 31/12/2026 |
| Exportación | Cuentas 49 · Asientos 7 · Terceros 2 · Facturas 3 · Pagos 2 · Bancos 1 · Activos 1 · Presupuestos 1 |
| CSV Balance General | HTTP 200, `text/csv`, montos con coma decimal (`102,00`, `1.850,00`, `1.500,00`) |
| Snapshot de cierre | Mensaje `Snapshot de cierre guardado.` |

Pestañas visibles: Libro Diario, Libro Mayor, Balance De Comprobación, Libro De Compras, Libro De Ventas, Antigüedad CxC, Antigüedad CxP, Balance General, Estado De Resultados, Inventarios Y Balances, Exportación.

## Datos de humo a depurar

Conservar:

- Plantilla `aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa` / `J-00000000-0`
- Empresa operativa `Empresa Pruebas Contaria` / `J-PRUEBA-001-1`
- Usuarios `*.pruebas@contaria.local` y `viajacontrino@gmail.com`

Eliminar o archivar cuando se autorice `scripts/cleanup_smoke.php`:

- Empresas CLI: `J-TESTA-*`, `J-TESTB-*`, `J-RBACA-*`, `J-RBACB-*`, `J-GAPS-*`, `J-P2A-*`, `J-P2B-*`, `J-IGTF-*`, `J-P3A-*`, `J-P3B-*`, `J-P4A-*`, `J-P4B-*`, `J-P4U-*`
- Usuarios `*@test.local`
- Índices INPC de fixture con `source_ref = FIXTURE_TEST_REVISAR_CONTADOR`
- En `Empresa Pruebas Contaria`: cuenta `Banco Mercantil UI`, extracto `DEP-UI-1`/`COM-UI-1`, activo `AF-UI-001`, presupuesto `6.1.01`, asientos 1 a 7 de humo y el snapshot de cierre del período 12/2026

El script borra primero las tablas hijas de 005 (`inflation_adjustment_lines`, `inflation_adjustment_runs`, `closing_snapshots`, `company_export_runs`) y después el resto de tablas con `company_id`.

## Listado íntegro de notas REVISAR_CONTADOR

### Catálogos, RIF y plantilla

- Confirmar si la plantilla VEN-NIF debe vivir fuera de `companies`
- El plan de cuentas VEN-NIF no es único; validar códigos, nombres y clasificación monetaria
- Inventarios son partida no monetaria; confirmar valuación VEN-NIF
- Inventario de mercancías; confirmar método de valuación
- PPE no monetaria; confirmar tratamiento de revaluación y deterioro
- PPE y depreciación acumulada
- Crédito fiscal IVA y anticipos sujetos a normativa SENIAT vigente
- IVA crédito fiscal
- IVA débito fiscal
- Débito fiscal IVA, retenciones e IGTF dependen de calendario y alícuotas vigentes
- Retenciones de IVA e ISLR a favor
- Retenciones por enterar
- IGTF por pagar; alícuota y hecho imponible no se fijan en el seed 002
- Reserva legal y resultados según Código de Comercio y estatutos
- Pérdida en cambio y cuentas de cierre FX según política de remedición
- Catálogo de condición fiscal de terceros: pueden requerirse más valores (exento, persona natural, ente público)
- El RIF se valida por formato `L-12345678-9`; el dígito verificador SENIAT no se exige todavía
- Confirmar el algoritmo oficial del dígito verificador SENIAT antes de exigirlo

### Impuestos, retenciones, IGTF y plantillas de asiento

- Confirmar códigos, bases y alícuotas vigentes de IVA e IGTF; no hay tasa por defecto
- Confirmar si la base de retención IVA es el impuesto y la de ISLR el neto u otra base legal
- El IVA de facturas se toma de la regla vigente de la empresa; no hay alícuota fija en la vista
- Si no hay regla tributaria o de retención vigente, el sistema exige `REVISAR_CONTADOR`
- Validar cuentas y lados de las plantillas de asiento automático
- Plantillas iniciales alineadas al plan VEN-NIF copiado; validar cuentas y lados
- Hecho imponible, sujeto pasivo y si `2.1.02.003` se debita en cobro
- En cobro, el IGTF debita `2.1.02.003` y acredita CxC una sola vez por esa asignación
- Signo del diferencial cambiario en cobro/pago según política de remedición
- Pago cruzado entre monedas distintas no está definido
- Alícuotas de prueba de CLI no son tasas oficiales

### Libros, bancos, activos y presupuesto

- Formato SENIAT de libro de compras/ventas no validado; el listado usa las facturas registradas
- Tramos de antigüedad 0-30, 31-60, 61-90 y más de 90 no validados por el contador
- Convención de signo del extracto bancario: positivo = entrada; negativo = salida
- Depreciación lineal, tasa histórica, mes de inicio y cuentas de gasto/acumulada
- PPE se trata como partida no monetaria; confirmar clasificación de la cuenta
- Se exige depreciación mensual consecutiva; confirmar si se permiten saltos
- Real presupuestario expresado como débitos menos créditos del período; confirmar signo por tipo de cuenta

### Inflación, cierre y exportación

- Confirmar fuente, periodicidad y fecha de publicación del INPC BCV
- Valor INPC de carga manual
- Fecha base del INPC, cuentas de resultado por exposición a la inflación y asiento de reexpresión
- Las partidas monetarias no se reexpresan; las no monetarias se multiplican por INPC cierre / INPC origen
- La corrida calcula la reexpresión y no publica asiento
- INPC de prueba CLI no es valor oficial BCV
- Balance General: saldos acumulados hasta el cierre del período y resultado del ejercicio dentro del patrimonio; confirmar clasificación y signo
- Signo de presentación por tipo de cuenta en el Balance General
- Estado de Resultados: movimientos del período; confirmar si debe ser acumulado del ejercicio
- Estado de Resultados: confirmar agrupación de ingresos, costos y gastos
- Libro de Inventarios y Balances: formato legal del Código de Comercio no validado
- Balance General, Estado de Resultados e Inventarios y Balances usan saldos publicados; confirmar presentación, signo y formato legal
- Confirmar si el snapshot de cierre debe tomarse solo con el período `CERRADO`
- La exportación entrega los datos operativos de la empresa; confirmar si deben excluirse bitácoras o datos de membresía
