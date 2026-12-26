<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $finance
 * @var array<int, string> $accountTypes
 * @var string $from
 * @var string $to
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Personal Finance Intelligence') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Personal Finance Intelligence') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Net worth, assets vs liabilities, cash flow, recurring subscriptions, budget adherence, and isolated financial records (protected from external cloud AI unless explicitly authorized).') }}
        </p>
      </div>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    @if (!($finance['data_quality']['is_complete_for_projections'] ?? false))
      <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-100">
        <p class="font-semibold">{{ __('Incomplete financial data — projections disabled until baseline is populated') }}</p>
        <p class="mt-1">{{ __('To get accurate net worth, savings rate, and 12-month projections, add:') }}</p>
        <ul class="mt-1 list-disc space-y-0.5 pl-5">
          @if (!($finance['data_quality']['has_accounts'] ?? false))
            <li>{{ __('At least one active asset/liability account with its current balance (bank, savings, investments, loans).') }}</li>
          @endif
          @if (!($finance['data_quality']['has_income'] ?? false))
            <li>{{ __('Recurring income records (salary, freelance, etc.) alongside expenses — otherwise cash flow appears artificially negative.') }}</li>
          @endif
          @if (($finance['data_quality']['months_with_data'] ?? 0) < 3)
            <li>{{ __('At least 3 distinct months of bank CSV transactions (income + expenses) for reliable 12-month projections.') }}</li>
          @endif
        </ul>
      </div>
    @endif

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500">{{ __('Current Net Worth') }}</p>
        <p class="mt-1 text-lg font-bold text-gray-900 dark:text-gray-100">&euro;{{ number_format($finance['net_worth']['current_net_worth'], 2) }}</p>
        <p class="text-[11px] text-gray-400">{{ __('Assets:') }} &euro;{{ number_format($finance['net_worth']['total_assets'], 0) }} &middot; {{ __('Liabilities:') }} &euro;{{ number_format($finance['net_worth']['total_liabilities'], 0) }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500">{{ __('Total Income') }}</p>
        <p class="mt-1 text-lg font-bold text-emerald-600 dark:text-emerald-400">&euro;{{ number_format($finance['cash_flow']['total_income'], 2) }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500">{{ __('Total Expenses') }}</p>
        <p class="mt-1 text-lg font-bold text-rose-600 dark:text-rose-400">&euro;{{ number_format($finance['cash_flow']['total_expenses'], 2) }}</p>
        @if ($finance['cash_flow']['unverified_expenses'] > 0)
          <p class="text-[11px] text-amber-600">(&euro;{{ number_format($finance['cash_flow']['unverified_expenses'], 2) }} {{ __('unverified') }})</p>
        @endif
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500">{{ __('Net Cash Flow & Savings Rate') }}</p>
        <p class="mt-1 text-lg font-bold text-indigo-600 dark:text-indigo-400">&euro;{{ number_format($finance['cash_flow']['net_cash_flow'], 2) }}</p>
        <p class="text-[11px] text-gray-400">
          {{ $finance['cash_flow']['savings_rate_pct'] !== null ? $finance['cash_flow']['savings_rate_pct'] . '%' : __('n/a') }}
          &middot; {{ __('12m proj:') }}
          @if ($finance['net_worth']['projected_12m_net_worth'] !== null)
            &euro;{{ number_format($finance['net_worth']['projected_12m_net_worth'], 0) }}
          @else
            {{ __('insufficient data') }}
          @endif
        </p>
      </div>
    </div>

    <!-- Forms: Account, Transaction, CSV Import -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
      <form method="POST" action="{{ route('journal.finance.accounts.store', ['slug' => $journal->slug]) }}" class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 text-xs dark:border-gray-700 dark:bg-gray-900">
        @csrf
        <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Add / Update Asset or Liability Account') }}</h2>
        <input type="text" name="name" required placeholder="{{ __('Account name (e.g. Main Checking)') }}" class="w-full rounded border border-gray-200 px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <select name="account_type" class="w-full rounded border border-gray-200 px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          @foreach ($accountTypes as $at)
            <option value="{{ $at }}">{{ __(ucfirst(str_replace('_', ' ', $at))) }}</option>
          @endforeach
        </select>
        <input type="number" step="0.01" name="current_balance" required placeholder="{{ __('Current balance (EUR)') }}" class="w-full rounded border border-gray-200 px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <label class="flex items-center gap-1.5">
          <input type="checkbox" name="is_liability" value="1" class="rounded border-gray-300" />
          <span>{{ __('Is Liability / Debt') }}</span>
        </label>
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3 py-1.5 font-semibold text-white hover:bg-indigo-500">{{ __('Save Account') }}</button>
      </form>

      <form method="POST" action="{{ route('journal.finance.transactions.store', ['slug' => $journal->slug]) }}" class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 text-xs dark:border-gray-700 dark:bg-gray-900">
        @csrf
        <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Log Income / Expense') }}</h2>
        <div class="grid grid-cols-2 gap-2">
          <select name="transaction_type" class="rounded border border-gray-200 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="expense">{{ __('Expense') }}</option>
            <option value="income">{{ __('Income') }}</option>
            <option value="transfer">{{ __('Transfer') }}</option>
          </select>
          <input type="number" step="0.01" name="amount" required placeholder="{{ __('Amount') }}" class="rounded border border-gray-200 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div class="grid grid-cols-2 gap-2">
          <input type="text" name="category" required placeholder="{{ __('Category (e.g. groceries)') }}" class="rounded border border-gray-200 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          <input type="date" name="transacted_at" value="{{ now()->toDateString() }}" required class="rounded border border-gray-200 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <input type="text" name="merchant" placeholder="{{ __('Merchant / Payee') }}" class="w-full rounded border border-gray-200 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <label class="flex items-center gap-1.5">
          <input type="checkbox" name="is_subscription" value="1" class="rounded border-gray-300" />
          <span>{{ __('Recurring Subscription') }}</span>
        </label>
        <button type="submit" class="cursor-pointer rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-500">{{ __('Record Transaction') }}</button>
      </form>

      <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 text-xs dark:border-gray-700 dark:bg-gray-900">
        <form method="POST" action="{{ route('journal.finance.budgets.store', ['slug' => $journal->slug]) }}" class="space-y-2">
          @csrf
          <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Monthly Category Budget') }}</h2>
          <div class="grid grid-cols-2 gap-2">
            <input type="text" name="category" required placeholder="{{ __('Category') }}" class="rounded border border-gray-200 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
            <input type="number" step="1" name="limit_amount" required placeholder="{{ __('Limit EUR') }}" class="rounded border border-gray-200 px-2 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
          <button type="submit" class="cursor-pointer rounded bg-gray-900 px-3 py-1 font-medium text-white dark:bg-gray-100 dark:text-gray-900">{{ __('Set Budget') }}</button>
        </form>

        <form method="POST" action="{{ route('journal.finance.import-csv', ['slug' => $journal->slug]) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 pt-2 dark:border-gray-800">
          @csrf
          <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Import Bank CSV (date, merchant, amount, category)') }}</h3>
          <input type="file" name="csv_file" accept=".csv,text/csv" required class="w-full text-xs" />
          <button type="submit" class="cursor-pointer rounded border border-gray-300 px-3 py-1 font-medium hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">{{ __('Import CSV') }}</button>
        </form>
      </div>
    </div>

    <!-- Accounts & Spending Breakdown -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <div class="rounded-xl border border-gray-200 bg-white p-4 text-xs dark:border-gray-700 dark:bg-gray-900">
        <h2 class="mb-2 font-semibold text-gray-900 dark:text-gray-100">{{ __('Accounts (:count)', ['count' => $finance['accounts']->count()]) }}</h2>
        <div class="divide-y divide-gray-100 dark:divide-gray-800">
          @forelse ($finance['accounts'] as $acc)
            <div class="flex items-center justify-between py-2">
              <div>
                <strong class="text-gray-900 dark:text-gray-100">{{ $acc->name }}</strong>
                <span class="ml-1 text-gray-500">({{ __(ucfirst(str_replace('_', ' ', $acc->account_type))) }})</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="font-mono font-semibold {{ $acc->is_liability ? 'text-rose-600' : 'text-emerald-600' }}">{{ $acc->is_liability ? '-' : '' }}&euro;{{ number_format($acc->current_balance, 2) }}</span>
                <form method="POST" action="{{ route('journal.finance.accounts.destroy', ['slug' => $journal->slug, 'account' => $acc->id]) }}">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="cursor-pointer text-rose-500 hover:underline">&times;</button>
                </form>
              </div>
            </div>
          @empty
            <p class="text-gray-500">{{ __('No accounts configured.') }}</p>
          @endforelse
        </div>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 text-xs dark:border-gray-700 dark:bg-gray-900">
        <h2 class="mb-2 font-semibold text-gray-900 dark:text-gray-100">{{ __('Spending by Category & Budget Adherence') }}</h2>
        @foreach ($finance['budget_adherence'] as $ba)
          <div class="mb-2 rounded bg-gray-50 p-2 dark:bg-gray-800">
            <div class="flex justify-between">
              <strong>{{ ucfirst($ba['category']) }}</strong>
              <span>&euro;{{ number_format($ba['spent_current_month'], 0) }} / &euro;{{ number_format($ba['limit_amount'], 0) }} ({{ $ba['utilization_pct'] }}%)</span>
            </div>
          </div>
        @endforeach
        <div class="space-y-1">
          @foreach (array_slice($finance['spending_by_category'], 0, 8, true) as $cat => $sum)
            <div class="flex justify-between text-gray-700 dark:text-gray-300">
              <span>{{ __(ucfirst(str_replace('_', ' ', $cat))) }}</span>
              <span class="font-mono">&euro;{{ number_format($sum, 2) }}</span>
            </div>
          @endforeach
        </div>
      </div>
    </div>

    <!-- Recent Transactions Table -->
    <div class="rounded-xl border border-gray-200 bg-white p-4 text-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Recent Transactions (:count)', ['count' => $finance['recent_transactions']->count()]) }}</h2>
        @if (($finance['cash_flow']['total_transfers'] ?? 0) > 0)
          <span class="text-[11px] text-gray-500">{{ __('Transfers (excluded from expenses):') }} &euro;{{ number_format($finance['cash_flow']['total_transfers'], 2) }}</span>
        @endif
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-gray-200 text-gray-500 dark:border-gray-700 dark:text-gray-400">
              <th class="py-1.5 pr-3">{{ __('Date') }}</th>
              <th class="py-1.5 pr-3">{{ __('Type') }}</th>
              <th class="py-1.5 pr-3">{{ __('Category') }}</th>
              <th class="py-1.5 pr-3">{{ __('Merchant / Description') }}</th>
              <th class="py-1.5 pr-3 text-right">{{ __('Amount') }}</th>
              <th class="py-1.5 pr-3">{{ __('Status') }}</th>
              <th class="py-1.5 text-right"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
            @forelse ($finance['recent_transactions'] as $tx)
              <tr>
                <td class="py-2 pr-3 font-mono text-gray-600 dark:text-gray-400">{{ $tx->transacted_at?->toDateString() ?? '—' }}</td>
                <td class="py-2 pr-3">
                  <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase {{ $tx->transaction_type === 'income' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : ($tx->transaction_type === 'transfer' ? 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200' : 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200') }}">
                    {{ __(ucfirst($tx->transaction_type)) }}
                  </span>
                </td>
                <td class="py-2 pr-3 text-gray-700 dark:text-gray-300">{{ __(ucfirst(str_replace('_', ' ', $tx->category ?: 'uncategorized'))) }}</td>
                <td class="py-2 pr-3 text-gray-800 dark:text-gray-200">
                  <strong>{{ $tx->merchant ?: '—' }}</strong>
                  @if ($tx->description)
                    <span class="block text-[11px] text-gray-500">{{ $tx->description }}</span>
                  @endif
                </td>
                <td class="py-2 pr-3 text-right font-mono font-semibold {{ $tx->transaction_type === 'income' ? 'text-emerald-600' : ($tx->transaction_type === 'transfer' ? 'text-sky-600' : 'text-rose-600') }}">
                  {{ $tx->transaction_type === 'income' ? '+' : ($tx->transaction_type === 'expense' ? '-' : '') }}&euro;{{ number_format((float) $tx->amount, 2) }}
                </td>
                <td class="py-2 pr-3 text-[11px] text-gray-500">{{ __(ucfirst($tx->transaction_status)) }}</td>
                <td class="py-2 text-right">
                  <form method="POST" action="{{ route('journal.finance.transactions.destroy', ['slug' => $journal->slug, 'transaction' => $tx->id]) }}" onsubmit="return confirm('{{ __('Delete this transaction?') }}');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="cursor-pointer text-rose-500 hover:underline">&times;</button>
                  </form>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="7" class="py-4 text-center text-gray-500">{{ __('No transactions recorded yet.') }}</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</x-app-layout>
