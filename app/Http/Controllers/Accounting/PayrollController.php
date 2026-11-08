<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\IncomeType;
use App\Models\PddCalculation;
use App\Models\ServiceContract;
use App\Services\Payroll\PersonalIncomeTax;
use App\Services\Payroll\RecapParser;
use App\Services\PdfService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Плати и исплати → Договори на дело и е-ПДД пресметки, поврзано од крај до крај:
 * лице → договор (PDF) → пресметка за е-ПДД → Рекапитулација од УЈП (број, фолио)
 * → еден збирен налог со фолио бројот → платено (рачно или од изводот).
 */
class PayrollController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Accounting/Payroll/Index', [
            'tab' => in_array($request->get('tab'), ['contracts', 'calculations', 'employees'], true) ? $request->get('tab') : 'contracts',
            'contracts' => ServiceContract::where('user_id', $user->id)->with(['person:id,name,company,embg', 'calculation:id,number,status'])
                ->orderByDesc('date')->orderByDesc('id')->get(),
            'calculations' => PddCalculation::where('user_id', $user->id)->withCount('contracts')->orderByDesc('payment_date')->orderByDesc('id')->get(),
            'people' => $user->clients()->where('kind', 'individual')->orderBy('name')->get(['id', 'name', 'embg', 'address', 'city', 'bank_account', 'bank_name']),
            'incomeTypes' => IncomeType::orderBy('code')->get(['code', 'group_code', 'group_name', 'name', 'tax_rate', 'normalized_costs']),
            'nextNumber' => $this->nextNumber($user->id, 'contract', now()->year),
            'employees' => \App\Models\Employee::where('user_id', $user->id)->orderBy('name')->get(),
            'runs' => \App\Models\PayrollRun::where('user_id', $user->id)->withCount('items')->orderByDesc('period')->get(),
            'rates' => \App\Models\PayrollRate::forYear(now()->year),
            'costCenters' => \App\Models\CostCenter::where('user_id', $user->id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    // --- Вработени и плати (МПИН)

    public function storeEmployee(Request $request): RedirectResponse
    {
        \App\Models\Employee::create($this->validateEmployee($request) + ['user_id' => $request->user()->id]);

        return back()->with('success', __('payroll.employee_saved'));
    }

    public function updateEmployee(Request $request, \App\Models\Employee $employee): RedirectResponse
    {
        $this->own($request, $employee);
        $employee->update($this->validateEmployee($request));

        return back()->with('success', __('payroll.employee_saved'));
    }

    /** Нова пресметка на плата за месец за сите активни вработени */
    public function storeRun(Request $request): RedirectResponse
    {
        $user = $request->user();
        $v = $request->validate(['period' => ['required', 'date_format:Y-m'], 'payment_date' => ['required', 'date']]);
        if (\App\Models\PayrollRun::where('user_id', $user->id)->where('period', $v['period'])->exists()) {
            return back()->with('error', __('payroll.run_exists', ['period' => $v['period']]));
        }
        $start = Carbon::createFromFormat('Y-m', $v['period'])->startOfMonth();
        $rates = \App\Models\PayrollRate::forYear($start->year);
        $employees = \App\Models\Employee::where('user_id', $user->id)->where('start_date', '<=', $start->copy()->endOfMonth())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $start))->get();
        if ($employees->isEmpty()) {
            return back()->with('error', __('payroll.no_employees'));
        }

        $run = DB::transaction(function () use ($user, $v, $employees, $rates) {
            $run = \App\Models\PayrollRun::create(['user_id' => $user->id, 'period' => $v['period'], 'payment_date' => $v['payment_date']]);
            foreach ($employees as $e) {
                $c = $e->salary_basis === 'gross'
                    ? \App\Services\Payroll\SalaryCalculator::fromGross($rates, $e->salary, $e->personal_allowance)
                    : \App\Services\Payroll\SalaryCalculator::fromNet($rates, $e->salary, $e->personal_allowance);
                $run->items()->create(['employee_id' => $e->id, 'hours' => round($e->hours_per_week * 52 / 12, 1)] + collect($c)->except('contributions')->all());
            }
            $this->refreshRun($run);

            return $run;
        });

        return redirect("/accounting/payroll/runs/{$run->id}")->with('success', __('payroll.run_created'));
    }

    public function showRun(Request $request, \App\Models\PayrollRun $run): Response
    {
        $this->own($request, $run);

        return Inertia::render('Accounting/Payroll/Run', [
            'run' => $run->load('items.employee'),
            'rates' => \App\Models\PayrollRate::forYear((int) substr($run->period, 0, 4)),
        ]);
    }

    /** Измена на бруто износ на ставка (прекувремена работа, боледување, бонус…) */
    public function updateRunItem(Request $request, \App\Models\PayrollRun $run, \App\Models\PayrollItem $item): RedirectResponse
    {
        $this->own($request, $run);
        abort_unless($item->payroll_run_id === $run->id && $run->status === 'draft', 422);
        $v = $request->validate(['gross' => ['required', 'numeric', 'min:0']]);
        $rates = \App\Models\PayrollRate::forYear((int) substr($run->period, 0, 4));
        $item->update(collect(\App\Services\Payroll\SalaryCalculator::fromGross($rates, (float) $v['gross'], $item->employee->personal_allowance))->except('contributions')->all());
        $this->refreshRun($run);

        return back();
    }

    public function updateRun(Request $request, \App\Models\PayrollRun $run): RedirectResponse
    {
        $this->own($request, $run);
        $run->update($request->validate(['status' => ['required', 'in:draft,submitted,paid']]));

        return back()->with('success', __('payroll.run_saved'));
    }

    public function destroyRun(Request $request, \App\Models\PayrollRun $run): RedirectResponse
    {
        $this->own($request, $run);
        abort_if($run->status === 'paid', 422);
        $run->delete();

        return redirect('/accounting/payroll?tab=employees')->with('success', __('payroll.run_deleted'));
    }

    /** Податоци за МПИН (по вработен) за внес / проверка во е-ПДД */
    public function runCsv(Request $request, \App\Models\PayrollRun $run)
    {
        $this->own($request, $run);
        $run->load('items.employee');

        return response()->streamDownload(function () use ($run) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ЕМБГ', 'Име и презиме', 'Часови', 'Бруто', 'ПИО', 'Здравство', 'Вработување', 'Дополнително', 'Лично ослободување', 'Даночна основа', 'ПДД', 'Нето', 'Сметка']);
            foreach ($run->items as $i) {
                fputcsv($out, [$i->employee->embg, $i->employee->name, $i->hours, $i->gross, $i->pio, $i->health, $i->employment, $i->additional, $i->allowance, $i->tax_base, $i->pit, $i->net, $i->employee->bank_account]);
            }
            fclose($out);
        }, "MPIN-{$run->period}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Платни листи (PDF) */
    public function payslips(Request $request, \App\Models\PayrollRun $run, PdfService $pdf): BinaryFileResponse
    {
        $this->own($request, $run);
        $file = $pdf->generateViewPdf('pdf.payslips', ['run' => $run->load('items.employee'), 'agency' => $request->user()->agency], 'payslips');

        return response()->file($file, ['Content-Type' => 'application/pdf']);
    }

    private function refreshRun(\App\Models\PayrollRun $run): void
    {
        $items = $run->items()->get();
        $run->update([
            'gross' => $items->sum('gross'),
            'contributions' => $items->sum(fn ($i) => $i->pio + $i->health + $i->employment + $i->additional),
            'pit' => $items->sum('pit'),
            'net' => $items->sum('net'),
        ]);
    }

    private function validateEmployee(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'embg' => ['required', 'digits:13'],
            'position' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'hours_per_week' => ['required', 'numeric', 'min:1', 'max:60'],
            'salary_basis' => ['required', 'in:net,gross'],
            'salary' => ['required', 'numeric', 'min:1'],
            'bank_account' => ['nullable', 'string', 'max:50'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'personal_allowance' => ['boolean'],
            'cost_center_id' => ['nullable', \Illuminate\Validation\Rule::exists('cost_centers', 'id')->where('user_id', $request->user()->id)],
        ]);
    }

    public function storeContract(Request $request): RedirectResponse
    {
        $data = $this->validateContract($request);
        ServiceContract::create($data + ['user_id' => $request->user()->id]);

        return back()->with('success', __('payroll.contract_saved'));
    }

    /**
     * Нацрт-договори од исплатите во извод (предлог од ContractSuggestions): секој избран ред станува
     * договор на дело со нето износот од изводот; лицето се создава ако не постои.
     * ЕМБГ, описот и видот приход корисникот ги проверува пред е-ПДД пресметката.
     */
    public function storeFromStatement(Request $request, \App\Models\BankStatement $statement): RedirectResponse
    {
        $user = $request->user();
        abort_unless($statement->user_id === $user->id, 404);
        $v = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.transaction_id' => ['required', 'integer'],
            'rows.*.income_type_code' => ['required', 'string', 'exists:income_types,code'],
        ]);

        $suggested = collect(app(\App\Services\Payroll\ContractSuggestions::class)->forStatement($user, $statement))
            ->flatMap(fn ($g) => collect($g['people'])->map(fn ($p) => $p + ['folio' => $g['folio']]))
            ->keyBy('transaction_id');

        $created = 0;
        DB::transaction(function () use ($v, $suggested, $user, $statement, &$created) {
            foreach ($v['rows'] as $row) {
                $p = $suggested->get((int) $row['transaction_id']);
                if (!$p) {
                    continue; // веќе поврзана ставка или не е исплата по е-ПДД
                }
                $type = IncomeType::validOn($row['income_type_code'], $p['date']);
                if (!$type) {
                    continue;
                }
                $clientId = $p['client_id'] ?? $user->clients()->create([
                    'name' => $p['name'],
                    'kind' => 'individual',
                    'partner_type' => 'supplier',
                    'bank_account' => $p['account'],
                    'country' => 'Северна Македонија',
                ])->id;

                ServiceContract::create([
                    'user_id' => $user->id,
                    'client_id' => $clientId,
                    'number' => $this->nextNumber($user->id, 'contract', (int) substr($p['date'], 0, 4)),
                    'date' => $p['date'],
                    'description' => __('payroll.from_statement_description', [
                        'number' => $statement->number ?? '', 'date' => Carbon::parse($p['date'])->format('d.m.Y'), 'folio' => $p['folio'],
                    ]),
                    'income_type_code' => $type->code,
                    'amount_basis' => 'net',
                ] + (!empty($p['tax_paid'])
                    ? PersonalIncomeTax::fromPaid($type, (float) $p['net'], (float) $p['tax_paid'])   // точно како е-ПДД
                    : PersonalIncomeTax::calculate($type, (float) $p['net'], 'net')));
                $created++;
            }
        });

        // Исплатата е веќе направена по е-ПДД од УЈП → пресметката и поврзувањето се прават сами
        $calcs = app(\App\Services\Payroll\StatementPdd::class)->run($user, $statement);
        if ($calcs > 0) {
            return redirect("/bank-statements/{$statement->id}")->with('success', __('payroll.from_statement_done', ['count' => $created]));
        }

        return redirect('/accounting/payroll?tab=contracts')->with('success', __('payroll.from_statement_created', ['count' => $created]));
    }

    public function updateContract(Request $request, ServiceContract $contract): RedirectResponse
    {
        $this->own($request, $contract);
        abort_if($contract->calculation && $contract->calculation->status !== 'draft', 422, __('payroll.locked_by_calculation'));
        $contract->update($this->validateContract($request, $contract));
        $contract->calculation?->refreshTotals();

        return back()->with('success', __('payroll.contract_saved'));
    }

    public function destroyContract(Request $request, ServiceContract $contract): RedirectResponse
    {
        $this->own($request, $contract);
        abort_if($contract->calculation && $contract->calculation->status !== 'draft', 422, __('payroll.locked_by_calculation'));
        $calc = $contract->calculation;
        $contract->delete();
        $calc?->refreshTotals();

        return back()->with('success', __('payroll.contract_deleted'));
    }

    public function contractPdf(Request $request, ServiceContract $contract, PdfService $pdf): BinaryFileResponse
    {
        $this->own($request, $contract);
        $contract->load('person');

        $file = $pdf->generateViewPdf('pdf.service-contract', [
            'contract' => $contract,
            'agency' => $request->user()->agency,
            'incomeType' => IncomeType::validOn($contract->income_type_code, $contract->date),
        ], 'contract');

        return response()->file($file, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="Dogovor-' . str_replace('/', '-', $contract->number) . '.pdf"']);
    }

    /** Нова е-ПДД пресметка од избраните договори што уште не се пресметани */
    public function storeCalculation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'contract_ids' => ['required', 'array', 'min:1'],
            'contract_ids.*' => ['integer'],
            'payment_date' => ['required', 'date'],
        ]);
        $user = $request->user();

        $calc = DB::transaction(function () use ($user, $validated) {
            $contracts = ServiceContract::where('user_id', $user->id)->whereNull('pdd_calculation_id')->whereIn('id', $validated['contract_ids'])->get();
            if ($contracts->isEmpty()) {
                throw ValidationException::withMessages(['contract_ids' => __('payroll.no_open_contracts')]);
            }
            $year = Carbon::parse($validated['payment_date'])->year;
            $calc = PddCalculation::create([
                'user_id' => $user->id,
                'number' => $this->nextNumber($user->id, 'calculation', $year),
                'payment_date' => $validated['payment_date'],
            ]);
            ServiceContract::whereIn('id', $contracts->pluck('id'))->update(['pdd_calculation_id' => $calc->id]);
            $calc->refreshTotals();

            return $calc;
        });

        return redirect("/accounting/payroll/calculations/{$calc->id}")->with('success', __('payroll.calculation_created'));
    }

    public function showCalculation(Request $request, PddCalculation $calculation): Response
    {
        $this->own($request, $calculation);
        $calculation->load(['contracts.person', 'bankTransaction']);

        return Inertia::render('Accounting/Payroll/Calculation', [
            'calculation' => $calculation,
            'mismatch' => $calculation->ujpMismatch(),
            'incomeTypes' => IncomeType::get(['code', 'group_code', 'group_name', 'name'])->keyBy('code'),
            'agency' => $request->user()->agency?->only(['name', 'tax_number']),
        ]);
    }

    /** Прикачи ја Рекапитулацијата од УЈП: број, датум, статус, износи и фолио број се читаат од PDF-от */
    public function uploadRecap(Request $request, PddCalculation $calculation, RecapParser $parser): RedirectResponse
    {
        $this->own($request, $calculation);
        $request->validate(['recap' => ['required', 'file', 'mimes:pdf', 'max:5120']]);

        $path = $request->file('recap')->store("pdd-recaps/{$request->user()->id}", 'local');
        try {
            $r = $parser->parse(Storage::disk('local')->path($path));
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            return back()->with('error', __('payroll.recap_unreadable'));
        }

        $agencyTax = preg_replace('/\D/', '', (string) $request->user()->agency?->tax_number);
        if ($r['tax_number'] && $agencyTax && !str_ends_with($agencyTax, $r['tax_number']) && !str_ends_with($r['tax_number'], $agencyTax)) {
            Storage::disk('local')->delete($path);
            return back()->with('error', __('payroll.recap_other_company', ['edb' => $r['tax_number']]));
        }

        if ($calculation->recap_path) {
            Storage::disk('local')->delete($calculation->recap_path);
        }
        $accepted = $r['status'] && mb_stripos($r['status'], 'прифат') !== false;
        $calculation->update([
            'recap_path' => $path,
            'ujp_number' => $r['number'],
            'ujp_date' => $r['date'],
            'ujp_status' => $r['status'],
            'folio_number' => $r['folio'],
            'ujp_gross' => $r['gross'],
            'ujp_tax' => $r['tax'],
            'ujp_net' => $r['net'],
            'status' => $calculation->status === 'paid' ? 'paid' : ($accepted ? 'accepted' : 'submitted'),
        ]);

        return back()->with($calculation->ujpMismatch() ? 'error' : 'success',
            $calculation->ujpMismatch() ? __('payroll.recap_mismatch') : __('payroll.recap_saved', ['number' => $r['number'] ?? '—']));
    }

    public function recap(Request $request, PddCalculation $calculation): BinaryFileResponse
    {
        $this->own($request, $calculation);
        abort_unless($calculation->recap_path && Storage::disk('local')->exists($calculation->recap_path), 404);

        return response()->file(Storage::disk('local')->path($calculation->recap_path), ['Content-Type' => 'application/pdf']);
    }

    public function updateCalculation(Request $request, PddCalculation $calculation): RedirectResponse
    {
        $this->own($request, $calculation);
        $validated = $request->validate([
            'status' => ['nullable', 'in:' . implode(',', PddCalculation::STATUSES)],
            'paid_at' => ['nullable', 'date'],
            'payment_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        if (($validated['status'] ?? null) === 'paid' && empty($validated['paid_at'])) {
            $validated['paid_at'] = now()->toDateString();
        }
        if (isset($validated['status']) && $validated['status'] !== 'paid') {
            $validated['paid_at'] = null;
        }
        $calculation->update(array_filter($validated, fn ($v) => $v !== null) + (array_key_exists('paid_at', $validated) ? ['paid_at' => $validated['paid_at']] : []));

        return back()->with('success', __('payroll.calculation_saved'));
    }

    public function destroyCalculation(Request $request, PddCalculation $calculation): RedirectResponse
    {
        $this->own($request, $calculation);
        abort_if(in_array($calculation->status, ['accepted', 'paid'], true), 422, __('payroll.calculation_locked'));
        DB::transaction(function () use ($calculation) {
            $calculation->contracts()->update(['pdd_calculation_id' => null]);
            if ($calculation->recap_path) {
                Storage::disk('local')->delete($calculation->recap_path);
            }
            $calculation->delete();
        });

        return redirect('/accounting/payroll?tab=calculations')->with('success', __('payroll.calculation_deleted'));
    }

    /** Листа за внес во е-ПДД (CSV) — по примач: ЕМБГ, вид приход, бруто, данок, нето */
    public function calculationCsv(Request $request, PddCalculation $calculation)
    {
        $this->own($request, $calculation);
        $calculation->load('contracts.person');

        return response()->streamDownload(function () use ($calculation) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ЕМБГ', 'Име и презиме', 'Вид приход', 'Бруто', 'Нормирани трошоци', 'Даночна основа', 'Данок', 'Нето', 'Сметка', 'Договор']);
            foreach ($calculation->contracts as $c) {
                fputcsv($out, [$c->person?->embg, $c->person?->name, $c->income_type_code, $c->gross, $c->normalized_costs, $c->tax_base, $c->tax, $c->net, $c->person?->bank_account, $c->number]);
            }
            fclose($out);
        }, 'ePDD-' . str_replace('/', '-', $calculation->number) . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validateContract(Request $request, ?ServiceContract $contract = null): array
    {
        $v = $request->validate([
            'client_id' => ['required', 'integer'],
            'number' => ['required', 'string', 'max:30'],
            'date' => ['required', 'date'],
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date', 'after_or_equal:period_from'],
            'description' => ['required', 'string', 'max:5000'],
            'income_type_code' => ['required', 'string', 'exists:income_types,code'],
            'amount_basis' => ['required', 'in:net,gross'],
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        $person = $request->user()->clients()->whereKey($v['client_id'])->first();
        if (!$person) {
            throw ValidationException::withMessages(['client_id' => __('payroll.person_required')]);
        }
        if (!$person->embg) {
            throw ValidationException::withMessages(['client_id' => __('payroll.person_embg_required')]);
        }
        $type = IncomeType::validOn($v['income_type_code'], $v['date']);
        if (!$type) {
            throw ValidationException::withMessages(['income_type_code' => __('payroll.income_type_invalid')]);
        }

        return [
            'client_id' => $person->id,
            'number' => $v['number'],
            'date' => $v['date'],
            'period_from' => $v['period_from'] ?? null,
            'period_to' => $v['period_to'] ?? null,
            'description' => $v['description'],
            'income_type_code' => $type->code,
            'amount_basis' => $v['amount_basis'],
        ] + PersonalIncomeTax::calculate($type, (float) $v['amount'], $v['amount_basis']);
    }

    private function nextNumber(int $userId, string $kind, int $year): string
    {
        [$model, $field, $prefix] = $kind === 'contract'
            ? [ServiceContract::class, 'date', 'ДД']
            : [PddCalculation::class, 'payment_date', 'ПДД'];
        $count = $model::where('user_id', $userId)->whereYear($field, $year)->count();

        return "{$prefix}-" . ($count + 1) . "/{$year}";
    }

    private function own(Request $request, $model): void
    {
        abort_unless($model->user_id === $request->user()->id, 403);
    }
}
