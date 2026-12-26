# Nota de arranque — Contaría v0.4.1

- Base: `dist/contaria_release_fase4.zip` (203.568 bytes, incluye `docs/SHA256SUMS_fase4.txt`) y tag `v0.4.0-fase4` en `main` (`d5dd92d` en `https://github.com/Dominosea/sistcontzg.git`).
- Integridad congelada (no tocar salvo dictamen explícito): migraciones `001` a `005`, `Money.php`, `LedgerService.php` y `PaymentService.php`.
- Tareas prioritarias:
  1. Incorporar los SHA-256 verificados en `docs/checkpoint_fase4.md` y `docs/release_checklist.md`.
  2. Obtener dictamen contable sobre marcas `REVISAR_CONTADOR` (naturaleza de `2.1.02.003` en IGTF, criterios de cierre/REI y formato SENIAT).
  3. Aislar o depurar datos de humo en un entorno de pruebas antes de abrir empresas reales.
  4. Verificar respaldo de `contaria_db` y creación de `config/env.php` desde `config/env.example.php` en destino.