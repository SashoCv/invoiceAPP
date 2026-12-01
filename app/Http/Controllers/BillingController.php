<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Billing/Index', [
            'subscriptionStatus' => $user->subscriptionStatus(),
            'isActive' => $user->hasActiveSubscription(),
            'expiresAt' => $user->subscription_expires_at?->toISOString(),
            'trialEndsAt' => $user->trial_ends_at?->toISOString(),
            'daysRemaining' => $user->daysRemaining(),
            'currentPlan' => $user->plan ?? 'basic',
            'plans' => collect(User::PLANS)->map(fn (string $plan) => [
                'key' => $plan,
                'monthly' => User::PLAN_PRICES[$plan],
                'yearly' => User::PLAN_PRICES[$plan] * User::YEARLY_MONTHS,
                'features' => __("subscription.plan_{$plan}_features"),
            ])->all(),
        ]);
    }
}
