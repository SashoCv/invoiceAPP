<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\Accounting\PostingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Картички (сметка 127): продажбата со картички (е-трговија, Z-извештаи) е побарување, приливите од
 * банката се нето износи. Провизијата се одвојува автоматски по стапката од поставките; оваа страна
 * ја покажува стварната стапка по месец и остатокот на 127, а остатокот до датум (кога сè е
 * порамнето) се книжи како дополнителна провизија (налог за порамнување).
 */
class CardController extends Controller
{
    public function __construct(private PostingService $posting)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        $year = (int) $request->get('year', now()->year);
        $map = array_merge(config('accounting.accounts'), $user->agency?->account_mapping ?? []);
        $card = $map['card_receivables'];
        $fees = $map['card_fees'];

        $opening = (float) JournalLine::where('user_id', $user->id)->where('account_code', $card)->where('date', '<', "{$year}-01-01")->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) s')->value('s');

        // По месец: продажба (Д 127), приливи (П 127 од извод), провизија (446 во налозите за картички)
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.user_id', $user->id)->whereYear('l.date', $year)->where('l.account_code', $card)
            ->selectRaw("DATE_FORMAT(l.date, '%Y-%m') m, SUM(CASE WHEN e.doc_type IN ('shopify_day','fiscal') THEN l.debit ELSE 0 END) sales,
                SUM(CASE WHEN e.doc_type = 'bank' THEN l.credit - l.debit ELSE 0 END) settled,
                SUM(CASE WHEN e.doc_type NOT IN ('shopify_day','fiscal','bank') THEN l.debit - l.credit ELSE 0 END) other")
            ->groupBy('m')->orderBy('m')->get()->keyBy('m');
        $commission = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.user_id', $user->id)->whereYear('l.date', $year)->where('l.account_code', $fees)
            ->whereIn('e.id', fn ($q) => $q->select('journal_entry_id')->from('journal_lines')->where('user_id', $user->id)->where('account_code', $card))
            ->selectRaw("DATE_FORMAT(l.date, '%Y-%m') m, SUM(l.debit - l.credit) c")->groupBy('m')->pluck('c', 'm');

        $balance = $opening;
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $key = sprintf('%d-%02d', $year, $m);
            $r = $rows->get($key);
            $sales = (float) ($r->sales ?? 0);
            $settled = (float) ($r->settled ?? 0);
            $fee = (float) ($commission[$key] ?? 0);
            $balance += $sales - $settled + (float) ($r->other ?? 0);
            if ($sales == 0.0 && $settled == 0.0 && Carbon::create($year, $m, 1)->isFuture()) {
                continue;
            }
            $net = $settled - $fee;
            $months[] = ['month' => $key, 'sales' => round($sales, 2), 'net' => round($net, 2), 'commission' => round($fee, 2),
                'effective' => $settled > 0 ? round($fee / $settled * 100, 2) : null, 'balance' => round($balance, 2)];
        }
        $totSales = array_sum(array_column($months, 'sales'));
        $totNet = array_sum(array_column($months, 'net'));

        return Inertia::render('Accounting/Cards/Index', [
            'year' => $year,
            'opening' => round($opening, 2),
            'months' => $months,
            'rate' => $user->agency?->card_commission_rate,
            // Стварна стапка за годината: (продажба − нето прилив) / продажба, кога 127 е речиси порамнета
            'suggested' => $totSales > 0 ? round(($totSales - $totNet) / $totSales * 100, 2) : null,
            'balance' => round($balance, 2),
            'adjustments' => JournalEntry::where('user_id', $user->id)->where('doc_type', 'card_commission')->orderByDesc('date')
                ->with('lines')->get()->map(fn ($e) => ['id' => $e->id, 'date' => $e->date->toDateString(), 'number' => $e->number,
                    'amount' => round((float) $e->lines->where('account_code', $card)->sum(fn ($l) => $l->credit - $l->debit), 2)]),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $v = $request->validate(['card_commission_rate' => ['nullable', 'numeric', 'min:0', 'max:20']]);
        $request->user()->agency->update(['card_commission_rate' => $v['card_commission_rate'] ?? null, 'posted_at' => null]);

        return back()->with('success', __('cards.saved'));
    }

    /** Порамнување: остатокот на 127 до датумот се книжи како провизија (Д 446 / П 127) */
    public function adjust(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $request->validate(['date' => ['required', 'date'], 'amount' => ['required', 'numeric', 'not_in:0']]);
        $locked = $user->agency?->locked_until;
        if ($locked && $v['date'] <= $locked->toDateString()) {
            return back()->with('error', __('books.period_locked', ['date' => $locked->format('d.m.Y')]));
        }
        $map = array_merge(config('accounting.accounts'), $user->agency?->account_mapping ?? []);
        $amount = round((float) $v['amount'], 2);
        DB::transaction(function () use ($user, $v, $map, $amount) {
            $entry = JournalEntry::create(['user_id' => $user->id, 'date' => $v['date'], 'kind' => 'manual', 'doc_type' => 'card_commission',
                'description' => 'Порамнување на картички (127) — провизија до ' . Carbon::parse($v['date'])->format('d.m.Y')]);
            foreach ([[$map['card_fees'], max(0, $amount), max(0, -$amount)], [$map['card_receivables'], max(0, -$amount), max(0, $amount)]] as [$code, $d, $c]) {
                JournalLine::create(['journal_entry_id' => $entry->id, 'user_id' => $user->id, 'date' => $v['date'], 'account_code' => $code, 'debit' => $d, 'credit' => $c,
                    'description' => 'Провизија за картички (порамнување)']);
            }
            $this->posting->renumber($user->id);
        });

        return back()->with('success', __('cards.adjusted'));
    }
}
