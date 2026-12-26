<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Domain\Money;
use Repositories\AccountingTemplateRepository;
use Repositories\InvoiceRepository;
use Repositories\PartyRepository;
use Repositories\PaymentRepository;
use Support\Uuid;

final class PaymentService
{
    public function __construct(
        private PaymentRepository $payments,
        private InvoiceRepository $invoices,
        private PartyRepository $parties,
        private AccountingTemplateRepository $templates,
        private TaxRuleService $taxRules,
        private CurrencyService $currencies,
        private LedgerService $ledger
    ) {
    }

    public function allocate(string $companyId, string $userId, array $payload): array
    {
        $partyId = (string) ($payload['party_id'] ?? '');
        $party = $this->parties->find($companyId, $partyId);
        if ($party === null) {
            throw new DomainException('Tercero no encontrado para la empresa.');
        }

        $paymentType = strtoupper((string) ($payload['payment_type'] ?? ''));
        if ($paymentType !== 'COBRO' && $paymentType !== 'PAGO') {
            throw new DomainException('payment_type debe ser COBRO o PAGO.');
        }

        $paymentDate = (string) ($payload['payment_date'] ?? '');
        $currency = strtoupper((string) ($payload['currency_code'] ?? ''));
        $periodId = (string) ($payload['period_id'] ?? '');
        $cashAccountId = (string) ($payload['cash_account_id'] ?? '');
        $amountOrig = Money::amount((string) ($payload['amount_orig'] ?? ''));
        if ($paymentDate === '' || $currency === '' || $periodId === '' || $cashAccountId === '') {
            throw new DomainException('period_id, payment_date, currency_code y cash_account_id son obligatorios.');
        }
        if (Money::compare($amountOrig, '0') <= 0) {
            throw new DomainException('amount_orig debe ser mayor que cero.');
        }

        $this->currencies->assertEnabled($companyId, $currency);
        $manualRate = isset($payload['fx_rate_to_ves']) && $payload['fx_rate_to_ves'] !== null && $payload['fx_rate_to_ves'] !== ''
            ? (string) $payload['fx_rate_to_ves']
            : null;
        $payRate = $this->currencies->resolveRate($companyId, $currency, $paymentDate, $manualRate);

        $rawAllocations = $payload['allocations'] ?? [];
        if (!is_array($rawAllocations) || $rawAllocations === []) {
            throw new DomainException('El pago requiere al menos una asignación.');
        }

        $cashAllocated = Money::amount('0');
        $prepared = [];
        $journalLines = [];
        $invoiceUpdates = [];

        $partyRole = $paymentType === 'COBRO' ? 'AR' : 'AP';
        $partyAccount = $this->templates->resolveAccount($companyId, $paymentType, $partyRole);
        $whRole = $paymentType === 'COBRO' ? 'WH_RECEIVABLE' : 'WH_PAYABLE';

        foreach ($rawAllocations as $raw) {
            $type = strtolower((string) ($raw['allocation_type'] ?? ''));
            if (!in_array($type, ['cash', 'withholding_iva', 'withholding_islr', 'igtf', 'fx_diff'], true)) {
                throw new DomainException('allocation_type no soportado.');
            }
            $invoiceId = (string) ($raw['invoice_id'] ?? '');
            $invoice = $this->invoices->find($companyId, $invoiceId);
            if ($invoice === null) {
                throw new DomainException('Factura no encontrada para la empresa.');
            }
            if ($invoice['party_id'] !== $partyId) {
                throw new DomainException('La factura no pertenece al tercero del pago.');
            }
            if ($invoice['currency_code'] !== $currency) {
                // REVISAR_CONTADOR: pago cruzado entre monedas distintas no está definido en Fase 2.
                throw new DomainException('La moneda del pago debe coincidir con la de la factura.');
            }
            if (!in_array($invoice['status'], ['OPEN', 'PARTIAL'], true)) {
                throw new DomainException('Solo se asignan pagos a facturas abiertas o parciales.');
            }
            if ($paymentType === 'COBRO' && $invoice['invoice_type'] !== 'VENTA') {
                throw new DomainException('Un cobro solo se asigna a facturas de venta.');
            }
            if ($paymentType === 'PAGO' && $invoice['invoice_type'] !== 'COMPRA') {
                throw new DomainException('Un pago solo se asigna a facturas de compra.');
            }

            $allocOrig = Money::amount((string) ($raw['amount_orig'] ?? ''));
            if (Money::compare($allocOrig, '0') <= 0) {
                throw new DomainException('amount_orig de la asignación debe ser mayor que cero.');
            }

            $whRuleId = null;
            $taxRuleId = null;
            if ($type === 'withholding_iva' || $type === 'withholding_islr') {
                $code = $type === 'withholding_iva' ? 'IVA' : 'ISLR';
                $rule = $this->taxRules->requireWithholdingRule($companyId, $code, $paymentDate);
                $whRuleId = $rule['id'];
            }
            if ($type === 'igtf') {
                $rule = $this->taxRules->requireTaxRule($companyId, 'IGTF', $paymentDate);
                $taxRuleId = $rule['id'];
            }

            if ($type !== 'fx_diff') {
                $currentBalance = $invoiceUpdates[$invoiceId]['balance'] ?? Money::amount((string) $invoice['balance_orig']);
                if (Money::compare($allocOrig, $currentBalance) > 0) {
                    throw new DomainException('La asignación excede el saldo de la factura.');
                }
                $newBalance = Money::sub($currentBalance, $allocOrig);
                $invoiceUpdates[$invoiceId] = [
                    'balance' => $newBalance,
                    'status' => Money::isZero($newBalance) ? 'PAID' : 'PARTIAL',
                ];
            }

            if ($type === 'cash') {
                $cashAllocated = Money::add($cashAllocated, $allocOrig);
                $cashVes = Money::convertToVes($allocOrig, $payRate['rate_to_ves']);
                $histVes = Money::convertToVes($allocOrig, (string) $invoice['fx_rate_to_ves']);
                $prepared[] = [
                    'id' => Uuid::v4(),
                    'invoice_id' => $invoiceId,
                    'allocation_type' => 'cash',
                    'amount_orig' => $allocOrig,
                    'amount_ves' => $cashVes,
                    'withholding_rule_id' => null,
                    'tax_rule_id' => null,
                ];
                $journalLines[] = [
                    'account_id' => $cashAccountId,
                    'currency_code' => $currency,
                    'amount_orig' => $allocOrig,
                    'fx_rate_to_ves' => $payRate['rate_to_ves'],
                    'fx_rate_date' => $payRate['rate_date'],
                    'side' => $paymentType === 'COBRO' ? 'DEBIT' : 'CREDIT',
                ];
                $journalLines[] = [
                    'account_id' => $partyAccount['id'],
                    'currency_code' => $currency,
                    'amount_orig' => $allocOrig,
                    'fx_rate_to_ves' => (string) $invoice['fx_rate_to_ves'],
                    'fx_rate_date' => (string) $invoice['fx_rate_date'],
                    'side' => $paymentType === 'COBRO' ? 'CREDIT' : 'DEBIT',
                ];

                $fxDiff = Money::sub($cashVes, $histVes);
                if (!Money::isZero($fxDiff)) {
                    $gain = Money::compare($fxDiff, '0') > 0;
                    // REVISAR_CONTADOR: el signo del diferencial depende de cobro/pago y de la política de remedición.
                    if ($paymentType === 'PAGO') {
                        $gain = !$gain;
                    }
                    $absDiff = str_starts_with($fxDiff, '-') ? substr($fxDiff, 1) : $fxDiff;
                    $fxRole = $gain ? 'FX_GAIN' : 'FX_LOSS';
                    $fxAccount = $this->templates->resolveAccount($companyId, $paymentType, $fxRole);
                    $fxSide = $gain ? 'CREDIT' : 'DEBIT';
                    $journalLines[] = [
                        'account_id' => $fxAccount['id'],
                        'currency_code' => 'VES',
                        'amount_orig' => $absDiff,
                        'fx_rate_to_ves' => '1.000000',
                        'fx_rate_date' => $paymentDate,
                        'side' => $fxSide,
                    ];
                    $prepared[] = [
                        'id' => Uuid::v4(),
                        'invoice_id' => $invoiceId,
                        'allocation_type' => 'fx_diff',
                        'amount_orig' => $absDiff,
                        'amount_ves' => $absDiff,
                        'withholding_rule_id' => null,
                        'tax_rule_id' => null,
                    ];
                }
            } elseif ($type === 'fx_diff') {
                $prepared[] = [
                    'id' => Uuid::v4(),
                    'invoice_id' => $invoiceId,
                    'allocation_type' => 'fx_diff',
                    'amount_orig' => $allocOrig,
                    'amount_ves' => Money::convertToVes($allocOrig, $currency === 'VES' ? '1' : $payRate['rate_to_ves']),
                    'withholding_rule_id' => null,
                    'tax_rule_id' => null,
                ];
            } else {
                $allocVes = Money::convertToVes($allocOrig, $payRate['rate_to_ves']);
                $histVes = Money::convertToVes($allocOrig, (string) $invoice['fx_rate_to_ves']);
                $prepared[] = [
                    'id' => Uuid::v4(),
                    'invoice_id' => $invoiceId,
                    'allocation_type' => $type,
                    'amount_orig' => $allocOrig,
                    'amount_ves' => $allocVes,
                    'withholding_rule_id' => $whRuleId,
                    'tax_rule_id' => $taxRuleId,
                ];
                if ($type === 'igtf') {
                    // Diagnóstico: en COBRO el código previo acreditaba IGTF y CxC a la vez,
                    // de modo que el asiento quedaba con dos créditos y sin débito de contrapartida.
                    // La asignación igtf reduce el saldo de la factura, igual que una retención,
                    // por lo que CxC/CxP debe moverse una sola vez y en el mismo lado que cash/retención.
                    // REVISAR_CONTADOR: hecho imponible, sujeto pasivo y si 2.1.02.003 se debita en cobro
                    // (cancelación de CxC con IGTF a cargo del pagador) o si el IGTF del cobro es gasto/crédito fiscal.
                    // Supuesto operativo de este arreglo: COBRO debita IGTF y acredita CxC una sola vez;
                    // PAGO debita CxP y acredita IGTF. No se duplica el crédito sobre CxC.
                    $igtfAccount = $this->templates->resolveAccount($companyId, $paymentType, 'IGTF');
                    $journalLines[] = [
                        'account_id' => $igtfAccount['id'],
                        'currency_code' => $currency,
                        'amount_orig' => $allocOrig,
                        'fx_rate_to_ves' => $payRate['rate_to_ves'],
                        'fx_rate_date' => $payRate['rate_date'],
                        'side' => $paymentType === 'COBRO' ? 'DEBIT' : 'CREDIT',
                    ];
                    $journalLines[] = [
                        'account_id' => $partyAccount['id'],
                        'currency_code' => $currency,
                        'amount_orig' => $allocOrig,
                        'fx_rate_to_ves' => (string) $invoice['fx_rate_to_ves'],
                        'fx_rate_date' => (string) $invoice['fx_rate_date'],
                        'side' => $paymentType === 'COBRO' ? 'CREDIT' : 'DEBIT',
                    ];
                } else {
                    $whAccount = $this->templates->resolveAccount($companyId, $paymentType, $whRole);
                    $journalLines[] = [
                        'account_id' => $whAccount['id'],
                        'currency_code' => $currency,
                        'amount_orig' => $allocOrig,
                        'fx_rate_to_ves' => $payRate['rate_to_ves'],
                        'fx_rate_date' => $payRate['rate_date'],
                        'side' => $paymentType === 'COBRO' ? 'DEBIT' : 'CREDIT',
                    ];
                    $journalLines[] = [
                        'account_id' => $partyAccount['id'],
                        'currency_code' => $currency,
                        'amount_orig' => $allocOrig,
                        'fx_rate_to_ves' => (string) $invoice['fx_rate_to_ves'],
                        'fx_rate_date' => (string) $invoice['fx_rate_date'],
                        'side' => $paymentType === 'COBRO' ? 'CREDIT' : 'DEBIT',
                    ];
                }

                $fxDiff = Money::sub($allocVes, $histVes);
                if (!Money::isZero($fxDiff)) {
                    $gain = Money::compare($fxDiff, '0') > 0;
                    if ($paymentType === 'PAGO') {
                        $gain = !$gain;
                    }
                    $absDiff = str_starts_with($fxDiff, '-') ? substr($fxDiff, 1) : $fxDiff;
                    $fxRole = $gain ? 'FX_GAIN' : 'FX_LOSS';
                    $fxAccount = $this->templates->resolveAccount($companyId, $paymentType, $fxRole);
                    $journalLines[] = [
                        'account_id' => $fxAccount['id'],
                        'currency_code' => 'VES',
                        'amount_orig' => $absDiff,
                        'fx_rate_to_ves' => '1.000000',
                        'fx_rate_date' => $paymentDate,
                        'side' => $gain ? 'CREDIT' : 'DEBIT',
                    ];
                    $prepared[] = [
                        'id' => Uuid::v4(),
                        'invoice_id' => $invoiceId,
                        'allocation_type' => 'fx_diff',
                        'amount_orig' => $absDiff,
                        'amount_ves' => $absDiff,
                        'withholding_rule_id' => null,
                        'tax_rule_id' => null,
                    ];
                }
            }
        }

        if (Money::compare($cashAllocated, $amountOrig) !== 0) {
            throw new DomainException('La suma de asignaciones cash debe igualar amount_orig del pago.');
        }

        $entryId = $this->ledger->createDraft($companyId, $userId, [
            'period_id' => $periodId,
            'entry_date' => $paymentDate,
            'description' => $paymentType . ' a tercero',
            'idempotency_key' => null,
            'lines' => $journalLines,
        ]);

        $publish = array_key_exists('publish', $payload) ? (bool) $payload['publish'] : true;
        if ($publish) {
            $this->ledger->publish($companyId, $userId, $entryId);
        }

        $paymentId = Uuid::v4();
        $this->payments->insert([
            ':id' => $paymentId,
            ':company_id' => $companyId,
            ':party_id' => $partyId,
            ':period_id' => $periodId,
            ':payment_type' => $paymentType,
            ':payment_date' => $paymentDate,
            ':currency_code' => $currency,
            ':amount_orig' => $amountOrig,
            ':fx_rate_to_ves' => $payRate['rate_to_ves'],
            ':fx_rate_date' => $payRate['rate_date'],
            ':amount_ves' => Money::convertToVes($amountOrig, $payRate['rate_to_ves']),
            ':cash_account_id' => $cashAccountId,
            ':journal_entry_id' => $entryId,
            ':idempotency_key' => $payload['idempotency_key'] ?? null,
            ':created_by' => $userId,
        ], $prepared);

        foreach ($invoiceUpdates as $invoiceId => $update) {
            $this->invoices->updateBalance($companyId, $invoiceId, $update['balance'], $update['status']);
        }

        return $this->payments->require($companyId, $paymentId);
    }
}
