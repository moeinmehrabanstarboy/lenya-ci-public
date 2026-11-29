import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Branch = {
    id: number;
    name: string;
    code: string;
    phone: string | null;
    email: string | null;
    country_code: string;
    province: string | null;
    city: string | null;
    address: string | null;
    postal_code: string | null;
    is_main: boolean;
    status: string;
};

type Props = {
    workspace: { id: number; name: string; organization: string };
    branches: Branch[];
};

type BranchForm = {
    name: string;
    code: string;
    phone: string;
    email: string;
    country_code: string;
    province: string;
    city: string;
    address: string;
    postal_code: string;
    is_main: boolean;
    status: string;
};

const defaults: BranchForm = {
    name: '', code: '', phone: '', email: '',
    country_code: 'IR', province: '', city: '',
    address: '', postal_code: '', is_main: false,
    status: 'active',
};

export default function WorkspaceBranches({ workspace, branches }: Props) {
    const [editing, setEditing] = useState<Branch | null>(null);
    const form = useForm<BranchForm>(defaults);

    function submit(event: FormEvent) {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(null);
                form.reset();
            },
        };

        if (editing) {
            form.put(`/branches/${editing.id}`, options);
        } else {
            form.post(`/workspaces/${workspace.id}/branches`, options);
        }
    }

    function edit(branch: Branch) {
        setEditing(branch);
        form.setData({
            name: branch.name,
            code: branch.code,
            phone: branch.phone ?? '',
            email: branch.email ?? '',
            country_code: branch.country_code,
            province: branch.province ?? '',
            city: branch.city ?? '',
            address: branch.address ?? '',
            postal_code: branch.postal_code ?? '',
            is_main: branch.is_main,
            status: branch.status,
        });
        form.clearErrors();
    }

    function cancelEdit() {
        setEditing(null);
        form.reset();
        form.clearErrors();
    }

    function remove(branch: Branch) {
        if (!window.confirm(`شعبه «${branch.name}» حذف شود؟`)) return;

        router.delete(`/branches/${branch.id}`, {
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title={`شعب ${workspace.name}`} />

            <div className="mx-auto max-w-5xl space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <Link href="/dashboard" className="mb-3 flex items-center gap-2 text-sm text-muted-foreground">
                            <ArrowRight className="size-4" />
                            بازگشت به داشبورد
                        </Link>
                        <h1 className="text-2xl font-bold">مدیریت شعب</h1>
                        <p className="text-sm text-muted-foreground">
                            {workspace.name} ـ {workspace.organization}
                        </p>
                    </div>
                </div>

                <section className="rounded-xl border p-5">
                    <h2 className="mb-4 font-semibold">
                        {editing ? 'ویرایش شعبه' : 'افزودن شعبه'}
                    </h2>

                    <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
                        {([
                            ['name', 'نام شعبه'],
                            ['code', 'کد شعبه'],
                            ['phone', 'تلفن'],
                            ['email', 'ایمیل'],
                            ['country_code', 'کد کشور'],
                            ['province', 'استان'],
                            ['city', 'شهر'],
                            ['postal_code', 'کد پستی'],
                        ] as const).map(([key, label]) => (
                            <div key={key} className="space-y-2">
                                <Label htmlFor={key}>{label}</Label>
                                <Input
                                    id={key}
                                    value={form.data[key]}
                                    onChange={(e) => form.setData(key, e.target.value)}
                                    required={key === 'name' || key === 'code'}
                                    type={key === 'email' ? 'email' : 'text'}
                                />
                                <InputError message={form.errors[key]} />
                            </div>
                        ))}

                        <div className="space-y-2 md:col-span-2">
                            <Label htmlFor="address">نشانی</Label>
                            <Input
                                id="address"
                                value={form.data.address}
                                onChange={(e) => form.setData('address', e.target.value)}
                            />
                            <InputError message={form.errors.address} />
                        </div>

                        <div className="flex flex-wrap items-center gap-5 md:col-span-2">
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_main}
                                    onChange={(e) => form.setData('is_main', e.target.checked)}
                                />
                                شعبه اصلی
                            </label>

                            <select
                                className="rounded-md border bg-background px-3 py-2 text-sm"
                                value={form.data.status}
                                onChange={(e) => form.setData('status', e.target.value)}
                            >
                                <option value="active">فعال</option>
                                <option value="inactive">غیرفعال</option>
                            </select>
                        </div>

                        <div className="flex gap-2 md:col-span-2">
                            <Button type="submit" disabled={form.processing}>
                                {editing ? 'ذخیره تغییرات' : <><Plus className="ml-2 size-4" /> ایجاد شعبه</>}
                            </Button>
                            {editing && (
                                <Button type="button" variant="outline" onClick={cancelEdit}>
                                    انصراف
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">فهرست شعب ({branches.length})</h2>

                    {branches.length === 0 && (
                        <p className="rounded-xl border p-6 text-center text-sm text-muted-foreground">
                            هنوز شعبه‌ای ثبت نشده است.
                        </p>
                    )}

                    {branches.map((branch) => (
                        <div key={branch.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4">
                            <div>
                                <div className="flex flex-wrap items-center gap-2 font-medium">
                                    {branch.name}
                                    {branch.is_main && <span className="text-xs text-primary">شعبه اصلی</span>}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    کد: {branch.code} · {branch.city || 'بدون شهر'} · {branch.status === 'active' ? 'فعال' : 'غیرفعال'}
                                </p>
                            </div>

                            <div className="flex gap-2">
                                <Button size="sm" variant="outline" onClick={() => edit(branch)}>
                                    <Pencil className="ml-1 size-4" /> ویرایش
                                </Button>
                                <Button
                                    size="sm"
                                    variant="destructive"
                                    disabled={branch.is_main}
                                    onClick={() => remove(branch)}
                                >
                                    <Trash2 className="ml-1 size-4" /> حذف
                                </Button>
                            </div>
                        </div>
                    ))}
                </section>
            </div>
        </>
    );
}