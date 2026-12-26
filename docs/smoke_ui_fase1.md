# Checklist de humo UI — Fase 1

Servidor esperado: `http://localhost/sistcontzg/public/index.php`

## Preparación

1. MariaDB en `127.0.0.1:3307` con `contaria_db`.
2. Usuario activo con `password_hash` generado por `password_hash()`.
3. Seleccionar una empresa con membresía activa.
4. Crear un período fiscal abierto desde `asientos.php` (`api/periods/create.php`) si aún no existe.
5. Consultar tasas vigentes en `asientos.php`. Si no hay tasa BCV, cargar una tasa manual de respaldo USD o EUR.

## Login y 2FA

- [ ] `public/index.php` muestra el formulario de correo y contraseña.
- [ ] Credenciales inválidas muestran el error del API.
- [ ] Login correcto sin TOTP redirige a `empresas.php`.
- [ ] Si `totp_required` es verdadero, aparece el paso TOTP y `api/auth/totp_verify.php` completa la sesión.
- [ ] `Salir` llama a `api/auth/logout.php` y vuelve al login.

## Empresas

- [ ] Lista solo empresas de la membresía activa.
- [ ] Seleccionar empresa guarda el contexto para las demás pantallas.
- [ ] Alta de empresa envía CSRF e Idempotency-Key y copia el plan VEN-NIF.
- [ ] Se pueden activar o desactivar VES, USD y EUR.

## Plan de cuentas

- [ ] El listado respeta la jerarquía por código.
- [ ] Alta de cuenta imputable o de grupo.
- [ ] Edición de nombre, tipo, padre y estado.

## Asientos

- [ ] Alta de período mes/año en estado ABIERTO.
- [ ] Consulta de tasa vigente VES/USD/EUR y carga manual de respaldo.
- [ ] Borrador con al menos dos líneas, moneda y tasa de referencia.
- [ ] Montos viajan al API como cadena decimal, nunca como float JSON.
- [ ] Detalle de asiento muestra moneda original, `fx_rate_to_ves`, `debit_ves` y `credit_ves`.
- [ ] Publicar un borrador y ver las líneas en la respuesta.
- [ ] Revertir un asiento publicado.
- [ ] Un AUDITOR no puede publicar ni crear borradores.

## Reportes

- [ ] Libro diario del período con débitos y créditos en VES y cuadre visible.
- [ ] Libro mayor de una cuenta imputable con saldo acumulado.
- [ ] Balance de comprobación desde `account_period_balances` con cuadre visible.
- [ ] Fechas `dd/mm/aaaa` y montos con coma decimal `es-VE`.

## Formato

- [ ] Fechas visibles en `dd/mm/aaaa`.
- [ ] Montos visibles con coma decimal `es-VE`.
- [ ] Nombres de personas y organizaciones en Title Case.
- [ ] En escritorio (≥1280px) no hay scroll horizontal.

## Endpoints usados

- `POST api/auth/login.php`
- `POST api/auth/totp_verify.php`
- `GET api/auth/me.php`
- `POST api/auth/logout.php`
- `GET api/companies/list.php`
- `POST api/companies/create.php`
- `GET|POST api/companies/currencies.php`
- `GET api/accounts/list.php`
- `POST api/accounts/create.php`
- `POST api/accounts/update.php`
- `GET api/periods/list.php`
- `POST api/periods/create.php`
- `GET api/rates/list.php`
- `POST api/rates/create_manual.php`
- `GET api/journal/list.php`
- `GET api/journal/detail.php`
- `POST api/journal/create_draft.php`
- `POST api/journal/post.php`
- `POST api/journal/reverse.php`
- `GET api/reports/diario.php`
- `GET api/reports/mayor.php`
- `GET api/reports/comprobacion.php`
