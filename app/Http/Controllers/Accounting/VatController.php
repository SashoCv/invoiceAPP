<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\VatReturn;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\VatReturnService;
use App\Services\PdfService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** ДДВ: даночни периоди, ДДВ-04, КИФ / КУФ, прилог (.xls), поднесување и затворање на ДДВ */
class VatController extends Controller
{
    public function __construct(private VatReturnService $vat)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $year = (int) $request->get('year', now()->year);
        $periods = $this->vat->periods($user, $year);

        // Стандардно: најстариот завршен период што уште не е поднесен (тој што се должи),
        // а ако сите завршени се поднесени — тековниот период.
        $today = now()->toDateString();
        $submitted = VatReturn::where('user_id', $user->id)->where('status', 'submitted')->pluck('period_from')
            ->map(fn ($d) => \Carbon\Carbon::parse($d)->toDateString())->flip();
        $registeredFrom = $user->agency?->vat_registered_from?->toDateString();
        $pending = collect($periods)->first(fn ($p) => $p['to'] < $today && !$submitted->has($p['from']) && (!$registeredFrom || $p['to'] >= $registeredFrom));
        $current = collect($periods)->first(fn ($p) => $p['from'] <= $today && $p['to'] >= $today);
        $selected = $request->get('from') ?? $pending['from'] ?? $current['from'] ?? $periods[0]['from'];
        $period = collect($periods)->firstWhere('from', $selected) ?? $periods[0];
        $saved = VatReturn::where('user_id', $user->id)->where('period_from', $period['from'])->first();

        $result = $saved?->status === 'submitted' && $saved->fields
            ? array_merge($this->vat->compute($user, $period['from'], $period['to'], $saved->manual ?? []), ['fields' => $saved->fields])
            : $this->vat->compute($user, $period['from'], $period['to'], $saved?->manual ?? []);

        return Inertia::render('Accounting/Vat/Index', [
            'year' => $year,
            'periods' => $periods,
            'period' => $period,
            'isPayer' => $user->agency?->vat_status === 'payer',
            'return' => ['status' => $saved?->status ?? 'open', 'manual' => $saved?->manual ?? [], 'submitted_at' => $saved?->submitted_at?->toDateString()],
            'fields' => $result['fields'],
            'sales' => $result['sales'],
            'purchases' => $result['purchases'],
            'warnings' => $result['warnings'],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $v = $this->validated($request);
        $ret = VatReturn::firstOrNew(['user_id' => $request->user()->id, 'period_from' => $v['from'], 'period_to' => $v['to']]);
        abort_if($ret->status === 'submitted', 422);
        $ret->fill(['manual' => $v['manual'], 'status' => 'draft'])->save();

        return back()->with('success', __('vat04.saved'));
    }

    /** Поднесена во е-Даноци: зачувај ги полињата, прокнижи затворање на ДДВ, заклучи го периодот */
    public function submit(Request $request, PostingService $posting): RedirectResponse
    {
        $user = $request->user();
        $v = $this->validated($request);
        $posting->rebuildIfStale($user);
        $r = $this->vat->compute($user, $v['from'], $v['to'], $v['manual']);
        $f = $r['fields'];

        DB::transaction(function () use ($user, $v, $f, $posting) {
            $ret = VatReturn::firstOrNew(['user_id' => $user->id, 'period_from' => $v['from'], 'period_to' => $v['to']]);
            if ($ret->journal_entry_id) {
                JournalEntry::whereKey($ret->journal_entry_id)->delete();
            }

            // Затворање: претходниот ДДВ (130) се пребива со обврската (230) до помалиот износ;
            // остатокот на 230 е за плаќање, а вишокот на 130 е побарување за поврат
            $date = $v['to'];
            $offset = round(min($f[29], max(0, $f[20] + $f[30])), 2);
            $entry = null;
            if ($offset > 0) {
                $entry = JournalEntry::create(['user_id' => $user->id, 'date' => $date, 'kind' => 'closing', 'doc_type' => 'vat_closing',
                    'description' => 'Затворање на ДДВ ' . Carbon::parse($v['from'])->format('d.m') . '–' . Carbon::parse($v['to'])->format('d.m.Y') . ' (ДДВ-04)']);
                foreach ([['230', $offset, 0], ['130', 0, $offset]] as $l) {
                    JournalLine::create(['journal_entry_id' => $entry->id, 'user_id' => $user->id, 'date' => $date, 'account_code' => $l[0], 'debit' => $l[1], 'credit' => $l[2]]);
                }
            }

            $ret->fill(['manual' => $v['manual'], 'fields' => $f, 'status' => 'submitted', 'submitted_at' => now()->toDateString(), 'journal_entry_id' => $entry?->id])->save();

            $agency = $user->agency;
            if (!$agency->locked_until || $agency->locked_until->toDateString() < $v['to']) {
                $agency->update(['locked_until' => $v['to']]);
            }
            $posting->renumber($user->id);
        });

        return back()->with('success', __('vat04.submitted', ['period' => Carbon::parse($v['from'])->format('d.m') . '–' . Carbon::parse($v['to'])->format('d.m.Y')]));
    }

    public function reopen(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $this->validated($request);
        $ret = VatReturn::where('user_id', $user->id)->where('period_from', $v['from'])->firstOrFail();
        DB::transaction(function () use ($user, $ret, $v) {
            if ($ret->journal_entry_id) {
                JournalEntry::whereKey($ret->journal_entry_id)->delete();
            }
            $ret->update(['status' => 'draft', 'fields' => null, 'submitted_at' => null, 'journal_entry_id' => null]);
            // Unlock back to the day before this period
            $agency = $user->agency;
            if ($agency->locked_until && $agency->locked_until->toDateString() >= $v['from']) {
                $agency->update(['locked_until' => Carbon::parse($v['from'])->subDay()->toDateString()]);
            }
        });

        return back()->with('success', __('vat04.reopened'));
    }

    public function pdf(Request $request, PdfService $pdf): BinaryFileResponse
    {
        $user = $request->user();
        $v = $this->validated($request);
        $saved = VatReturn::where('user_id', $user->id)->where('period_from', $v['from'])->first();
        $r = $this->vat->compute($user, $v['from'], $v['to'], $saved?->manual ?? $v['manual']);
        $fields = $saved?->status === 'submitted' && $saved->fields ? $saved->fields : $r['fields'];

        $file = $pdf->generateViewPdf('pdf.ddv04', [
            'agency' => $user->agency,
            'from' => Carbon::parse($v['from'])->format('d.m.Y'),
            'to' => Carbon::parse($v['to'])->format('d.m.Y'),
            'f' => $fields,
            'reason30' => ($saved?->manual ?? [])['reason_30'] ?? null,
        ], 'ddv04');

        return response()->file($file, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="DDV-04.pdf"']);
    }

    /** Прилог кон ДДВ-04: евиденција на излезни и влезни фактури (.xls, Excel 97, како што бара е-Даноци) */
    public function xls(Request $request)
    {
        $user = $request->user();
        $v = $this->validated($request);
        $r = $this->vat->compute($user, $v['from'], $v['to'], $v['manual']);

        $book = new Spreadsheet();
        $sheets = [
            ['Излезни фактури', array_values(array_filter($r['sales'], fn ($s) => $s['document'] !== 'Е-трговија (дневен промет)'))],
            ['Влезни фактури', $r['purchases']],
        ];
        foreach ($sheets as $i => [$title, $rows]) {
            $sheet = $i === 0 ? $book->getActiveSheet() : $book->createSheet();
            $sheet->setTitle($title);
            $sheet->fromArray(['Ред. бр.', 'Датум', 'Број на фактура', 'Назив на партнер', 'ЕДБ / ЕМБГ', 'Основа (без ДДВ)', 'ДДВ', 'Вкупно'], null, 'A1');
            foreach (array_values($rows) as $n => $row) {
                $sheet->fromArray([$n + 1, Carbon::parse($row['date'])->format('d.m.Y'), $row['document'], $row['partner'], preg_replace('/\D/', '', (string) $row['tax_number']), $row['base'], $row['tax'], $row['total']], null, 'A' . ($n + 2));
            }
            foreach (range('A', 'H') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        }

        $path = storage_path('app/temp/evidencija_' . uniqid() . '.xls');
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        (new Xls($book))->save($path);

        return response()->download($path, 'Evidencija-fakturi-' . $v['from'] . '_' . $v['to'] . '.xls')->deleteFileAfterSend();
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'manual' => ['nullable', 'array'],
            'manual.27' => ['nullable', 'numeric'],
            'manual.28' => ['nullable', 'numeric'],
            'manual.30' => ['nullable', 'numeric'],
            'manual.32' => ['nullable', 'numeric'],
            'manual.reason_30' => ['nullable', 'string', 'max:1000'],
        ]);
        $v['manual'] = $v['manual'] ?? [];

        return $v;
    }
}
