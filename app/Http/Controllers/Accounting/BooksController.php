<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\Accounting\PostingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Деловни книги: дневник (налози за книжење), главна книга (картица на конто и на партнер),
 * бруто-биланс и сметковен план. Налозите од документите се прават автоматски
 * (PostingService) секогаш кога има променет документ.
 */
class BooksController extends Controller
{
    public function __construct(private PostingService $posting)
    {
    }

    public function journal(Request $request): Response
    {
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        [$from, $to] = $this->period($request);

        $entries = JournalEntry::where('user_id', $user->id)->whereBetween('date', [$from, $to])
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->kind))
            ->when($request->filled('search'), fn ($q) => $q->where('description', 'like', '%' . $request->search . '%'))
            ->with(['lines' => fn ($q) => $q->orderByDesc('debit')->orderBy('id'), 'lines.partner:id,name,company'])
            ->orderBy('date')->orderBy('number')->paginate(30)->withQueryString();

        return Inertia::render('Accounting/Books/Journal', [
            'entries' => $entries,
            'filters' => ['from' => $from, 'to' => $to, 'kind' => $request->kind, 'search' => $request->search],
            'accountNames' => $this->accountNames($user->id),
            'partners' => $user->clients()->orderBy('company')->orderBy('name')->get(['id', 'name', 'company'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->company ?: $c->name]),
        ]);
    }

    /** Рачен налог за книжење (мора да е избалансиран) */
    public function storeEntry(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:250'],
            'kind' => ['nullable', 'in:manual,opening'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_code' => ['required', 'string', 'max:12'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.partner_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:250'],
        ]);
        $this->assertOpen($user, $v['date']);

        $codes = Account::where('user_id', $user->id)->pluck('code')->flip();
        $debit = $credit = 0;
        foreach ($v['lines'] as $i => $l) {
            if (!$codes->has($l['account_code'])) {
                throw ValidationException::withMessages(["lines.{$i}.account_code" => __('books.account_unknown', ['code' => $l['account_code']])]);
            }
            $debit += (float) ($l['debit'] ?? 0);
            $credit += (float) ($l['credit'] ?? 0);
        }
        if (abs($debit - $credit) >= 0.01 || $debit <= 0) {
            throw ValidationException::withMessages(['lines' => __('books.entry_unbalanced', ['diff' => number_format($debit - $credit, 2, ',', '.')])]);
        }

        DB::transaction(function () use ($user, $v) {
            $entry = JournalEntry::create(['user_id' => $user->id, 'date' => $v['date'], 'kind' => $v['kind'] ?? 'manual', 'doc_type' => 'manual', 'description' => $v['description']]);
            foreach ($v['lines'] as $l) {
                if ((float) ($l['debit'] ?? 0) == 0 && (float) ($l['credit'] ?? 0) == 0) {
                    continue;
                }
                JournalLine::create([
                    'journal_entry_id' => $entry->id, 'user_id' => $user->id, 'date' => $v['date'], 'account_code' => $l['account_code'],
                    'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0),
                    'partner_id' => !empty($l['partner_id']) && $user->clients()->whereKey($l['partner_id'])->exists() ? $l['partner_id'] : null,
                    'description' => $l['description'] ?? null,
                ]);
            }
            $this->posting->renumber($user->id);
        });

        return back()->with('success', __('books.entry_saved'));
    }

    public function destroyEntry(Request $request, JournalEntry $entry): RedirectResponse
    {
        abort_unless($entry->user_id === $request->user()->id, 403);
        abort_if($entry->kind === 'auto', 422, __('books.auto_entry_locked'));
        $this->assertOpen($request->user(), $entry->date->toDateString());
        $entry->delete();
        $this->posting->renumber($request->user()->id);

        return back()->with('success', __('books.entry_deleted'));
    }

    /** Главна книга: картица на конто (или на партнер на конто) со салдо */
    public function ledger(Request $request): Response
    {
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        [$from, $to] = $this->period($request);
        $code = $request->get('account', '120');
        $partnerId = $request->integer('partner_id') ?: null;
        $d = $this->ledgerData($user, $from, $to, $code, $partnerId);

        return Inertia::render('Accounting/Books/Ledger', [
            'account' => ['code' => $code, 'name' => $this->accountNames($user->id)[$code] ?? ''],
            'accounts' => Account::where('user_id', $user->id)->orderBy('code')->get(['code', 'name']),
            'partnerId' => $partnerId,
            'filters' => ['from' => $from, 'to' => $to],
        ] + $d);
    }

    private function ledgerData($user, string $from, string $to, string $code, ?int $partnerId): array
    {
        $base = JournalLine::where('user_id', $user->id)->where('account_code', $code)->when($partnerId, fn ($q) => $q->where('partner_id', $partnerId));
        $opening = (clone $base)->where('date', '<', $from)->selectRaw('COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c')->first();
        $balance = (float) $opening->d - (float) $opening->c;

        $rows = (clone $base)->whereBetween('date', [$from, $to])->with(['entry:id,number,description,doc_type', 'partner:id,name,company'])
            ->orderBy('date')->orderBy('journal_entry_id')->orderBy('id')->get()
            ->map(function ($l) use (&$balance) {
                $balance += $l->debit - $l->credit;
                return [
                    'id' => $l->id, 'date' => $l->date->toDateString(), 'number' => $l->entry?->number, 'entry_id' => $l->journal_entry_id,
                    'description' => $l->description ?: $l->entry?->description, 'partner' => $l->partner?->company ?: $l->partner?->name,
                    'debit' => $l->debit, 'credit' => $l->credit, 'balance' => round($balance, 2),
                ];
            });

        // Партнери на ова конто (аналитика) со салдо
        $byPartner = JournalLine::where('user_id', $user->id)->where('account_code', $code)->where('date', '<=', $to)->whereNotNull('partner_id')
            ->selectRaw('partner_id, SUM(debit) - SUM(credit) as saldo')->groupBy('partner_id')->havingRaw('ABS(SUM(debit) - SUM(credit)) > 0.5')
            ->with('partner:id,name,company')->get()->map(fn ($r) => ['id' => $r->partner_id, 'name' => $r->partner?->company ?: $r->partner?->name, 'saldo' => round((float) $r->saldo, 2)])
            ->sortByDesc(fn ($r) => abs($r['saldo']))->values();

        return [
            'opening' => round((float) $opening->d - (float) $opening->c, 2),
            'rows' => $rows,
            'totals' => ['debit' => round($rows->sum('debit'), 2), 'credit' => round($rows->sum('credit'), 2), 'closing' => round($balance, 2)],
            'byPartner' => $byPartner,
        ];
    }

    /** Бруто-биланс: почетно салдо, промет во периодот и крајно салдо по сметка, со збир по класа */
    public function trialBalance(Request $request): Response
    {
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        [$from, $to] = $this->period($request);

        return Inertia::render('Accounting/Books/TrialBalance', ['filters' => ['from' => $from, 'to' => $to]] + $this->trialData($user, $from, $to));
    }

    private function trialData($user, string $from, string $to): array
    {
        $rows = JournalLine::where('user_id', $user->id)->where('date', '<=', $to)
            ->selectRaw('account_code,
                SUM(CASE WHEN date < ? THEN debit ELSE 0 END) as od, SUM(CASE WHEN date < ? THEN credit ELSE 0 END) as oc,
                SUM(CASE WHEN date >= ? THEN debit ELSE 0 END) as pd, SUM(CASE WHEN date >= ? THEN credit ELSE 0 END) as pc', [$from, $from, $from, $from])
            ->groupBy('account_code')->orderBy('account_code')->get();

        $names = $this->accountNames($user->id);
        $accounts = $rows->map(function ($r) use ($names) {
            $od = (float) $r->od; $oc = (float) $r->oc; $pd = (float) $r->pd; $pc = (float) $r->pc;
            $saldo = $od + $pd - $oc - $pc;
            return [
                'code' => $r->account_code, 'name' => $names[$r->account_code] ?? '', 'class' => (int) $r->account_code[0],
                'opening_debit' => round($od, 2), 'opening_credit' => round($oc, 2), 'debit' => round($pd, 2), 'credit' => round($pc, 2),
                'total_debit' => round($od + $pd, 2), 'total_credit' => round($oc + $pc, 2),
                'saldo_debit' => round(max(0, $saldo), 2), 'saldo_credit' => round(max(0, -$saldo), 2),
            ];
        })->filter(fn ($a) => $a['total_debit'] != 0 || $a['total_credit'] != 0)->values();

        $sum = fn ($rows) => collect(['opening_debit', 'opening_credit', 'debit', 'credit', 'total_debit', 'total_credit', 'saldo_debit', 'saldo_credit'])
            ->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)]);

        return [
            'accounts' => $accounts,
            'classes' => $accounts->groupBy('class')->map(fn ($g, $c) => ['class' => $c, 'name' => \App\Models\Account::chartMeta()['classes'][$c] ?? ''] + $sum($g)->all())->values(),
            'totals' => $sum($accounts),
            'warnings' => [],
        ];
    }

    /**
     * Извоз за сметководителот: дневник, картица на конто (со аналитика по партнер) и бруто-биланс,
     * во Excel или PDF, за избраниот период — истите бројки како на екранот.
     */
    public function export(Request $request, string $report)
    {
        abort_unless(in_array($report, ['journal', 'ledger', 'trial-balance'], true), 404);
        $user = $request->user();
        $this->posting->rebuildIfStale($user);
        [$from, $to] = $this->period($request);
        $format = $request->get('format') === 'pdf' ? 'pdf' : 'xlsx';
        $names = $this->accountNames($user->id);
        $n = fn ($v) => round((float) $v, 2);

        if ($report === 'journal') {
            $title = __('books.export_journal');
            $head = [__('books.col_number'), __('books.col_date'), __('books.col_account'), __('books.col_description'), __('books.col_partner'), __('books.col_debit'), __('books.col_credit')];
            $rows = [];
            JournalEntry::where('user_id', $user->id)->whereBetween('date', [$from, $to])
                ->with(['lines' => fn ($q) => $q->orderByDesc('debit')->orderBy('id'), 'lines.partner:id,name,company'])
                ->orderBy('date')->orderBy('number')->chunk(500, function ($entries) use (&$rows, $names, $n) {
                    foreach ($entries as $e) {
                        foreach ($e->lines as $l) {
                            $rows[] = [$e->number, $e->date->format('d.m.Y'), $l->account_code . ' ' . ($names[$l->account_code] ?? ''),
                                $l->description ?: $e->description, $l->partner?->company ?: $l->partner?->name, $n($l->debit), $n($l->credit)];
                        }
                    }
                });
            $totals = ['', '', '', '', __('books.total'), $n(array_sum(array_column($rows, 5))), $n(array_sum(array_column($rows, 6)))];
            $orientation = 'landscape';
        } elseif ($report === 'ledger') {
            $code = $request->get('account', '120');
            $partnerId = $request->integer('partner_id') ?: null;
            $d = $this->ledgerData($user, $from, $to, $code, $partnerId);
            $partner = $partnerId ? $user->clients()->find($partnerId) : null;
            $title = __('books.export_ledger', ['code' => $code, 'name' => $names[$code] ?? '']) . ($partner ? ' — ' . ($partner->company ?: $partner->name) : '');
            $head = [__('books.col_date'), __('books.col_number'), __('books.col_description'), __('books.col_partner'), __('books.col_debit'), __('books.col_credit'), __('books.col_balance')];
            $rows = [['', '', __('books.opening_balance'), '', '', '', $n($d['opening'])]];
            foreach ($d['rows'] as $r) {
                $rows[] = [\Carbon\Carbon::parse($r['date'])->format('d.m.Y'), $r['number'], $r['description'], $r['partner'], $n($r['debit']), $n($r['credit']), $n($r['balance'])];
            }
            $totals = ['', '', __('books.total'), '', $d['totals']['debit'], $d['totals']['credit'], $d['totals']['closing']];
            $orientation = 'landscape';
        } else {
            $d = $this->trialData($user, $from, $to);
            $title = __('books.export_trial_balance');
            $head = [__('books.col_account'), __('books.col_name'), __('books.col_opening_debit'), __('books.col_opening_credit'), __('books.col_debit'), __('books.col_credit'),
                __('books.col_total_debit'), __('books.col_total_credit'), __('books.col_saldo_debit'), __('books.col_saldo_credit')];
            $rows = $d['accounts']->map(fn ($a) => [$a['code'], $a['name'], $a['opening_debit'], $a['opening_credit'], $a['debit'], $a['credit'], $a['total_debit'], $a['total_credit'], $a['saldo_debit'], $a['saldo_credit']])->all();
            $t = $d['totals'];
            $totals = ['', __('books.total'), $t['opening_debit'], $t['opening_credit'], $t['debit'], $t['credit'], $t['total_debit'], $t['total_credit'], $t['saldo_debit'], $t['saldo_credit']];
            $orientation = 'landscape';
        }

        $company = $user->agency?->name ?? $user->name;
        $period = \Carbon\Carbon::parse($from)->format('d.m.Y') . ' – ' . \Carbon\Carbon::parse($to)->format('d.m.Y');
        $file = \Illuminate\Support\Str::slug(\Illuminate\Support\Str::ascii($title), '_') . '_' . $from . '_' . $to;

        if ($format === 'pdf') {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.books-report', compact('title', 'company', 'period', 'head', 'rows', 'totals'))
                ->setPaper('a4', $orientation)->download($file . '.pdf');
        }

        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws = $sheet->getActiveSheet();
        $ws->setTitle(mb_substr($report, 0, 31));
        $ws->fromArray([[$company], [$title], [$period], []], null, 'A1');
        $ws->fromArray($head, null, 'A5');
        $ws->fromArray(array_merge($rows, [$totals]), null, 'A6', true);
        $ws->getStyle('A1:A2')->getFont()->setBold(true);
        $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($head));
        $ws->getStyle("A5:{$last}5")->getFont()->setBold(true);
        $end = 6 + count($rows);
        $ws->getStyle("A{$end}:{$last}{$end}")->getFont()->setBold(true);
        $ws->getStyle("A6:{$last}{$end}")->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (range(1, count($head)) as $i) {
            $ws->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($sheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save('php://output');
        }, $file . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Сметковен план + стандардни сметки за книжење + период на книгите */
    public function chart(Request $request): Response
    {
        $user = $request->user();
        Account::ensureChart($user->id);
        $agency = $user->agency;

        return Inertia::render('Accounting/Books/Chart', [
            'accounts' => Account::where('user_id', $user->id)->orderBy('code')->get(['id', 'code', 'name', 'class', 'group_code', 'is_custom', 'is_active']),
            'meta' => Account::chartMeta(),
            'mapping' => array_merge(config('accounting.accounts'), $agency?->account_mapping ?? []),
            'defaults' => config('accounting.accounts'),
            'settings' => ['books_from' => $agency?->books_from?->toDateString(), 'locked_until' => $agency?->locked_until?->toDateString(), 'posted_at' => $agency?->posted_at?->toDateTimeString()],
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $request->validate(['code' => ['required', 'regex:/^\d{3,8}$/'], 'name' => ['required', 'string', 'max:255']]);
        $parent = substr($v['code'], 0, 3);
        if (!Account::where('user_id', $user->id)->where('code', $parent)->exists()) {
            throw ValidationException::withMessages(['code' => __('books.parent_missing', ['code' => $parent])]);
        }
        Account::updateOrCreate(['user_id' => $user->id, 'code' => $v['code']], [
            'name' => $v['name'], 'class' => (int) $v['code'][0], 'group_code' => substr($v['code'], 0, 2), 'is_custom' => true, 'is_active' => true,
        ]);

        return back()->with('success', __('books.account_saved'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'books_from' => ['nullable', 'date'],
            'locked_until' => ['nullable', 'date'],
            'mapping' => ['nullable', 'array'],
            'mapping.*' => ['nullable', 'regex:/^\d{3,8}$/'],
        ]);
        $codes = Account::where('user_id', $user->id)->pluck('code')->flip();
        $mapping = collect($v['mapping'] ?? [])->filter(fn ($c, $k) => $c && $codes->has($c) && array_key_exists($k, config('accounting.accounts')) && $c !== config("accounting.accounts.$k"))->all();

        $user->agency->update([
            'books_from' => $v['books_from'] ?? null,
            'locked_until' => $v['locked_until'] ?? null,
            'account_mapping' => $mapping ?: null,
            'posted_at' => null, // re-post with the new settings
        ]);

        return back()->with('success', __('books.settings_saved'));
    }

    public function repost(Request $request): RedirectResponse
    {
        $r = $this->posting->rebuild($request->user());

        return back()->with($r['warnings'] ? 'error' : 'success', $r['warnings'] ? implode(' · ', array_slice($r['warnings'], 0, 3)) : __('books.reposted', ['count' => $r['entries']]));
    }

    /** Ревизорска трага: кој, што, кога променил */
    public function audit(Request $request): Response
    {
        $user = $request->user();
        $rows = DB::table('activity_log')->leftJoin('users', 'users.id', '=', 'activity_log.actor_id')
            ->where('activity_log.user_id', $user->id)
            ->when($request->filled('type'), fn ($q) => $q->where('subject_type', $request->type))
            ->orderByDesc('activity_log.id')
            ->paginate(50, ['activity_log.*', 'users.name as actor'])->withQueryString();
        $rows->getCollection()->transform(function ($r) {
            $r->changes = $r->changes ? json_decode($r->changes, true) : null;
            return $r;
        });

        return Inertia::render('Accounting/Books/Audit', [
            'rows' => $rows,
            'types' => DB::table('activity_log')->where('user_id', $user->id)->distinct()->pluck('subject_type'),
            'filters' => $request->only('type'),
        ]);
    }

    /**
     * Почетна состојба од претходен софтвер: CSV со конто; должи; побарува; [ЕДБ / назив на партнер]
     * → еден налог „Почетна состојба“ на дадениот датум.
     */
    public function importOpening(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $request->validate(['date' => ['required', 'date'], 'file' => ['required', 'file', 'max:2048']]);
        $this->assertOpen($user, $v['date']);
        Account::ensureChart($user->id);
        $codes = Account::where('user_id', $user->id)->pluck('code')->flip();
        $clients = $user->clients()->get(['id', 'name', 'company', 'tax_number']);
        $num = fn ($s) => (float) str_replace(['.', ' ', ','], ['', '', '.'], preg_match('/,\d{1,2}$/', trim((string) $s)) ? trim((string) $s) : str_replace(',', '', trim((string) $s)));

        $text = file_get_contents($request->file('file')->getRealPath());
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1251');
        }
        $lines = [];
        $unknown = [];
        foreach (preg_split('/\r\n|\n|\r/', ltrim($text, "\xEF\xBB\xBF")) as $row) {
            $c = str_getcsv($row, substr_count($row, ';') >= substr_count($row, ',') ? ';' : ',', '"', '\\');
            $code = preg_replace('/\D/', '', $c[0] ?? '');
            if ($code === '' || !isset($c[1])) {
                continue; // header / empty
            }
            if (!$codes->has($code)) {
                $unknown[] = $code;
                continue;
            }
            $d = $num($c[1] ?? 0);
            $cr = $num($c[2] ?? 0);
            if ($d == 0 && $cr == 0) {
                continue;
            }
            $p = trim($c[3] ?? '');
            $partner = $p === '' ? null : $clients->first(fn ($cl) => ($cl->tax_number && preg_replace('/\D/', '', $cl->tax_number) === preg_replace('/\D/', '', $p)) || mb_strtolower($cl->company ?: $cl->name) === mb_strtolower($p));
            $lines[] = [$code, $d, $cr, $partner?->id];
        }
        if ($unknown) {
            return back()->with('error', __('books.opening_unknown', ['codes' => implode(', ', array_unique($unknown))]));
        }
        $diff = round(array_sum(array_column($lines, 1)) - array_sum(array_column($lines, 2)), 2);
        if (!$lines || abs($diff) >= 0.01) {
            return back()->with('error', __('books.entry_unbalanced', ['diff' => number_format($diff, 2, ',', '.')]));
        }

        DB::transaction(function () use ($user, $v, $lines) {
            $entry = JournalEntry::create(['user_id' => $user->id, 'date' => $v['date'], 'kind' => 'opening', 'doc_type' => 'opening', 'description' => 'Почетна состојба (увоз)']);
            foreach ($lines as [$code, $d, $c, $partner]) {
                JournalLine::create(['journal_entry_id' => $entry->id, 'user_id' => $user->id, 'date' => $v['date'], 'account_code' => $code, 'debit' => $d, 'credit' => $c, 'partner_id' => $partner]);
            }
            $this->posting->renumber($user->id);
        });

        return back()->with('success', __('books.opening_imported', ['count' => count($lines)]));
    }

    private function period(Request $request): array
    {
        $from = $request->get('from', now()->startOfYear()->toDateString());
        $to = $request->get('to', now()->toDateString());
        try {
            return [Carbon::parse($from)->toDateString(), Carbon::parse($to)->toDateString()];
        } catch (\Throwable) {
            return [now()->startOfYear()->toDateString(), now()->toDateString()];
        }
    }

    private function accountNames(int $userId): array
    {
        Account::ensureChart($userId);

        return Account::where('user_id', $userId)->pluck('name', 'code')->all();
    }

    private function assertOpen($user, string $date): void
    {
        $locked = $user->agency?->locked_until;
        if ($locked && $date <= $locked->toDateString()) {
            throw ValidationException::withMessages(['date' => __('books.period_locked', ['date' => $locked->format('d.m.Y')])]);
        }
    }
}
