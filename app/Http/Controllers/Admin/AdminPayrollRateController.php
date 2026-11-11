<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PayrollRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Стапки за плата по година (придонеси, ПДД, лично ослободување, мин./макс. основица, минимална плата).
 * Ги внесува админот откако ќе ги потврди од Законот / УЈП / ФПИОМ — програмата не ги погодува.
 */
class AdminPayrollRateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/PayrollRates', [
            'rates' => PayrollRate::orderByDesc('year')->get(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'year' => ['required', 'integer', 'min:2019', 'max:2100'],
            'pio' => ['required', 'numeric', 'min:0', 'max:50'],
            'health' => ['required', 'numeric', 'min:0', 'max:50'],
            'employment' => ['required', 'numeric', 'min:0', 'max:20'],
            'additional' => ['required', 'numeric', 'min:0', 'max:20'],
            'pit' => ['required', 'numeric', 'min:0', 'max:50'],
            'personal_allowance' => ['required', 'numeric', 'min:0'],
            'min_base' => ['nullable', 'numeric', 'min:0'],
            'max_base' => ['nullable', 'numeric', 'min:0'],
            'min_net_wage' => ['nullable', 'numeric', 'min:0'],
        ]);
        PayrollRate::updateOrCreate(['year' => $v['year']], $v);

        return back()->with('success', __('admin.payroll_rates_saved', ['year' => $v['year']]));
    }
}
