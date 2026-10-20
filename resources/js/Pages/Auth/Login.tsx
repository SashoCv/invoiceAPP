import { FormEventHandler, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Components/GuestLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { ArrowRight, CheckCircle2, Eye, EyeOff, Lock, Mail } from 'lucide-react';

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const [showPassword, setShowPassword] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <GuestLayout>
            <Head title="Најава" />

            <div className="mb-7">
                <h1 className="text-2xl font-semibold tracking-tight text-gray-900">Најавете се</h1>
                <p className="mt-1.5 text-sm text-gray-500">Добредојдовте назад. Внесете ги податоците за вашата сметка.</p>
            </div>

            {status && (
                <div className="mb-6 flex items-start gap-2 rounded-lg border border-green-200 bg-green-50 px-3.5 py-3 text-sm text-green-800">
                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{status}</span>
                </div>
            )}

            <form onSubmit={submit} className="space-y-5">
                <div>
                    <Label htmlFor="email" className="text-sm font-medium text-gray-700">Е-пошта</Label>
                    <div className="relative mt-1.5">
                        <Mail className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-gray-400" />
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            inputMode="email"
                            value={data.email}
                            className="h-10 pl-10"
                            placeholder="ime@firma.mk"
                            autoComplete="username"
                            autoFocus
                            onChange={(e) => setData('email', e.target.value)}
                            error={errors.email}
                        />
                    </div>
                </div>

                <div>
                    <div className="flex items-center justify-between">
                        <Label htmlFor="password" className="text-sm font-medium text-gray-700">Лозинка</Label>
                        {canResetPassword && (
                            <Link href="/forgot-password" className="text-xs font-medium text-blue-600 hover:text-blue-700">
                                Заборавена лозинка?
                            </Link>
                        )}
                    </div>
                    <div className="relative mt-1.5">
                        <Lock className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-gray-400" />
                        <Input
                            id="password"
                            type={showPassword ? 'text' : 'password'}
                            name="password"
                            value={data.password}
                            className="h-10 pl-10 pr-10"
                            placeholder="Внесете ја лозинката"
                            autoComplete="current-password"
                            onChange={(e) => setData('password', e.target.value)}
                            error={errors.password}
                        />
                        <button
                            type="button"
                            onClick={() => setShowPassword((v) => !v)}
                            className="absolute right-1 top-1 flex h-8 w-8 items-center justify-center rounded-md text-gray-400 hover:bg-gray-100 hover:text-gray-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                            aria-label={showPassword ? 'Сокриј ја лозинката' : 'Прикажи ја лозинката'}
                        >
                            {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                        </button>
                    </div>
                </div>

                <div className="flex items-center">
                    <Checkbox
                        id="remember"
                        checked={data.remember}
                        onCheckedChange={(checked) => setData('remember', checked as boolean)}
                    />
                    <Label htmlFor="remember" className="ml-2 cursor-pointer text-sm font-normal text-gray-600">
                        Запомни ме на овој уред
                    </Label>
                </div>

                <Button className="w-full" size="lg" disabled={processing} loading={processing}>
                    Најави се
                    {!processing && <ArrowRight className="ml-1.5 h-4 w-4" />}
                </Button>
            </form>

            <div className="mt-7 border-t border-gray-100 pt-6 text-center text-sm text-gray-500">
                Немате сметка?{' '}
                <Link href="/register" className="font-medium text-blue-600 hover:text-blue-700">
                    Креирајте сметка
                </Link>
            </div>
        </GuestLayout>
    );
}
