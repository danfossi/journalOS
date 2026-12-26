<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialTransaction;
use App\Models\Journal;
use App\Models\NetWorthSnapshot;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

final class FinanceIntelligenceService
{
    /**
     * Build a comprehensive financial dashboard: net worth, assets vs liabilities, cash flow,
     * recurring/subscriptions, category spending, budget adherence, and historical comparison.
     *
     * @return array<string, mixed>
     */
    public function analyze(Journal $journal, ?string $from = null, ?string $to = null): array
    {
        $accounts = FinancialAccount::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('is_active')
            ->orderBy('is_liability')
            ->orderByDesc('current_balance')
            ->get();

        $totalAssets = 0.0;
        $totalLiabilities = 0.0;
        foreach ($accounts as $acc) {
            if (!$acc->is_active) {
                continue;
            }
            if ($acc->is_liability) {
                $totalLiabilities += abs($acc->current_balance);
            } else {
                $totalAssets += $acc->current_balance;
            }
        }
        $currentNetWorth = round($totalAssets - $totalLiabilities, 2);

        $txQuery = FinancialTransaction::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('transacted_at');

        if ($from !== null && $from !== '') {
            $txQuery->whereDate('transacted_at', '>=', $from);
        }
        if ($to !== null && $to !== '') {
            $txQuery->whereDate('transacted_at', '<=', $to);
        }

        $transactions = $txQuery->limit(1500)->get();

        $totalIncome = 0.0;
        $totalExpenses = 0.0;
        $totalTransfers = 0.0;
        $verifiedExpenses = 0.0;
        $unverifiedExpenses = 0.0;
        $recurringMonthlyTotal = 0.0;
        $byCategory = [];
        $monthlyCashFlow = [];
        $subscriptions = [];
        $earliestDate = null;
        $latestDate = null;

        foreach ($transactions as $tx) {
            $amt = (float) $tx->amount;
            $txDate = $tx->transacted_at;
            if ($txDate !== null) {
                if ($earliestDate === null || $txDate->lt($earliestDate)) {
                    $earliestDate = $txDate->copy();
                }
                if ($latestDate === null || $txDate->gt($latestDate)) {
                    $latestDate = $txDate->copy();
                }
            }
            $monthKey = $txDate?->format('Y-m') ?? now()->format('Y-m');
            if (!isset($monthlyCashFlow[$monthKey])) {
                $monthlyCashFlow[$monthKey] = ['month' => $monthKey, 'income' => 0.0, 'expenses' => 0.0, 'net' => 0.0];
            }

            if ($tx->transaction_type === 'income') {
                $totalIncome += $amt;
                $monthlyCashFlow[$monthKey]['income'] = round($monthlyCashFlow[$monthKey]['income'] + $amt, 2);
            } elseif ($tx->transaction_type === 'expense') {
                $totalExpenses += $amt;
                $monthlyCashFlow[$monthKey]['expenses'] = round($monthlyCashFlow[$monthKey]['expenses'] + $amt, 2);
                if (in_array($tx->transaction_status, ['verified', 'confirmed'], true)) {
                    $verifiedExpenses += $amt;
                } else {
                    $unverifiedExpenses += $amt;
                }
                $cat = $tx->category ?: 'uncategorized';
                $byCategory[$cat] = round(($byCategory[$cat] ?? 0.0) + $amt, 2);

                if ($tx->is_subscription || $tx->is_recurring) {
                    $recurringMonthlyTotal += $amt;
                    $subKey = ($tx->merchant ?: $cat);
                    $subscriptions[$subKey] = [
                        'name' => $subKey,
                        'amount' => $amt,
                        'currency' => $tx->currency,
                        'is_subscription' => $tx->is_subscription,
                    ];
                }
            } elseif ($tx->transaction_type === 'transfer') {
                $totalTransfers += $amt;
            }
            $monthlyCashFlow[$monthKey]['net'] = round($monthlyCashFlow[$monthKey]['income'] - $monthlyCashFlow[$monthKey]['expenses'], 2);
        }

        arsort($byCategory);
        ksort($monthlyCashFlow);
        $monthsWithData = count($monthlyCashFlow);
        $spanMonths = ($earliestDate !== null && $latestDate !== null)
            ? max(1, (int) $earliestDate->startOfMonth()->diffInMonths($latestDate->startOfMonth()) + 1)
            : max(1, $monthsWithData);

        $budgets = FinancialBudget::query()->where('journal_id', $journal->id)->get();
        $budgetAdherence = [];
        $currentMonth = now()->format('Y-m');
        $currentMonthTxs = $transactions->filter(static fn(FinancialTransaction $t): bool => $t->transaction_type === 'expense' && $t->transacted_at?->format('Y-m') === $currentMonth);

        foreach ($budgets as $b) {
            $spent = (float) $currentMonthTxs->filter(static fn(FinancialTransaction $t): bool => mb_strtolower((string) $t->category) === mb_strtolower($b->category))->sum('amount');
            $limit = (float) $b->limit_amount;
            $pct = $limit > 0 ? round(($spent / $limit) * 100.0, 1) : 0.0;
            $budgetAdherence[] = [
                'id' => $b->id,
                'category' => $b->category,
                'period_type' => $b->period_type,
                'limit_amount' => $limit,
                'spent_current_month' => round($spent, 2),
                'utilization_pct' => $pct,
                'status' => $pct > 100.0 ? 'exceeded' : ($pct >= 85.0 ? 'warning' : 'within_budget'),
            ];
        }

        $snapshots = NetWorthSnapshot::query()
            ->where('journal_id', $journal->id)
            ->orderBy('snapshot_date')
            ->limit(120)
            ->get();

        $avgMonthlySavings = round(($totalIncome - $totalExpenses) / $spanMonths, 2);
        $projectionAvailable = ($totalIncome > 0.0 && $monthsWithData >= 3);

        return [
            'net_worth' => [
                'total_assets' => round($totalAssets, 2),
                'total_liabilities' => round($totalLiabilities, 2),
                'current_net_worth' => $currentNetWorth,
                'projected_12m_net_worth' => $projectionAvailable ? round($currentNetWorth + ($avgMonthlySavings * 12), 2) : null,
                'projection_available' => $projectionAvailable,
            ],
            'cash_flow' => [
                'total_income' => round($totalIncome, 2),
                'total_expenses' => round($totalExpenses, 2),
                'total_transfers' => round($totalTransfers, 2),
                'verified_expenses' => round($verifiedExpenses, 2),
                'unverified_expenses' => round($unverifiedExpenses, 2),
                'net_cash_flow' => round($totalIncome - $totalExpenses, 2),
                'avg_monthly_net' => $avgMonthlySavings,
                'savings_rate_pct' => $totalIncome > 0 ? round((($totalIncome - $totalExpenses) / $totalIncome) * 100.0, 1) : null,
                'monthly_series' => array_values($monthlyCashFlow),
            ],
            'data_quality' => [
                'has_accounts' => $accounts->isNotEmpty(),
                'has_income' => $totalIncome > 0.0,
                'transactions_count' => $transactions->count(),
                'months_with_data' => $monthsWithData,
                'span_months' => $spanMonths,
                'is_complete_for_projections' => $accounts->isNotEmpty() && $projectionAvailable,
            ],
            'spending_by_category' => $byCategory,
            'subscriptions_and_recurring' => array_values($subscriptions),
            'budget_adherence' => $budgetAdherence,
            'accounts' => $accounts,
            'snapshots' => $snapshots,
            'recent_transactions' => $transactions->take(50),
        ];
    }

    public function recordNetWorthSnapshot(Journal $journal, ?string $notes = null): NetWorthSnapshot
    {
        $accounts = FinancialAccount::query()
            ->where('journal_id', $journal->id)
            ->where('is_active', true)
            ->get();

        $assets = 0.0;
        $liabilities = 0.0;
        $breakdown = [];
        foreach ($accounts as $acc) {
            if ($acc->is_liability) {
                $liabilities += abs($acc->current_balance);
            } else {
                $assets += $acc->current_balance;
            }
            $breakdown[] = [
                'name' => $acc->name,
                'type' => $acc->account_type,
                'is_liability' => $acc->is_liability,
                'balance' => $acc->current_balance,
            ];
        }

        return NetWorthSnapshot::query()->updateOrCreate([
            'journal_id' => $journal->id,
            'snapshot_date' => now()->toDateString(),
        ], [
            'total_assets' => round($assets, 2),
            'total_liabilities' => round($liabilities, 2),
            'net_worth' => round($assets - $liabilities, 2),
            'currency' => 'EUR',
            'breakdown' => $breakdown,
            'notes' => $notes,
        ]);
    }

    /**
     * Import bank/statement CSV rows (date, description/merchant, amount, category, type) with duplicate detection.
     *
     * @return array{imported: int, skipped: int}
     */
    public function importCsvTransactions(Journal $journal, string $csvContent): array
    {
        $lines = preg_split('/\r\n|\r|\n/', mb_trim($csvContent)) ?: [];
        if (count($lines) < 2) {
            return ['imported' => 0, 'skipped' => 0];
        }

        $header = array_map(static fn(string $h): string => mb_strtolower(mb_trim($h)), str_getcsv(array_shift($lines)));
        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($journal, $lines, $header, &$imported, &$skipped): void {
            foreach ($lines as $line) {
                if (mb_trim($line) === '') {
                    continue;
                }
                $cols = str_getcsv($line);
                $row = [];
                foreach ($header as $idx => $colName) {
                    $row[$colName] = $cols[$idx] ?? null;
                }

                $rawAmount = str_replace([',', '€', '$', ' '], ['.', '', '', ''], (string) ($row['amount'] ?? $row['importo'] ?? ''));
                if (!is_numeric($rawAmount)) {
                    $skipped++;
                    continue;
                }

                $numAmount = (float) $rawAmount;
                $type = isset($row['type']) && in_array(mb_strtolower((string) $row['type']), ['income', 'expense', 'transfer'], true)
                    ? mb_strtolower((string) $row['type'])
                    : ($numAmount >= 0 ? 'income' : 'expense');

                $rawDate = (string) ($row['date'] ?? $row['data'] ?? now()->toDateString());
                try {
                    $dt = Carbon::parse($rawDate);
                } catch (Throwable) {
                    $dt = now();
                }

                $merchant = mb_trim((string) ($row['merchant'] ?? $row['description'] ?? $row['descrizione'] ?? 'CSV Import'));
                $category = mb_trim((string) ($row['category'] ?? $row['categoria'] ?? 'general'));

                $exists = FinancialTransaction::query()
                    ->where('journal_id', $journal->id)
                    ->where('transaction_type', $type)
                    ->where('amount', abs($numAmount))
                    ->whereDate('transacted_at', $dt->toDateString())
                    ->where('merchant', $merchant)
                    ->exists();

                if ($exists) {
                    $skipped++;
                    continue;
                }

                FinancialTransaction::query()->create([
                    'journal_id' => $journal->id,
                    'transaction_type' => $type,
                    'amount' => abs($numAmount),
                    'currency' => mb_strtoupper(mb_trim((string) ($row['currency'] ?? 'EUR'))) ?: 'EUR',
                    'category' => mb_substr($category, 0, 80),
                    'merchant' => mb_substr($merchant, 0, 160),
                    'transaction_status' => 'verified',
                    'transacted_at' => $dt,
                    'inference_level' => 'observed',
                    'confidence' => 1.0,
                ]);
                $imported++;
            }
        });

        return ['imported' => $imported, 'skipped' => $skipped];
    }
}
