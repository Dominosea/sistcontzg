<?php
declare(strict_types=1);

namespace Services;

use Domain\Exceptions\ClosedPeriodException;
use Domain\Exceptions\DomainException;
use Domain\Exceptions\UnbalancedEntryException;
use Domain\Money;
use PDO;
use Repositories\JournalRepository;

final class LedgerService
{
    public function __construct(
        private PDO $pdo,
        private JournalRepository $journal,
        private CurrencyService $currencies
    ) {
    }

    public function createDraft(string $companyId, string $userId, array $payload): string
    {
        $this->journal->assertMembership($companyId, $userId);
        $period = $this->journal->getPeriod($companyId, (string) $payload['period_id']);
        $this->assertPeriodOpen($period);
        $this->assertDateInPeriod((string) $payload['entry_date'], $period);

        $lines = $payload['lines'] ?? [];
        if (!is_array($lines) || count($lines) < 2) {
            throw new DomainException('Un asiento requiere al menos dos líneas.');
        }

        $prepared = $this->prepareLines($companyId, (string) $payload['entry_date'], $lines);
        $this->assertBalanced($prepared);

        $entryId = $this->uuid();
        $this->pdo->beginTransaction();
        try {
            $this->journal->insertEntry([
                'id' => $entryId,
                'company_id' => $companyId,
                'period_id' => $period['id'],
                'entry_date' => $payload['entry_date'],
                'entry_type' => $payload['entry_type'] ?? 'MANUAL',
                'description' => $payload['description'],
                'status' => 'DRAFT',
                'reversed_entry_id' => $payload['reversed_entry_id'] ?? null,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
                'created_by' => $userId,
            ]);
            foreach ($prepared as $index => $line) {
                $line['id'] = $this->uuid();
                $line['company_id'] = $companyId;
                $line['entry_id'] = $entryId;
                $line['line_no'] = $index + 1;
                $this->journal->insertLine($line);
            }
            $this->journal->insertAudit(
                $companyId,
                $userId,
                'ENTRY_DRAFT_CREATED',
                'journal_entries',
                $entryId,
                null,
                ['status' => 'DRAFT']
            );
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $entryId;
    }

    public function publish(string $companyId, string $userId, string $entryId): array
    {
        $this->journal->assertMembership($companyId, $userId);

        $this->pdo->beginTransaction();
        try {
            $entry = $this->journal->getEntry($companyId, $entryId, true);
            if ($entry['status'] !== 'DRAFT') {
                throw new DomainException('Solo se publican asientos en borrador. Los publicados son inmutables.');
            }

            $period = $this->journal->getPeriod($companyId, $entry['period_id'], true);
            $this->assertPeriodOpen($period);

            $lines = $this->journal->getLines($companyId, $entryId);
            $this->assertBalanced($lines);
            foreach ($lines as $line) {
                $this->currencies->assertEnabled($companyId, $line['currency_code']);
            }

            $entryNumber = $this->journal->nextEntryNumber($companyId, (int) $period['fiscal_year']);
            $this->journal->markPublished($companyId, $entryId, $entryNumber, $userId);
            $this->journal->applyBalances($companyId, $entry['period_id'], $lines);
            $published = $this->journal->getEntry($companyId, $entryId);
            $this->journal->insertAudit(
                $companyId,
                $userId,
                'ENTRY_PUBLISHED',
                'journal_entries',
                $entryId,
                ['status' => 'DRAFT', 'entry_number' => null],
                ['status' => 'PUBLISHED', 'entry_number' => $entryNumber]
            );
            $this->pdo->commit();
            return $published;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function reverse(
        string $companyId,
        string $userId,
        string $entryId,
        string $periodId,
        string $entryDate,
        string $description
    ): array {
        $this->journal->assertMembership($companyId, $userId);

        $this->pdo->beginTransaction();
        try {
            $original = $this->journal->getEntry($companyId, $entryId, true);
            if ($original['status'] !== 'PUBLISHED') {
                throw new DomainException('Solo se revierten asientos publicados.');
            }

            $period = $this->journal->getPeriod($companyId, $periodId, true);
            $this->assertPeriodOpen($period);
            $this->assertDateInPeriod($entryDate, $period);

            $originalLines = $this->journal->getLines($companyId, $entryId);
            $reverseId = $this->uuid();
            $this->journal->insertEntry([
                'id' => $reverseId,
                'company_id' => $companyId,
                'period_id' => $periodId,
                'entry_date' => $entryDate,
                'entry_type' => 'REVERSO',
                'description' => $description,
                'status' => 'DRAFT',
                'reversed_entry_id' => $entryId,
                'idempotency_key' => null,
                'created_by' => $userId,
            ]);

            $reverseLines = [];
            foreach ($originalLines as $index => $line) {
                $reverseLine = [
                    'id' => $this->uuid(),
                    'company_id' => $companyId,
                    'entry_id' => $reverseId,
                    'line_no' => $index + 1,
                    'account_id' => $line['account_id'],
                    'description' => $line['description'],
                    'currency_code' => $line['currency_code'],
                    'amount_orig' => Money::amount((string) $line['amount_orig']),
                    'fx_rate_to_ves' => Money::rate((string) $line['fx_rate_to_ves']),
                    'fx_rate_date' => $line['fx_rate_date'],
                    'debit_ves' => Money::amount((string) $line['credit_ves']),
                    'credit_ves' => Money::amount((string) $line['debit_ves']),
                ];
                $this->journal->insertLine($reverseLine);
                $reverseLines[] = $reverseLine;
            }

            $this->assertBalanced($reverseLines);
            $entryNumber = $this->journal->nextEntryNumber($companyId, (int) $period['fiscal_year']);
            $this->journal->markPublished($companyId, $reverseId, $entryNumber, $userId);
            $this->journal->applyBalances($companyId, $periodId, $reverseLines);
            $this->journal->markReversed($companyId, $entryId);
            $this->journal->insertAudit(
                $companyId,
                $userId,
                'ENTRY_REVERSED',
                'journal_entries',
                $entryId,
                ['status' => 'PUBLISHED'],
                ['status' => 'REVERSED', 'reverse_entry_id' => $reverseId]
            );
            $this->pdo->commit();
            return $this->journal->getEntry($companyId, $reverseId);
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function closePeriod(string $companyId, string $userId, string $periodId): void
    {
        $this->journal->assertMembership($companyId, $userId);
        $this->pdo->beginTransaction();
        try {
            $before = $this->journal->getPeriod($companyId, $periodId, true);
            $this->journal->closePeriod($companyId, $periodId, $userId);
            $after = $this->journal->getPeriod($companyId, $periodId);
            $this->journal->insertAudit(
                $companyId,
                $userId,
                'PERIOD_CLOSED',
                'fiscal_periods',
                $periodId,
                $before,
                $after
            );
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function reopenPeriod(string $companyId, string $userId, string $periodId): void
    {
        $this->journal->assertMembership($companyId, $userId);
        $this->pdo->beginTransaction();
        try {
            $before = $this->journal->getPeriod($companyId, $periodId, true);
            if ($before['status'] !== 'CERRADO') {
                throw new DomainException('Solo se reabre un período cerrado.');
            }
            $this->journal->reopenPeriod($companyId, $periodId, $userId);
            $after = $this->journal->getPeriod($companyId, $periodId);
            $this->journal->insertAudit(
                $companyId,
                $userId,
                'PERIOD_REOPENED',
                'fiscal_periods',
                $periodId,
                $before,
                $after
            );
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function getEntry(string $companyId, string $userId, string $entryId): array
    {
        $this->journal->assertMembership($companyId, $userId);
        $entry = $this->journal->getEntry($companyId, $entryId);
        $entry['lines'] = $this->journal->getLines($companyId, $entryId);
        return $entry;
    }

    private function prepareLines(string $companyId, string $entryDate, array $lines): array
    {
        $prepared = [];
        foreach ($lines as $line) {
            $account = $this->journal->getAccount($companyId, (string) $line['account_id']);
            if ((int) $account['is_postable'] !== 1 || (int) $account['is_active'] !== 1) {
                throw new DomainException('La cuenta ' . $account['code'] . ' no admite imputación.');
            }

            $currency = (string) $line['currency_code'];
            $amount = Money::amount((string) $line['amount_orig']);
            if (Money::compare($amount, '0') <= 0) {
                throw new DomainException('El monto original debe ser mayor que cero.');
            }

            $manualRate = array_key_exists('fx_rate_to_ves', $line) && $line['fx_rate_to_ves'] !== null
                ? (string) $line['fx_rate_to_ves']
                : null;
            $rateDate = (string) ($line['fx_rate_date'] ?? $entryDate);
            $rate = $this->currencies->resolveRate($companyId, $currency, $rateDate, $manualRate);
            $ves = Money::convertToVes($amount, $rate['rate_to_ves']);

            $side = strtoupper((string) $line['side']);
            if ($side !== 'DEBIT' && $side !== 'CREDIT') {
                throw new DomainException('Cada línea debe indicar DEBIT o CREDIT.');
            }

            $prepared[] = [
                'account_id' => $account['id'],
                'description' => $line['description'] ?? null,
                'currency_code' => $currency,
                'amount_orig' => $amount,
                'fx_rate_to_ves' => $rate['rate_to_ves'],
                'fx_rate_date' => $rate['rate_date'],
                'debit_ves' => $side === 'DEBIT' ? $ves : Money::amount('0'),
                'credit_ves' => $side === 'CREDIT' ? $ves : Money::amount('0'),
            ];
        }
        return $prepared;
    }

    private function assertBalanced(array $lines): void
    {
        $debit = Money::amount('0');
        $credit = Money::amount('0');
        foreach ($lines as $line) {
            $debit = Money::add($debit, (string) $line['debit_ves']);
            $credit = Money::add($credit, (string) $line['credit_ves']);
        }
        if (Money::compare($debit, $credit) !== 0) {
            throw new UnbalancedEntryException(
                'Partida doble incumplida en VES: débitos ' . $debit . ' créditos ' . $credit . '.'
            );
        }
        if (Money::isZero($debit)) {
            throw new UnbalancedEntryException('El asiento no puede quedar en cero.');
        }
    }

    private function assertPeriodOpen(array $period): void
    {
        if ($period['status'] === 'CERRADO') {
            throw new ClosedPeriodException(
                'El período está cerrado. Se exige reapertura auditada antes de registrar.'
            );
        }
    }

    private function assertDateInPeriod(string $entryDate, array $period): void
    {
        $year = (int) substr($entryDate, 0, 4);
        $month = (int) substr($entryDate, 5, 2);
        if ($year !== (int) $period['fiscal_year'] || $month !== (int) $period['fiscal_month']) {
            throw new DomainException('La fecha del asiento no pertenece al período fiscal.');
        }
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
