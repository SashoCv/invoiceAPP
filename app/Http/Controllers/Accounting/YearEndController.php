<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\StockCount;
use App\Models\TaxBalance;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\YearEndService;
use App\Services\PdfService;
use App\Services\StockValuationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Затворање на година (водич), попис на залиха, годишна сметка (Биланс на состојба,
 * Биланс на успех), даночен биланс ДБ / ДБ-ВП и архива на деловните книги.
 */
class YearEndController extends Controller
{
    public function __construct(private YearEndService $yearEnd, private PostingService $posting)
    {
    }

    private function year(Request $request): int
    {
        // Default: the year being closed (last year until the annual accounts deadline, 15 March)
        return (int) $request->get('year', now()->month <= 3 ? now()->year - 1 : now()->year);
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        $year = $this->year($request);

        return Inertia::render('Accounting/YearEnd/Index', [
            'year' => $year,
            'checklist' => $this->yearEnd->checklist($user, $year),
            'fx' => $this->yearEnd->fxRevaluation($user, "{$year}-12-31"),
            'tax' => $this->yearEnd->taxBalance($user, $year),
            'result' => $this->yearEnd->incomeStatement($user, $year)['profit'],
            'lockedUntil' => $user->agency?->locked_until?->toDateString(),
        ]);
    }

    public function postFx(Request $request): RedirectResponse
    {
        $this->yearEnd->postFxRevaluation($request->user(), $this->year($request));

        return back()->with('success', __('yearend.fx_posted'));
    }

    public function saveTax(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'year' => ['required', 'integer'],
            'adjustments' => ['nullable', 'array'],
            'adjustments.*' => ['nullable', 'numeric', 'min:0'],
            'advances_paid' => ['nullable', 'numeric', 'min:0'],
            'regime' => ['required', 'in:db,db_vp,dld,exempt'],
        ]);
        TaxBalance::updateOrCreate(['user_id' => $request->user()->id, 'year' => $v['year']], [
            'adjustments' => array_map('floatval', array_intersect_key($v['adjustments'] ?? [], YearEndService::ADJUSTMENTS)),
            'advances_paid' => $v['advances_paid'] ?? 0,
            'regime' => $v['regime'],
        ]);

        return back()->with('success', __('yearend.tax_saved'));
    }

    public function close(Request $request): RedirectResponse
    {
        $user = $request->user();
        $year = $this->year($request);
        // Година се затвора по нејзиниот крај и кога чек-листата е завршена (ДДВ, попис, бруто-биланс…)
        if (now()->toDateString() <= "{$year}-12-31") {
            return back()->with('error', __('yearend.close_too_early', ['year' => $year]));
        }
        $this->posting->rebuildIfStale($user);
        $open = collect($this->yearEnd->checklist($user, $year))
            ->reject(fn ($s) => $s['ok'] || in_array($s['key'], ['closing', 'lock'], true));
        if ($open->isNotEmpty() && !$request->boolean('force')) {
            return back()->with('error', __('yearend.close_checklist_open', ['steps' => $open->map(fn ($s) => __('yearend.step_' . $s['key']))->implode(', ')]));
        }
        $this->yearEnd->close($user, $year);
        if ($request->boolean('lock')) {
            $user->agency->update(['locked_until' => "{$year}-12-31"]);
        }

        return back()->with('success', __('yearend.closed', ['year' => $year]));
    }

    public function reopen(Request $request): RedirectResponse
    {
        $user = $request->user();
        $year = $this->year($request);
        JournalEntry::where('user_id', $user->id)->where('doc_type', 'year_closing')->where('date', "{$year}-12-31")->delete();
        if ($user->agency->locked_until && $user->agency->locked_until->year >= $year) {
            $user->agency->update(['locked_until' => ($year - 1) . '-12-31']);
        }

        return back()->with('success', __('yearend.reopened'));
    }

    // --- Попис

    public function stockCount(Request $request): Response
    {
        $user = $request->user();
        $year = $this->year($request);
        $date = $request->get('date', "{$year}-12-31");
        $count = StockCount::where('user_id', $user->id)->where('date', $date)->first();
        $balances = app(StockValuationService::class)->balancesAt($user->id, $date);
        $saved = collect($count?->items ?? [])->keyBy('article_id');

        $rows = Article::where('user_id', $user->id)->where('track_inventory', true)->orderBy('name')->get(['id', 'name', 'code', 'unit'])
            ->map(function ($a) use ($balances, $saved) {
                $b = $balances[$a->id] ?? ['qty' => 0, 'value' => 0];
                $unit = $b['qty'] > 0 ? round($b['value'] / $b['qty'], 4) : 0;
                return ['article_id' => $a->id, 'name' => $a->name, 'code' => $a->code, 'unit' => $a->unit, 'book_qty' => (float) $b['qty'], 'unit_cost' => $unit,
                    'counted_qty' => $saved->has($a->id) ? $saved[$a->id]['counted_qty'] : null];
            })->filter(fn ($r) => $r['book_qty'] != 0 || $r['counted_qty'] !== null)->values();

        return Inertia::render('Accounting/YearEnd/StockCount', [
            'year' => $year, 'date' => $date, 'rows' => $rows,
            'count' => $count?->only(['id', 'status', 'commission']),
        ]);
    }

    public function saveStockCount(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'date' => ['required', 'date'],
            'commission' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array'],
            'items.*.article_id' => ['required', 'integer'],
            'items.*.book_qty' => ['required', 'numeric'],
            'items.*.unit_cost' => ['required', 'numeric'],
            'items.*.counted_qty' => ['nullable', 'numeric', 'min:0'],
            'post' => ['boolean'],
        ]);
        $count = StockCount::firstOrNew(['user_id' => $user->id, 'date' => $v['date']]);
        abort_if($count->status === 'posted', 422, __('yearend.count_posted'));
        $count->fill(['commission' => $v['commission'] ?? null, 'items' => $v['items'], 'status' => 'draft'])->save();

        if ($request->boolean('post')) {
            DB::transaction(function () use ($user, $v, $count) {
                foreach ($v['items'] as $it) {
                    if ($it['counted_qty'] === null || $it['counted_qty'] === '') {
                        continue;
                    }
                    $diff = round((float) $it['counted_qty'] - (float) $it['book_qty'], 2);
                    if (abs($diff) < 0.001) {
                        continue;
                    }
                    $article = Article::where('user_id', $user->id)->find($it['article_id']);
                    if (!$article) {
                        continue;
                    }
                    $before = (float) $article->stock_quantity;
                    $article->stock_quantity = $before + $diff;
                    $article->save();
                    $article->stockMovements()->create([
                        'user_id' => $user->id, 'type' => 'adjustment', 'quantity' => $diff,
                        'quantity_before' => $before, 'quantity_after' => $before + $diff,
                        'notes' => 'Попис ' . Carbon::parse($v['date'])->format('d.m.Y'),
                        'reason' => $diff > 0 ? 'surplus' : 'shortage', 'document_date' => $v['date'],
                        'cost_price' => $diff > 0 ? $it['unit_cost'] : null,
                    ]);
                }
                $count->update(['status' => 'posted']);
            });
        }

        return back()->with('success', $request->boolean('post') ? __('yearend.count_posted_ok') : __('yearend.count_saved'));
    }

    public function stockCountPdf(Request $request, PdfService $pdf): BinaryFileResponse
    {
        $user = $request->user();
        $date = $request->get('date', now()->toDateString());
        $count = StockCount::where('user_id', $user->id)->where('date', $date)->first();
        $balances = app(StockValuationService::class)->balancesAt($user->id, $date);
        $names = Article::where('user_id', $user->id)->get(['id', 'name', 'code', 'unit'])->keyBy('id');
        $items = collect($count?->items ?? collect($balances)->map(fn ($b, $id) => ['article_id' => $id, 'book_qty' => $b['qty'], 'unit_cost' => $b['qty'] > 0 ? $b['value'] / $b['qty'] : 0, 'counted_qty' => null])->values()->all())
            ->filter(fn ($i) => isset($names[$i['article_id']]))->map(fn ($i) => $i + ['name' => $names[$i['article_id']]->name, 'code' => $names[$i['article_id']]->code, 'unit' => $names[$i['article_id']]->unit]);

        $file = $pdf->generateViewPdf('pdf.stock-count', ['agency' => $user->agency, 'date' => Carbon::parse($date)->format('d.m.Y'), 'items' => $items->values(), 'commission' => $count?->commission], 'popis');

        return response()->file($file, ['Content-Type' => 'application/pdf']);
    }

    // --- Годишна сметка

    public function annual(Request $request): Response
    {
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        $year = $this->year($request);

        return Inertia::render('Accounting/YearEnd/Annual', [
            'year' => $year,
            'balanceSheet' => $this->yearEnd->balanceSheet($user, $year),
            'incomeStatement' => $this->yearEnd->incomeStatement($user, $year),
            'previous' => ['balanceSheet' => $this->yearEnd->balanceSheet($user, $year - 1), 'incomeStatement' => $this->yearEnd->incomeStatement($user, $year - 1)],
            'tax' => $this->yearEnd->taxBalance($user, $year),
        ]);
    }

    public function annualPdf(Request $request, PdfService $pdf): BinaryFileResponse
    {
        $user = $request->user();
        $year = $this->year($request);
        $file = $pdf->generateViewPdf('pdf.annual', [
            'agency' => $user->agency, 'year' => $year,
            'bs' => $this->yearEnd->balanceSheet($user, $year), 'is' => $this->yearEnd->incomeStatement($user, $year),
            'bsPrev' => $this->yearEnd->balanceSheet($user, $year - 1), 'isPrev' => $this->yearEnd->incomeStatement($user, $year - 1),
            'tax' => $this->yearEnd->taxBalance($user, $year),
        ], 'annual');

        return response()->file($file, ['Content-Type' => 'application/pdf']);
    }

    /** Архива на деловните книги за година: дневник, главна книга по конто, бруто-биланс (Excel) */
    public function archive(Request $request)
    {
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        $year = $this->year($request);
        $from = "{$year}-01-01";
        $to = "{$year}-12-31";
        $names = \App\Models\Account::where('user_id', $user->id)->pluck('name', 'code');

        $book = new Spreadsheet();
        $j = $book->getActiveSheet()->setTitle('Дневник');
        $j->fromArray(['Налог', 'Датум', 'Опис', 'Конто', 'Назив на конто', 'Партнер', 'Должи', 'Побарува'], null, 'A1');
        $row = 2;
        JournalEntry::where('user_id', $user->id)->whereBetween('date', [$from, $to])->with(['lines.partner:id,name,company'])->orderBy('date')->orderBy('number')
            ->chunk(500, function ($entries) use ($j, &$row, $names) {
                foreach ($entries as $e) {
                    foreach ($e->lines as $l) {
                        $j->fromArray([$e->number, $e->date->format('d.m.Y'), $e->description, $l->account_code, $names[$l->account_code] ?? '', $l->partner?->company ?: $l->partner?->name, $l->debit, $l->credit], null, 'A' . $row++);
                    }
                }
            });

        $tb = $book->createSheet()->setTitle('Бруто-биланс');
        $tb->fromArray(['Конто', 'Назив', 'Почетно должи', 'Почетно побарува', 'Промет должи', 'Промет побарува', 'Салдо должи', 'Салдо побарува'], null, 'A1');
        $r = 2;
        foreach (JournalLine::where('user_id', $user->id)->where('date', '<=', $to)
            ->selectRaw('account_code, SUM(CASE WHEN date < ? THEN debit ELSE 0 END) od, SUM(CASE WHEN date < ? THEN credit ELSE 0 END) oc, SUM(CASE WHEN date >= ? THEN debit ELSE 0 END) pd, SUM(CASE WHEN date >= ? THEN credit ELSE 0 END) pc', [$from, $from, $from, $from])
            ->groupBy('account_code')->orderBy('account_code')->get() as $a) {
            $saldo = $a->od + $a->pd - $a->oc - $a->pc;
            $tb->fromArray([$a->account_code, $names[$a->account_code] ?? '', (float) $a->od, (float) $a->oc, (float) $a->pd, (float) $a->pc, max(0, $saldo), max(0, -$saldo)], null, 'A' . $r++);
        }

        $gl = $book->createSheet()->setTitle('Главна книга');
        $gl->fromArray(['Конто', 'Датум', 'Налог', 'Опис', 'Партнер', 'Должи', 'Побарува', 'Салдо'], null, 'A1');
        $r = 2;
        $balance = [];
        JournalLine::where('journal_lines.user_id', $user->id)->whereBetween('journal_lines.date', [$from, $to])->with(['entry:id,number,description', 'partner:id,name,company'])
            ->orderBy('account_code')->orderBy('date')->orderBy('journal_entry_id')->chunk(1000, function ($lines) use ($gl, &$r, &$balance) {
                foreach ($lines as $l) {
                    $balance[$l->account_code] = ($balance[$l->account_code] ?? 0) + $l->debit - $l->credit;
                    $gl->fromArray([$l->account_code, $l->date->format('d.m.Y'), $l->entry?->number, $l->description ?: $l->entry?->description, $l->partner?->company ?: $l->partner?->name, $l->debit, $l->credit, round($balance[$l->account_code], 2)], null, 'A' . $r++);
                }
            });

        $path = storage_path("app/temp/knigi-{$year}-" . uniqid() . '.xlsx');
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        (new Xlsx($book))->save($path);

        return response()->download($path, "Delovni-knigi-{$year}.xlsx")->deleteFileAfterSend();
    }
}
