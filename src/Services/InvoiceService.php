<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Domain\Money;
use Repositories\AccountingTemplateRepository;
use Repositories\InvoiceRepository;
use Repositories\PartyRepository;
use Support\Uuid;

final class InvoiceService
{
    public function __construct(
        private InvoiceRepository $invoices,
        private PartyRepository $parties,
        private AccountingTemplateRepository $templates,
        private TaxRuleService $taxRules,
        private CurrencyService $currencies,
        private LedgerService $ledger
    ) {
    }

    public function create(string $companyId, string $userId, array $payload): array
    {
        $partyId = (string) ($payload['party_id'] ?? '');
        $party = $this->parties->find($companyId, $partyId);
        if ($party === null || (int) $party['is_active'] !== 1) {
            throw new DomainException('Tercero no encontrado para la empresa.');
        }

        $invoiceType = strtoupper((string) ($payload['invoice_type'] ?? ''));
        if ($invoiceType !== 'COMPRA' && $invoiceType !== 'VENTA') {
            throw new DomainException('invoice_type debe ser COMPRA o VENTA.');
        }
        if ($invoiceType === 'VENTA' && !in_array($party['party_type'], ['CLIENTE', 'AMBOS'], true)) {
            throw new DomainException('La venta requiere un tercero cliente.');
        }
        if ($invoiceType === 'COMPRA' && !in_array($party['party_type'], ['PROVEEDOR', 'AMBOS'], true)) {
            throw new DomainException('La compra requiere un tercero proveedor.');
        }

        $invoiceDate = (string) ($payload['invoice_date'] ?? '');
        $currency = strtoupper((string) ($payload['currency_code'] ?? ''));
        $number = trim((string) ($payload['invoice_number'] ?? ''));
        $periodId = (string) ($payload['period_id'] ?? '');
        if ($invoiceDate === '' || $currency === '' || $number === '' || $periodId === '') {
            throw new DomainException('period_id, invoice_number, invoice_date y currency_code son obligatorios.');
        }

        $this->currencies->assertEnabled($companyId, $currency);
        $manualRate = isset($payload['fx_rate_to_ves']) && $payload['fx_rate_to_ves'] !== null && $payload['fx_rate_to_ves'] !== ''
            ? (string) $payload['fx_rate_to_ves']
            : null;
        $rate = $this->currencies->resolveRate($companyId, $currency, $invoiceDate, $manualRate);

        $rawLines = $payload['lines'] ?? [];
        if (!is_array($rawLines) || $rawLines === []) {
            throw new DomainException('La factura requiere al menos una línea.');
        }

        $documentType = $invoiceType;
        $counterRole = $invoiceType === 'VENTA' ? 'SALES' : 'PURCHASE';
        $taxRole = $invoiceType === 'VENTA' ? 'IVA_DEBIT' : 'IVA_CREDIT';
        $partyRole = $invoiceType === 'VENTA' ? 'AR' : 'AP';
        $counterAccount = $this->templates->resolveAccount($companyId, $documentType, $counterRole);
        $partyAccount = $this->templates->resolveAccount($companyId, $documentType, $partyRole);

        $preparedLines = [];
        $subtotal = Money::amount('0');
        $taxTotal = Money::amount('0');
        $journalLines = [];

        foreach ($rawLines as $raw) {
            $qty = Money::amount((string) ($raw['quantity'] ?? ''));
            $price = Money::amount((string) ($raw['unit_price_orig'] ?? ''));
            if (Money::compare($qty, '0') <= 0 || Money::compare($price, '0') <= 0) {
                throw new DomainException('quantity y unit_price_orig deben ser mayores que cero.');
            }
            $lineSubtotal = Money::mul($qty, $price);
            $taxCode = isset($raw['tax_code']) && trim((string) $raw['tax_code']) !== ''
                ? strtoupper(trim((string) $raw['tax_code']))
                : null;
            $taxOrig = Money::amount('0');
            $taxRate = Money::rate('0');
            $taxRuleId = null;
            if ($taxCode !== null) {
                $rule = $this->taxRules->requireTaxRule($companyId, $taxCode, $invoiceDate);
                $taxRate = $rule['rate_value'];
                $taxOrig = $this->taxRules->computeTax($lineSubtotal, $taxRate);
                $taxRuleId = $rule['id'];
            }
            $accountId = !empty($raw['account_id']) ? (string) $raw['account_id'] : (string) $counterAccount['id'];
            $preparedLines[] = [
                'id' => Uuid::v4(),
                'description' => trim((string) ($raw['description'] ?? 'Línea de factura')),
                'quantity' => $qty,
                'unit_price_orig' => $price,
                'line_subtotal_orig' => $lineSubtotal,
                'tax_code' => $taxCode,
                'tax_rule_id' => $taxRuleId,
                'tax_rate' => $taxRate,
                'tax_orig' => $taxOrig,
                'account_id' => $accountId,
            ];
            $subtotal = Money::add($subtotal, $lineSubtotal);
            $taxTotal = Money::add($taxTotal, $taxOrig);

            $journalLines[] = [
                'account_id' => $accountId,
                'currency_code' => $currency,
                'amount_orig' => $lineSubtotal,
                'fx_rate_to_ves' => $rate['rate_to_ves'],
                'fx_rate_date' => $rate['rate_date'],
                'side' => $invoiceType === 'VENTA' ? 'CREDIT' : 'DEBIT',
                'description' => trim((string) ($raw['description'] ?? 'Línea de factura')),
            ];
        }

        $total = Money::add($subtotal, $taxTotal);
        if (!Money::isZero($taxTotal)) {
            $taxAccount = $this->templates->resolveAccount($companyId, $documentType, $taxRole);
            $journalLines[] = [
                'account_id' => $taxAccount['id'],
                'currency_code' => $currency,
                'amount_orig' => $taxTotal,
                'fx_rate_to_ves' => $rate['rate_to_ves'],
                'fx_rate_date' => $rate['rate_date'],
                'side' => $invoiceType === 'VENTA' ? 'CREDIT' : 'DEBIT',
                'description' => 'Impuesto de factura ' . $number,
            ];
        }
        $journalLines[] = [
            'account_id' => $partyAccount['id'],
            'currency_code' => $currency,
            'amount_orig' => $total,
            'fx_rate_to_ves' => $rate['rate_to_ves'],
            'fx_rate_date' => $rate['rate_date'],
            'side' => $invoiceType === 'VENTA' ? 'DEBIT' : 'CREDIT',
            'description' => ($invoiceType === 'VENTA' ? 'CxC ' : 'CxP ') . $number,
        ];

        $entryId = $this->ledger->createDraft($companyId, $userId, [
            'period_id' => $periodId,
            'entry_date' => $invoiceDate,
            'description' => 'Factura ' . $invoiceType . ' ' . $number,
            'idempotency_key' => null,
            'lines' => $journalLines,
        ]);

        $publish = array_key_exists('publish', $payload) ? (bool) $payload['publish'] : true;
        if ($publish) {
            $this->ledger->publish($companyId, $userId, $entryId);
        }

        $invoiceId = Uuid::v4();
        $this->invoices->insert([
            ':id' => $invoiceId,
            ':company_id' => $companyId,
            ':party_id' => $partyId,
            ':period_id' => $periodId,
            ':invoice_type' => $invoiceType,
            ':invoice_number' => $number,
            ':invoice_date' => $invoiceDate,
            ':currency_code' => $currency,
            ':fx_rate_to_ves' => $rate['rate_to_ves'],
            ':fx_rate_date' => $rate['rate_date'],
            ':subtotal_orig' => $subtotal,
            ':tax_orig' => $taxTotal,
            ':total_orig' => $total,
            ':subtotal_ves' => Money::convertToVes($subtotal, $rate['rate_to_ves']),
            ':tax_ves' => Money::convertToVes($taxTotal, $rate['rate_to_ves']),
            ':total_ves' => Money::convertToVes($total, $rate['rate_to_ves']),
            ':balance_orig' => $total,
            ':status' => $publish ? 'OPEN' : 'DRAFT',
            ':journal_entry_id' => $entryId,
            ':idempotency_key' => $payload['idempotency_key'] ?? null,
            ':created_by' => $userId,
        ], $preparedLines);

        return $this->invoices->require($companyId, $invoiceId);
    }
}
