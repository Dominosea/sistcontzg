<?php
declare(strict_types=1);

use Http\JsonResponse;
use Http\Middleware;
use Repositories\AccountRepository;
use Repositories\AccountingTemplateRepository;
use Repositories\AssetRepository;
use Repositories\AuditLogRepository;
use Repositories\BankRepository;
use Repositories\BudgetRepository;
use Repositories\ClosingSnapshotRepository;
use Repositories\CompanyRepository;
use Repositories\CurrencyRepository;
use Repositories\ExchangeRateRepository;
use Repositories\InflationRepository;
use Repositories\InvoiceRepository;
use Repositories\JournalRepository;
use Repositories\PartyRepository;
use Repositories\PaymentRepository;
use Repositories\PeriodRepository;
use Repositories\ReportRepository;
use Repositories\TaxRuleRepository;
use Repositories\UserRepository;
use Services\AccessService;
use Services\AuthService;
use Services\BankService;
use Services\BudgetService;
use Services\ClosingReportService;
use Services\CompanyExportService;
use Services\CurrencyService;
use Services\DepreciationService;
use Services\InflationService;
use Services\InvoiceService;
use Services\LedgerService;
use Services\PaymentService;
use Services\TaxRuleService;
use Domain\Exceptions\ClosedPeriodException;
use Domain\Exceptions\CurrencyDisabledException;
use Domain\Exceptions\DomainException;
use Domain\Exceptions\UnbalancedEntryException;

$app = require dirname(__DIR__) . '/src/bootstrap.php';
$pdo = $app['pdo'];

$users = new UserRepository($pdo);
$companies = new CompanyRepository($pdo);
$currenciesRepo = new CurrencyRepository($pdo);
$accounts = new AccountRepository($pdo);
$rates = new ExchangeRateRepository($pdo);
$periods = new PeriodRepository($pdo);
$reports = new ReportRepository($pdo);
$journal = new JournalRepository($pdo);
$audit = new AuditLogRepository($pdo);
$parties = new PartyRepository($pdo);
$taxRuleRepo = new TaxRuleRepository($pdo);
$templates = new AccountingTemplateRepository($pdo);
$invoices = new InvoiceRepository($pdo);
$payments = new PaymentRepository($pdo);
$banks = new BankRepository($pdo);
$assets = new AssetRepository($pdo);
$budgets = new BudgetRepository($pdo);
$inflationRepo = new InflationRepository($pdo);
$snapshots = new ClosingSnapshotRepository($pdo);
$auth = new AuthService($users, $companies, $audit);
$access = new AccessService($companies);
$middleware = new Middleware($auth, $access);
$currencyService = new CurrencyService($pdo);
$ledger = new LedgerService($pdo, $journal, $currencyService);
$taxRules = new TaxRuleService($taxRuleRepo);
$invoiceService = new InvoiceService($invoices, $parties, $templates, $taxRules, $currencyService, $ledger);
$paymentService = new PaymentService($payments, $invoices, $parties, $templates, $taxRules, $currencyService, $ledger);
$bankService = new BankService($banks, $accounts, $currencyService);
$depreciationService = new DepreciationService($assets, $accounts, $periods, $currencyService, $ledger);
$budgetService = new BudgetService($budgets, $accounts, $periods, $currencyService);
$closingReports = new ClosingReportService($reports, $periods, $companies, $snapshots);
$inflationService = new InflationService($inflationRepo, $companies, $periods, $reports);
$companyExport = new CompanyExportService($pdo, $companies, $snapshots);

function api_handle(callable $fn): void
{
    try {
        $fn();
    } catch (ClosedPeriodException | UnbalancedEntryException | CurrencyDisabledException | DomainException $e) {
        $status = 422;
        $message = $e->getMessage();
        if (str_contains($message, 'Sesión no autenticada') || str_contains($message, 'Credenciales inválidas')) {
            $status = 401;
        } elseif (str_contains($message, 'Acceso denegado') || str_contains($message, 'rol no autoriza')) {
            $status = 403;
        } elseif (str_contains($message, 'CSRF') || str_contains($message, 'Idempotency-Key') || str_contains($message, 'company_id')) {
            $status = 400;
        }
        JsonResponse::error($message, $status);
    } catch (Throwable $e) {
        JsonResponse::error('Error interno.', 500);
    }
}

return [
    'pdo' => $pdo,
    'users' => $users,
    'companies' => $companies,
    'currenciesRepo' => $currenciesRepo,
    'accounts' => $accounts,
    'rates' => $rates,
    'periods' => $periods,
    'reports' => $reports,
    'journal' => $journal,
    'audit' => $audit,
    'parties' => $parties,
    'taxRuleRepo' => $taxRuleRepo,
    'templates' => $templates,
    'invoices' => $invoices,
    'payments' => $payments,
    'banks' => $banks,
    'assets' => $assets,
    'budgets' => $budgets,
    'inflationRepo' => $inflationRepo,
    'snapshots' => $snapshots,
    'auth' => $auth,
    'access' => $access,
    'middleware' => $middleware,
    'currencyService' => $currencyService,
    'ledger' => $ledger,
    'taxRules' => $taxRules,
    'invoiceService' => $invoiceService,
    'paymentService' => $paymentService,
    'bankService' => $bankService,
    'depreciationService' => $depreciationService,
    'budgetService' => $budgetService,
    'closingReports' => $closingReports,
    'inflationService' => $inflationService,
    'companyExport' => $companyExport,
];
