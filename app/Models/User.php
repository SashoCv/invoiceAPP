<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** Должина на бесплатниот пробен период при регистрација. */
    public const TRIAL_DAYS = 14;

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public function agency(): HasOne
    {
        return $this->hasOne(Agency::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function proformaInvoices(): HasMany
    {
        return $this->hasMany(ProformaInvoice::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    public function clientContracts(): HasMany
    {
        return $this->hasMany(ClientContract::class);
    }

    public function expenseCategories(): HasMany
    {
        return $this->hasMany(ExpenseCategory::class);
    }

    public function recurringExpenses(): HasMany
    {
        return $this->hasMany(RecurringExpense::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function bundles(): HasMany
    {
        return $this->hasMany(Bundle::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function bankTransactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function goodsIssues(): HasMany
    {
        return $this->hasMany(GoodsIssue::class);
    }

    public function dailyFiscalReports(): HasMany
    {
        return $this->hasMany(DailyFiscalReport::class);
    }

    public function incomingInvoices(): HasMany
    {
        return $this->hasMany(IncomingInvoice::class);
    }

    public function shopifyConnection(): HasOne
    {
        return $this->hasOne(ShopifyConnection::class);
    }

    public function shopifyOrders(): HasMany
    {
        return $this->hasMany(ShopifyOrder::class);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'email',
        'phone',
        'avatar',
        'invoice_template',
        'proforma_template',
        'offer_template',
        'password',
        'role',
        'plan',
        'subscription_expires_at',
        'trial_ends_at',
    ];

    public function getAvatarUrlAttribute(): ?string
    {
        if ($this->avatar) {
            return asset('storage/' . $this->avatar);
        }
        return null;
    }

    public function getFullNameAttribute(): string
    {
        if ($this->first_name || $this->last_name) {
            return trim($this->first_name . ' ' . $this->last_name);
        }
        return $this->name;
    }

    public function getInitialsAttribute(): string
    {
        if ($this->first_name && $this->last_name) {
            return strtoupper(substr($this->first_name, 0, 1) . substr($this->last_name, 0, 1));
        }
        return strtoupper(substr($this->name, 0, 1));
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'subscription_expires_at' => 'datetime',
            'trial_ends_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Пакети: invoicing = „Фактурирање“, basic = „Бизнис“, accounting = „Сметководство“ */
    public const PLANS = ['invoicing', 'basic', 'accounting'];

    /** Месечна цена во EUR по пакет; годишно = 10 месеци (2 месеци гратис) */
    public const PLAN_PRICES = ['invoicing' => 14, 'basic' => 25, 'accounting' => 50];

    public const YEARLY_MONTHS = 10;

    /**
     * Пакет „Бизнис“ (магацин, Shopify, банкарски изводи, извештаи) — го има и „Сметководство“.
     * Не зависи од претплатата: истечена претплата само ги заклучува промените (middleware subscribed).
     */
    public function hasBusiness(): bool
    {
        return $this->isAdmin() || ($this->plan ?? 'basic') !== 'invoicing';
    }

    /** Пакет „Сметководство“ (admins always have it) */
    public function hasAccounting(): bool
    {
        return $this->isAdmin() || ($this->plan === 'accounting' && $this->hasActiveSubscription());
    }

    public function hasActiveSubscription(): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if ($this->subscription_expires_at && $this->subscription_expires_at->isFuture()) {
            return true;
        }

        if ($this->trial_ends_at && $this->trial_ends_at->isFuture()) {
            return true;
        }

        return false;
    }

    public function subscriptionStatus(): string
    {
        if ($this->isAdmin()) {
            return 'admin';
        }

        if ($this->subscription_expires_at && $this->subscription_expires_at->isFuture()) {
            return 'active';
        }

        if ($this->trial_ends_at && $this->trial_ends_at->isFuture()) {
            return 'trial';
        }

        return 'expired';
    }

    public function daysRemaining(): ?int
    {
        if ($this->isAdmin()) {
            return null;
        }

        if ($this->subscription_expires_at && $this->subscription_expires_at->isFuture()) {
            return (int) now()->diffInDays($this->subscription_expires_at);
        }

        if ($this->trial_ends_at && $this->trial_ends_at->isFuture()) {
            return (int) now()->diffInDays($this->trial_ends_at);
        }

        return 0;
    }
}
