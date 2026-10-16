<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\EfakturaSetting;
use App\Services\EFaktura\EFakturaDocument;
use App\Services\EFaktura\JwsSigner;
use App\Services\EFaktura\UjpClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Поставки → е-Фактура: околина (тест / продукција), EUJP-ID на потписникот (од еУЈП) и
 * квалификуваниот сертификат за потпишување (.p12 / .pfx) — од него се чита серискиот број.
 */
class EfakturaSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $s = EfakturaSetting::firstOrNew(['user_id' => $request->user()->id]);

        return Inertia::render('Settings/Efaktura', [
            'settings' => $s->only(['environment', 'eujp_id', 'certificate_serial', 'certificate_subject', 'certificate_valid_to', 'auto_send', 'last_sync_at']) + ['has_certificate' => (bool) $s->certificate_path],
            'edb' => EFakturaDocument::tin($request->user()->agency?->tax_number),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'environment' => ['required', 'in:test,production'],
            'eujp_id' => ['nullable', 'string', 'max:50'],
            'auto_send' => ['boolean'],
            'certificate' => ['nullable', 'file', 'max:100'],
            'certificate_password' => ['nullable', 'string', 'max:200'],
        ]);
        $user = $request->user();
        $s = EfakturaSetting::firstOrNew(['user_id' => $user->id]);
        $s->fill(['environment' => $v['environment'], 'eujp_id' => $v['eujp_id'] ?? null, 'auto_send' => (bool) ($v['auto_send'] ?? false)]);

        if ($request->hasFile('certificate')) {
            $content = file_get_contents($request->file('certificate')->getRealPath());
            try {
                $info = JwsSigner::inspect($content, (string) ($v['certificate_password'] ?? ''));
            } catch (\Throwable $e) {
                return back()->with('error', $e->getMessage());
            }
            $edb = EFakturaDocument::tin($user->agency?->tax_number);
            if ($info['tax_number'] && $edb && !str_contains($info['tax_number'], $edb) && !str_contains($edb, $info['tax_number'])) {
                return back()->with('error', __('efaktura.cert_other_company', ['edb' => $info['tax_number']]));
            }
            if ($s->certificate_path) {
                Storage::disk('local')->delete($s->certificate_path);
            }
            $path = "efaktura/{$user->id}/" . bin2hex(random_bytes(8)) . '.p12';
            Storage::disk('local')->put($path, $content);
            $s->fill([
                'certificate_path' => $path,
                'certificate_password' => (string) ($v['certificate_password'] ?? ''),
                'certificate_serial' => $info['serial'],
                'certificate_subject' => $info['subject'],
                'certificate_valid_to' => $info['valid_to'],
            ]);
        }
        $s->save();

        return back()->with('success', __('efaktura.settings_saved'));
    }

    /** Тест на врската: серверско време и податоците на фирмата во регистарот на УЈП */
    public function test(Request $request): RedirectResponse
    {
        try {
            $client = UjpClient::for($request->user());
            $time = $client->timestamp();
            $edb = EFakturaDocument::tin($request->user()->agency?->tax_number);
            $company = $client->company($edb);
        } catch (\Throwable $e) {
            return back()->with('error', __('efaktura.test_failed', ['error' => $e->getMessage()]));
        }
        if (!$company) {
            return back()->with('error', __('efaktura.test_no_company', ['edb' => $edb]) . ($client->lastError ? ' (' . $client->lastError . ')' : ''));
        }

        return back()->with('success', __('efaktura.test_ok', [
            'time' => $time,
            'name' => $company['name'],
            'address' => trim(implode(' ', array_filter($company['address']))),
        ]));
    }
}
