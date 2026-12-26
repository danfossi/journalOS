<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialTransaction;
use App\Models\Journal;
use App\Services\Intelligence\FinanceIntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalFinanceController extends Controller
{
    public function index(Request $request, FinanceIntelligenceService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $from = is_string($request->query('from')) && $request->query('from') !== '' ? $request->query('from') : null;
        $to = is_string($request->query('to')) && $request->query('to') !== '' ? $request->query('to') : null;

        return view('app.journal.finance.index', [
            'journal' => $journal,
            'finance' => $service->analyze($journal, $from, $to),
            'accountTypes' => FinancialAccount::ACCOUNT_TYPES,
            'from' => $from ?? '',
            'to' => $to ?? '',
        ]);
    }

    public function storeAccount(Request $request, FinanceIntelligenceService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'account_type' => ['required', 'string', 'in:' . implode(',', FinancialAccount::ACCOUNT_TYPES)],
            'is_liability' => ['nullable', 'boolean'],
            'currency' => ['nullable', 'string', 'max:8'],
            'current_balance' => ['required', 'numeric'],
            'institution' => ['nullable', 'string', 'max:160'],
        ]);

        FinancialAccount::query()->updateOrCreate([
            'journal_id' => $journal->id,
            'name' => mb_trim($validated['name']),
        ], [
            'account_type' => $validated['account_type'],
            'is_liability' => $request->boolean('is_liability', in_array($validated['account_type'], ['credit_card', 'loan', 'mortgage'], true)),
            'currency' => mb_strtoupper($validated['currency'] ?? 'EUR'),
            'current_balance' => (float) $validated['current_balance'],
            'institution' => $validated['institution'] ?? null,
            'is_active' => true,
        ]);

        $service->recordNetWorthSnapshot($journal, 'Account balance updated');

        return back()->with('status', __('Financial account saved and net worth updated.'));
    }

    public function storeTransaction(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'transaction_type' => ['required', 'string', 'in:income,expense,transfer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'max:8'],
            'category' => ['required', 'string', 'max:80'],
            'merchant' => ['nullable', 'string', 'max:160'],
            'transacted_at' => ['required', 'date'],
            'is_recurring' => ['nullable', 'boolean'],
            'is_subscription' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        FinancialTransaction::query()->create([
            'journal_id' => $journal->id,
            'transaction_type' => $validated['transaction_type'],
            'amount' => (float) $validated['amount'],
            'currency' => mb_strtoupper($validated['currency'] ?? 'EUR'),
            'category' => mb_trim($validated['category']),
            'merchant' => $validated['merchant'] ?? null,
            'transacted_at' => $validated['transacted_at'],
            'is_recurring' => $request->boolean('is_recurring', false),
            'is_subscription' => $request->boolean('is_subscription', false),
            'transaction_status' => 'verified',
            'description' => $validated['description'] ?? null,
            'inference_level' => 'observed',
            'confidence' => 1.0,
        ]);

        return back()->with('status', __('Transaction logged.'));
    }

    public function storeBudget(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'limit_amount' => ['required', 'numeric', 'min:1'],
            'period_type' => ['nullable', 'string', 'in:monthly,annual'],
        ]);

        FinancialBudget::query()->updateOrCreate([
            'journal_id' => $journal->id,
            'category' => mb_trim($validated['category']),
            'period_type' => $validated['period_type'] ?? 'monthly',
        ], [
            'limit_amount' => (float) $validated['limit_amount'],
            'currency' => 'EUR',
        ]);

        return back()->with('status', __('Budget target updated.'));
    }

    public function importCsv(Request $request, FinanceIntelligenceService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $request->validate([
            'csv_file' => ['required', 'file', 'max:10240'],
        ]);

        $raw = (string) file_get_contents($request->file('csv_file')->getRealPath());
        $res = $service->importCsvTransactions($journal, $raw);

        return back()->with('status', __('Imported :imported financial transactions (:skipped skipped/duplicates).', $res));
    }

    public function destroyAccount(Request $request, string $slug, int $account, FinanceIntelligenceService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        FinancialAccount::query()
            ->where('journal_id', $journal->id)
            ->whereKey($account)
            ->delete();

        $service->recordNetWorthSnapshot($journal, 'Account removed');

        return back()->with('status', __('Financial account deleted.'));
    }

    public function destroyTransaction(Request $request, string $slug, int $transaction): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        FinancialTransaction::query()
            ->where('journal_id', $journal->id)
            ->whereKey($transaction)
            ->delete();

        return back()->with('status', __('Transaction deleted.'));
    }
}
