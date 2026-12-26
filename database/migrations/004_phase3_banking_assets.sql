-- Fase 3: bancos, conciliación, activos fijos, depreciación y presupuesto.
-- No modifica 001_phase1_core.sql, 002_seed_catalogs.sql ni 003_phase2_taxes_ap_ar.sql.
-- Toda duda de política contable queda marcada REVISAR_CONTADOR.

SET NAMES utf8mb4;
SET time_zone = '-04:00';

CREATE TABLE bank_accounts (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    gl_account_id CHAR(36) NOT NULL,
    bank_name VARCHAR(120) NOT NULL,
    account_number VARCHAR(40) NOT NULL,
    currency_code VARCHAR(3) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bank_company_number (company_id, account_number, currency_code),
    KEY idx_bank_company (company_id, is_active),
    CONSTRAINT fk_bank_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_bank_gl FOREIGN KEY (gl_account_id) REFERENCES accounts(id),
    CONSTRAINT fk_bank_currency FOREIGN KEY (currency_code) REFERENCES currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bank_statement_imports (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    bank_account_id CHAR(36) NOT NULL,
    source_format ENUM('CSV', 'XLSX') NOT NULL,
    source_name VARCHAR(180) NOT NULL,
    content_hash CHAR(64) NOT NULL,
    imported_count INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
    idempotency_key VARCHAR(80) NULL,
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bank_import_idem (company_id, idempotency_key),
    KEY idx_bank_import_hash (company_id, bank_account_id, content_hash),
    CONSTRAINT fk_bsi_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_bsi_bank FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bank_statement_lines (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    bank_account_id CHAR(36) NOT NULL,
    import_id CHAR(36) NOT NULL,
    statement_date DATE NOT NULL,
    description VARCHAR(300) NOT NULL,
    reference VARCHAR(80) NULL,
    -- Monto con signo: positivo = entrada al banco; negativo = salida. REVISAR_CONTADOR: confirmar convención del extracto.
    amount_orig DECIMAL(18,4) NOT NULL,
    currency_code VARCHAR(3) NOT NULL,
    line_hash CHAR(64) NOT NULL,
    match_status ENUM('UNMATCHED', 'MATCHED') NOT NULL DEFAULT 'UNMATCHED',
    matched_journal_line_id CHAR(36) NULL,
    matched_at DATETIME NULL,
    matched_by CHAR(36) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bank_line_hash (company_id, bank_account_id, line_hash),
    KEY idx_bank_lines_status (company_id, bank_account_id, match_status, statement_date),
    CONSTRAINT fk_bsl_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_bsl_bank FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id),
    CONSTRAINT fk_bsl_import FOREIGN KEY (import_id) REFERENCES bank_statement_imports(id),
    CONSTRAINT fk_bsl_currency FOREIGN KEY (currency_code) REFERENCES currencies(code),
    CONSTRAINT fk_bsl_journal_line FOREIGN KEY (matched_journal_line_id) REFERENCES journal_lines(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fixed_assets (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    asset_code VARCHAR(40) NOT NULL,
    name VARCHAR(180) NOT NULL,
    acquisition_date DATE NOT NULL,
    currency_code VARCHAR(3) NOT NULL,
    cost_orig DECIMAL(18,4) NOT NULL,
    residual_value DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    useful_life_months SMALLINT UNSIGNED NOT NULL,
    fx_rate_to_ves DECIMAL(18,6) NOT NULL,
    fx_rate_date DATE NOT NULL,
    accumulated_orig DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    last_depreciated_period CHAR(36) NULL,
    -- PPE no monetaria: conserva tasa histórica. El valor queda fijado en 0.
    is_monetary TINYINT(1) NOT NULL DEFAULT 0,
    asset_account_id CHAR(36) NOT NULL,
    accum_account_id CHAR(36) NOT NULL,
    expense_account_id CHAR(36) NOT NULL,
    status ENUM('ACTIVE', 'FULLY_DEPRECIATED', 'DISPOSED') NOT NULL DEFAULT 'ACTIVE',
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_asset_code (company_id, asset_code),
    KEY idx_assets_company_status (company_id, status),
    CONSTRAINT fk_fa_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_fa_currency FOREIGN KEY (currency_code) REFERENCES currencies(code),
    CONSTRAINT fk_fa_last_period FOREIGN KEY (last_depreciated_period) REFERENCES fiscal_periods(id),
    CONSTRAINT fk_fa_asset_acc FOREIGN KEY (asset_account_id) REFERENCES accounts(id),
    CONSTRAINT fk_fa_accum_acc FOREIGN KEY (accum_account_id) REFERENCES accounts(id),
    CONSTRAINT fk_fa_exp_acc FOREIGN KEY (expense_account_id) REFERENCES accounts(id),
    CONSTRAINT chk_fa_cost CHECK (cost_orig > 0),
    CONSTRAINT chk_fa_residual CHECK (residual_value >= 0 AND residual_value < cost_orig),
    CONSTRAINT chk_fa_life CHECK (useful_life_months > 0),
    CONSTRAINT chk_fa_monetary CHECK (is_monetary = 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE depreciation_schedules (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    fixed_asset_id CHAR(36) NOT NULL,
    period_id CHAR(36) NOT NULL,
    amount_orig DECIMAL(18,4) NOT NULL,
    amount_ves DECIMAL(18,4) NOT NULL,
    currency_code VARCHAR(3) NOT NULL,
    fx_rate_to_ves DECIMAL(18,6) NOT NULL,
    journal_entry_id CHAR(36) NULL,
    status ENUM('DRAFT', 'PUBLISHED') NOT NULL DEFAULT 'DRAFT',
    idempotency_key VARCHAR(80) NULL,
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_depr_asset_period (fixed_asset_id, period_id),
    KEY idx_depr_company_period (company_id, period_id),
    CONSTRAINT fk_ds_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_ds_asset FOREIGN KEY (fixed_asset_id) REFERENCES fixed_assets(id),
    CONSTRAINT fk_ds_period FOREIGN KEY (period_id) REFERENCES fiscal_periods(id),
    CONSTRAINT fk_ds_currency FOREIGN KEY (currency_code) REFERENCES currencies(code),
    CONSTRAINT fk_ds_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE budgets (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    period_id CHAR(36) NOT NULL,
    account_id CHAR(36) NOT NULL,
    currency_code VARCHAR(3) NOT NULL,
    budget_amount_orig DECIMAL(18,4) NOT NULL,
    budget_amount_ves DECIMAL(18,4) NOT NULL,
    fx_rate_to_ves DECIMAL(18,6) NOT NULL,
    notes VARCHAR(300) NULL,
    updated_by CHAR(36) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_budget_period_account (company_id, period_id, account_id),
    KEY idx_budget_company_period (company_id, period_id),
    CONSTRAINT fk_bud_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_bud_period FOREIGN KEY (period_id) REFERENCES fiscal_periods(id),
    CONSTRAINT fk_bud_account FOREIGN KEY (account_id) REFERENCES accounts(id),
    CONSTRAINT fk_bud_currency FOREIGN KEY (currency_code) REFERENCES currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
