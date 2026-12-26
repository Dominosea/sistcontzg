-- Catálogos iniciales Contaría. No altera 001_phase1_core.sql.
-- Cuentas marcadas REVISAR_CONTADOR requieren validación de un contador venezolano.

SET NAMES utf8mb4;
SET time_zone = '-04:00';

INSERT INTO currencies (code, name, symbol, decimals, is_active) VALUES
    ('VES', 'Bolívar digital', 'Bs.', 2, 1),
    ('USD', 'Dólar estadounidense', 'USD', 2, 1),
    ('EUR', 'Euro', 'EUR', 2, 1);

-- Empresa técnica para alojar la plantilla jerárquica VEN-NIF.
-- No es un contribuyente real. REVISAR_CONTADOR: confirmar si la plantilla debe vivir fuera de companies.
INSERT INTO companies (
    id, rif, legal_name, tax_regime, reporting_currency, functional_currency,
    inflation_adjustment_enabled, is_active
) VALUES (
    'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'J-00000000-0',
    'PLANTILLA VEN-NIF (no operativa)',
    'ORDINARIO',
    'VES',
    'VES',
    0,
    0
);

INSERT INTO company_currencies (company_id, currency_code, is_enabled, is_default_input, rate_source, allow_fx_revaluation) VALUES
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'VES', 1, 1, 'BCV_OFFICIAL', 0),
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'USD', 1, 0, 'BCV_OFFICIAL', 1),
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'EUR', 1, 0, 'BCV_OFFICIAL', 1);

-- Plantilla VEN-NIF inicial. Jerarquía: clase / grupo / cuenta / subcuenta.
-- REVISAR_CONTADOR: el plan de cuentas VEN-NIF no es único; validar códigos, nombres y clasificación monetaria.

INSERT INTO accounts (id, company_id, parent_id, code, name, account_type, is_monetary, is_postable, default_currency, is_active) VALUES
('b0000001-0000-4000-8000-000000000001', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', NULL, '1', 'ACTIVO', 'ACTIVO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000002', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', NULL, '2', 'PASIVO', 'PASIVO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000003', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', NULL, '3', 'PATRIMONIO', 'PATRIMONIO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000004', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', NULL, '4', 'INGRESOS', 'INGRESO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000005', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', NULL, '5', 'COSTOS', 'COSTO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000006', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', NULL, '6', 'GASTOS', 'EGRESO', 1, 0, 'VES', 1);

INSERT INTO accounts (id, company_id, parent_id, code, name, account_type, is_monetary, is_postable, default_currency, is_active) VALUES
('b0000001-0000-4000-8000-000000000011', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000001', '1.1', 'ACTIVO CORRIENTE', 'ACTIVO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000012', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000001', '1.2', 'ACTIVO NO CORRIENTE', 'ACTIVO', 0, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000021', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000002', '2.1', 'PASIVO CORRIENTE', 'PASIVO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000022', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000002', '2.2', 'PASIVO NO CORRIENTE', 'PASIVO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000031', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000003', '3.1', 'CAPITAL Y RESERVAS', 'PATRIMONIO', 0, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000032', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000003', '3.2', 'RESULTADOS', 'PATRIMONIO', 0, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000041', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000004', '4.1', 'INGRESOS ORDINARIOS', 'INGRESO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000042', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000004', '4.2', 'OTROS INGRESOS', 'INGRESO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000051', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000005', '5.1', 'COSTO DE VENTAS', 'COSTO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000061', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000006', '6.1', 'GASTOS OPERATIVOS', 'EGRESO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000062', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000006', '6.2', 'GASTOS FINANCIEROS Y CAMBIARIOS', 'EGRESO', 1, 0, 'VES', 1);

INSERT INTO accounts (id, company_id, parent_id, code, name, account_type, is_monetary, is_postable, default_currency, is_active) VALUES
('b0000001-0000-4000-8000-000000000111', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000011', '1.1.01', 'EFECTIVO Y EQUIVALENTES', 'ACTIVO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000112', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000011', '1.1.02', 'CUENTAS POR COBRAR COMERCIALES', 'ACTIVO', 1, 0, 'VES', 1),
-- REVISAR_CONTADOR: inventarios son partida no monetaria; confirmar valuación VEN-NIF.
('b0000001-0000-4000-8000-000000000113', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000011', '1.1.03', 'INVENTARIOS', 'ACTIVO', 0, 0, 'VES', 1),
-- REVISAR_CONTADOR: crédito fiscal IVA y anticipos sujetos a normativa SENIAT vigente.
('b0000001-0000-4000-8000-000000000114', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000011', '1.1.04', 'CREDITOS FISCALES Y ANTICIPOS', 'ACTIVO', 1, 0, 'VES', 1),
-- REVISAR_CONTADOR: PPE no monetaria; confirmar tratamiento de revaluación y deterioro.
('b0000001-0000-4000-8000-000000000121', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000012', '1.2.01', 'PROPIEDAD PLANTA Y EQUIPO', 'ACTIVO', 0, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000211', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000021', '2.1.01', 'CUENTAS POR PAGAR COMERCIALES', 'PASIVO', 1, 0, 'VES', 1),
-- REVISAR_CONTADOR: débito fiscal IVA, retenciones e IGTF dependen de calendario y alícuotas vigentes.
('b0000001-0000-4000-8000-000000000212', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000021', '2.1.02', 'OBLIGACIONES FISCALES', 'PASIVO', 1, 0, 'VES', 1),
('b0000001-0000-4000-8000-000000000221', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000022', '2.2.01', 'PRESTAMOS A LARGO PLAZO', 'PASIVO', 1, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000000311', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000031', '3.1.01', 'CAPITAL SOCIAL', 'PATRIMONIO', 0, 1, 'VES', 1),
-- REVISAR_CONTADOR: reserva legal y resultados según Código de Comercio y estatutos.
('b0000001-0000-4000-8000-000000000312', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000031', '3.1.02', 'RESERVA LEGAL', 'PATRIMONIO', 0, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000000321', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000032', '3.2.01', 'RESULTADOS ACUMULADOS', 'PATRIMONIO', 0, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000000322', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000032', '3.2.02', 'RESULTADO DEL EJERCICIO', 'PATRIMONIO', 0, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000000411', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000041', '4.1.01', 'VENTAS', 'INGRESO', 1, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000000421', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000042', '4.2.01', 'GANANCIA EN CAMBIO', 'INGRESO', 1, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000000511', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000051', '5.1.01', 'COSTO DE MERCANCIA VENDIDA', 'COSTO', 1, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000000611', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000061', '6.1.01', 'GASTOS DE ADMINISTRACION', 'EGRESO', 1, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000000612', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000061', '6.1.02', 'GASTOS DE VENTAS', 'EGRESO', 1, 1, 'VES', 1),
-- REVISAR_CONTADOR: pérdida en cambio y cuentas de cierre FX según política de remedición.
('b0000001-0000-4000-8000-000000000621', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000062', '6.2.01', 'PERDIDA EN CAMBIO', 'EGRESO', 1, 1, 'VES', 1);

INSERT INTO accounts (id, company_id, parent_id, code, name, account_type, is_monetary, is_postable, default_currency, is_active) VALUES
('b0000001-0000-4000-8000-000000001111', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000111', '1.1.01.001', 'CAJA MONEDA NACIONAL', 'ACTIVO', 1, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000001112', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000111', '1.1.01.002', 'CAJA MONEDA EXTRANJERA', 'ACTIVO', 1, 1, 'USD', 1),
('b0000001-0000-4000-8000-000000001113', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000111', '1.1.01.003', 'BANCOS MONEDA NACIONAL', 'ACTIVO', 1, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000001114', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000111', '1.1.01.004', 'BANCOS MONEDA EXTRANJERA', 'ACTIVO', 1, 1, 'USD', 1),
('b0000001-0000-4000-8000-000000001121', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000112', '1.1.02.001', 'CLIENTES', 'ACTIVO', 1, 1, 'VES', 1),
-- REVISAR_CONTADOR: inventario de mercancías; confirmar método de valuación.
('b0000001-0000-4000-8000-000000001131', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000113', '1.1.03.001', 'MERCANCIAS', 'ACTIVO', 0, 1, 'VES', 1),
-- REVISAR_CONTADOR: IVA crédito fiscal.
('b0000001-0000-4000-8000-000000001141', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000114', '1.1.04.001', 'IVA CREDITO FISCAL', 'ACTIVO', 1, 1, 'VES', 1),
-- REVISAR_CONTADOR: retenciones de IVA e ISLR a favor.
('b0000001-0000-4000-8000-000000001142', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000114', '1.1.04.002', 'RETENCIONES A FAVOR', 'ACTIVO', 1, 1, 'VES', 1),
-- REVISAR_CONTADOR: PPE y depreciación acumulada.
('b0000001-0000-4000-8000-000000001211', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000121', '1.2.01.001', 'MOBILIARIO Y EQUIPOS', 'ACTIVO', 0, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000001212', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000121', '1.2.01.002', 'DEPRECIACION ACUMULADA', 'ACTIVO', 0, 1, 'VES', 1),
('b0000001-0000-4000-8000-000000002111', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000211', '2.1.01.001', 'PROVEEDORES', 'PASIVO', 1, 1, 'VES', 1),
-- REVISAR_CONTADOR: IVA débito fiscal.
('b0000001-0000-4000-8000-000000002121', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000212', '2.1.02.001', 'IVA DEBITO FISCAL', 'PASIVO', 1, 1, 'VES', 1),
-- REVISAR_CONTADOR: retenciones por enterar.
('b0000001-0000-4000-8000-000000002122', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000212', '2.1.02.002', 'RETENCIONES POR PAGAR', 'PASIVO', 1, 1, 'VES', 1),
-- REVISAR_CONTADOR: IGTF por pagar; alícuota y hecho imponible no se fijan en este seed.
('b0000001-0000-4000-8000-000000002123', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'b0000001-0000-4000-8000-000000000212', '2.1.02.003', 'IGTF POR PAGAR', 'PASIVO', 1, 1, 'VES', 1);
