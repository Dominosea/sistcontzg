# Checkpoint de cierre — Fase 3

Fecha: 25/12/2026  
Base: `contaria_db` en `127.0.0.1:3307`  
Motor: MariaDB 11.3.2  
Aplicación: `http://localhost/sistcontzg/`

Este documento cierra la Fase 3 con las pruebas CLI reejecutadas, las vistas verificadas y las observaciones pendientes. No se modificaron `database/migrations/001_phase1_core.sql`, `002_seed_catalogs.sql`, `003_phase2_taxes_ap_ar.sql`, `004_phase3_banking_assets.sql`, `src/Domain/Money.php`, `src/Services/LedgerService.php` ni `src/Services/PaymentService.php`.

## Pruebas CLI

Comando y resultado de la reejecución del 25/12/2026:

| Prueba | Resultado |
|---|---|
| `database/tests/test_ledger_cli.php` | 11 PASS, 0 FAIL |
| `database/tests/test_api_rbac_cli.php` | 12 PASS, 0 FAIL |
| `database/tests/test_phase1_gaps_cli.php` | 11 PASS, 0 FAIL |
| `database/tests/test_phase2_core_cli.php` | 17 PASS, 0 FAIL |
| `database/tests/test_igtf_cli.php` | 12 PASS, 0 FAIL |
| `database/tests/test_phase3_banking_assets_cli.php` | 21 PASS, 0 FAIL |

### `test_ledger_cli.php`

- Cuadre VES y publicación correlativa
- Cuadre USD/EUR con tasa vigente o manual
- Rechazo de desbalance, período cerrado y acceso cross-tenant
- Reverso, saldos de período y `audit_logs` append-only

### `test_api_rbac_cli.php`

- Login, alta de empresas A/B y denegación cross-tenant
- AUDITOR lee asientos y no escribe
- Idempotencia en creación y publicación

### `test_phase1_gaps_cli.php`

- Alta de período, borrador, detalle y publicación
- Balance de comprobación, libro diario y libro mayor cuadrados

### `test_phase2_core_cli.php`

- Terceros, RIF, ventas/compras multimoneda, abonos, retenciones
- Aislamiento cross-tenant en terceros, facturas y pagos

### `test_igtf_cli.php`

- Cobro USD/EUR con IGTF que cuadra en VES
- El IGTF de cobro debita `2.1.02.003` y acredita CxC una sola vez por asignación
- Pago EUR con IGTF que debita CxP una vez por caja y una por IGTF

### `test_phase3_banking_assets_cli.php`

- Alta de cuenta bancaria VES, importación CSV/XLSX, idempotencia y reimportación por hash
- Sugerencia y conciliación asistida
- Alta de activo fijo USD no monetario
- Depreciación mensual publicada e idempotente
- Presupuesto vs real
- AUDITOR no importa extractos y sí lista activos
- Depreciación sin CSRF rechazada

## Vistas verificadas

Servidor de humo: `http://localhost/sistcontzg/public/`  
Usuario: `viajacontrino@gmail.com`  
Empresa: `Empresa Pruebas Contaria` (`J-PRUEBA-001-1`)  
Rol: `CONTADOR`

| Vista | Verificación |
|---|---|
| `public/bancos.php` | Alta VES, importación CSV, sugerencias y conciliación asistida |
| `public/activos.php` | Alta de activo no monetario, listado y depreciación mensual idempotente |
| `public/presupuestos.php` | Carga de presupuesto y comparativa presupuesto vs real |
| `public/pagos.php` | Aviso IGTF visible |
| Navegación | Enlaces Bancos, Activos y Presupuestos en las vistas existentes |

Comprobado el 25/12/2026 a 1280 px y 1440 px, sin desbordamiento horizontal:

- Cuenta `Banco Mercantil UI` / `0102-UI-001` / VES
- Extracto: `DEP-UI-1` 1.500,00 VES conciliado; `COM-UI-1` -15,00 VES pendiente
- Activo `AF-UI-001` Mobiliario UI, USD 1.200,00, acumulada 100,00, no monetario
- Segunda depreciación del período: no duplicó el asiento
- Presupuesto `6.1.01`: 4.000,00 vs real 3.650,00, variación -350,00

RBAC de escritura: con `auditor.pruebas@contaria.local` quedaron deshabilitados Guardar, Importar, Conciliar, Ejecutar Depreciación y Guardar Presupuesto. La comparativa de presupuestos siguió legible.

## Datos de humo a depurar

Conservar:

- Plantilla `aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa` / `J-00000000-0`
- Empresa operativa `Empresa Pruebas Contaria` / `J-PRUEBA-001-1`
- Usuarios `*.pruebas@contaria.local` y `viajacontrino@gmail.com`

Eliminar o archivar cuando se autorice la limpieza:

- Empresas CLI: `J-TESTA-*`, `J-TESTB-*`, `J-RBACA-*`, `J-RBACB-*`, `J-GAPS-*`, `J-P2A-*`, `J-P2B-*`, `J-IGTF-*`, `J-P3A-*`, `J-P3B-*`
- Usuarios `*@test.local`
- En `Empresa Pruebas Contaria`:
  - Cuenta bancaria `Banco Mercantil UI` / `0102-UI-001`
  - Líneas de extracto `DEP-UI-1` y `COM-UI-1`
  - Activo `AF-UI-001`
  - Presupuesto de `6.1.01` por 4.000,00 VES
  - Asientos 1 a 7 de humo (facturas, cobros, depósito UI y depreciación UI)

Hasta esa limpieza, el listado de empresas de Trino mezcla la empresa de prueba operativa con empresas de CLI.

## Pendientes REVISAR_CONTADOR

- Convención de signo del extracto bancario: positivo = entrada; negativo = salida
- Depreciación lineal, tasa histórica, meses consecutivos y cuenta de activo no monetaria
- Real presupuestario expresado como débitos menos créditos del período
- En cobro, IGTF debita `2.1.02.003` y acredita CxC una sola vez por asignación
- Signo del diferencial cambiario y pago cruzado entre monedas distintas
- Formato SENIAT de libros de compras/ventas y tramos de antigüedad
- Plan VEN-NIF, cuentas monetarias e inventarios/PPE del seed 002
- Algoritmo oficial del dígito verificador SENIAT
- Fase 3 no incluye Balance General, Estado de Resultados ni Libro de Inventarios y Balances; esos reportes de cierre quedan para la Fase 4
