# Checkpoint de cierre — Fase 1

Fecha: 25/12/2026  
Base: `contaria_db` en `127.0.0.1:3307`  
Motor: MariaDB 11.3.2  
Aplicación: `http://localhost/sistcontzg/`

Este documento cierra la Fase 1 con las pruebas CLI reejecutadas, las vistas verificadas y las observaciones pendientes. No se modificaron `database/migrations/001_phase1_core.sql`, `src/Domain/Money.php` ni `src/Services/LedgerService.php`.

## Pruebas CLI

Comando y resultado de la reejecución del 25/12/2026:

| Prueba | Resultado |
|---|---|
| `database/tests/test_ledger_cli.php` | 11 PASS, 0 FAIL |
| `database/tests/test_api_rbac_cli.php` | 12 PASS, 0 FAIL |
| `database/tests/test_phase1_gaps_cli.php` | 11 PASS, 0 FAIL |

### `test_ledger_cli.php`

- Cuadre VES y publicación correlativa
- Cuadre USD convertido a VES con tasa vigente
- Cuadre EUR con tasa manual
- Rechazo de desbalance VES
- Bloqueo de período cerrado
- Reapertura auditada del período
- Reverso vinculado a `reversed_entry_id`
- Rechazo de acceso y de publicación cross-tenant
- `account_period_balances` actualizado al publicar
- `audit_logs` append-only

### `test_api_rbac_cli.php`

- Login y alta de empresas A/B
- Denegación cross-tenant en lectura de cuentas, lectura de asientos y escritura
- AUDITOR lee asientos y no escribe
- Idempotencia en creación y publicación
- Registro en `audit_logs`

### `test_phase1_gaps_cli.php`

- Alta de período ABIERTO y rechazo de duplicado
- Borrador, detalle con moneda original/tasa/VES y publicación con líneas
- Balance de comprobación, libro diario y libro mayor cuadrados

## Vistas verificadas

Servidor de humo: `http://localhost/sistcontzg/public/`

| Vista | Verificación |
|---|---|
| `public/index.php` | Login de roles de prueba y de Trino Amezquita |
| `public/empresas.php` | Selector, alta compacta y monedas VES/USD/EUR |
| `public/plan-cuentas.php` | Árbol, acordeón exclusivo de títulos raíz, check `is_active` sin colapsar, alta/edición |
| `public/asientos.php` | Borrador, tasa de respaldo, cuadre, publicación, detalle inmutable y reverso |
| `public/reportes.php` | Diario, mayor y comprobación de Fase 1 |

Checklist de referencia: `docs/smoke_ui_fase1.md`.

En `asientos.php` se comprobó el 25/12/2026:

- Fecha `25/12/2026` y período `12/2026 — ABIERTO`
- Tasa manual USD `36,500000` visible como respaldo
- Contrapartida automática de `150,50`
- Publicación del asiento 2 y reverso como asiento 3

## Acceso de Trino Amezquita

Usuario: `Trino Amezquita`  
Correo: `viajacontrino@gmail.com`  
2FA: desactivado  
Rol: `CONTADOR` en las empresas activas listadas por el API

Prueba HTTP real contra Apache (`http://localhost/sistcontzg/`):

- `POST api/auth/login.php`: `ok: true`, `totp_required: false`
- `GET api/auth/me.php`: sesión de `viajacontrino@gmail.com`
- `GET api/companies/list.php`: 17 empresas activas, todas con rol `CONTADOR`

Incluye `Empresa Pruebas Contaria` (`J-PRUEBA-001-1`).

El navegador de trabajo, al momento de esta comprobación, tenía sesión de `admin.pruebas@contaria.local` sobre `Empresa Pruebas Contaria`. El acceso de Trino quedó confirmado por HTTP, no por esa pestaña.

`Empresa Compacta Prueba` (`J-87654321-0`) existe y está activa, pero no aparece en la membresía actual de Trino. `PLANTILLA VEN-NIF` está inactiva y el listado de empresas no la devuelve.

## Observaciones pendientes

1. Limpieza de datos de humo. Tras las pruebas CLI y de UI quedan empresas, usuarios y movimientos de ensayo. No se borraron en este cierre.
2. Fase 1 no incluye PDF/Excel de reportes ni Balance General / Estado de Resultados.
3. El dígito verificador SENIAT del RIF no se exige todavía. `Support\Rif` solo valida formato `L-12345678-9`. Ver `REVISAR_CONTADOR`.
4. `api/companies/create.php` acepta RIF fuera del formato de terceros; las empresas de prueba CLI usan RIF como `J-TESTA-...` y `J-P2A-...`.
5. Las tasas BCV oficiales cargadas están fechadas `28/12/2026`. Para operar el `25/12/2026` hace falta tasa previa o respaldo manual.
6. Los archivos de Fase 2 (`003_phase2_taxes_ap_ar.sql`, repositorios, servicios, endpoints y `test_phase2_core_cli.php`) ya estaban en el árbol y se revalidaron: 17 PASS, 0 FAIL. Quedan sujetos a revisión contable.

## Limpieza de datos de humo pendiente

Conservar:

- Plantilla `aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa` / `J-00000000-0`
- Empresa operativa `Empresa Pruebas Contaria` / `J-PRUEBA-001-1`
- Usuarios `*.pruebas@contaria.local` y `viajacontrino@gmail.com`

Eliminar o archivar cuando se autorice la limpieza:

- Empresas CLI: `J-TESTA-*`, `J-TESTB-*`, `J-RBACA-*`, `J-RBACB-*`, `J-GAPS-*`, `J-P2A-*`, `J-P2B-*`
- Empresas UI: `J-UI-FASE1-001` (`comercializadora andina ca`), `J-87654321-0` (`Empresa Compacta Prueba`)
- Usuarios `*@test.local`, `ui.fase1@contaria.local`, `yosef.c@example.com`
- En `Empresa Pruebas Contaria`: cuenta `9 CUENTA PRUEBA COMPACTA` (inactiva), tasa manual USD `25/12/2026`, asientos 1 a 3 de humo
- Facturas y pagos dejados por `test_phase2_core_cli.php`

Hasta esa limpieza, el listado de empresas de Trino mezcla la empresa de prueba operativa con empresas de CLI.

## Notas REVISAR_CONTADOR

- Catálogo de condición fiscal de terceros
- Códigos, bases y alícuotas vigentes de IVA e IGTF
- Base legal de retención IVA e ISLR
- Cuentas y lados de plantillas automáticas
- Signo del diferencial cambiario en cobro/pago
- Hecho imponible y lado del IGTF
- Pago cruzado entre monedas distintas
- Plan VEN-NIF, cuentas monetarias y tratamiento de inventarios, PPE, IVA e IGTF del seed 002
- Algoritmo oficial del dígito verificador SENIAT
