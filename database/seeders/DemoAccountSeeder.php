<?php

namespace Database\Seeders;

use App\Models\Agency;
use App\Models\Article;
use App\Models\BankAccount;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\ProformaInvoice;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A test account with a fictional company, articles in stock, and invoices, proformas, offers
 * and expenses for 2026.
 *
 *   php artisan db:seed --class=DemoAccountSeeder
 *
 * - No account with this email: it is created.
 * - An existing account without any data: it is filled, and its password is replaced only if confirmed.
 * - An existing account that already has data: nothing is changed.
 *
 * The password is random and shown once on the console; it is not kept in the code.
 * Documents dated after the day the seeder runs are skipped, and statuses follow from that day.
 */
class DemoAccountSeeder extends Seeder
{
    private const EMAIL = 'pslahov@gmail.com';

    private const NAME = 'Pavel';

    private const SUBSCRIPTION_MONTHS = 3;

    /** Relations that must all be empty (archived rows included) before an existing account is filled */
    private const OWNED = [
        'agency', 'bankAccounts', 'clients', 'articles', 'bundles', 'invoices', 'proformaInvoices', 'offers',
        'clientContracts', 'goodsReceipts', 'goodsIssues', 'stockMovements', 'expenses', 'expenseCategories',
        'recurringExpenses', 'incomingInvoices', 'bankTransactions', 'dailyFiscalReports', 'shopifyConnection', 'shopifyOrders',
    ];

    /** code => [name, type, unit, cost without VAT, price without VAT, low stock threshold] */
    private const ARTICLES = [
        'HAR-A4' => ['Хартија А4 80 g, пакет 500 листа', 'product', 'pak', 160, 211.86, 40],
        'REG-80' => ['Регистратор А4, широк', 'product', 'kom', 62, 101.69, 30],
        'TON-01' => ['Тонер за ласерски печатач, црн', 'product', 'kom', 1150, 1694.92, 8],
        'TAS-01' => ['Безжична тастатура', 'product', 'kom', 780, 1101.69, 6],
        'GLU-01' => ['Безжичен глушец', 'product', 'kom', 390, 593.22, 8],
        'MON-24' => ['Монитор 24" Full HD IPS', 'product', 'kom', 5900, 7618.64, 4],
        'USB-C1' => ['USB-C приклучна станица 8 во 1', 'product', 'kom', 1900, 2965.25, 5],
        'STO-01' => ['Канцелариски стол, ергономски', 'product', 'kom', 4600, 6771.19, 4],
        'BIR-14' => ['Работно биро 140 x 70 cm', 'product', 'kom', 5200, 7618.64, 3],
        'LAM-01' => ['LED ламба за биро', 'product', 'kom', 690, 1101.69, 5],
        'USL-MO' => ['Монтажа и поставување на мебел', 'service', 'kom', 0, 1271.19, 0],
        'USL-IT' => ['ИТ одржување', 'service', 'час', 0, 1016.95, 0],
    ];

    /** key => [company, contact, city, postal code, address, discount %, additional discount %] */
    private const CLIENTS = [
        'sonce' => ['Сонце Инженеринг ДООЕЛ', 'Марија Тестова', 'Скопје', '1000', 'ул. Пример 12', 0, 0],
        'ezero' => ['Езеро Турс ДОО', 'Никола Пробен', 'Охрид', '6000', 'ул. Пример 8', 5, 0],
        'pelister' => ['Пелистер Проект ДООЕЛ', 'Ана Тестова', 'Битола', '7000', 'ул. Пример 45', 0, 0],
        'bregal' => ['Брегал Логистика ДОО', 'Игор Пробен', 'Штип', '2000', 'ул. Пример 3', 10, 2],
        'polog' => ['Полог Градба ДООЕЛ', 'Елена Тестова', 'Тетово', '1200', 'ул. Пример 27', 0, 0],
        'kozuv' => ['Кожув Студио ДООЕЛ', 'Стефан Пробен', 'Гевгелија', '1480', 'ул. Пример 5', 0, 0],
        'mariovo' => ['Мариово Консалтинг ДОО', 'Сара Тестова', 'Прилеп', '7500', 'ул. Пример 61', 5, 0],
    ];

    /** [date, [code => quantity], purchase: [supplier, its invoice number, paid after N days or null, dependent costs]] */
    private const RECEIPTS = [
        ['2026-01-05', ['HAR-A4' => 120, 'REG-80' => 100, 'TON-01' => 20, 'TAS-01' => 15, 'GLU-01' => 20, 'MON-24' => 10, 'USB-C1' => 10, 'STO-01' => 12, 'BIR-14' => 8, 'LAM-01' => 15], null],
        ['2026-03-11', ['HAR-A4' => 100, 'TON-01' => 10, 'MON-24' => 9, 'STO-01' => 6, 'BIR-14' => 3], ['Демо Дистрибуција ДОО', '118/26', 20, 2400]],
        ['2026-05-20', ['HAR-A4' => 100, 'REG-80' => 120, 'TAS-01' => 12, 'GLU-01' => 15, 'USB-C1' => 6, 'LAM-01' => 10], ['Пробен Увоз ДООЕЛ', '264/26', 14, 1800]],
        ['2026-08-26', ['HAR-A4' => 150, 'TON-01' => 12, 'MON-24' => 10, 'STO-01' => 8, 'BIR-14' => 6, 'TAS-01' => 8], ['Демо Дистрибуција ДОО', '431/26', 25, 3600]],
        ['2026-10-28', ['HAR-A4' => 60, 'REG-80' => 80, 'GLU-01' => 12, 'USB-C1' => 6], ['Пробен Увоз ДООЕЛ', '560/26', null, 1500]],
    ];

    /**
     * [date, client, outcome, [code => quantity], proforma issued N days before]
     * Outcome: days until it was paid, or 'open' (sent → overdue after the due date), 'draft', 'cancelled'.
     */
    private const INVOICES = [
        ['2026-01-14', 'sonce', 9, ['HAR-A4' => 30, 'REG-80' => 20, 'TON-01' => 2]],
        ['2026-01-22', 'pelister', 14, ['STO-01' => 4, 'BIR-14' => 4, 'USL-MO' => 4], 8],
        ['2026-02-03', 'ezero', 11, ['HAR-A4' => 20, 'TON-01' => 3]],
        ['2026-02-12', 'bregal', 18, ['MON-24' => 4, 'TAS-01' => 4, 'GLU-01' => 4], 6],
        ['2026-02-24', 'polog', 7, ['HAR-A4' => 25, 'REG-80' => 30]],
        ['2026-03-06', 'kozuv', 10, ['USB-C1' => 2, 'LAM-01' => 4]],
        ['2026-03-17', 'mariovo', 13, ['MON-24' => 3, 'USB-C1' => 3, 'USL-IT' => 4]],
        ['2026-03-26', 'sonce', 8, ['HAR-A4' => 40, 'TON-01' => 4]],
        ['2026-04-07', 'pelister', 21, ['STO-01' => 6, 'LAM-01' => 6, 'USL-MO' => 6], 10],
        ['2026-04-16', 'bregal', 'cancelled', ['MON-24' => 2, 'TAS-01' => 2]],
        ['2026-04-17', 'bregal', 12, ['MON-24' => 3, 'TAS-01' => 3]],
        ['2026-04-28', 'ezero', 9, ['HAR-A4' => 35, 'REG-80' => 15]],
        ['2026-05-08', 'polog', 15, ['BIR-14' => 3, 'STO-01' => 3, 'USL-MO' => 3], 9],
        ['2026-05-19', 'kozuv', 6, ['GLU-01' => 6, 'TAS-01' => 4]],
        ['2026-05-29', 'mariovo', 14, ['HAR-A4' => 30, 'TON-01' => 5]],
        ['2026-06-09', 'sonce', 10, ['MON-24' => 4, 'USB-C1' => 4, 'USL-IT' => 6], 7],
        ['2026-06-18', 'pelister', 12, ['HAR-A4' => 40, 'REG-80' => 35]],
        ['2026-06-30', 'ezero', 25, ['LAM-01' => 6, 'GLU-01' => 4]],
        ['2026-07-10', 'bregal', 16, ['TON-01' => 6, 'HAR-A4' => 30]],
        ['2026-07-23', 'polog', 11, ['MON-24' => 3, 'TAS-01' => 5]],
        ['2026-08-06', 'kozuv', 13, ['HAR-A4' => 25, 'USL-IT' => 3]],
        ['2026-08-28', 'mariovo', 9, ['STO-01' => 5, 'BIR-14' => 5, 'USL-MO' => 5], 12],
        ['2026-09-08', 'sonce', 12, ['HAR-A4' => 50, 'TON-01' => 4, 'REG-80' => 25]],
        ['2026-09-17', 'bregal', 'open', ['MON-24' => 4, 'USB-C1' => 3]],
        ['2026-09-29', 'pelister', 10, ['TAS-01' => 5, 'GLU-01' => 5]],
        ['2026-10-08', 'ezero', 14, ['HAR-A4' => 45, 'LAM-01' => 5]],
        ['2026-10-15', 'polog', 'open', ['STO-01' => 4, 'BIR-14' => 4, 'USL-MO' => 4], 7],
        ['2026-10-27', 'kozuv', 8, ['TON-01' => 3, 'REG-80' => 20]],
        ['2026-11-04', 'mariovo', 11, ['MON-24' => 3, 'TAS-01' => 3]],
        ['2026-11-12', 'sonce', 'open', ['HAR-A4' => 60, 'TON-01' => 5], 5],
        ['2026-11-18', 'pelister', 'open', ['USB-C1' => 3, 'GLU-01' => 4]],
        ['2026-11-24', 'ezero', 'draft', ['HAR-A4' => 20, 'USL-IT' => 2]],
    ];

    /** Proformas that did not become invoices: [date, client, status, [code => quantity]] */
    private const PROFORMAS = [
        ['2026-02-18', 'kozuv', 'sent', ['MON-24' => 6, 'USB-C1' => 6]],
        ['2026-05-13', 'sonce', 'sent', ['BIR-14' => 5, 'STO-01' => 5, 'USL-MO' => 5]],
        ['2026-08-19', 'polog', 'sent', ['LAM-01' => 10, 'HAR-A4' => 40]],
        ['2026-10-30', 'bregal', 'sent', ['TON-01' => 8, 'HAR-A4' => 60]],
        ['2026-11-13', 'mariovo', 'sent', ['MON-24' => 5, 'TAS-01' => 5, 'GLU-01' => 5]],
        ['2026-11-20', 'kozuv', 'sent', ['STO-01' => 3, 'LAM-01' => 3]],
        ['2026-11-23', 'pelister', 'draft', ['BIR-14' => 2, 'USL-MO' => 2]],
    ];

    /** [date, client, status, title, amount with VAT, what is included, valid for N days] */
    private const OFFERS = [
        ['2026-01-09', 'pelister', 'accepted', 'Опремување на канцеларија со 4 работни места', 74000, ['4 ергономски столови', '4 работни бироа 140 x 70 cm', 'Монтажа и поставување'], 30],
        ['2026-02-27', 'mariovo', 'accepted', 'ИТ опрема и едногодишно одржување', 62500, ['Монитори и приклучни станици', 'Поставување на работните места', 'ИТ одржување 4 часа месечно'], 30],
        ['2026-04-22', 'kozuv', 'rejected', 'Монитори за дизајнерско студио', 98900, ['10 монитори 24" Full HD IPS', 'Достава до Гевгелија'], 20],
        ['2026-06-04', 'ezero', 'sent', 'Канцелариски материјал за летна сезона', 31500, ['Хартија А4, 80 пакети', 'Регистратори, 50 парчиња', 'Достава еднаш месечно'], 30],
        ['2026-08-18', 'mariovo', 'accepted', 'Мебел за нова просторија', 83000, ['5 ергономски столови', '5 работни бироа', 'Монтажа'], 30],
        ['2026-10-21', 'bregal', 'rejected', 'Годишно снабдување со тонери', 120000, ['60 тонери за ласерски печатач', 'Испорака по потреба'], 30],
        ['2026-11-10', 'polog', 'sent', 'Опремување на сала за состаноци', 56800, ['6 ергономски столови', '2 монитори 24"', 'Монтажа'], 30],
        ['2026-11-19', 'sonce', 'sent', 'ИТ одржување за 2027 година', 72000, ['5 часа месечно', 'Одзив во рок од еден работен ден'], 45],
        ['2026-11-24', 'pelister', 'draft', 'LED осветлување за работни места', 15600, ['12 LED ламби за биро'], 30],
    ];

    /** name => colour (one of the colours offered in the app) */
    private const EXPENSE_CATEGORIES = [
        'Кирија и режии' => '#ef4444',
        'Услуги' => '#3b82f6',
        'Транспорт' => '#10b981',
        'Маркетинг' => '#8b5cf6',
        'Останато' => '#06b6d4',
        self::INCOMING_CATEGORY => '#f59e0b',
    ];

    /** Same name as in ExpenseController: an incoming invoice enters the expenses under it */
    private const INCOMING_CATEGORY = 'Влезни фактури';

    /** [name, category, amount, day of month] — every month from January */
    private const RECURRING_EXPENSES = [
        ['Кирија за канцеларија', 'Кирија и режии', 9000, 1],
        ['Сметководител', 'Услуги', 4500, 5],
        ['Интернет и телефон', 'Кирија и режии', 1490, 10],
        ['Софтвер и хостинг', 'Услуги', 1230, 15],
    ];

    /** [date, name, category, amount] */
    private const EXPENSES = [
        ['2026-01-19', 'Гориво', 'Транспорт', 2800],
        ['2026-02-09', 'Електрична енергија', 'Кирија и режии', 3150],
        ['2026-02-20', 'Огласи на социјални мрежи', 'Маркетинг', 4000],
        ['2026-03-23', 'Гориво', 'Транспорт', 3100],
        ['2026-04-13', 'Електрична енергија', 'Кирија и режии', 2740],
        ['2026-05-04', 'Сервис на возило', 'Транспорт', 5600],
        ['2026-06-15', 'Визит картички и каталози', 'Маркетинг', 3900],
        ['2026-07-06', 'Гориво', 'Транспорт', 2950],
        ['2026-08-11', 'Електрична енергија', 'Кирија и режии', 3480],
        ['2026-09-14', 'Огласи на социјални мрежи', 'Маркетинг', 5000],
        ['2026-10-12', 'Гориво', 'Транспорт', 3200],
        ['2026-10-23', 'Средства за хигиена', 'Останато', 1350],
        ['2026-11-09', 'Електрична енергија', 'Кирија и режии', 3290],
        ['2026-11-17', 'Гориво', 'Транспорт', 2900],
    ];

    private User $user;

    private Carbon $today;

    /** @var array<string, int> category ids by name */
    private array $categories = [];

    /** @var array<string, Article> */
    private array $articles = [];

    /** @var array<string, Client> */
    private array $clients = [];

    public function run(): void
    {
        $this->today = Carbon::today();
        $existing = User::where('email', self::EMAIL)->first();

        if ($existing && ($found = $this->dataOf($existing))) {
            $this->command->error(self::EMAIL . ' already has data (' . implode(', ', $found) . '). Nothing was changed.');

            return;
        }

        $setPassword = !$existing || $this->command->confirm(
            self::EMAIL . ' already exists (no data). Replace its password with a new random one?',
            true
        );
        $password = Str::password(14, symbols: false);

        try {
            DB::transaction(function () use ($existing, $setPassword, $password) {
                $this->seedUser($existing, $setPassword ? $password : null);
                $this->seedCompany();
                $this->seedClients();
                $this->seedArticles();
                $this->seedExpenseCategories();
                $this->seedDocuments();
            });
        } finally {
            Carbon::setTestNow();
        }

        $this->command->info(($existing ? 'Account filled: ' : 'Account created: ') . self::EMAIL);
        $this->command->info('Password: ' . ($setPassword ? $password : '(unchanged)'));
        $this->command->info('Subscription until: ' . $this->user->subscription_expires_at->format('d.m.Y'));
        $this->command->info(sprintf(
            '%d articles, %d clients, %d receipts, %d invoices, %d proformas, %d offers, %d expenses',
            $this->user->articles()->count(),
            $this->user->clients()->count(),
            $this->user->goodsReceipts()->count(),
            $this->user->invoices()->count(),
            $this->user->proformaInvoices()->count(),
            $this->user->offers()->count(),
            $this->user->expenses()->count(),
        ));
    }

    /** Names of the relations of an account that hold any data. */
    private function dataOf(User $user): array
    {
        return array_values(array_filter(
            self::OWNED,
            fn (string $relation) => $user->{$relation}()->withoutGlobalScopes()->exists()
        ));
    }

    private function seedUser(?User $existing, ?string $password): void
    {
        $this->user = $existing ?? new User(['name' => self::NAME, 'first_name' => self::NAME, 'email' => self::EMAIL]);

        if ($password !== null) {
            $this->user->password = $password; // hashed by the model cast
        }

        $until = now()->addMonths(self::SUBSCRIPTION_MONTHS);
        if (!$this->user->subscription_expires_at || $this->user->subscription_expires_at->lt($until)) {
            $this->user->subscription_expires_at = $until;
        }

        $this->user->save();
    }

    private function seedCompany(): void
    {
        Agency::create([
            'user_id' => $this->user->id,
            'name' => 'Демо Офис ДООЕЛ Скопје',
            'address' => 'ул. Пример 1',
            'city' => 'Скопје',
            'postal_code' => '1000',
            'country' => 'Македонија',
            'phone' => '02 000 0000',
            'email' => 'kontakt@demo-ofis.example',
            'tax_number' => '4080026999000',
            'registration_number' => '7999000',
            'authorized_person' => self::NAME,
            'display_currency' => 'MKD',
        ]);

        BankAccount::create([
            'user_id' => $this->user->id,
            'bank_name' => 'Демо Банка',
            'account_number' => '000-0000000000-00',
            'currency' => 'MKD',
            'type' => 'denar',
            'is_default' => true,
        ]);
    }

    private function seedClients(): void
    {
        Carbon::setTestNow('2026-01-05 08:30:00');
        $n = 0;

        foreach (self::CLIENTS as $key => [$company, $contact, $city, $postalCode, $address, $discount, $additional]) {
            $n++;
            $this->clients[$key] = Client::create([
                'user_id' => $this->user->id,
                'name' => $contact,
                'company' => $company,
                'email' => "kontakt@{$key}.example", // reserved domain: a test e-mail never reaches a real company
                'phone' => '070 000 00' . $n,
                'address' => $address,
                'city' => $city,
                'postal_code' => $postalCode,
                'country' => 'Македонија',
                'tax_number' => '408002699910' . $n,
                'registration_number' => '799910' . $n,
                'discount' => $discount,
                'additional_discount' => $additional,
            ]);
        }
    }

    private function seedArticles(): void
    {
        Carbon::setTestNow('2026-01-05 08:45:00');

        foreach (self::ARTICLES as $code => [$name, $type, $unit, , $price, $threshold]) {
            $this->articles[$code] = Article::create([
                'user_id' => $this->user->id,
                'name' => $name,
                'type' => $type,
                'code' => $code,
                'unit' => $unit,
                'price' => $price,
                'tax_rate' => 18,
                'is_active' => true,
                'track_inventory' => $type === 'product',
                'stock_quantity' => 0,
                'low_stock_threshold' => $threshold,
            ]);
        }
    }

    /** Everything in date order, so that stock, numbers and created_at follow the calendar. */
    private function seedDocuments(): void
    {
        $steps = [];

        foreach (self::RECEIPTS as [$date, $lines, $purchase]) {
            $steps[] = [$date . ' 08:55:00', fn () => $this->createReceipt($lines, $purchase)];
        }

        foreach (self::OFFERS as [$date, $client, $status, $title, $total, $included, $days]) {
            $steps[] = [$date . ' 09:30:00', fn () => $this->createOffer($client, $status, $title, $total, $included, $days)];
        }

        foreach (self::EXPENSES as [$date, $name, $category, $amount]) {
            $steps[] = [$date . ' 14:10:00', fn () => $this->createExpense($name, $category, $amount)];
        }

        foreach (self::PROFORMAS as [$date, $client, $status, $lines]) {
            $steps[] = [$date . ' 10:20:00', fn () => $this->createProforma($client, $status, $lines)];
        }

        foreach (self::INVOICES as $row) {
            [$date, $client, $outcome, $lines] = $row;
            $proforma = null;

            if (isset($row[4])) {
                $proformaDate = Carbon::parse($date)->subDays($row[4])->toDateString();
                $steps[] = [$proformaDate . ' 10:20:00', function () use (&$proforma, $client, $lines) {
                    $proforma = $this->createProforma($client, 'sent', $lines);
                }];
            }

            $steps[] = [$date . ' 11:40:00', function () use (&$proforma, $client, $outcome, $lines) {
                $this->createInvoice($client, $outcome, $lines, $proforma);
            }];
            unset($proforma); // the closures of every row share their own variable
        }

        usort($steps, fn ($a, $b) => $a[0] <=> $b[0]);

        foreach ($steps as [$at, $create]) {
            if (Carbon::parse(substr($at, 0, 10))->gt($this->today)) {
                break;
            }
            Carbon::setTestNow($at);
            $create();
        }

        $this->seedRecurringExpenses();
    }

    private function seedExpenseCategories(): void
    {
        $order = 0;
        foreach (self::EXPENSE_CATEGORIES as $name => $color) {
            $this->categories[$name] = $this->user->expenseCategories()
                ->create(['name' => $name, 'color' => $color, 'sort_order' => $order++])->id;
        }
    }

    /** One expense per month up to the current one, the same as expenses:generate-recurring writes them. */
    private function seedRecurringExpenses(): void
    {
        foreach (self::RECURRING_EXPENSES as [$name, $category, $amount, $day]) {
            Carbon::setTestNow('2026-01-01 09:00:00');
            $recurring = $this->user->recurringExpenses()->create([
                'category_id' => $this->categories[$category],
                'name' => $name,
                'amount' => $amount,
                'day_of_month' => $day,
                'start_date' => '2026-01-01',
                'is_active' => true,
            ]);

            for ($month = 1; $month <= 12; $month++) {
                $start = Carbon::create(2026, $month, 1);
                if ($start->gt($this->today)) {
                    break;
                }
                Carbon::setTestNow($start->copy()->setTime(9, 0));
                $this->createExpense($name, $category, $amount, [
                    'recurring_expense_id' => $recurring->id,
                    'date' => $start->copy()->day($day)->toDateString(),
                ]);
            }
        }
    }

    private function createExpense(string $name, string $category, float $amount, array $extra = []): void
    {
        $this->user->expenses()->create($extra + [
            'category_id' => $this->categories[$category],
            'name' => $name,
            'amount' => $amount,
            'date' => now()->toDateString(),
        ]);
    }

    /** Opening stock, or a purchase together with the supplier's invoice and the transport it cost. */
    private function createReceipt(array $lines, ?array $purchase): void
    {
        [$supplier, $number, $paidAfter, $dependentCosts] = $purchase ?? [null, null, null, 0];
        $note = $purchase ? "{$supplier}, фактура {$number}" : 'Почетна состојба 2026';

        $receipt = GoodsReceipt::create([
            'user_id' => $this->user->id,
            'receipt_number' => GoodsReceipt::generateReceiptNumber($this->user->id),
            'type' => $purchase ? 'purchase' : 'opening',
            'date' => now()->toDateString(),
            'notes' => $note,
            'total_cost' => 0,
            'dependent_costs' => $dependentCosts,
        ]);

        $total = 0;
        foreach ($lines as $code => $quantity) {
            $article = $this->articles[$code];
            $cost = self::ARTICLES[$code][3];
            $total += $quantity * $cost * (1 + $article->tax_rate / 100);

            $article->addStock($quantity, $note, 'receipt', 'goods_receipt', $receipt->id, [
                'cost_price' => $cost,
                'tax_rate' => $article->tax_rate,
                'retail_price' => $article->retailPriceWithTax(),
            ]);
        }

        $receipt->update(['total_cost' => $total]);
        $this->dateMovements('goods_receipt', $receipt->id);

        if ($purchase) {
            $this->createIncomingInvoice($supplier, $number, $paidAfter, $lines);
            $this->createExpense("Транспорт на стока, фактура {$number}", 'Транспорт', $dependentCosts);
        }
    }

    private function createIncomingInvoice(string $supplier, string $number, ?int $paidAfter, array $lines): void
    {
        $paidDate = $paidAfter !== null ? now()->addDays($paidAfter)->startOfDay() : null;
        if ($paidDate && $paidDate->gt($this->today)) {
            $paidDate = null;
        }

        $incoming = $this->user->incomingInvoices()->create([
            'supplier_name' => $supplier,
            'invoice_number' => $number,
            'amount' => 0,
            'currency' => 'MKD',
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => $paidDate ? 'paid' : 'unpaid',
            'paid_date' => $paidDate?->toDateString(),
        ]);

        foreach ($lines as $code => $quantity) {
            $incoming->items()->create([
                'description' => $this->articles[$code]->name,
                'quantity' => $quantity,
                'unit_price' => self::ARTICLES[$code][3],
                'tax_rate' => $this->articles[$code]->tax_rate,
            ]);
        }

        $amount = round((float) $incoming->items()->sum('total'));
        $incoming->update(['amount' => $amount]);

        $this->createExpense("{$supplier} #{$number}", self::INCOMING_CATEGORY, $amount, [
            'incoming_invoice_id' => $incoming->id,
        ]);
    }

    private function createOffer(string $client, string $status, string $title, float $total, array $included, int $days): void
    {
        $year = now()->year;
        $sequence = Offer::getNextSequence($this->user->id, $year);
        $answeredAt = now()->addDays(4); // accepted / rejected

        // Not answered yet on the day the seeder runs
        if (in_array($status, ['accepted', 'rejected'], true) && $answeredAt->copy()->startOfDay()->gt($this->today)) {
            $status = 'sent';
        }

        Offer::create([
            'user_id' => $this->user->id,
            'client_id' => $this->clients[$client]->id,
            'offer_number' => Offer::formatOfferNumber(null, $year, $sequence),
            'offer_sequence' => $sequence,
            'offer_year' => $year,
            'title' => $title,
            'content' => '<p>Ви благодариме за интересот. Понудата опфаќа:</p><ul><li><p>'
                . implode('</p></li><li><p>', array_map('e', $included)) . '</p></li></ul><p>Цената е со вклучен ДДВ.</p>',
            'currency' => 'MKD',
            'issue_date' => now()->toDateString(),
            'valid_until' => now()->addDays($days)->toDateString(),
            'status' => $status,
            'has_items' => false,
            'total' => $total,
            'accepted_at' => $status === 'accepted' ? $answeredAt : null,
            'rejected_at' => $status === 'rejected' ? $answeredAt : null,
        ]);
    }

    private function createProforma(string $client, string $status, array $lines): ProformaInvoice
    {
        $year = now()->year;
        $sequence = ProformaInvoice::getNextSequence($this->user->id, $year);

        $proforma = ProformaInvoice::create([
            'user_id' => $this->user->id,
            'client_id' => $this->clients[$client]->id,
            'proforma_number' => ProformaInvoice::formatProformaNumber(null, $year, $sequence),
            'proforma_sequence' => $sequence,
            'proforma_year' => $year,
            'currency' => 'MKD',
            'issue_date' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'status' => $status,
        ]);

        $proforma->items()->createMany($this->itemRows($client, $lines));
        $proforma->calculateTotals();

        return $proforma;
    }

    private function createInvoice(string $client, int|string $outcome, array $lines, ?ProformaInvoice $proforma): void
    {
        $year = now()->year;
        $sequence = Invoice::getNextSequence($this->user->id, $year);
        $dueDate = now()->addDays(15)->startOfDay();
        $paidDate = is_int($outcome) ? now()->addDays($outcome)->startOfDay() : null;

        if ($paidDate && $paidDate->gt($this->today)) {
            $paidDate = null; // not paid yet on the day the seeder runs
        }

        $status = match (true) {
            $paidDate !== null => 'paid',
            in_array($outcome, ['draft', 'cancelled'], true) => $outcome,
            $dueDate->lt($this->today) => 'overdue',
            default => 'sent',
        };

        $invoice = Invoice::create([
            'user_id' => $this->user->id,
            'client_id' => $this->clients[$client]->id,
            'invoice_number' => Invoice::formatInvoiceNumber(null, $year, $sequence),
            'invoice_sequence' => $sequence,
            'invoice_year' => $year,
            'currency' => 'MKD',
            'issue_date' => now()->toDateString(),
            'due_date' => $dueDate->toDateString(),
            'status' => $status,
            'subtotal' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 0,
            'paid_date' => $paidDate?->toDateString(),
        ]);

        $invoice->items()->createMany($this->itemRows($client, $lines));
        $invoice->calculateTotals();

        foreach ($lines as $code => $quantity) {
            if (!$this->articles[$code]->track_inventory) {
                continue;
            }
            if ($this->articles[$code]->stock_quantity < $quantity) {
                throw new \RuntimeException("Not enough stock of {$code} on " . now()->toDateString());
            }

            $this->articles[$code]->deductStock($quantity, 'invoice', $invoice->id);

            // Same as InvoiceController: a cancelled invoice gives its stock back
            if ($status === 'cancelled') {
                $this->articles[$code]->addStock(
                    $quantity, "Restored: invoice #{$invoice->invoice_number}", 'adjustment', 'invoice_restore', $invoice->id
                );
            }
        }

        $this->dateMovements('invoice', $invoice->id);
        $this->dateMovements('invoice_restore', $invoice->id);

        $proforma?->update([
            'status' => 'converted_to_invoice',
            'converted_invoice_id' => $invoice->id,
            'converted_at' => now(),
        ]);
    }

    private function itemRows(string $client, array $lines): array
    {
        $rows = [];
        foreach ($lines as $code => $quantity) {
            $article = $this->articles[$code];
            $rows[] = [
                'article_id' => $article->id,
                'description' => $article->name,
                'code' => $article->code,
                'quantity' => $quantity,
                'unit_price' => $article->price,
                'tax_rate' => $article->tax_rate,
                'discount' => $this->clients[$client]->discount,
                'additional_discount' => $this->clients[$client]->additional_discount,
            ];
        }

        return $rows;
    }

    /** Stock movements get their created_at from the database; move it to the document's moment. */
    private function dateMovements(string $referenceType, int $referenceId): void
    {
        DB::table('stock_movements')
            ->where('user_id', $this->user->id)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->update(['created_at' => now()]);
    }
}
