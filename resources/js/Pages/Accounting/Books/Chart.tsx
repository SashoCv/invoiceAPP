import { FormEventHandler, useMemo, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/AppLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { cn, formatDate } from '@/lib/utils';
import { RefreshCw } from 'lucide-react';
import { DateInput } from '@/Components/ui/date-input';

interface Account { id: number; code: string; name: string; class: number; group_code: string; is_custom: boolean }
interface Props {
    accounts: Account[];
    meta: { classes: Record<string, string>; groups: Record<string, string> };
    mapping: Record<string, string>;
    defaults: Record<string, string>;
    settings: { books_from: string | null; locked_until: string | null; posted_at: string | null };
}

export default function Chart({ accounts, meta, mapping, defaults, settings }: Props) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const newAccount = useForm({ code: '', name: '' });
    const settingsForm = useForm({ books_from: settings.books_from ?? '', locked_until: settings.locked_until ?? '', mapping });
    const names = useMemo(() => Object.fromEntries(accounts.map((a) => [a.code, a.name])), [accounts]);

    const filtered = accounts.filter((a) => !query || a.code.startsWith(query) || a.name.toLowerCase().includes(query.toLowerCase()));
    const addAccount: FormEventHandler = (e) => {
        e.preventDefault();
        newAccount.post('/accounting/chart/accounts', { preserveScroll: true, onSuccess: () => newAccount.reset() });
    };

    let lastClass = -1;
    let lastGroup = '';

    return (
        <AppLayout>
            <Head title={t('books.chart_title')} />
            <h1 className="text-2xl font-bold text-gray-900">{t('books.chart_title')}</h1>
            <p className="mb-6 mt-1 text-sm text-gray-500">{t('books.chart_hint')}</p>

            <div className="grid gap-6 lg:grid-cols-5">
                <div className="space-y-4 lg:col-span-3">
                    <Card>
                        <CardContent className="pt-6">
                            <form onSubmit={addAccount} className="flex flex-wrap items-end gap-2">
                                <div>
                                    <Label>{t('books.code')}</Label>
                                    <Input className="mt-1 w-28" placeholder="1201" value={newAccount.data.code} onChange={(e) => newAccount.setData('code', e.target.value)} error={newAccount.errors.code} />
                                </div>
                                <div className="flex-1">
                                    <Label>{t('books.name')}</Label>
                                    <Input className="mt-1" value={newAccount.data.name} onChange={(e) => newAccount.setData('name', e.target.value)} error={newAccount.errors.name} />
                                </div>
                                <Button type="submit" disabled={newAccount.processing}>{t('books.add_account')}</Button>
                            </form>
                        </CardContent>
                    </Card>
                    <Input placeholder={t('books.search')} value={query} onChange={(e) => setQuery(e.target.value)} />
                    <Card>
                        <CardContent className="max-h-[70vh] overflow-y-auto p-0 text-sm">
                            {filtered.map((a) => {
                                const headers = [];
                                if (a.class !== lastClass) {
                                    lastClass = a.class;
                                    headers.push(<div key={`c${a.class}`} className="sticky top-0 bg-gray-100 px-4 py-2 text-xs font-bold uppercase text-gray-700">{t('books.class')} {a.class} — {meta.classes[a.class]}</div>);
                                }
                                if (a.group_code !== lastGroup) {
                                    lastGroup = a.group_code;
                                    headers.push(<div key={`g${a.group_code}`} className="bg-gray-50 px-4 py-1 text-xs font-semibold text-gray-600">{a.group_code} — {meta.groups[a.group_code]}</div>);
                                }
                                return (
                                    <div key={a.id}>
                                        {headers}
                                        <div className={cn('flex gap-3 border-b px-4 py-1', a.is_custom && 'pl-8')}>
                                            <span className="w-16 font-mono">{a.code}</span>
                                            <span className="flex-1 text-gray-700">{a.name}</span>
                                            {a.is_custom && <span className="text-xs text-gray-400">{t('books.custom')}</span>}
                                        </div>
                                    </div>
                                );
                            })}
                        </CardContent>
                    </Card>
                </div>

                <div className="space-y-4 lg:col-span-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('books.mapping_title')}</CardTitle>
                            {settings.posted_at && <CardDescription>{t('books.posted_at')}: {formatDate(settings.posted_at)}</CardDescription>}
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <Label>{t('books.books_from')}</Label>
                                    <DateInput className="mt-1" value={settingsForm.data.books_from} onChange={(e) => settingsForm.setData('books_from', e.target.value)} />
                                </div>
                                <div>
                                    <Label>{t('books.locked_until')}</Label>
                                    <DateInput className="mt-1" value={settingsForm.data.locked_until} onChange={(e) => settingsForm.setData('locked_until', e.target.value)} />
                                </div>
                                <p className="col-span-2 text-xs text-gray-500">{t('books.books_from_hint')} {t('books.locked_until_hint')}</p>
                            </div>
                            <div className="max-h-[50vh] space-y-1.5 overflow-y-auto pr-1">
                                {Object.keys(defaults).map((k) => (
                                    <div key={k} className="grid grid-cols-5 items-center gap-2 text-sm">
                                        <span className="col-span-3 text-gray-600">{t(`books.map_${k}`)}</span>
                                        <Input
                                            list="chart-accounts"
                                            className={cn('h-8 font-mono', settingsForm.data.mapping[k] !== defaults[k] && 'border-blue-400')}
                                            value={settingsForm.data.mapping[k] ?? ''}
                                            onChange={(e) => settingsForm.setData('mapping', { ...settingsForm.data.mapping, [k]: e.target.value })}
                                            title={names[settingsForm.data.mapping[k]] ?? ''}
                                        />
                                        <span className="truncate text-[11px] text-gray-400">{names[settingsForm.data.mapping[k]] ?? '—'}</span>
                                    </div>
                                ))}
                                <datalist id="chart-accounts">{accounts.map((a) => <option key={a.code} value={a.code}>{a.name}</option>)}</datalist>
                            </div>
                            <div className="flex justify-between">
                                <Button variant="outline" onClick={() => router.post('/accounting/repost', {}, { preserveScroll: true })}><RefreshCw className="mr-2 h-4 w-4" />{t('books.repost')}</Button>
                                <Button onClick={() => settingsForm.put('/accounting/chart/settings', { preserveScroll: true })} disabled={settingsForm.processing}>{t('books.save')}</Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
