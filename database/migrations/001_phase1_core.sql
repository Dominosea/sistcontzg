SET NAMES utf8mb4;
SET time_zone = '-04:00';

CREATE TABLE currencies (
    code VARCHAR(3) PRIMARY KEY,
    name VARCHAR(40) NOT NULL,
    symbol VARCHAR(10) NOT NULL,
    decimals TINYINT UNSIGNED NOT NULL DEFAULT 2,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id CHAR(36) PRIMARY KEY,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    totp_secret VARCHAR(64) NULL,
    totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies (
    id CHAR(36) PRIMARY KEY,
    rif VARCHAR(20) NOT NULL UNIQUE,
    legal_name VARCHAR(200) NOT NULL,
    tax_regime ENUM('ORDINARIO', 'CONTRIBUYENTE_ESPECIAL') NOT NULL DEFAULT 'ORDINARIO',
    reporting_currency VARCHAR(3) NOT NULL DEFAULT 'VES',
    functional_currency VARCHAR(3) NOT NULL DEFAULT 'VES',
    inflation_adjustment_enabled TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_companies_reporting_curr FOREIGN KEY (reporting_currency) REFERENCES currencies(code),
    CONSTRAINT fk_companies_functional_curr FOREIGN KEY (functional_currency) REFERENCES currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE company_currencies (
    company_id CHAR(36) NOT NULL,
    currency_code VARCHAR(3) NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    is_default_input TINYINT(1) NOT NULL DEFAULT 0,
    rate_source ENUM('BCV_OFFICIAL', 'MANUAL_BACKUP') NOT NULL DEFAULT 'BCV_OFFICIAL',
    allow_fx_revaluation TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, currency_code),
    CONSTRAINT fk_cc_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_cc_currency FOREIGN KEY (currency_code) REFERENCES currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE memberships (
    id CHAR(36) PRIMARY KEY,
    user_id CHAR(36) NOT NULL,
    company_id CHAR(36) NOT NULL,
    role ENUM('CONTADOR', 'ADMIN', 'OPERADOR', 'AUDITOR') NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_company (user_id, company_id),
    KEY idx_memberships_company (company_id),
    CONSTRAINT fk_m_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_m_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounts (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    parent_id CHAR(36) NULL,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(180) NOT NULL,
    account_type ENUM('ACTIVO', 'PASIVO', 'PATRIMONIO', 'INGRESO', 'EGRESO', 'COSTO', 'ORDEN') NOT NULL,
    is_monetary TINYINT(1) NOT NULL DEFAULT 1,
    is_postable TINYINT(1) NOT NULL DEFAULT 1,
    default_currency VARCHAR(3) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_account_code (company_id, code),
    KEY idx_accounts_parent (company_id, parent_id),
    CONSTRAINT fk_acc_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_acc_parent FOREIGN KEY (parent_id) REFERENCES accounts(id),
    CONSTRAINT fk_acc_curr FOREIGN KEY (default_currency) REFERENCES currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fiscal_periods (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    fiscal_year SMALLINT UNSIGNED NOT NULL,
    fiscal_month TINYINT UNSIGNED NOT NULL,
    status ENUM('ABIERTO', 'CERRADO') NOT NULL DEFAULT 'ABIERTO',
    closed_at DATETIME NULL,
    closed_by CHAR(36) NULL,
    reopened_at DATETIME NULL,
    reopened_by CHAR(36) NULL,
    UNIQUE KEY uq_company_period (company_id, fiscal_year, fiscal_month),
    CONSTRAINT fk_fp_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exchange_rates (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NULL,
    currency_code VARCHAR(3) NOT NULL,
    rate_date DATE NOT NULL,
    rate_to_ves DECIMAL(18,6) NOT NULL,
    source ENUM('BCV_OFFICIAL', 'MANUAL_BACKUP') NOT NULL,
    created_by CHAR(36) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_er_lookup (currency_code, rate_date, company_id),
    CONSTRAINT fk_er_currency FOREIGN KEY (currency_code) REFERENCES currencies(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journal_sequences (
    company_id CHAR(36) NOT NULL,
    fiscal_year SMALLINT UNSIGNED NOT NULL,
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (company_id, fiscal_year),
    CONSTRAINT fk_js_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journal_entries (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    period_id CHAR(36) NOT NULL,
    entry_number INT UNSIGNED NULL,
    entry_date DATE NOT NULL,
    entry_type ENUM('MANUAL', 'REVERSO', 'APERTURA', 'CIERRE', 'AJUSTE_FX') NOT NULL DEFAULT 'MANUAL',
    description VARCHAR(500) NOT NULL,
    status ENUM('DRAFT', 'PUBLISHED', 'REVERSED') NOT NULL DEFAULT 'DRAFT',
    reversed_entry_id CHAR(36) NULL,
    idempotency_key VARCHAR(80) NULL,
    created_by CHAR(36) NOT NULL,
    published_by CHAR(36) NULL,
    published_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_company_entry_num (company_id, period_id, entry_number),
    UNIQUE KEY uq_company_idem (company_id, idempotency_key),
    KEY idx_je_company_date (company_id, entry_date, status),
    CONSTRAINT fk_je_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_je_period FOREIGN KEY (period_id) REFERENCES fiscal_periods(id),
    CONSTRAINT fk_je_reversed FOREIGN KEY (reversed_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journal_lines (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    entry_id CHAR(36) NOT NULL,
    line_no SMALLINT UNSIGNED NOT NULL,
    account_id CHAR(36) NOT NULL,
    description VARCHAR(300) NULL,
    currency_code VARCHAR(3) NOT NULL,
    amount_orig DECIMAL(18,4) NOT NULL,
    fx_rate_to_ves DECIMAL(18,6) NOT NULL,
    fx_rate_date DATE NOT NULL,
    debit_ves DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    credit_ves DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    KEY idx_jl_company_account (company_id, account_id),
    KEY idx_jl_entry (entry_id),
    CONSTRAINT fk_jl_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_jl_entry FOREIGN KEY (entry_id) REFERENCES journal_entries(id),
    CONSTRAINT fk_jl_account FOREIGN KEY (account_id) REFERENCES accounts(id),
    CONSTRAINT fk_jl_currency FOREIGN KEY (currency_code) REFERENCES currencies(code),
    CONSTRAINT chk_jl_one_side CHECK (
        (debit_ves > 0 AND credit_ves = 0) OR (credit_ves > 0 AND debit_ves = 0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE account_period_balances (
    company_id CHAR(36) NOT NULL,
    period_id CHAR(36) NOT NULL,
    account_id CHAR(36) NOT NULL,
    debit_total_ves DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    credit_total_ves DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, period_id, account_id),
    CONSTRAINT fk_apb_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_apb_period FOREIGN KEY (period_id) REFERENCES fiscal_periods(id),
    CONSTRAINT fk_apb_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id CHAR(36) NULL,
    user_id CHAR(36) NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(60) NOT NULL,
    entity_id VARCHAR(64) NOT NULL,
    before_json JSON NULL,
    after_json JSON NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_company_date (company_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;