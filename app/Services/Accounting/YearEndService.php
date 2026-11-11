<?php

namespace App\Services\Accounting;

use App\Models\BankTransaction;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PayrollRun;
use App\Models\StockCount;
use App\Models\TaxBalance;
use App\Models\User;
use App\Models\VatReturn;
use App\Services\CurrencyConverter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Затворање на годината и годишна сметка:
 *  - чек-листа (изводи, ДДВ, плати, попис, амортизација, курсни разлики, бруто-биланс);
 *  - курсни разлики на отворените девизни ставки на 31.12 (775 / 475);
 *  - Биланс на успех и Биланс на состојба од главната книга (позиции по групи на сметки);
 *  - даночен биланс ДБ (добивка + непризнаени расходи × 10%) и проверка за ДБ-ВП;
 *  - трговец поединец (ТП): ДЛД-ДБ — данок на личен доход од вршење дејност 10% (обврска 235),
 *    без ДБ-ВП; приватните повлекувања (254) се пребиваат со нето добивката;
 *  - налог за затворање: класа 4 и 7 → 800 / 801 → 810 данок → 820 / 821 → 950 / 960.
 * Салдата на билансните сметки се пренесуваат автоматски (книгите се водат непрекинато).
 */
class YearEndService
{
    public const PROFIT_TAX = 10;

    /** ЗДД: до овој вкупен приход трговското друштво е ослободено од данок на добивка */
    public const DB_VP_EXEMPT_LIMIT = 3_000_000;

    /** ЗДД: до овој вкупен приход може да се избере 1% данок на вкупен приход */
    public const DB_VP_OPTIONAL_LIMIT = 6_000_000;

    /** Непризнаени расходи за ДБ (Закон за данокот на добивка, чл. 9) — сметка за предлог износ и процент */
    public const ADJUSTMENTS = [
        'representation' => ['account' => '444', 'share' => 0.9],  // 90% од трошоците за репрезентација
        'sponsorships' => ['account' => '443', 'share' => 0.0],    // спонзорства / донации над законскиот лимит — рачно
        'penalties' => ['account' => '468', 'share' => 1.0],       // казни, пенали, камати за ненавремено плаќање јавни давачки
        'shortages' => ['account' => '464', 'share' => 0.0],       // кусоци над нормативот за кало, крш, растур — рачно
        'other' => ['account' => null, 'share' => 0.0],            // останати непризнаени расходи — рачно
    ];

    public function __construct(private PostingService $posting)
    {
    }

    public function checklist(User $user, int $year): array
    {
        $from = "{$year}-01-01";
        $to = "{$year}-12-31";
        $agency = $user->agency;
        $items = [];

        $open = BankTransaction::where('user_id', $user->id)->whereBetween('date', [$from, $to])->whereIn('match_status', ['unmatched', 'suggested'])->count();
        $items[] = ['key' => 'bank', 'ok' => $open === 0, 'count' => $open, 'url' => '/bank-statements'];

        // Ставки без документ (трошок со картичка без сметка, уплата без фактура, исплата без е-ПДД)
        $missing = BankTransaction::where('user_id', $user->id)->whereBetween('date', [$from, $to])->where('match_status', '!=', 'ignored')
            ->whereNull('document_path')->with('allocations:id,source_type,source_id,amount')->get()
            ->filter(fn ($t) => ($c = \App\Services\Bank\DocumentCheck::for($t, (float) $t->allocations->sum('amount'))) && $c['level'] === 'warning')->count();
        $items[] = ['key' => 'bank_documents', 'ok' => $missing === 0, 'count' => $missing, 'url' => '/bank-statements'];

        if ($agency?->vat_status === 'payer') {
            $periods = app(VatReturnService::class)->periods($user, $year);
            $due = collect($periods)->filter(fn ($p) => !$p['before_registration']);
            $filed = $due->where('status', 'submitted')->count();
            $items[] = ['key' => 'vat', 'ok' => $filed === $due->count(), 'count' => $due->count() - $filed, 'url' => "/accounting/vat?year={$year}"];
        }

        $employees = \App\Models\Employee::where('user_id', $user->id)->where('start_date', '<=', $to)->exists();
        if ($employees) {
            $runs = PayrollRun::where('user_id', $user->id)->where('period', 'like', "{$year}-%")->count();
            $items[] = ['key' => 'payroll', 'ok' => $runs >= 12, 'count' => 12 - $runs, 'url' => '/accounting/payroll?tab=employees'];
        }

        $count = StockCount::where('user_id', $user->id)->whereBetween('date', ["{$year}-12-01", "{$year}-12-31"])->where('status', 'posted')->exists();
        $items[] = ['key' => 'stock_count', 'ok' => $count, 'url' => "/accounting/year-end/stock-count?year={$year}"];

        $assets = FixedAsset::where('user_id', $user->id)->count();
        $items[] = ['key' => 'depreciation', 'ok' => true, 'count' => $assets, 'url' => '/accounting/assets'];

        $fx = $this->fxRevaluation($user, $to);
        $fxDone = JournalEntry::where('user_id', $user->id)->where('doc_type', 'fx_revaluation')->where('date', $to)->exists();
        $items[] = ['key' => 'fx', 'ok' => $fxDone || abs($fx['total']) < 0.5, 'amount' => $fx['total'], 'url' => null];

        $tb = JournalLine::where('user_id', $user->id)->where('date', '<=', $to)->selectRaw('SUM(debit) d, SUM(credit) c')->first();
        $items[] = ['key' => 'trial_balance', 'ok' => abs((float) $tb->d - (float) $tb->c) < 0.01, 'url' => "/accounting/trial-balance?from={$from}&to={$to}"];

        $closed = JournalEntry::where('user_id', $user->id)->where('doc_type', 'year_closing')->where('date', $to)->exists();
        $items[] = ['key' => 'closing', 'ok' => $closed, 'url' => null];

        $locked = $agency?->locked_until && $agency->locked_until->toDateString() >= $to;
        $items[] = ['key' => 'lock', 'ok' => $locked, 'url' => null];

        return $items;
    }

    /** Отворени девизни побарувања и обврски на датум, превреднети по курсот на НБРМ */
    public function fxRevaluation(User $user, string $date): array
    {
        $fx = new CurrencyConverter();
        $payments = app(PaymentService::class);
        $rows = [];
        foreach (['customers' => 1, 'suppliers' => -1] as $side => $sign) {
            foreach ($payments->openItems($user, $side, $date) as $d) {
                if (($d['currency'] ?? 'MKD') === 'MKD') {
                    continue;
                }
                $booked = $fx->convert($d['open'], $d['currency'], 'MKD', $d['date']);
                $now = $fx->convert($d['open'], $d['currency'], 'MKD', $date);
                $diff = round(($now - $booked) * $sign, 2);
                if (abs($diff) >= 0.01) {
                    $rows[] = $d + ['booked_mkd' => round($booked, 2), 'now_mkd' => round($now, 2), 'diff' => $diff, 'side' => $side];
                }
            }
        }

        return ['rows' => $rows, 'total' => round(array_sum(array_column($rows, 'diff')), 2)];
    }

    public function postFxRevaluation(User $user, int $year): void
    {
        $date = "{$year}-12-31";
        $r = $this->fxRevaluation($user, $date);
        DB::transaction(function () use ($user, $date, $r) {
            JournalEntry::where('user_id', $user->id)->where('doc_type', 'fx_revaluation')->where('date', $date)->delete();
            if (!$r['rows']) {
                return;
            }
            $entry = JournalEntry::create(['user_id' => $user->id, 'date' => $date, 'kind' => 'closing', 'doc_type' => 'fx_revaluation', 'description' => 'Курсни разлики на отворени девизни ставки на ' . Carbon::parse($date)->format('d.m.Y')]);
            foreach ($r['rows'] as $row) {
                $acc = $row['side'] === 'customers' ? config('accounting.accounts.customers_foreign') : config('accounting.accounts.suppliers_foreign');
                $gain = $row['diff'] > 0;
                $amount = abs($row['diff']);
                // Побарување: раст = Д 121 / П 775; обврска: раст = Д 475 / П 221
                $lines = $row['side'] === 'customers'
                    ? ($gain ? [[$acc, $amount, 0], ['775', 0, $amount]] : [['475', $amount, 0], [$acc, 0, $amount]])
                    : ($gain ? [[$acc, $amount, 0], ['775', 0, $amount]] : [['475', $amount, 0], [$acc, 0, $amount]]);
                foreach ($lines as $l) {
                    JournalLine::create(['journal_entry_id' => $entry->id, 'user_id' => $user->id, 'date' => $date, 'account_code' => $l[0], 'debit' => $l[1], 'credit' => $l[2],
                        'partner_id' => $row['partner_id'], 'description' => $row['number']]);
                }
            }
            $this->posting->renumber($user->id);
        });
    }

    /** Салда по сметка за година (без налогот за затворање) */
    private function balances(User $user, string $from, string $to, bool $cumulative): array
    {
        return JournalLine::where('journal_lines.user_id', $user->id)
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.doc_type', '!=', 'year_closing')
            ->when($cumulative, fn ($q) => $q->where('journal_lines.date', '<=', $to), fn ($q) => $q->whereBetween('journal_lines.date', [$from, $to]))
            ->groupBy('account_code')->selectRaw('account_code, SUM(debit) - SUM(credit) as saldo')->get()
            // Keep the codes as strings (numeric array keys would turn '120' into 120)
            ->mapWithKeys(fn ($r) => ['a' . $r->account_code => (float) $r->saldo])->all();
    }

    /** Биланс на успех: приходи (класа 7) и расходи (класа 4 и 70) за годината */
    public function incomeStatement(User $user, int $year): array
    {
        $b = $this->balances($user, "{$year}-01-01", "{$year}-12-31", false);
        $sum = fn (array $prefixes, int $sign) => round($sign * array_sum(array_filter($b, fn ($v, $k) => collect($prefixes)->contains(fn ($p) => str_starts_with(substr($k, 1), $p)), ARRAY_FILTER_USE_BOTH)), 2);

        $lines = [
            ['key' => 'sales', 'amount' => $sum(['73', '74'], -1)],
            ['key' => 'other_income', 'amount' => $sum(['75', '76'], -1)],
            ['key' => 'financial_income', 'amount' => $sum(['77', '78'], -1)],
            ['key' => 'cogs', 'amount' => $sum(['70', '71', '72'], 1)],
            ['key' => 'materials', 'amount' => $sum(['40'], 1)],
            ['key' => 'services', 'amount' => $sum(['41'], 1)],
            ['key' => 'salaries', 'amount' => $sum(['42'], 1)],
            ['key' => 'depreciation', 'amount' => $sum(['43'], 1)],
            ['key' => 'other_expenses', 'amount' => $sum(['44', '45', '46'], 1)],
            ['key' => 'financial_expenses', 'amount' => $sum(['47', '48'], 1)],
        ];
        $income = $lines[0]['amount'] + $lines[1]['amount'] + $lines[2]['amount'];
        $expenses = array_sum(array_map(fn ($l) => $l['amount'], array_slice($lines, 3)));

        return ['lines' => $lines, 'income' => round($income, 2), 'expenses' => round($expenses, 2), 'profit' => round($income - $expenses, 2)];
    }

    /** Биланс на состојба на 31.12 (кумулативно), резултатот од годината во капиталот */
    public function balanceSheet(User $user, int $year): array
    {
        $to = "{$year}-12-31";
        $b = $this->balances($user, "{$year}-01-01", $to, true);
        $sum = fn (array $prefixes, int $sign = 1) => round($sign * array_sum(array_filter($b, fn ($v, $k) => collect($prefixes)->contains(fn ($p) => str_starts_with(substr($k, 1), $p)), ARRAY_FILTER_USE_BOTH)), 2);

        // Резултатот од приходите и расходите (сè уште незатворени) оди во капиталот
        $result = $sum(['4', '7']) * -1;
        $assets = [
            ['key' => 'intangible', 'amount' => $sum(['00'])],
            ['key' => 'tangible', 'amount' => $sum(['01'])],
            ['key' => 'investment_property', 'amount' => $sum(['02'])],
            ['key' => 'long_term_financial', 'amount' => $sum(['03', '04', '05'])],
            ['key' => 'inventories', 'amount' => $sum(['3', '6'])],
            ['key' => 'receivables', 'amount' => $sum(['12', '13', '14', '15'])],
            ['key' => 'short_term_financial', 'amount' => $sum(['16', '17'])],
            ['key' => 'cash', 'amount' => $sum(['10', '11'])],
            ['key' => 'prepaid', 'amount' => $sum(['19'])],
        ];
        $liabilities = [
            ['key' => 'capital', 'amount' => $sum(['90', '91', '92', '93', '94'], -1)],
            ['key' => 'retained', 'amount' => $sum(['95', '96'], -1)],
            ['key' => 'result', 'amount' => round($result + $sum(['8'], -1), 2)],
            ['key' => 'long_term_liabilities', 'amount' => $sum(['28'], -1)],
            ['key' => 'short_term_liabilities', 'amount' => $sum(['20', '21', '22', '23', '24', '25', '26', '27'], -1)],
            ['key' => 'accruals', 'amount' => $sum(['29'], -1)],
        ];
        $totalA = round(array_sum(array_column($assets, 'amount')), 2);
        $totalL = round(array_sum(array_column($liabilities, 'amount')), 2);

        return ['assets' => $assets, 'liabilities' => $liabilities, 'total_assets' => $totalA, 'total_liabilities' => $totalL, 'difference' => round($totalA - $totalL, 2)];
    }

    /** Даночен биланс: ДБ (добивка + непризнаени расходи) и проверка за ДБ-ВП (данок на вкупен приход) */
    public function taxBalance(User $user, int $year): array
    {
        $is = $this->incomeStatement($user, $year);
        $tb = TaxBalance::firstOrNew(['user_id' => $user->id, 'year' => $year]);
        $b = $this->balances($user, "{$year}-01-01", "{$year}-12-31", false);

        $adjustments = [];
        foreach (self::ADJUSTMENTS as $key => $cfg) {
            $suggested = $cfg['account'] ? round(($b['a' . $cfg['account']] ?? 0) * $cfg['share'], 2) : 0;
            $adjustments[$key] = ['suggested' => $suggested, 'amount' => (float) ($tb->adjustments[$key] ?? $suggested)];
        }
        $nonDeductible = array_sum(array_column($adjustments, 'amount'));
        $base = max(0, round($is['profit'] + $nonDeductible, 2));
        $tax = round($base * self::PROFIT_TAX / 100, 2);

        // Закон за данокот на добивка, чл. 39–40 (199/23): трговско друштво со вкупен приход
        //  - до 3.000.000 ден. е ОСЛОБОДЕНО од данок на добивка (поднесува ДБ-ВП, данок 0);
        //  - од 3.000.000 до 6.000.000 ден. може да избере 1% на вкупниот приход (ДБ-ВП) наместо 10% (ДБ);
        //  - над 6.000.000 ден. плаќа ДБ.
        // Трговец поединец поднесува ДЛД-ДБ. Исклучените дејности (банки, осигурување, игри на среќа…)
        // и тригодишната обврска за избраниот режим ги проверува сметководителот.
        $revenue = $is['income'];
        $soleTrader = (bool) $user->agency?->isSoleTrader();
        $exempt = !$soleTrader && $revenue <= self::DB_VP_EXEMPT_LIMIT;
        $eligible = !$soleTrader && $revenue > self::DB_VP_EXEMPT_LIMIT && $revenue <= self::DB_VP_OPTIONAL_LIMIT;

        $regime = match (true) {
            $soleTrader => 'dld',
            $exempt => 'exempt',
            $eligible && ($tb->regime ?? 'db') === 'db_vp' => 'db_vp',
            default => 'db',
        };
        $dbVpTax = $eligible ? round($revenue * 0.01, 2) : 0.0;
        $effectiveTax = match ($regime) {
            'exempt' => 0.0,
            'db_vp' => $dbVpTax,
            default => $tax,
        };

        return [
            'sole_trader' => $soleTrader,
            'profit' => $is['profit'],
            'adjustments' => $adjustments,
            'non_deductible' => round($nonDeductible, 2),
            'base' => $base,
            'tax' => $tax,
            // Данокот што навистина се плаќа според режимот
            'effective_tax' => $effectiveTax,
            'advances_paid' => (float) $tb->advances_paid,
            'payable' => round($effectiveTax - (float) $tb->advances_paid, 2),
            // Аконтации следната година се плаќаат само по ДБ (10%)
            'monthly_advance_next_year' => $regime === 'db' || $regime === 'dld' ? round($tax / 12, 2) : 0,
            'revenue' => $revenue,
            'db_vp' => ['exempt' => $exempt, 'eligible' => $eligible, 'tax' => $dbVpTax],
            'regime' => $regime,
            'owner_withdrawals' => $soleTrader ? round((float) ($b['a' . $this->ownerAccount($user)] ?? 0), 2) : 0,
            'status' => $tb->status ?? 'draft',
        ];
    }

    private function ownerAccount(User $user): string
    {
        return (string) (($user->agency?->account_mapping ?? [])['owner_account'] ?? config('accounting.accounts.owner_account'));
    }

    /** Налог за затворање на годината: приходи и расходи → резултат → данок → нето → задржана добивка / загуба */
    public function close(User $user, int $year): void
    {
        $date = "{$year}-12-31";
        $b = $this->balances($user, "{$year}-01-01", $date, false);
        $tax = $this->taxBalance($user, $year);

        $taxAccount = $tax['sole_trader'] ? '235' : '233'; // ТП: персонален данок на доход од вршење дејност
        $owner = $this->ownerAccount($user);
        // Повлекувања на сопственикот (ТП) до крајот на годината — дебитно салдо на 254
        $withdrawn = $tax['sole_trader'] ? max(0, (float) ($this->balances($user, "{$year}-01-01", $date, true)['a' . $owner] ?? 0)) : 0;

        DB::transaction(function () use ($user, $date, $b, $tax, $taxAccount, $owner, $withdrawn) {
            JournalEntry::where('user_id', $user->id)->where('doc_type', 'year_closing')->where('date', $date)->delete();
            $entry = JournalEntry::create(['user_id' => $user->id, 'date' => $date, 'kind' => 'closing', 'doc_type' => 'year_closing', 'description' => 'Затворање на приходи и расходи и утврдување на резултатот за ' . substr($date, 0, 4)]);
            $lines = [];
            $result = 0.0;
            foreach ($b as $key => $saldo) {
                $code = substr($key, 1);
                if (!in_array($code[0], ['4', '7'], true) || abs($saldo) < 0.005) {
                    continue;
                }
                // Затвори го контото (салдото на спротивната страна)
                $lines[] = $saldo > 0 ? [$code, 0, $saldo] : [$code, -$saldo, 0];
                $result -= $saldo; // приходите (побарувачко салдо) го зголемуваат резултатот
            }
            $result = round($result, 2);
            $profitTax = match ($tax['regime']) {
                'exempt' => 0.0,
                'db_vp' => $tax['db_vp']['tax'],
                default => $result > 0 || $tax['base'] > 0 ? $tax['tax'] : 0,
            };
            if ($result >= 0) {
                $lines[] = ['800', 0, $result];                          // Добивка пред оданочување
                $lines[] = ['800', $result, 0];
                $lines[] = ['810', $profitTax, 0];                       // Данок на добивка / ПДД од дејност (ТП)
                $lines[] = [$taxAccount, 0, $profitTax];                 // Обврска за данокот
                $net = round($result - $profitTax, 2);
                $lines[] = ['820', 0, $net];                             // Нето добивка
                $lines[] = ['950', 0, 0];
                $lines[] = $net >= 0 ? ['951', 0, $net] : ['961', -$net, 0];
                $lines[] = $net >= 0 ? ['820', $net, 0] : ['820', 0, -$net];
                // 810 и 820 се преносни: данокот го намалува резултатот
                $lines[] = ['810', 0, $profitTax];
                $lines[] = ['800', $profitTax, 0];
                $lines[] = ['800', 0, $profitTax];
                // ТП: приватните повлекувања во текот на годината се исплатена добивка на сопственикот
                if ($net > 0 && $withdrawn > 0) {
                    $offset = round(min($net, $withdrawn), 2);
                    $lines[] = ['951', $offset, 0];
                    $lines[] = [$owner, 0, $offset];
                }
            } else {
                $loss = -$result;
                $lines[] = ['801', $loss, 0];                            // Загуба пред оданочување
                $lines[] = ['801', 0, $loss];
                $lines[] = ['961', $loss, 0];                            // Загуба за тековната година
                if ($profitTax > 0) {                                    // данок од непризнаени расходи и при загуба
                    $lines[] = ['810', $profitTax, 0];
                    $lines[] = [$taxAccount, 0, $profitTax];
                    $lines[] = ['961', $profitTax, 0];
                    $lines[] = ['810', 0, $profitTax];
                }
            }
            // Net lines per account so the налог stays readable
            $net = [];
            foreach ($lines as [$code, $d, $c]) {
                $net['a' . $code] = ($net['a' . $code] ?? 0) + $d - $c;
            }
            foreach ($net as $key => $v) {
                $code = substr($key, 1);
                if (abs($v) < 0.005) {
                    continue;
                }
                JournalLine::create(['journal_entry_id' => $entry->id, 'user_id' => $user->id, 'date' => $date, 'account_code' => (string) $code,
                    'debit' => $v > 0 ? round($v, 2) : 0, 'credit' => $v < 0 ? round(-$v, 2) : 0]);
            }
            $this->posting->renumber($user->id);
        });
    }
}
