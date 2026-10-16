<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Пристап за сметководител: фирмата (сметката) дава пристап на друг корисник по е-пошта,
 * со улога сметководител (сè) или само читање. Сметководителот се префрла меѓу фирмите
 * од менито; секоја промена во ревизорската трага е запишана под неговото име.
 */
class AccessController extends Controller
{
    public function index(Request $request): Response
    {
        $owner = $this->realUser($request);

        return Inertia::render('Settings/Access', [
            'granted' => DB::table('account_access')->join('users', 'users.id', '=', 'account_access.accountant_id')
                ->where('owner_id', $request->user()->id)->get(['account_access.id', 'users.name', 'users.email', 'account_access.role', 'account_access.created_at']),
            'accessCompanies' => $this->companies($owner->id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['email' => ['required', 'email'], 'role' => ['required', 'in:accountant,readonly']]);
        $accountant = User::where('email', $v['email'])->first();
        if (!$accountant) {
            return back()->with('error', __('access.user_not_found'));
        }
        if ($accountant->id === $request->user()->id) {
            return back()->with('error', __('access.self'));
        }
        DB::table('account_access')->updateOrInsert(
            ['owner_id' => $request->user()->id, 'accountant_id' => $accountant->id],
            ['role' => $v['role'], 'updated_at' => now(), 'created_at' => now()],
        );

        return back()->with('success', __('access.granted', ['name' => $accountant->name]));
    }

    public function destroy(Request $request, int $access): RedirectResponse
    {
        DB::table('account_access')->where('id', $access)->where('owner_id', $request->user()->id)->delete();

        return back()->with('success', __('access.revoked'));
    }

    /** Префрли се на фирма за која имам пристап */
    public function switch(Request $request, int $owner): RedirectResponse
    {
        $real = $this->realUser($request);
        $row = DB::table('account_access')->where('owner_id', $owner)->where('accountant_id', $real->id)->first();
        abort_unless($row, 403);

        $request->session()->put('accountant_from', $real->id);
        $request->session()->put('accountant_role', $row->role);
        Auth::login(User::findOrFail($owner));

        return redirect('/dashboard');
    }

    /** Назад на мојата сметка */
    public function back(Request $request): RedirectResponse
    {
        $id = $request->session()->pull('accountant_from');
        $request->session()->forget('accountant_role');
        if ($id) {
            Auth::login(User::findOrFail($id));
        }

        return redirect('/dashboard');
    }

    /** Фирми достапни на корисникот (како сметководител) */
    public static function companies(int $userId): array
    {
        return DB::table('account_access')->join('users', 'users.id', '=', 'account_access.owner_id')
            ->leftJoin('agencies', 'agencies.user_id', '=', 'users.id')
            ->where('accountant_id', $userId)
            ->get(['users.id', DB::raw('COALESCE(agencies.name, users.name) as name'), 'account_access.role'])
            ->map(fn ($r) => (array) $r)->all();
    }

    private function realUser(Request $request): User
    {
        $id = $request->session()->get('accountant_from');

        return $id ? User::findOrFail($id) : $request->user();
    }
}
