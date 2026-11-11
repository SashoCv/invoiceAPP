import { useState, useEffect } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { useSubscription } from '@/hooks/use-subscription';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import DeleteConfirmDialog from '@/Components/DeleteConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatNumber, formatDate, sanitizeDecimalInput } from '@/lib/utils';
import {
    Plus,
    Pencil,
    Trash2,
    Receipt,
    ChevronLeft,
    ChevronRight,
    Repeat,
    Tag,
    CalendarRange,
    Download,
    FileText,
    Check,
    Search,
    AlertCircle,
    Clock,
} from 'lucide-react';
import { Textarea } from '@/Components/ui/textarea';
import type { Expense, ExpenseCategory, RecurringExpense, IncomingInvoice, SpendingAnalysisItem, Client } from '@/types';
import { DateInput } from '@/Components/ui/date-input';

interface ExpensesIndexProps {
    expenses: Expense[];
    recurringExpenses: RecurringExpense[];
    categories: ExpenseCategory[];
    incomingInvoices: IncomingInvoice[];
    clients: Pick<Client, 'id' | 'name' | 'company'>[];
    unpaidIncomingTotal: number;
    paidIncomingTotal: number;
    spendingAnalysis: SpendingAnalysisItem[];
    categorySpending: Record<number, { total: number; count: number }>;
    uncategorizedSpending: { total: number; count: number };
    categoryPeriodTotal: number;
    catFrom: string;
    catTo: string;
    month: string;
    tab: string;
    monthlyTotal: number;
    costCenters?: { id: number; code: string; name: string }[];
    expenseAccounts?: { code: string; name: string }[];
    categoryAccounts?: Record<number, { code: string; guessed: boolean }>;
}

const CATEGORY_COLORS = [
    '#3b82f6', '#ef4444', '#10b981', '#f59e0b', '#8b5cf6',
    '#ec4899', '#06b6d4', '#f97316', '#6366f1', '#14b8a6',
];

function MonthPicker({ month, onChange }: { month: string; onChange: (month: string) => void }) {
    const date = new Date(month + '-01');

    const monthNames: Record<string, string[]> = {
        mk: ['Јануари', 'Февруари', 'Март', 'Април', 'Мај', 'Јуни',
             'Јули', 'Август', 'Септември', 'Октомври', 'Ноември', 'Декември'],
        en: ['January', 'February', 'March', 'April', 'May', 'June',
             'July', 'August', 'September', 'October', 'November', 'December'],
    };

    const { locale } = useTranslation();
    const names = monthNames[locale] || monthNames.en;
    const label = `${names[date.getMonth()]} ${date.getFullYear()}`;

    const navigate = (direction: -1 | 1) => {
        const d = new Date(date);
        d.setMonth(d.getMonth() + direction);
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        onChange(`${y}-${m}`);
    };

    return (
        <div className="flex items-center gap-2">
            <Button variant="outline" size="icon" onClick={() => navigate(-1)} className="h-8 w-8">
                <ChevronLeft className="w-4 h-4" />
            </Button>
            <span className="text-sm font-medium min-w-[160px] text-center">{label}</span>
            <Button variant="outline" size="icon" onClick={() => navigate(1)} className="h-8 w-8">
                <ChevronRight className="w-4 h-4" />
            </Button>
        </div>
    );
}

export default function ExpensesIndex({
    expenses,
    recurringExpenses,
    categories,
    incomingInvoices,
    clients,
    unpaidIncomingTotal,
    paidIncomingTotal,
    spendingAnalysis,
    categorySpending,
    uncategorizedSpending,
    categoryPeriodTotal,
    catFrom,
    catTo,
    month,
    tab,
    monthlyTotal,
    costCenters = [],
    expenseAccounts = [],
    categoryAccounts = {},
}: ExpensesIndexProps) {
    const { t } = useTranslation();
    const { isActive } = useSubscription();
    const [activeTab, setActiveTab] = useState(tab || 'monthly');

    useEffect(() => {
        setActiveTab(tab || 'monthly');
    }, [tab]);

    // Expense dialog state
    const [expenseDialogOpen, setExpenseDialogOpen] = useState(false);
    const [editingExpense, setEditingExpense] = useState<Expense | null>(null);
    const [expenseForm, setExpenseForm] = useState({
        name: '',
        description: '',
        amount: '',
        date: '',
        category_id: '',
        cost_center_id: '',
    });
    const [expenseErrors, setExpenseErrors] = useState<Record<string, string>>({});
    const [expenseLoading, setExpenseLoading] = useState(false);

    // Recurring dialog state
    const [recurringDialogOpen, setRecurringDialogOpen] = useState(false);
    const [editingRecurring, setEditingRecurring] = useState<RecurringExpense | null>(null);
    const [recurringForm, setRecurringForm] = useState({
        name: '',
        description: '',
        amount: '',
        day_of_month: '',
        start_date: '',
        end_date: '',
        category_id: '',
    });
    const [recurringErrors, setRecurringErrors] = useState<Record<string, string>>({});
    const [recurringLoading, setRecurringLoading] = useState(false);

    // Category state
    const [categoryForm, setCategoryForm] = useState({ name: '', color: '#3b82f6', account_code: '' });
    const [editingCategory, setEditingCategory] = useState<ExpenseCategory | null>(null);
    const [categoryLoading, setCategoryLoading] = useState(false);

    // Incoming invoice dialog state
    const [incomingDialogOpen, setIncomingDialogOpen] = useState(false);
    const [editingIncoming, setEditingIncoming] = useState<IncomingInvoice | null>(null);
    const [incomingForm, setIncomingForm] = useState({
        kind: 'expense' as 'expense' | 'goods' | 'asset',
        supplier_name: '',
        client_id: '',
        invoice_number: '',
        amount: '',
        currency: 'MKD',
        date: '',
        due_date: '',
        status: 'unpaid' as 'unpaid' | 'paid',
        paid_date: '',
        notes: '',
        items: [] as Array<{ description: string; quantity: string; unit_price: string; tax_rate: string }>,
        document_type: 'invoice' as 'invoice' | 'credit_note' | 'debit_note',
        related_incoming_invoice_id: '',
        vat_regime: 'standard' as 'standard' | 'reverse_charge',
        reverse_charge_rate: '18',
        cost_center_id: '',
        expense_category_id: '',
    });
    const [incomingErrors, setIncomingErrors] = useState<Record<string, string>>({});
    const [incomingLoading, setIncomingLoading] = useState(false);

    // Филтри и пребарување на листите
    const [search, setSearch] = useState('');
    const [categoryFilter, setCategoryFilter] = useState('all');
    const [incomingFilter, setIncomingFilter] = useState<'all' | 'unpaid' | 'paid' | 'overdue'>('all');

    // Delete state
    const [deleteExpense, setDeleteExpense] = useState<Expense | null>(null);
    const [deleteRecurring, setDeleteRecurring] = useState<RecurringExpense | null>(null);
    const [deleteCategory, setDeleteCategory] = useState<ExpenseCategory | null>(null);
    const [deleteIncoming, setDeleteIncoming] = useState<IncomingInvoice | null>(null);

    const handleMonthChange = (newMonth: string) => {
        router.get('/expenses', { month: newMonth, tab: activeTab }, { preserveState: true });
    };

    const handleCategoryPeriodChange = (from: string, to: string) => {
        router.get(
            '/expenses',
            { month, tab: 'categories', cat_from: from, cat_to: to },
            { preserveState: true, preserveScroll: true },
        );
    };

    const handleTabChange = (value: string) => {
        setActiveTab(value);
    };

    // --- Expense CRUD ---
    const openExpenseDialog = (expense?: Expense) => {
        if (expense) {
            setEditingExpense(expense);
            setExpenseForm({
                name: expense.name,
                description: expense.description || '',
                amount: String(expense.amount),
                date: expense.date,
                category_id: expense.category_id ? String(expense.category_id) : '',
                cost_center_id: (expense as Expense & { cost_center_id?: number | null }).cost_center_id ? String((expense as Expense & { cost_center_id?: number | null }).cost_center_id) : '',
            });
        } else {
            setEditingExpense(null);
            const today = new Date();
            const [y, m] = month.split('-');
            const defaultDate = `${y}-${m}-${String(today.getDate()).padStart(2, '0')}`;
            setExpenseForm({
                name: '',
                description: '',
                amount: '',
                date: defaultDate,
                category_id: '',
                cost_center_id: '',
            });
        }
        setExpenseErrors({});
        setExpenseDialogOpen(true);
    };

    const submitExpense = () => {
        setExpenseLoading(true);
        const data = {
            ...expenseForm,
            category_id: expenseForm.category_id || null,
            cost_center_id: expenseForm.cost_center_id || null,
        };

        const url = editingExpense ? `/expenses/${editingExpense.id}` : '/expenses';
        const method = editingExpense ? 'put' : 'post';

        router[method](url, data, {
            preserveScroll: true,
            onSuccess: () => {
                setExpenseDialogOpen(false);
                setExpenseLoading(false);
            },
            onError: (errors) => {
                setExpenseErrors(errors);
                setExpenseLoading(false);
            },
        });
    };

    // --- Recurring CRUD ---
    const openRecurringDialog = (recurring?: RecurringExpense) => {
        if (recurring) {
            setEditingRecurring(recurring);
            setRecurringForm({
                name: recurring.name,
                description: recurring.description || '',
                amount: String(recurring.amount),
                day_of_month: String(recurring.day_of_month),
                start_date: recurring.start_date || '',
                end_date: recurring.end_date || '',
                category_id: recurring.category_id ? String(recurring.category_id) : '',
            });
        } else {
            setEditingRecurring(null);
            setRecurringForm({
                name: '',
                description: '',
                amount: '',
                day_of_month: '1',
                start_date: '',
                end_date: '',
                category_id: '',
            });
        }
        setRecurringErrors({});
        setRecurringDialogOpen(true);
    };

    const submitRecurring = () => {
        setRecurringLoading(true);
        const data = {
            ...recurringForm,
            category_id: recurringForm.category_id || null,
            start_date: recurringForm.start_date || null,
            end_date: recurringForm.end_date || null,
        };

        const url = editingRecurring
            ? `/expenses/recurring/${editingRecurring.id}`
            : '/expenses/recurring';
        const method = editingRecurring ? 'put' : 'post';

        router[method](url, data, {
            preserveScroll: true,
            onSuccess: () => {
                setRecurringDialogOpen(false);
                setRecurringLoading(false);
            },
            onError: (errors) => {
                setRecurringErrors(errors);
                setRecurringLoading(false);
            },
        });
    };

    const toggleRecurring = (recurring: RecurringExpense) => {
        router.post(`/expenses/recurring/${recurring.id}/toggle`, {}, {
            preserveScroll: true,
        });
    };

    // --- Category CRUD ---
    const startEditCategory = (category: ExpenseCategory) => {
        setEditingCategory(category);
        setCategoryForm({ name: category.name, color: category.color || '#3b82f6', account_code: categoryAccounts[category.id]?.guessed ? '' : (categoryAccounts[category.id]?.code ?? '') });
    };

    const cancelEditCategory = () => {
        setEditingCategory(null);
        setCategoryForm({ name: '', color: '#3b82f6', account_code: '' });
    };

    const submitCategory = () => {
        setCategoryLoading(true);
        const url = editingCategory
            ? `/expenses/categories/${editingCategory.id}`
            : '/expenses/categories';
        const method = editingCategory ? 'put' : 'post';

        router[method](url, categoryForm, {
            preserveScroll: true,
            onSuccess: () => {
                setCategoryLoading(false);
                cancelEditCategory();
            },
            onError: () => {
                setCategoryLoading(false);
            },
        });
    };

    // --- Incoming Invoice CRUD ---
    const openIncomingDialog = (incoming?: IncomingInvoice) => {
        if (incoming) {
            setEditingIncoming(incoming);
            const ext = incoming as IncomingInvoice & { document_type?: 'invoice' | 'credit_note' | 'debit_note'; related_incoming_invoice_id?: number | null;
                vat_regime?: 'standard' | 'reverse_charge'; reverse_charge_rate?: number; cost_center_id?: number | null; expense_category_id?: number | null };
            setIncomingForm({
                document_type: ext.document_type ?? 'invoice',
                related_incoming_invoice_id: ext.related_incoming_invoice_id ? String(ext.related_incoming_invoice_id) : '',
                vat_regime: ext.vat_regime ?? 'standard',
                reverse_charge_rate: String(ext.reverse_charge_rate ?? 18),
                cost_center_id: ext.cost_center_id ? String(ext.cost_center_id) : '',
                expense_category_id: ext.expense_category_id ? String(ext.expense_category_id) : '',
                kind: ((incoming as IncomingInvoice & { kind?: 'expense' | 'goods' | 'asset' }).kind ?? 'expense'),
                supplier_name: incoming.supplier_name,
                client_id: incoming.client_id ? String(incoming.client_id) : '',
                invoice_number: incoming.invoice_number || '',
                amount: String(Math.abs(Number(incoming.amount))),
                currency: incoming.currency,
                date: incoming.date,
                due_date: incoming.due_date || '',
                status: incoming.status,
                paid_date: incoming.paid_date || '',
                notes: incoming.notes || '',
                items: incoming.items?.map(item => ({
                    description: item.description,
                    quantity: String(Math.abs(Number(item.quantity))),
                    unit_price: String(item.unit_price),
                    tax_rate: String(item.tax_rate),
                })) || [],
            });
        } else {
            setEditingIncoming(null);
            const today = new Date();
            const [y, m] = month.split('-');
            const defaultDate = `${y}-${m}-${String(today.getDate()).padStart(2, '0')}`;
            setIncomingForm({
                kind: 'expense',
                supplier_name: '',
                client_id: '',
                invoice_number: '',
                amount: '',
                currency: 'MKD',
                date: defaultDate,
                due_date: '',
                status: 'unpaid',
                paid_date: '',
                notes: '',
                items: [] as Array<{ description: string; quantity: string; unit_price: string; tax_rate: string }>,
                document_type: 'invoice',
                related_incoming_invoice_id: '',
                vat_regime: 'standard',
                reverse_charge_rate: '18',
                cost_center_id: '',
                expense_category_id: '',
            });
        }
        setIncomingErrors({});
        setIncomingDialogOpen(true);
    };

    const incomingItemsTotal = incomingForm.items.reduce((sum, item) => {
        const subtotal = (parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0);
        const tax = incomingForm.vat_regime === 'reverse_charge' ? 0 : subtotal * ((parseFloat(item.tax_rate) || 0) / 100);
        return sum + subtotal + tax;
    }, 0);

    const addIncomingItem = () => {
        setIncomingForm(prev => ({
            ...prev,
            items: [...prev.items, { description: '', quantity: '1', unit_price: '', tax_rate: '18' }],
        }));
    };

    const removeIncomingItem = (index: number) => {
        setIncomingForm(prev => ({
            ...prev,
            items: prev.items.filter((_, i) => i !== index),
        }));
    };

    const updateIncomingItem = (index: number, field: string, value: string) => {
        if (field === 'quantity') {
            value = sanitizeDecimalInput(value);
        }

        setIncomingForm(prev => {
            const newItems = [...prev.items];
            newItems[index] = { ...newItems[index], [field]: value };
            return { ...prev, items: newItems };
        });
    };

    const submitIncoming = () => {
        setIncomingLoading(true);
        const hasItems = incomingForm.items.length > 0;
        const data = {
            ...incomingForm,
            amount: hasItems ? incomingItemsTotal.toFixed(2) : incomingForm.amount,
            client_id: incomingForm.client_id || null,
            due_date: incomingForm.due_date || null,
            paid_date: incomingForm.paid_date || null,
            notes: incomingForm.notes || null,
            invoice_number: incomingForm.invoice_number || null,
            items: hasItems ? incomingForm.items : null,
            related_incoming_invoice_id: incomingForm.related_incoming_invoice_id || null,
            cost_center_id: incomingForm.cost_center_id || null,
            expense_category_id: incomingForm.kind === 'expense' ? incomingForm.expense_category_id || null : null,
        };

        const url = editingIncoming
            ? `/expenses/incoming/${editingIncoming.id}`
            : '/expenses/incoming';
        const method = editingIncoming ? 'put' : 'post';

        router[method](url, data, {
            preserveScroll: true,
            onSuccess: () => {
                setIncomingDialogOpen(false);
                setIncomingLoading(false);
            },
            onError: (errors) => {
                setIncomingErrors(errors);
                setIncomingLoading(false);
            },
        });
    };

    const toggleIncomingStatus = (incoming: IncomingInvoice) => {
        router.post(`/expenses/incoming/${incoming.id}/toggle-status`, {}, {
            preserveScroll: true,
        });
    };

    const today = new Date().toISOString().slice(0, 10);
    const docExt = (i: IncomingInvoice) => i as IncomingInvoice & { document_type?: string; vat_regime?: string; kind?: string };
    const isOverdue = (i: IncomingInvoice) => i.status === 'unpaid' && !!i.due_date && i.due_date < today;
    const money = (n: number, currency = 'MKD') => `${formatNumber(n, 2)} ${currency}`;

    const activeRecurring = recurringExpenses.filter((r) => r.is_active);
    const recurringMonthly = activeRecurring.reduce((s, r) => s + Number(r.amount), 0);
    const unpaidCount = incomingInvoices.filter((i) => i.status === 'unpaid').length;
    const overdueCount = incomingInvoices.filter(isOverdue).length;
    const incomingTotal = Number(unpaidIncomingTotal) + Number(paidIncomingTotal);

    // Трошоци во месецот по категорија (за страничниот преглед)
    const monthByCategory = Object.values(expenses.reduce<Record<string, { name: string; color: string; total: number; count: number }>>((acc, e) => {
        const key = e.category ? String(e.category.id) : 'none';
        acc[key] ??= { name: e.category?.name ?? t('expenses.no_category'), color: e.category?.color || '#9ca3af', total: 0, count: 0 };
        acc[key].total += Number(e.amount);
        acc[key].count += 1;
        return acc;
    }, {})).sort((a, b) => b.total - a.total);

    const q = search.trim().toLowerCase();
    const filteredExpenses = expenses.filter((e) =>
        (categoryFilter === 'all' || (categoryFilter === 'none' ? !e.category_id : String(e.category_id) === categoryFilter))
        && (!q || `${e.name} ${e.description ?? ''}`.toLowerCase().includes(q)));
    const filteredIncoming = incomingInvoices.filter((i) =>
        (incomingFilter === 'all' || (incomingFilter === 'overdue' ? isOverdue(i) : i.status === incomingFilter))
        && (!q || `${i.supplier_name} ${i.invoice_number ?? ''} ${i.client?.company ?? ''} ${i.client?.name ?? ''}`.toLowerCase().includes(q)));

    const tabs = [
        { key: 'monthly', label: t('expenses.tab_monthly'), icon: Receipt, count: expenses.length },
        { key: 'incoming', label: t('expenses.tab_incoming'), icon: FileText, count: incomingInvoices.length, alert: overdueCount },
        { key: 'recurring', label: t('expenses.tab_recurring'), icon: Repeat, count: activeRecurring.length },
        { key: 'categories', label: t('expenses.tab_categories'), icon: Tag, count: categories.length },
    ];

    const primaryAction = {
        monthly: { label: t('expenses.add_expense'), onClick: () => openExpenseDialog() },
        incoming: { label: t('expenses.add_incoming'), onClick: () => openIncomingDialog() },
        recurring: { label: t('expenses.add_recurring'), onClick: () => openRecurringDialog() },
        categories: null,
    }[activeTab as 'monthly' | 'incoming' | 'recurring' | 'categories'];

    const IconBtn = ({ onClick, title, danger, children }: { onClick: () => void; title: string; danger?: boolean; children: React.ReactNode }) => (
        <button type="button" onClick={onClick} disabled={!isActive} title={title}
            className={cn('rounded-md p-1.5 text-gray-400 transition-colors disabled:opacity-40', danger ? 'hover:bg-red-50 hover:text-red-600' : 'hover:bg-gray-100 hover:text-gray-700')}>
            {children}
        </button>
    );

    const searchBox = (placeholder: string) => (
        <div className="relative w-full sm:w-64">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
            <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={placeholder} className="h-9 pl-9" />
        </div>
    );

    const Chip = ({ active, onClick, children, tone }: { active: boolean; onClick: () => void; children: React.ReactNode; tone?: string }) => (
        <button type="button" onClick={onClick}
            className={cn('inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-colors',
                active ? (tone ?? 'border-blue-600 bg-blue-50 text-blue-700') : 'border-gray-200 bg-white text-gray-600 hover:border-gray-300')}>
            {children}
        </button>
    );

    return (
        <AppLayout>
            <Head title={t('expenses.title')} />

            <div className="space-y-6">
                {/* Заглавие */}
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900">{t('expenses.title')}</h1>
                        <p className="mt-1 text-sm text-gray-500">{t('expenses.subtitle')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {activeTab !== 'categories' && activeTab !== 'recurring' && (
                            <div className="rounded-lg border border-gray-200 bg-white px-1 py-0.5">
                                <MonthPicker month={month} onChange={handleMonthChange} />
                            </div>
                        )}
                        {activeTab !== 'categories' && activeTab !== 'recurring' && (
                            <Button variant="outline" size="sm" asChild>
                                <a href={activeTab === 'incoming' ? `/expenses/export/incoming/csv?month=${month}` : `/expenses/export/csv?month=${month}`}>
                                    <Download className="mr-1.5 h-4 w-4" />CSV
                                </a>
                            </Button>
                        )}
                        {primaryAction && (
                            <Button size="sm" onClick={primaryAction.onClick} disabled={!isActive}>
                                <Plus className="mr-1.5 h-4 w-4" />{primaryAction.label}
                            </Button>
                        )}
                    </div>
                </div>

                {/* Збир за месецот */}
                {activeTab !== 'categories' && (
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {[
                            { label: t('expenses.kpi_expenses'), value: money(monthlyTotal), sub: `${expenses.length} ${t('expenses.kpi_entries')}`, icon: Receipt, tone: 'bg-blue-50 text-blue-600' },
                            { label: t('expenses.kpi_incoming'), value: money(incomingTotal), sub: `${incomingInvoices.length} ${t('expenses.kpi_invoices')}`, icon: FileText, tone: 'bg-indigo-50 text-indigo-600' },
                            { label: t('expenses.unpaid_total'), value: money(unpaidIncomingTotal), sub: overdueCount > 0 ? t('expenses.kpi_overdue', { count: String(overdueCount) }) : `${unpaidCount} ${t('expenses.kpi_unpaid')}`, icon: AlertCircle, tone: Number(unpaidIncomingTotal) > 0 ? 'bg-red-50 text-red-600' : 'bg-gray-50 text-gray-400', alert: overdueCount > 0 },
                            { label: t('expenses.kpi_recurring'), value: money(recurringMonthly), sub: `${activeRecurring.length} ${t('expenses.kpi_active')}`, icon: Repeat, tone: 'bg-amber-50 text-amber-600' },
                        ].map((k) => (
                            <div key={k.label} className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                                <div className="flex items-center gap-2 text-xs font-medium text-gray-500">
                                    <span className={cn('flex h-7 w-7 items-center justify-center rounded-lg', k.tone)}><k.icon className="h-4 w-4" /></span>
                                    {k.label}
                                </div>
                                <p className="mt-2 text-xl font-semibold tabular-nums text-gray-900">{k.value}</p>
                                <p className={cn('mt-0.5 text-xs', k.alert ? 'font-medium text-red-600' : 'text-gray-500')}>{k.sub}</p>
                            </div>
                        ))}
                    </div>
                )}

                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    {/* Табови */}
                    <div className="flex gap-1 overflow-x-auto border-b border-gray-200 px-2">
                        {tabs.map((tb) => (
                            <button key={tb.key} type="button" onClick={() => { handleTabChange(tb.key); setSearch(''); }}
                                className={cn('-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-3 text-sm font-medium transition-colors',
                                    activeTab === tb.key ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-800')}>
                                <tb.icon className="h-4 w-4" />{tb.label}
                                <span className={cn('rounded-full px-1.5 text-xs', tb.alert ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-600')}>{tb.alert || tb.count}</span>
                            </button>
                        ))}
                    </div>

                    {/* Месечен преглед */}
                    {activeTab === 'monthly' && (
                        expenses.length === 0 ? (
                            <EmptyState icon={Receipt} title={t('expenses.no_expenses')} description={t('expenses.no_expenses_description')}
                                action={{ label: t('expenses.add_expense'), onClick: () => openExpenseDialog() }} />
                        ) : (
                            <div className="grid lg:grid-cols-[minmax(0,1fr)_18rem]">
                                <div className="min-w-0 lg:border-r lg:border-gray-100">
                                    <div className="flex flex-col gap-3 border-b border-gray-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="flex flex-wrap gap-1.5">
                                            <Chip active={categoryFilter === 'all'} onClick={() => setCategoryFilter('all')}>{t('expenses.filter_all')}</Chip>
                                            {categories.filter((c) => expenses.some((e) => e.category_id === c.id)).map((c) => (
                                                <Chip key={c.id} active={categoryFilter === String(c.id)} onClick={() => setCategoryFilter(String(c.id))}>
                                                    <span className="h-2 w-2 rounded-full" style={{ backgroundColor: c.color || '#6b7280' }} />{c.name}
                                                </Chip>
                                            ))}
                                        </div>
                                        {searchBox(t('expenses.search_expenses'))}
                                    </div>
                                    <ul className="divide-y divide-gray-100">
                                        {filteredExpenses.map((expense) => (
                                            <li key={expense.id} className="group flex items-center gap-3 px-4 py-3 hover:bg-gray-50">
                                                <span className="h-9 w-1 shrink-0 rounded-full" style={{ backgroundColor: expense.category?.color || '#e5e7eb' }} />
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium text-gray-900">{expense.name}</p>
                                                    <p className="truncate text-xs text-gray-500">
                                                        {formatDate(expense.date)}{expense.category ? ` · ${expense.category.name}` : ''}{expense.description ? ` · ${expense.description}` : ''}
                                                    </p>
                                                </div>
                                                <p className="text-sm font-semibold tabular-nums text-gray-900">{money(Number(expense.amount))}</p>
                                                <div className="flex gap-0.5 sm:opacity-0 sm:group-hover:opacity-100">
                                                    <IconBtn onClick={() => openExpenseDialog(expense)} title={t('general.edit')}><Pencil className="h-4 w-4" /></IconBtn>
                                                    <IconBtn onClick={() => setDeleteExpense(expense)} title={t('general.delete')} danger><Trash2 className="h-4 w-4" /></IconBtn>
                                                </div>
                                            </li>
                                        ))}
                                        {filteredExpenses.length === 0 && <li className="px-4 py-10 text-center text-sm text-gray-500">{t('expenses.no_match')}</li>}
                                    </ul>
                                </div>
                                <aside className="border-t border-gray-100 p-4 lg:border-t-0">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-gray-400">{t('expenses.spending_by_category')}</p>
                                    <div className="mt-3 flex h-2.5 overflow-hidden rounded-full bg-gray-100">
                                        {monthByCategory.map((c) => (
                                            <span key={c.name} style={{ width: `${(c.total / Math.max(monthlyTotal, 1)) * 100}%`, backgroundColor: c.color }} />
                                        ))}
                                    </div>
                                    <ul className="mt-4 space-y-2.5">
                                        {monthByCategory.map((c) => (
                                            <li key={c.name} className="flex items-center gap-2 text-sm">
                                                <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: c.color }} />
                                                <span className="min-w-0 flex-1 truncate text-gray-700">{c.name}</span>
                                                <span className="text-xs text-gray-400">{Math.round((c.total / Math.max(monthlyTotal, 1)) * 100)}%</span>
                                                <span className="font-medium tabular-nums text-gray-900">{formatNumber(c.total, 0)}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </aside>
                            </div>
                        )
                    )}

                    {/* Влезни фактури */}
                    {activeTab === 'incoming' && (
                        incomingInvoices.length === 0 ? (
                            <EmptyState icon={FileText} title={t('expenses.no_incoming')} description={t('expenses.no_incoming_description')}
                                action={{ label: t('expenses.add_incoming'), onClick: () => openIncomingDialog() }} />
                        ) : (
                            <>
                                <div className="flex flex-col gap-3 border-b border-gray-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="flex flex-wrap gap-1.5">
                                        <Chip active={incomingFilter === 'all'} onClick={() => setIncomingFilter('all')}>{t('expenses.filter_all')} · {incomingInvoices.length}</Chip>
                                        <Chip active={incomingFilter === 'unpaid'} onClick={() => setIncomingFilter('unpaid')}>{t('expenses.status_unpaid')} · {unpaidCount}</Chip>
                                        {overdueCount > 0 && (
                                            <Chip active={incomingFilter === 'overdue'} onClick={() => setIncomingFilter('overdue')} tone="border-red-600 bg-red-50 text-red-700">
                                                <AlertCircle className="h-3 w-3" />{t('expenses.filter_overdue')} · {overdueCount}
                                            </Chip>
                                        )}
                                        <Chip active={incomingFilter === 'paid'} onClick={() => setIncomingFilter('paid')}>{t('expenses.status_paid')} · {incomingInvoices.length - unpaidCount}</Chip>
                                    </div>
                                    {searchBox(t('expenses.search_incoming'))}
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[820px] text-sm">
                                        <thead>
                                            <tr className="border-b border-gray-200 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                                <th className="px-4 py-2.5">{t('expenses.supplier_name')}</th>
                                                <th className="px-4 py-2.5">{t('expenses.invoice_number')}</th>
                                                <th className="px-4 py-2.5">{t('expenses.date')}</th>
                                                <th className="px-4 py-2.5">{t('expenses.due_date')}</th>
                                                <th className="px-4 py-2.5 text-right">{t('expenses.amount')}</th>
                                                <th className="px-4 py-2.5 text-center">{t('expenses.status')}</th>
                                                <th className="px-4 py-2.5" />
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            {filteredIncoming.map((incoming) => {
                                                const ext = docExt(incoming);
                                                const overdue = isOverdue(incoming);
                                                const partner = incoming.client?.company || incoming.client?.name;
                                                const supplier = incoming.supplier_name || partner || '—';
                                                return (
                                                    <tr key={incoming.id} className="group hover:bg-gray-50">
                                                        <td className="px-4 py-2.5">
                                                            <div className="flex items-center gap-3">
                                                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-xs font-semibold text-gray-600">
                                                                    {supplier.charAt(0).toUpperCase()}
                                                                </span>
                                                                <div className="min-w-0">
                                                                    {incoming.client_id ? (
                                                                        <Link href={`/clients/${incoming.client_id}?side=suppliers`} className="block truncate font-medium text-gray-900 hover:text-blue-700">{supplier}</Link>
                                                                    ) : (
                                                                        <span className="block truncate font-medium text-gray-900">{supplier}</span>
                                                                    )}
                                                                    <div className="flex flex-wrap items-center gap-1 text-xs text-gray-500">
                                                                        {partner && partner !== supplier && <span className="truncate">{partner}</span>}
                                                                        {ext.document_type && ext.document_type !== 'invoice' && (
                                                                            <span className="rounded bg-purple-50 px-1.5 text-purple-700">{t(`documents.type_${ext.document_type}`)}</span>
                                                                        )}
                                                                        {ext.vat_regime === 'reverse_charge' && <span className="rounded bg-amber-50 px-1.5 text-amber-700">{t('expenses.reverse_charge_short')}</span>}
                                                                        {ext.kind && ext.kind !== 'expense' && <span className="rounded bg-gray-100 px-1.5 text-gray-600">{t(`expenses.kind_${ext.kind}`)}</span>}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td className="whitespace-nowrap px-4 py-2.5 text-gray-600">{incoming.invoice_number || '—'}</td>
                                                        <td className="whitespace-nowrap px-4 py-2.5 tabular-nums text-gray-600">{formatDate(incoming.date)}</td>
                                                        <td className={cn('whitespace-nowrap px-4 py-2.5 tabular-nums', overdue ? 'font-medium text-red-600' : 'text-gray-600')}>
                                                            {incoming.due_date ? formatDate(incoming.due_date) : '—'}
                                                        </td>
                                                        <td className="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums text-gray-900">{money(Number(incoming.amount), incoming.currency)}</td>
                                                        <td className="px-4 py-2.5 text-center">
                                                            <button type="button" onClick={() => toggleIncomingStatus(incoming)} disabled={!isActive} title={t('expenses.toggle_paid')}
                                                                className={cn('inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium transition-colors disabled:opacity-50',
                                                                    incoming.status === 'paid' ? 'bg-green-50 text-green-700 hover:bg-green-100'
                                                                        : overdue ? 'bg-red-50 text-red-700 hover:bg-red-100' : 'bg-amber-50 text-amber-700 hover:bg-amber-100')}>
                                                                {incoming.status === 'paid' ? <Check className="h-3 w-3" /> : overdue ? <AlertCircle className="h-3 w-3" /> : <Clock className="h-3 w-3" />}
                                                                {incoming.status === 'paid' ? t('expenses.status_paid') : overdue ? t('expenses.filter_overdue') : t('expenses.status_unpaid')}
                                                            </button>
                                                        </td>
                                                        <td className="px-4 py-2.5">
                                                            <div className="flex justify-end gap-0.5 sm:opacity-0 sm:group-hover:opacity-100">
                                                                <IconBtn onClick={() => openIncomingDialog(incoming)} title={t('general.edit')}><Pencil className="h-4 w-4" /></IconBtn>
                                                                <IconBtn onClick={() => setDeleteIncoming(incoming)} title={t('general.delete')} danger><Trash2 className="h-4 w-4" /></IconBtn>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                            {filteredIncoming.length === 0 && <tr><td colSpan={7} className="px-4 py-10 text-center text-sm text-gray-500">{t('expenses.no_match')}</td></tr>}
                                        </tbody>
                                    </table>
                                </div>
                                {spendingAnalysis.length > 0 && (
                                    <details className="group border-t border-gray-100">
                                        <summary className="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                            <ChevronRight className="h-4 w-4 text-gray-400 transition-transform group-open:rotate-90" />
                                            {t('expenses.spending_analysis')}
                                            <span className="rounded-full bg-gray-100 px-1.5 text-xs text-gray-600">{spendingAnalysis.length}</span>
                                        </summary>
                                        <ul className="divide-y divide-gray-100 px-4 pb-3">
                                            {spendingAnalysis.slice(0, 15).map((item, index) => {
                                                const max = Number(spendingAnalysis[0].total_amount) || 1;
                                                return (
                                                    <li key={index} className="flex items-center gap-3 py-2 text-sm">
                                                        <span className="min-w-0 flex-1 truncate capitalize text-gray-700">{item.description}</span>
                                                        <span className="hidden w-40 sm:block"><span className="block h-1.5 rounded-full bg-indigo-400" style={{ width: `${(Number(item.total_amount) / max) * 100}%` }} /></span>
                                                        <span className="w-10 text-right text-xs text-gray-400">×{item.count}</span>
                                                        <span className="w-28 text-right font-medium tabular-nums">{formatNumber(Number(item.total_amount), 0)} ден.</span>
                                                    </li>
                                                );
                                            })}
                                        </ul>
                                    </details>
                                )}
                            </>
                        )
                    )}

                    {/* Рекурентни трошоци */}
                    {activeTab === 'recurring' && (
                        recurringExpenses.length === 0 ? (
                            <EmptyState icon={Repeat} title={t('expenses.no_recurring')} description={t('expenses.no_recurring_description')}
                                action={{ label: t('expenses.add_recurring'), onClick: () => openRecurringDialog() }} />
                        ) : (
                            <>
                                <ul className="divide-y divide-gray-100">
                                    {recurringExpenses.map((recurring) => (
                                        <li key={recurring.id} className={cn('group flex items-center gap-4 px-4 py-3 hover:bg-gray-50', !recurring.is_active && 'opacity-60')}>
                                            <div className="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-lg border border-gray-200 bg-white">
                                                <span className="text-[10px] uppercase leading-none text-gray-400">{t('expenses.day')}</span>
                                                <span className="text-base font-semibold leading-tight text-gray-900">{recurring.day_of_month}</span>
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-sm font-medium text-gray-900">{recurring.name}</p>
                                                <p className="flex flex-wrap items-center gap-x-2 text-xs text-gray-500">
                                                    {recurring.category && (
                                                        <span className="inline-flex items-center gap-1">
                                                            <span className="h-2 w-2 rounded-full" style={{ backgroundColor: recurring.category.color || '#6b7280' }} />{recurring.category.name}
                                                        </span>
                                                    )}
                                                    <span className="inline-flex items-center gap-1">
                                                        <CalendarRange className="h-3 w-3" />
                                                        {recurring.start_date || recurring.end_date
                                                            ? `${recurring.start_date ? formatDate(recurring.start_date) : '…'} — ${recurring.end_date ? formatDate(recurring.end_date) : '…'}`
                                                            : t('expenses.no_limit')}
                                                    </span>
                                                    {recurring.description && <span className="truncate">{recurring.description}</span>}
                                                </p>
                                            </div>
                                            <p className="text-sm font-semibold tabular-nums text-gray-900">{money(Number(recurring.amount))}</p>
                                            <button type="button" role="switch" aria-checked={recurring.is_active} onClick={() => toggleRecurring(recurring)}
                                                title={recurring.is_active ? t('expenses.active') : t('expenses.inactive')}
                                                className={cn('relative h-5 w-9 shrink-0 rounded-full transition-colors', recurring.is_active ? 'bg-green-500' : 'bg-gray-300')}>
                                                <span className={cn('absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition-all', recurring.is_active ? 'left-[18px]' : 'left-0.5')} />
                                            </button>
                                            <div className="flex gap-0.5 sm:opacity-0 sm:group-hover:opacity-100">
                                                <IconBtn onClick={() => openRecurringDialog(recurring)} title={t('general.edit')}><Pencil className="h-4 w-4" /></IconBtn>
                                                <IconBtn onClick={() => setDeleteRecurring(recurring)} title={t('general.delete')} danger><Trash2 className="h-4 w-4" /></IconBtn>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                                <div className="flex items-center justify-between border-t border-gray-100 bg-gray-50/70 px-4 py-3 text-sm">
                                    <span className="text-gray-500">{t('expenses.recurring_monthly_total')}</span>
                                    <span className="font-semibold tabular-nums text-gray-900">{money(recurringMonthly)}</span>
                                </div>
                            </>
                        )
                    )}

                    {/* Категории */}
                    {activeTab === 'categories' && (
                        <div className="grid lg:grid-cols-[minmax(0,1fr)_22rem]">
                            <div className="min-w-0 p-4 lg:border-r lg:border-gray-100">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                                    <div>
                                        <p className="text-sm font-semibold text-gray-900">{t('expenses.spending_by_category')}</p>
                                        <p className="mt-0.5 text-2xl font-semibold tabular-nums text-gray-900">{money(categoryPeriodTotal)}</p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <DateInput value={catFrom} max={catTo} onChange={(e) => handleCategoryPeriodChange(e.target.value, catTo)} className="h-9 w-[9.5rem]" />
                                        <span className="text-gray-400">—</span>
                                        <DateInput value={catTo} min={catFrom} onChange={(e) => handleCategoryPeriodChange(catFrom, e.target.value)} className="h-9 w-[9.5rem]" />
                                    </div>
                                </div>
                                {categoryPeriodTotal === 0 ? (
                                    <EmptyState icon={Receipt} title={t('expenses.no_spending')} description={t('expenses.no_spending_description')} />
                                ) : (
                                    <ul className="mt-5 space-y-4">
                                        {[
                                            ...categories.map((c) => ({ id: String(c.id), name: c.name, color: c.color || '#6b7280', ...(categorySpending[c.id] || { total: 0, count: 0 }) })),
                                            ...(uncategorizedSpending.total > 0 ? [{ id: 'none', name: t('expenses.no_category'), color: '#9ca3af', ...uncategorizedSpending }] : []),
                                        ].filter((r) => r.total > 0).sort((a, b) => b.total - a.total).map((r) => (
                                            <li key={r.id}>
                                                <div className="flex items-center gap-2 text-sm">
                                                    <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: r.color }} />
                                                    <span className="font-medium text-gray-900">{r.name}</span>
                                                    <span className="text-xs text-gray-400">×{r.count}</span>
                                                    <span className="ml-auto text-xs text-gray-400">{Math.round((r.total / categoryPeriodTotal) * 100)}%</span>
                                                    <span className="w-28 text-right font-semibold tabular-nums">{formatNumber(r.total, 2)}</span>
                                                </div>
                                                <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-gray-100">
                                                    <div className="h-full rounded-full" style={{ width: `${(r.total / categoryPeriodTotal) * 100}%`, backgroundColor: r.color }} />
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                            <div className="border-t border-gray-100 p-4 lg:border-t-0">
                                <p className="text-sm font-semibold text-gray-900">{editingCategory ? t('expenses.edit_category') : t('expenses.add_category')}</p>
                                <div className="mt-3 space-y-3">
                                    <Input value={categoryForm.name} onChange={(e) => setCategoryForm({ ...categoryForm, name: e.target.value })} placeholder={t('expenses.category_name_placeholder')} />
                                    <div className="flex flex-wrap gap-1.5">
                                        {CATEGORY_COLORS.map((color) => (
                                            <button key={color} type="button" onClick={() => setCategoryForm({ ...categoryForm, color })} aria-label={color}
                                                className={cn('h-7 w-7 rounded-full ring-offset-2 transition-transform hover:scale-110', categoryForm.color === color && 'ring-2 ring-gray-800')}
                                                style={{ backgroundColor: color }} />
                                        ))}
                                    </div>
                                    {expenseAccounts.length > 0 && (
                                        <div>
                                            <Label className="mb-1 block text-xs text-gray-600">{t('expenses.category_account')}</Label>
                                            <select className="h-9 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={categoryForm.account_code} onChange={(e) => setCategoryForm({ ...categoryForm, account_code: e.target.value })}>
                                                <option value="">{t('expenses.category_account_auto')}</option>
                                                {expenseAccounts.map((a) => <option key={a.code} value={a.code}>{a.code} — {a.name}</option>)}
                                            </select>
                                        </div>
                                    )}
                                    <div className="flex gap-2">
                                        <Button size="sm" onClick={submitCategory} disabled={!categoryForm.name.trim() || categoryLoading} className="flex-1">
                                            {editingCategory ? t('general.save') : <><Plus className="mr-1.5 h-4 w-4" />{t('expenses.add_category')}</>}
                                        </Button>
                                        {editingCategory && <Button variant="outline" size="sm" onClick={cancelEditCategory}>{t('general.cancel')}</Button>}
                                    </div>
                                </div>
                                {categories.length === 0 ? (
                                    <p className="mt-6 text-center text-sm text-gray-500">{t('expenses.no_categories')}</p>
                                ) : (
                                    <ul className="mt-5 divide-y divide-gray-100 rounded-lg border border-gray-200">
                                        {categories.map((category) => (
                                            <li key={category.id} className={cn('group flex items-center gap-3 px-3 py-2', editingCategory?.id === category.id && 'bg-blue-50/60')}>
                                                <span className="h-3 w-3 rounded-full" style={{ backgroundColor: category.color || '#6b7280' }} />
                                                <span className="min-w-0 flex-1 truncate text-sm text-gray-800">{category.name}</span>
                                                {categoryAccounts[category.id] && (
                                                    <span
                                                        className={cn('shrink-0 rounded px-1.5 py-0.5 font-mono text-xs', categoryAccounts[category.id].guessed ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600')}
                                                        title={categoryAccounts[category.id].guessed ? t('expenses.category_account_guessed') : expenseAccounts.find((a) => a.code === categoryAccounts[category.id].code)?.name}
                                                    >
                                                        {categoryAccounts[category.id].code}{categoryAccounts[category.id].guessed ? '?' : ''}
                                                    </span>
                                                )}
                                                <div className="flex gap-0.5 sm:opacity-0 sm:group-hover:opacity-100">
                                                    <IconBtn onClick={() => startEditCategory(category)} title={t('general.edit')}><Pencil className="h-4 w-4" /></IconBtn>
                                                    <IconBtn onClick={() => setDeleteCategory(category)} title={t('general.delete')} danger><Trash2 className="h-4 w-4" /></IconBtn>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Expense Dialog */}
            <Dialog open={expenseDialogOpen} onOpenChange={setExpenseDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editingExpense ? t('expenses.edit_expense') : t('expenses.add_expense')}
                        </DialogTitle>
                        <DialogDescription>
                            {editingExpense ? t('expenses.edit_expense_description') : t('expenses.add_expense_description')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div>
                            <Label className="mb-2 block">{t('expenses.name')}</Label>
                            <Input
                                value={expenseForm.name}
                                onChange={(e) => setExpenseForm({ ...expenseForm, name: e.target.value })}
                            />
                            {expenseErrors.name && (
                                <p className="text-sm text-red-600 mt-1">{expenseErrors.name}</p>
                            )}
                        </div>
                        <div>
                            <Label className="mb-2 block">{t('expenses.description')}</Label>
                            <Input
                                value={expenseForm.description}
                                onChange={(e) => setExpenseForm({ ...expenseForm, description: e.target.value })}
                            />
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label className="mb-2 block">{t('expenses.amount')}</Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={expenseForm.amount}
                                    onChange={(e) => setExpenseForm({ ...expenseForm, amount: e.target.value })}
                                />
                                {expenseErrors.amount && (
                                    <p className="text-sm text-red-600 mt-1">{expenseErrors.amount}</p>
                                )}
                            </div>
                            <div>
                                <Label className="mb-2 block">{t('expenses.date')}</Label>
                                <DateInput
                                    value={expenseForm.date}
                                    onChange={(e) => setExpenseForm({ ...expenseForm, date: e.target.value })}
                               />
                                {expenseErrors.date && (
                                    <p className="text-sm text-red-600 mt-1">{expenseErrors.date}</p>
                                )}
                            </div>
                        </div>
                        <div>
                            <Label className="mb-2 block">{t('expenses.category')}</Label>
                            <Select
                                value={expenseForm.category_id}
                                onValueChange={(val) => setExpenseForm({ ...expenseForm, category_id: val === '__none__' ? '' : val })}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('expenses.no_category')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__none__">{t('expenses.no_category')}</SelectItem>
                                    {categories.map((cat) => (
                                        <SelectItem key={cat.id} value={String(cat.id)}>
                                            {cat.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {costCenters.length > 0 && (
                            <div>
                                <Label className="mb-2 block">{t('cost_centers.single')}</Label>
                                <select className="h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={expenseForm.cost_center_id} onChange={(e) => setExpenseForm({ ...expenseForm, cost_center_id: e.target.value })}>
                                    <option value="">—</option>
                                    {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                                </select>
                            </div>
                        )}
                    </div>
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button variant="outline" onClick={() => setExpenseDialogOpen(false)} disabled={expenseLoading}>
                            {t('general.cancel')}
                        </Button>
                        <Button onClick={submitExpense} loading={expenseLoading}>
                            {editingExpense ? t('general.save') : t('general.create')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Recurring Expense Dialog */}
            <Dialog open={recurringDialogOpen} onOpenChange={setRecurringDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editingRecurring ? t('expenses.edit_recurring') : t('expenses.add_recurring')}
                        </DialogTitle>
                        <DialogDescription>
                            {editingRecurring ? t('expenses.edit_recurring_description') : t('expenses.add_recurring_description')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div>
                            <Label className="mb-2 block">{t('expenses.name')}</Label>
                            <Input
                                value={recurringForm.name}
                                onChange={(e) => setRecurringForm({ ...recurringForm, name: e.target.value })}
                            />
                            {recurringErrors.name && (
                                <p className="text-sm text-red-600 mt-1">{recurringErrors.name}</p>
                            )}
                        </div>
                        <div>
                            <Label className="mb-2 block">{t('expenses.description')}</Label>
                            <Input
                                value={recurringForm.description}
                                onChange={(e) => setRecurringForm({ ...recurringForm, description: e.target.value })}
                            />
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label className="mb-2 block">{t('expenses.amount')}</Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={recurringForm.amount}
                                    onChange={(e) => setRecurringForm({ ...recurringForm, amount: e.target.value })}
                                />
                                {recurringErrors.amount && (
                                    <p className="text-sm text-red-600 mt-1">{recurringErrors.amount}</p>
                                )}
                            </div>
                            <div>
                                <Label className="mb-2 block">{t('expenses.day_of_month')}</Label>
                                <Input
                                    type="number"
                                    min="1"
                                    max="31"
                                    value={recurringForm.day_of_month}
                                    onChange={(e) => setRecurringForm({ ...recurringForm, day_of_month: e.target.value })}
                                />
                                {recurringErrors.day_of_month && (
                                    <p className="text-sm text-red-600 mt-1">{recurringErrors.day_of_month}</p>
                                )}
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label className="mb-2 block">{t('expenses.start_date')}</Label>
                                <DateInput
                                    value={recurringForm.start_date}
                                    onChange={(e) => setRecurringForm({ ...recurringForm, start_date: e.target.value })}
                               />
                                {recurringErrors.start_date && (
                                    <p className="text-sm text-red-600 mt-1">{recurringErrors.start_date}</p>
                                )}
                            </div>
                            <div>
                                <Label className="mb-2 block">{t('expenses.end_date')}</Label>
                                <DateInput
                                    value={recurringForm.end_date}
                                    onChange={(e) => setRecurringForm({ ...recurringForm, end_date: e.target.value })}
                               />
                                {recurringErrors.end_date && (
                                    <p className="text-sm text-red-600 mt-1">{recurringErrors.end_date}</p>
                                )}
                            </div>
                        </div>
                        <div>
                            <Label className="mb-2 block">{t('expenses.category')}</Label>
                            <Select
                                value={recurringForm.category_id}
                                onValueChange={(val) => setRecurringForm({ ...recurringForm, category_id: val === '__none__' ? '' : val })}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('expenses.no_category')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__none__">{t('expenses.no_category')}</SelectItem>
                                    {categories.map((cat) => (
                                        <SelectItem key={cat.id} value={String(cat.id)}>
                                            {cat.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button variant="outline" onClick={() => setRecurringDialogOpen(false)} disabled={recurringLoading}>
                            {t('general.cancel')}
                        </Button>
                        <Button onClick={submitRecurring} loading={recurringLoading}>
                            {editingRecurring ? t('general.save') : t('general.create')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Delete Dialogs */}
            <DeleteConfirmDialog
                open={!!deleteExpense}
                onOpenChange={() => setDeleteExpense(null)}
                title={t('expenses.delete_expense')}
                description={t('expenses.delete_expense_confirm')}
                deleteUrl={deleteExpense ? `/expenses/${deleteExpense.id}` : ''}
            />

            <DeleteConfirmDialog
                open={!!deleteRecurring}
                onOpenChange={() => setDeleteRecurring(null)}
                title={t('expenses.delete_recurring')}
                description={t('expenses.delete_recurring_confirm')}
                deleteUrl={deleteRecurring ? `/expenses/recurring/${deleteRecurring.id}` : ''}
            />

            <DeleteConfirmDialog
                open={!!deleteCategory}
                onOpenChange={() => setDeleteCategory(null)}
                title={t('expenses.delete_category')}
                description={t('expenses.delete_category_confirm')}
                deleteUrl={deleteCategory ? `/expenses/categories/${deleteCategory.id}` : ''}
            />

            {/* Incoming Invoice Dialog */}
            <Dialog open={incomingDialogOpen} onOpenChange={setIncomingDialogOpen}>
                <DialogContent className="max-w-4xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {editingIncoming ? t('expenses.edit_incoming') : t('expenses.add_incoming')}
                        </DialogTitle>
                        <DialogDescription>
                            {editingIncoming ? t('expenses.edit_incoming_description') : t('expenses.add_incoming_description')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div>
                            <Label className="mb-2 block">{t('books.incoming_kind')}</Label>
                            <Select value={incomingForm.kind} onValueChange={(val) => setIncomingForm({ ...incomingForm, kind: val as 'expense' | 'goods' | 'asset' })}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="expense">{t('books.incoming_kind_expense')}</SelectItem>
                                    <SelectItem value="goods">{t('books.incoming_kind_goods')}</SelectItem>
                                    <SelectItem value="asset">{t('books.incoming_kind_asset')}</SelectItem>
                                </SelectContent>
                            </Select>
                            <p className="mt-1 text-xs text-gray-500">{t('books.incoming_kind_hint')}</p>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label className="mb-2 block">{t('documents.document')}</Label>
                                <select className="h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={incomingForm.document_type}
                                    onChange={(e) => setIncomingForm({ ...incomingForm, document_type: e.target.value as 'invoice' | 'credit_note' | 'debit_note' })}>
                                    {(['invoice', 'credit_note', 'debit_note'] as const).map((d) => <option key={d} value={d}>{t(`documents.type_${d}`)}</option>)}
                                </select>
                            </div>
                            <div>
                                <Label className="mb-2 block">{t('documents.vat_regime')}</Label>
                                <select className="h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={incomingForm.vat_regime}
                                    onChange={(e) => setIncomingForm({ ...incomingForm, vat_regime: e.target.value as 'standard' | 'reverse_charge' })}>
                                    <option value="standard">{t('documents.regime_standard')}</option>
                                    <option value="reverse_charge">{t('documents.regime_reverse_in')}</option>
                                </select>
                            </div>
                        </div>
                        {incomingForm.document_type !== 'invoice' && (
                            <div>
                                <Label className="mb-2 block">{t('documents.related_incoming')}</Label>
                                <select className="h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={incomingForm.related_incoming_invoice_id}
                                    onChange={(e) => setIncomingForm({ ...incomingForm, related_incoming_invoice_id: e.target.value })}>
                                    <option value="">—</option>
                                    {incomingInvoices.filter((i) => i.id !== editingIncoming?.id).map((i) => <option key={i.id} value={i.id}>{i.invoice_number || '—'} · {i.supplier_name}</option>)}
                                </select>
                                {incomingForm.document_type === 'credit_note' && <p className="mt-1 text-xs text-gray-500">{t('documents.incoming_credit_hint')}</p>}
                            </div>
                        )}
                        {incomingForm.vat_regime === 'reverse_charge' && (
                            <div>
                                <Label className="mb-2 block">{t('documents.reverse_rate')}</Label>
                                <select className="h-10 w-32 rounded-md border border-gray-200 bg-white px-2 text-sm" value={incomingForm.reverse_charge_rate}
                                    onChange={(e) => setIncomingForm({ ...incomingForm, reverse_charge_rate: e.target.value })}>
                                    {['18', '10', '5'].map((r) => <option key={r} value={r}>{r}%</option>)}
                                </select>
                                <p className="mt-1 text-xs text-gray-500">{t('documents.reverse_in_hint')}</p>
                            </div>
                        )}
                        {incomingForm.kind === 'expense' && categories.length > 0 && (
                            <div>
                                <Label className="mb-2 block">{t('expenses.category')}</Label>
                                <select className="h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={incomingForm.expense_category_id} onChange={(e) => setIncomingForm({ ...incomingForm, expense_category_id: e.target.value })}>
                                    <option value="">{t('expenses.category_none_449')}</option>
                                    {categories.map((c) => <option key={c.id} value={c.id}>{c.name}{categoryAccounts[c.id] ? ` · ${categoryAccounts[c.id].code}` : ''}</option>)}
                                </select>
                            </div>
                        )}
                        {costCenters.length > 0 && (
                            <div>
                                <Label className="mb-2 block">{t('cost_centers.single')}</Label>
                                <select className="h-10 w-full rounded-md border border-gray-200 bg-white px-2 text-sm" value={incomingForm.cost_center_id} onChange={(e) => setIncomingForm({ ...incomingForm, cost_center_id: e.target.value })}>
                                    <option value="">—</option>
                                    {costCenters.map((c) => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}
                                </select>
                            </div>
                        )}
                        <div>
                            <Label className="mb-2 block">{t('expenses.supplier_name')}</Label>
                            <Input
                                value={incomingForm.supplier_name}
                                onChange={(e) => setIncomingForm({ ...incomingForm, supplier_name: e.target.value })}
                            />
                            {incomingErrors.supplier_name && (
                                <p className="text-sm text-red-600 mt-1">{incomingErrors.supplier_name}</p>
                            )}
                        </div>
                        <div>
                            <Label className="mb-2 block">{t('expenses.select_client')}</Label>
                            <Select
                                value={incomingForm.client_id}
                                onValueChange={(val) => setIncomingForm({ ...incomingForm, client_id: val === '__none__' ? '' : val })}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('expenses.no_client')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__none__">{t('expenses.no_client')}</SelectItem>
                                    {clients.map((client) => (
                                        <SelectItem key={client.id} value={String(client.id)}>
                                            {client.company || client.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label className="mb-2 block">{t('expenses.invoice_number')}</Label>
                            <Input
                                value={incomingForm.invoice_number}
                                onChange={(e) => setIncomingForm({ ...incomingForm, invoice_number: e.target.value })}
                            />
                        </div>
                        {/* Line Items */}
                        <div className="border rounded-lg p-3 space-y-3">
                            <div className="flex items-center justify-between">
                                <Label className="text-sm font-medium">{t('expenses.line_items')}</Label>
                                <Button type="button" variant="outline" size="sm" onClick={addIncomingItem} className="gap-1 h-7 text-xs">
                                    <Plus className="w-3 h-3" />
                                    {t('expenses.add_item')}
                                </Button>
                            </div>
                            {incomingForm.items.length > 0 && (
                                <div className="space-y-2">
                                    <div className="grid grid-cols-[2fr_1fr_1fr_80px_1fr_32px] gap-2 text-xs text-gray-500 font-medium px-1">
                                        <span>{t('expenses.item_description')}</span>
                                        <span>{t('expenses.quantity')}</span>
                                        <span>{t('expenses.unit_price')}</span>
                                        <span>{t('expenses.tax_rate')}</span>
                                        <span className="text-right">{t('expenses.item_total')}</span>
                                        <span></span>
                                    </div>
                                    {incomingForm.items.map((item, index) => {
                                        const subtotal = (parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0);
                                        const tax = subtotal * ((parseFloat(item.tax_rate) || 0) / 100);
                                        return (
                                        <div key={index} className="grid grid-cols-[2fr_1fr_1fr_80px_1fr_32px] gap-2 items-center">
                                            <Input
                                                value={item.description}
                                                onChange={(e) => updateIncomingItem(index, 'description', e.target.value)}
                                                placeholder={t('expenses.item_description')}
                                                className="h-8 text-sm"
                                            />
                                            <Input
                                                type="text"
                                                inputMode="decimal"
                                                value={item.quantity}
                                                onChange={(e) => updateIncomingItem(index, 'quantity', e.target.value)}
                                                className="h-9 text-sm"
                                            />
                                            <Input
                                                type="number"
                                                step="0.0001"
                                                min="0"
                                                value={item.unit_price}
                                                onChange={(e) => updateIncomingItem(index, 'unit_price', e.target.value)}
                                                className="h-8 text-sm"
                                            />
                                            <Input
                                                type="number"
                                                step="1"
                                                min="0"
                                                max="100"
                                                value={item.tax_rate}
                                                onChange={(e) => updateIncomingItem(index, 'tax_rate', e.target.value)}
                                                className="h-8 text-sm"
                                            />
                                            <div className="text-sm text-right font-medium text-gray-700">
                                                {formatNumber(subtotal + tax, 2)}
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="h-8 w-8 text-red-500 hover:text-red-700"
                                                onClick={() => removeIncomingItem(index)}
                                            >
                                                <Trash2 className="w-3.5 h-3.5" />
                                            </Button>
                                        </div>
                                        );
                                    })}
                                    <div className="flex justify-end pt-2 border-t text-sm font-semibold text-gray-900 pr-12">
                                        {t('expenses.items_total')}: {formatNumber(incomingItemsTotal, incomingForm.currency === 'MKD' ? 0 : 2)}
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label className="mb-2 block">{t('expenses.amount')}</Label>
                                {incomingForm.items.length > 0 ? (
                                    <div>
                                        <Input
                                            type="number"
                                            value={incomingItemsTotal.toFixed(2)}
                                            disabled
                                            className="mt-0"
                                        />
                                        <p className="text-xs text-gray-400 mt-1">{t('expenses.auto_calculated')}</p>
                                    </div>
                                ) : (
                                    <Input
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        value={incomingForm.amount}
                                        onChange={(e) => setIncomingForm({ ...incomingForm, amount: e.target.value })}
                                    />
                                )}
                                {incomingErrors.amount && (
                                    <p className="text-sm text-red-600 mt-1">{incomingErrors.amount}</p>
                                )}
                            </div>
                            <div>
                                <Label className="mb-2 block">{t('expenses.currency')}</Label>
                                <Select
                                    value={incomingForm.currency}
                                    onValueChange={(val) => setIncomingForm({ ...incomingForm, currency: val })}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="MKD">MKD</SelectItem>
                                        <SelectItem value="EUR">EUR</SelectItem>
                                        <SelectItem value="USD">USD</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label className="mb-2 block">{t('expenses.date')}</Label>
                                <DateInput
                                    value={incomingForm.date}
                                    onChange={(e) => setIncomingForm({ ...incomingForm, date: e.target.value })}
                               />
                                {incomingErrors.date && (
                                    <p className="text-sm text-red-600 mt-1">{incomingErrors.date}</p>
                                )}
                            </div>
                            <div>
                                <Label className="mb-2 block">{t('expenses.due_date')}</Label>
                                <DateInput
                                    value={incomingForm.due_date}
                                    onChange={(e) => setIncomingForm({ ...incomingForm, due_date: e.target.value })}
                               />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label className="mb-2 block">{t('expenses.status')}</Label>
                                <Select
                                    value={incomingForm.status}
                                    onValueChange={(val) => setIncomingForm({
                                        ...incomingForm,
                                        status: val as 'unpaid' | 'paid',
                                        paid_date: val === 'paid' && !incomingForm.paid_date
                                            ? new Date().toISOString().split('T')[0]
                                            : val === 'unpaid' ? '' : incomingForm.paid_date,
                                    })}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="unpaid">{t('expenses.status_unpaid')}</SelectItem>
                                        <SelectItem value="paid">{t('expenses.status_paid')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            {incomingForm.status === 'paid' && (
                                <div>
                                    <Label className="mb-2 block">{t('expenses.paid_date')}</Label>
                                    <DateInput
                                        value={incomingForm.paid_date}
                                        onChange={(e) => setIncomingForm({ ...incomingForm, paid_date: e.target.value })}
                                   />
                                </div>
                            )}
                        </div>
                        <div>
                            <Label className="mb-2 block">{t('expenses.notes')}</Label>
                            <Textarea
                                value={incomingForm.notes}
                                onChange={(e) => setIncomingForm({ ...incomingForm, notes: e.target.value })}
                                rows={3}
                            />
                        </div>
                    </div>
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button variant="outline" onClick={() => setIncomingDialogOpen(false)} disabled={incomingLoading}>
                            {t('general.cancel')}
                        </Button>
                        <Button onClick={submitIncoming} loading={incomingLoading}>
                            {editingIncoming ? t('general.save') : t('general.create')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <DeleteConfirmDialog
                open={!!deleteIncoming}
                onOpenChange={() => setDeleteIncoming(null)}
                title={t('expenses.delete_incoming')}
                description={t('expenses.delete_incoming_confirm')}
                deleteUrl={deleteIncoming ? `/expenses/incoming/${deleteIncoming.id}` : ''}
            />
        </AppLayout>
    );
}
