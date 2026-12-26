# Checklist de release — Contaría

Fecha de referencia: 25/12/2026  
Cierre cubierto: Fases 1 a 4A  
Fuera de este cierre: imprenta digital autorizada por el SENIAT, API pública y webhooks.

Este checklist no incluye credenciales reales. Los secretos viven solo en variables de entorno o en `config/env.php`, archivo que no se versiona.

## 1. Variables de entorno y configuración de producción

Copiar `config/env.example.php` a `config/env.php` o exportar las mismas claves. No usar el usuario `root` ni contraseña vacía en producción.

| Variable | Uso | Valor de producción |
|---|---|---|
| `CONTARIA_DB_HOST` | Host MariaDB | host privado, no `127.0.0.1` si la base está en otro nodo |
| `CONTARIA_DB_PORT` | Puerto MariaDB | puerto del servidor de producción |
| `CONTARIA_DB_NAME` | Base | nombre de la base productiva |
| `CONTARIA_DB_USER` | Usuario PDO | usuario de aplicación con privilegios mínimos |
| `CONTARIA_DB_PASS` | Clave PDO | secreto de producción; nunca en el repositorio |
| `CONTARIA_DB_CHARSET` | Charset | `utf8mb4` |

Comprobaciones:

- [ ] PHP 8.3 con PDO MySQL y `bcmath`
- [ ] MariaDB 11.3 compatible, `utf8mb4`, zona `-04:00`
- [ ] Migraciones aplicadas en orden: `001`, `002`, `003`, `004`, `005`
- [ ] `config/env.php` ausente del control de versiones
- [ ] HTTPS activo; la cookie `CONTARIASESSID` queda `secure`, `httponly` y `SameSite=Lax`
- [ ] Escrituras con `X-CSRF-Token` e `Idempotency-Key`
- [ ] Cron diario de `cron/sync_bcv_rate.php` con permiso de escritura en `cron/cache` y `cron/locks`
- [ ] DocumentRoot o alias apunta a la aplicación; `public/` es la entrada de UI y `api/` la de JSON
- [ ] `display_errors` apagado; logs de PHP y MariaDB fuera del DocumentRoot

Constantes de aplicación (`config/constants.php`):

- Moneda de reporte `VES`
- Escala de monto 4 y de tasa 6
- Plantilla `aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa`

## 2. Respaldo diario y prueba mensual de restauración

Requisito no funcional: backups diarios con prueba de restauración mensual documentada.

### Respaldo diario

- [ ] Dump lógico diario de la base productiva (`mariadb-dump` o `mysqldump`) con `--single-transaction --routines --triggers`
- [ ] Incluir esquema, datos, vistas `v_closing_account_balances` y `v_export_journal_lines`
- [ ] Conservar el dump fuera del servidor de aplicación
- [ ] Cifrar el archivo en reposo
- [ ] Retener al menos 30 días
- [ ] Registrar fecha, tamaño, hash y resultado del job
- [ ] No incluir `config/env.php` en el dump; respaldar secretos por el canal de secretos del entorno

Ejemplo sin credenciales reales:

```
mariadb-dump --host=HOST_PRIVADO --port=PUERTO --user=USUARIO_BACKUP --single-transaction --routines --triggers NOMBRE_BASE > contaria_YYYYMMDD.sql
```

### Prueba mensual de restauración

- [ ] Restaurar el último dump en una base aislada, distinta de producción
- [ ] Verificar conteos de `companies`, `journal_entries`, `journal_lines` y `audit_logs`
- [ ] Abrir un asiento publicado y confirmar partida doble en VES
- [ ] Ejecutar las 7 suites CLI contra la base restaurada de ensayo, nunca contra producción
- [ ] Documentar fecha, dump usado, duración y resultado
- [ ] Si la restauración falla, no promover el release

## 3. Aislamiento multiempresa

Toda tabla operativa lleva `company_id`. Un usuario solo opera empresas con membresía activa.

- [ ] Lectura: `company_id` obligatorio; membresía activa; roles `CONTADOR`, `ADMIN`, `OPERADOR`, `AUDITOR`
- [ ] Escritura de diario, bancos, activos, facturas y pagos: `ADMIN`, `CONTADOR`, `OPERADOR`
- [ ] Escritura de presupuesto, cierre, INPC, ajuste por inflación y snapshot: `ADMIN`, `CONTADOR`
- [ ] AUDITOR lee reportes, exportación y listados; no escribe
- [ ] CSRF e `Idempotency-Key` en escrituras
- [ ] Exportación `api/reports/export_company.php` exige `company_id` y membresía; empresa B no exporta datos de A
- [ ] Reportes de cierre y libros no cruzan `company_id`
- [ ] Ajuste por inflación rechazado si `functional_currency = 'USD'`
- [ ] Reejecutar `database/tests/test_api_rbac_cli.php` y el caso de exportación cruzada de `test_phase4_inflation_reports_cli.php`

## 4. Pendientes de validación contable y SENIAT

Un contador venezolano debe revisar estas notas antes de producción. El detalle íntegro está en `docs/checkpoint_fase4.md`.

- [ ] Plan VEN-NIF, cuentas monetarias, inventarios, PPE, IVA e IGTF del seed 002
- [ ] Alícuotas vigentes de IVA e IGTF y bases de retención IVA/ISLR
- [ ] Hecho imponible y lado del IGTF; en cobro, débito a `2.1.02.003` y crédito a CxC una sola vez
- [ ] Signo del diferencial cambiario y pago cruzado entre monedas
- [ ] Formato SENIAT de libros de compras y ventas
- [ ] Dígito verificador SENIAT del RIF
- [ ] Convención de signo del extracto bancario
- [ ] Depreciación lineal, tasa histórica y meses consecutivos
- [ ] Presentación de Balance General, Estado de Resultados e Inventarios y Balances
- [ ] Fuente oficial del INPC BCV, fecha base y asiento de reexpresión
- [ ] Condición para tomar snapshot solo con período `CERRADO`

### Fuera de este cierre

Estos puntos del alcance de Fase 4 no forman parte de 4A y no deben darse por entregados:

- [ ] Integración con una imprenta digital autorizada por el SENIAT para emitir facturas
- [ ] Emisión fiscal propia: fuera de alcance
- [ ] API pública
- [ ] Webhooks
- [ ] Dashboard de indicadores

## 5. Suites CLI de aceptación

Ejecutar en secuencia con PHP 8.3. Todas deben terminar en 0 FAIL.

- [ ] `database/tests/test_ledger_cli.php`
- [ ] `database/tests/test_api_rbac_cli.php`
- [ ] `database/tests/test_phase1_gaps_cli.php`
- [ ] `database/tests/test_phase2_core_cli.php`
- [ ] `database/tests/test_igtf_cli.php`
- [ ] `database/tests/test_phase3_banking_assets_cli.php`
- [ ] `database/tests/test_phase4_inflation_reports_cli.php`

Suma esperada de este cierre: 106 PASS, 0 FAIL.

Los SHA-256 de las migraciones `001` a `005`, `src/Domain/Money.php`, `src/Services/LedgerService.php` y `src/Services/PaymentService.php` están en `docs/SHA256SUMS_fase4.txt`.

## 6. Limpieza de humo

- [ ] Autorizar `scripts/cleanup_smoke.php` solo en el entorno de ensayo
- [ ] Conservar plantilla VEN-NIF, `Empresa Pruebas Contaria` y usuarios de roles / Trino
- [ ] El borrado respeta el orden de 005: líneas de inflación, corridas, snapshots, exportaciones, y después el resto de tablas con `company_id`
