<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\DomainException;
use Domain\Money;
use Repositories\AccountRepository;
use Repositories\BankRepository;
use Support\StatementParser;
use Support\Uuid;

final class BankService
{
    public function __construct(
        private BankRepository $banks,
        private AccountRepository $accounts,
        private CurrencyService $currencies
    ) {
    }

    public function createAccount(string $companyId, array $payload): array
    {
        $glAccountId = (string) ($payload['gl_account_id'] ?? '');
        $bankName = trim((string) ($payload['bank_name'] ?? ''));
        $accountNumber = trim((string) ($payload['account_number'] ?? ''));
        $currency = strtoupper((string) ($payload['currency_code'] ?? ''));
        if ($glAccountId === '' || $bankName === '' || $accountNumber === '' || $currency === '') {
            throw new DomainException('gl_account_id, bank_name, account_number y currency_code son obligatorios.');
        }
        $this->currencies->assertEnabled($companyId, $currency);
        $gl = $this->accounts->find($companyId, $glAccountId);
        if ($gl === null || (int) $gl['is_postable'] !== 1) {
            throw new DomainException('La cuenta contable del banco no existe o no admite imputación.');
        }
        return $this->banks->createAccount([
            'company_id' => $companyId,
            'gl_account_id' => $glAccountId,
            'bank_name' => $bankName,
            'account_number' => $accountNumber,
            'currency_code' => $currency,
        ]);
    }

    public function importStatement(string $companyId, string $userId, array $payload, string $idempotencyKey): array
    {
        $existing = $this->banks->findImportByIdempotency($companyId, $idempotencyKey);
        if ($existing !== null) {
            return [
                'import' => $existing,
                'idempotent_replay' => true,
            ];
        }

        $bankAccountId = (string) ($payload['bank_account_id'] ?? '');
        $format = strtoupper((string) ($payload['format'] ?? ''));
        $sourceName = trim((string) ($payload['source_name'] ?? 'extracto'));
        $bank = $this->banks->requireAccount($companyId, $bankAccountId);
        $this->currencies->assertEnabled($companyId, (string) $bank['currency_code']);

        if ($format === 'CSV') {
            $content = (string) ($payload['content'] ?? '');
            if (trim($content) === '') {
                throw new DomainException('content es obligatorio para importar CSV.');
            }
            $binary = $content;
            $rows = StatementParser::parse('CSV', $content);
        } elseif ($format === 'XLSX') {
            $encoded = (string) ($payload['content_base64'] ?? '');
            $binary = base64_decode($encoded, true);
            if ($binary === false || $binary === '') {
                throw new DomainException('content_base64 es obligatorio para importar XLSX.');
            }
            $rows = StatementParser::parse('XLSX', $binary);
        } else {
            throw new DomainException('format debe ser CSV o XLSX.');
        }

        $imported = 0;
        $skipped = 0;
        $importId = $this->banks->insertImport([
            'company_id' => $companyId,
            'bank_account_id' => $bankAccountId,
            'source_format' => $format,
            'source_name' => $sourceName,
            'content_hash' => hash('sha256', $binary),
            'imported_count' => 0,
            'skipped_count' => 0,
            'idempotency_key' => $idempotencyKey,
            'created_by' => $userId,
        ]);

        foreach ($rows as $row) {
            $hash = hash(
                'sha256',
                implode('|', [
                    $bankAccountId,
                    $row['statement_date'],
                    $row['amount_orig'],
                    $row['description'],
                    (string) ($row['reference'] ?? ''),
                ])
            );
            if ($this->banks->findLineByHash($companyId, $bankAccountId, $hash) !== null) {
                $skipped++;
                continue;
            }
            $this->banks->insertLine([
                ':id' => Uuid::v4(),
                ':company_id' => $companyId,
                ':bank_account_id' => $bankAccountId,
                ':import_id' => $importId,
                ':statement_date' => $row['statement_date'],
                ':description' => $row['description'],
                ':reference' => $row['reference'],
                ':amount_orig' => $row['amount_orig'],
                ':currency_code' => $bank['currency_code'],
                ':line_hash' => $hash,
            ]);
            $imported++;
        }

        $this->banks->updateImportCounts($companyId, $importId, $imported, $skipped);
        $saved = $this->banks->findImport($companyId, $importId);

        return [
            'import' => $saved ?? [
                'id' => $importId,
                'imported_count' => $imported,
                'skipped_count' => $skipped,
            ],
            'idempotent_replay' => false,
        ];
    }

    public function suggestMatches(string $companyId, string $bankAccountId): array
    {
        $bank = $this->banks->requireAccount($companyId, $bankAccountId);
        $lines = $this->banks->listLines($companyId, $bankAccountId, 'UNMATCHED');
        $suggestions = [];
        foreach ($lines as $line) {
            $amount = (string) $line['amount_orig'];
            $inflow = Money::compare($amount, '0') > 0;
            $abs = str_starts_with($amount, '-') ? substr($amount, 1) : $amount;
            $side = $inflow ? 'DEBIT' : 'CREDIT';
            $candidates = $this->banks->unmatchedJournalCandidates(
                $companyId,
                (string) $bank['gl_account_id'],
                (string) $bank['currency_code'],
                Money::amount($abs),
                $side
            );
            $suggestions[] = [
                'statement_line' => $line,
                'candidates' => $candidates,
            ];
        }
        return $suggestions;
    }

    public function match(string $companyId, string $userId, array $payload): array
    {
        $lineId = (string) ($payload['statement_line_id'] ?? '');
        $journalLineId = (string) ($payload['journal_line_id'] ?? '');
        $line = $this->banks->findLine($companyId, $lineId);
        if ($line === null) {
            throw new DomainException('Línea de extracto no encontrada para la empresa.');
        }
        if ($line['match_status'] !== 'UNMATCHED') {
            throw new DomainException('La línea del extracto ya está conciliada.');
        }
        $bank = $this->banks->requireAccount($companyId, (string) $line['bank_account_id']);
        $journalLine = $this->banks->findJournalLine($companyId, $journalLineId);
        if ($journalLine === null || $journalLine['entry_status'] !== 'PUBLISHED') {
            throw new DomainException('La línea de asiento no existe o no está publicada.');
        }
        if ($journalLine['account_id'] !== $bank['gl_account_id']) {
            throw new DomainException('La línea de asiento no pertenece a la cuenta contable del banco.');
        }
        if ($journalLine['currency_code'] !== $line['currency_code']) {
            throw new DomainException('La moneda del asiento no coincide con la del extracto.');
        }
        $amount = (string) $line['amount_orig'];
        $abs = str_starts_with($amount, '-') ? substr($amount, 1) : $amount;
        if (Money::compare((string) $journalLine['amount_orig'], Money::amount($abs)) !== 0) {
            throw new DomainException('El monto del asiento no coincide con el del extracto.');
        }
        $inflow = Money::compare($amount, '0') > 0;
        if ($inflow && Money::compare((string) $journalLine['debit_ves'], '0') <= 0) {
            throw new DomainException('Una entrada bancaria debe conciliarse con un débito de la cuenta banco.');
        }
        if (!$inflow && Money::compare((string) $journalLine['credit_ves'], '0') <= 0) {
            throw new DomainException('Una salida bancaria debe conciliarse con un crédito de la cuenta banco.');
        }
        $this->banks->matchLine($companyId, $lineId, $journalLineId, $userId);
        $matched = $this->banks->findLine($companyId, $lineId);
        return $matched ?? [];
    }
}
