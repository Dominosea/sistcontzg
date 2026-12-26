# Accesos de prueba — Contaría

Ingreso: http://localhost/sistcontzg/public/index.php

Después del login, seleccione **Empresa Pruebas Contaria** (RIF J-PRUEBA-001-1).

Ninguna de estas cuentas tiene 2FA activo.

| Rol | Correo | Contraseña |
|---|---|---|
| ADMIN | admin.pruebas@contaria.local | Admin.Prueba1! |
| CONTADOR | contador.pruebas@contaria.local | Contador.Prueba1! |
| OPERADOR | operador.pruebas@contaria.local | Operador.Prueba1! |
| AUDITOR | auditor.pruebas@contaria.local | Auditor.Prueba1! |

Los cuatro roles no pueden compartir un mismo correo: `users.email` es UNIQUE.