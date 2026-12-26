-- Fase 2: terceros, impuestos, CxC/CxP y pagos.
-- No modifica 001_phase1_core.sql ni 002_seed_catalogs.sql.
-- Las alícuotas no se fijan aquí: viven en tax_rules y withholding_rules con vigencia y fuente.
-- Toda duda fiscal o de plantilla queda marcada REVISAR_CONTADOR.

SET NAMES utf8mb4;
SET time_zone = '-04:00';

CREATE TABLE parties (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    rif VARCHAR(20) NOT NULL,
    legal_name VARCHAR(200) NOT NULL,
    party_type ENUM('CLIENTE', 'PROVEEDOR', 'AMBOS') NOT NULL,
    -- REVISAR_CONTADOR: el catálogo de condición fiscal de terceros puede requerir más valores (exento, persona natural, ente público).
    tax_condition ENUM('ORDINARIO', 'CONTRIBUYENTE_ESPECIAL') NOT NULL DEFAULT 'ORDINARIO',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_party_company_rif (company_id, rif),
    KEY idx_parties_company_type (company_id, party_type, is_active),
    CONSTRAINT fk_parties_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tax_rules (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    tax_code VARCHAR(20) NOT NULL,
    rate_value DECIMAL(18,6) NOT NULL,
    valid_from DATE NOT NULL,
    valid_to DATE NULL,
    source_ref VARCHAR(255) NOT NULL,
    -- REVISAR_CONTADOR: confirmar códigos, bases y alícuotas vigentes de IVA e IGTF; no hay tasa por defecto.
    notes VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tax_rules_lookup (company_id, tax_code, valid_from, valid_to),
    CONSTRAINT fk_tax_rules_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT chk_tax_rules_rate CHECK (rate_value >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE withholding_rules (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    withholding_code VARCHAR(20) NOT NULL,
    rate_value DECIMAL(18,6) NOT NULL,
    -- REVISAR_CONTADOR: confirmar si la base de retención IVA es el impuesto y la de ISLR el neto u otra base legal.
    base_code VARCHAR(20) NOT NULL DEFAULT 'TAX',
    valid_from DATE NOT NULL,
    valid_to DATE NULL,
    source_ref VARCHAR(255) NOT NULL,
    notes VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wh_rules_lookup (company_id, withholding_code, valid_from, valid_to),
    CONSTRAINT fk_wh_rules_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT chk_wh_rules_rate CHECK (rate_value >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounting_templates (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    document_type ENUM('VENTA', 'COMPRA', 'COBRO', 'PAGO') NOT NULL,
    role_code VARCHAR(40) NOT NULL,
    account_code VARCHAR(40) NOT NULL,
    side ENUM('DEBIT', 'CREDIT') NOT NULL,
    -- REVISAR_CONTADOR: validar cuentas y lados de las plantillas de asiento automático.
    notes VARCHAR(500) NULL,
    UNIQUE KEY uq_template_role (company_id, document_type, role_code),
    CONSTRAINT fk_tpl_company FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    party_id CHAR(36) NOT NULL,
    period_id CHAR(36) NOT NULL,
    invoice_type ENUM('COMPRA', 'VENTA') NOT NULL,
    invoice_number VARCHAR(40) NOT NULL,
    invoice_date DATE NOT NULL,
    currency_code VARCHAR(3) NOT NULL,
    fx_rate_to_ves DECIMAL(18,6) NOT NULL,
    fx_rate_date DATE NOT NULL,
    subtotal_orig DECIMAL(18,4) NOT NULL,
    tax_orig DECIMAL(18,4) NOT NULL,
    total_orig DECIMAL(18,4) NOT NULL,
    subtotal_ves DECIMAL(18,4) NOT NULL,
    tax_ves DECIMAL(18,4) NOT NULL,
    total_ves DECIMAL(18,4) NOT NULL,
    balance_orig DECIMAL(18,4) NOT NULL,
    status ENUM('DRAFT', 'OPEN', 'PARTIAL', 'PAID') NOT NULL DEFAULT 'DRAFT',
    journal_entry_id CHAR(36) NULL,
    idempotency_key VARCHAR(80) NULL,
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invoice_number (company_id, invoice_type, party_id, invoice_number),
    UNIQUE KEY uq_invoice_idem (company_id, idempotency_key),
    KEY idx_invoices_company_date (company_id, invoice_date, invoice_type),
    KEY idx_invoices_party (company_id, party_id, status),
    CONSTRAINT fk_inv_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_inv_party FOREIGN KEY (party_id) REFERENCES parties(id),
    CONSTRAINT fk_inv_period FOREIGN KEY (period_id) REFERENCES fiscal_periods(id),
    CONSTRAINT fk_inv_currency FOREIGN KEY (currency_code) REFERENCES currencies(code),
    CONSTRAINT fk_inv_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_lines (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    invoice_id CHAR(36) NOT NULL,
    line_no SMALLINT UNSIGNED NOT NULL,
    description VARCHAR(300) NOT NULL,
    quantity DECIMAL(18,4) NOT NULL,
    unit_price_orig DECIMAL(18,4) NOT NULL,
    line_subtotal_orig DECIMAL(18,4) NOT NULL,
    tax_code VARCHAR(20) NULL,
    tax_rule_id CHAR(36) NULL,
    tax_rate DECIMAL(18,6) NOT NULL DEFAULT 0.000000,
    tax_orig DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    account_id CHAR(36) NOT NULL,
    KEY idx_invoice_lines_invoice (invoice_id),
    KEY idx_invoice_lines_company (company_id, invoice_id),
    CONSTRAINT fk_il_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_il_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id),
    CONSTRAINT fk_il_tax_rule FOREIGN KEY (tax_rule_id) REFERENCES tax_rules(id),
    CONSTRAINT fk_il_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    party_id CHAR(36) NOT NULL,
    period_id CHAR(36) NOT NULL,
    payment_type ENUM('COBRO', 'PAGO') NOT NULL,
    payment_date DATE NOT NULL,
    currency_code VARCHAR(3) NOT NULL,
    amount_orig DECIMAL(18,4) NOT NULL,
    fx_rate_to_ves DECIMAL(18,6) NOT NULL,
    fx_rate_date DATE NOT NULL,
    amount_ves DECIMAL(18,4) NOT NULL,
    cash_account_id CHAR(36) NOT NULL,
    journal_entry_id CHAR(36) NULL,
    idempotency_key VARCHAR(80) NULL,
    created_by CHAR(36) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_idem (company_id, idempotency_key),
    KEY idx_payments_company_date (company_id, payment_date),
    CONSTRAINT fk_pay_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_pay_party FOREIGN KEY (party_id) REFERENCES parties(id),
    CONSTRAINT fk_pay_period FOREIGN KEY (period_id) REFERENCES fiscal_periods(id),
    CONSTRAINT fk_pay_currency FOREIGN KEY (currency_code) REFERENCES currencies(code),
    CONSTRAINT fk_pay_cash FOREIGN KEY (cash_account_id) REFERENCES accounts(id),
    CONSTRAINT fk_pay_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_allocations (
    id CHAR(36) PRIMARY KEY,
    company_id CHAR(36) NOT NULL,
    payment_id CHAR(36) NOT NULL,
    invoice_id CHAR(36) NOT NULL,
    allocation_type ENUM('cash', 'withholding_iva', 'withholding_islr', 'igtf', 'fx_diff') NOT NULL,
    amount_orig DECIMAL(18,4) NOT NULL,
    amount_ves DECIMAL(18,4) NOT NULL,
    withholding_rule_id CHAR(36) NULL,
    tax_rule_id CHAR(36) NULL,
    KEY idx_alloc_payment (payment_id),
    KEY idx_alloc_invoice (company_id, invoice_id),
    CONSTRAINT fk_alloc_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_alloc_payment FOREIGN KEY (payment_id) REFERENCES payments(id),
    CONSTRAINT fk_alloc_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id),
    CONSTRAINT fk_alloc_wh_rule FOREIGN KEY (withholding_rule_id) REFERENCES withholding_rules(id),
    CONSTRAINT fk_alloc_tax_rule FOREIGN KEY (tax_rule_id) REFERENCES tax_rules(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
