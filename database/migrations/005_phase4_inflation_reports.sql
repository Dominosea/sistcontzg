-- Fase 4: INPC, corridas de ajuste por inflación, snapshot de cierre y soporte de exportación.
-- No modifica 001_phase1_core.sql, 002_seed_catalogs.sql, 003_phase2_taxes_ap_ar.sql ni 004_phase3_banking_assets.sql.
-- Toda duda de política contable queda marcada REVISAR_CONTADOR.

SET NAMES utf8mb4;
SET time_zone = '-04:00';

-- INPC BCV por fecha. No se cargan valores oficiales en esta migración.
-- REVISAR_CONTADOR: confirmar fuente, periodicidad y fecha de publicación del INPC.
CREATE TABLE inflation_indices (
    id CHAR(36) PRIMARY KEY,
    index_date DATE NOT NULL,
    inpc_value DECIMAL(18,6) NOT NULL,
    source_ref VARCHAR(255) NOT NULL,
    notes VARCHAR(500) NULL,
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inflation_index_date (index_date),
    CONSTRAINT chk_inflation_inpc CHECK (inpc_value > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Corrida de ajuste por inflación VEN-NIF.
-- El servicio rechaza la corrida si companies.functional_currency = 'USD'
-- o si inflation_adjustment_enabled = 0.
-- REVISAR_CONTADOR: fecha base del INPC, cuentas de resultado por exposición a la inflación y asiento de reexpresión.
CREATE TABLE inflation_adjustment_runs (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    period_id CHAR(36) NOT NULL,
    origin_index_date DATE NOT NULL,
    closing_index_date DATE NOT NULL,
    origin_inpc DECIMAL(18,6) NOT NULL,
    closing_inpc DECIMAL(18,6) NOT NULL,
    factor DECIMAL(18,6) NOT NULL,
    status ENUM('BLOCKED', 'CALCULATED') NOT NULL,
    block_reason VARCHAR(300) NULL,
    journal_entry_id CHAR(36) NULL,
    idempotency_key VARCHAR(80) NULL,
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inflation_run_period (company_id, period_id),
    UNIQUE KEY uq_inflation_run_idem (company_id, idempotency_key),
    KEY idx_inflation_run_company (company_id, created_at),
    CONSTRAINT fk_iar_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_iar_period FOREIGN KEY (period_id) REFERENCES fiscal_periods(id),
    CONSTRAINT fk_iar_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inflation_adjustment_lines (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    run_id CHAR(36) NOT NULL,
    account_id CHAR(36) NOT NULL,
    is_monetary TINYINT(1) NOT NULL,
    historical_ves DECIMAL(18,4) NOT NULL,
    restated_ves DECIMAL(18,4) NOT NULL,
    difference_ves DECIMAL(18,4) NOT NULL,
    KEY idx_ial_run (run_id),
    CONSTRAINT fk_ial_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_ial_run FOREIGN KEY (run_id) REFERENCES inflation_adjustment_runs(id),
    CONSTRAINT fk_ial_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Snapshot de cierre: copia de reportes de cierre al momento de guardarlo.
-- REVISAR_CONTADOR: confirmar si el snapshot debe tomarse solo con el período CERRADO.
CREATE TABLE closing_snapshots (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    period_id CHAR(36) NOT NULL,
    snapshot_json JSON NOT NULL,
    idempotency_key VARCHAR(80) NULL,
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_closing_snapshot_period (company_id, period_id),
    UNIQUE KEY uq_closing_snapshot_idem (company_id, idempotency_key),
    CONSTRAINT fk_cs_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_cs_period FOREIGN KEY (period_id) REFERENCES fiscal_periods(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bitácora de exportaciones completas pedidas por el cliente.
CREATE TABLE company_export_runs (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    export_format ENUM('JSON', 'CSV', 'XLSX') NOT NULL,
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_export_company_date (company_id, created_at),
    CONSTRAINT fk_cer_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Saldos publicados por cuenta y fecha, para reportes de cierre y snapshot.
CREATE VIEW v_closing_account_balances AS
SELECT
    jl.company_id,
    jl.account_id,
    je.period_id,
    je.entry_date,
    je.status,
    jl.debit_ves,
    jl.credit_ves
FROM journal_lines jl
INNER JOIN journal_entries je
    ON je.id = jl.entry_id
   AND je.company_id = jl.company_id
WHERE je.status IN ('PUBLISHED', 'REVERSED');

-- Líneas publicadas para exportación completa de la empresa.
CREATE VIEW v_export_journal_lines AS
SELECT
    je.company_id,
    je.id AS entry_id,
    je.period_id,
    je.entry_number,
    je.entry_date,
    je.entry_type,
    je.description AS entry_description,
    je.status,
    jl.id AS line_id,
    jl.line_no,
    jl.account_id,
    a.code AS account_code,
    a.name AS account_name,
    jl.currency_code,
    jl.amount_orig,
    jl.fx_rate_to_ves,
    jl.debit_ves,
    jl.credit_ves
FROM journal_entries je
INNER JOIN journal_lines jl
    ON jl.entry_id = je.id
   AND jl.company_id = je.company_id
INNER JOIN accounts a
    ON a.id = jl.account_id
   AND a.company_id = jl.company_id
WHERE je.status IN ('PUBLISHED', 'REVERSED', 'DRAFT');
