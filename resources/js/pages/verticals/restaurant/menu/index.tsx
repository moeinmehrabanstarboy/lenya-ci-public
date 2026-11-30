import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { ChefHat, Check, Plus, RotateCcw, Search, Utensils } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type MenuAvailability = 'موجود' | 'ناموجود';
type MenuItem = {
    id: string;
    name: string;
    category: string;
    priceLabel: string;
    availability: MenuAvailability;
    modifiers: string[];
};

const initialMenu: MenuItem[] = [
    { id: 'M-01', name: 'لاته', category: 'قهوه گرم', priceLabel: 'نمونه: ۱۸۵٬۰۰۰ · واحد نامشخص', availability: 'موجود', modifiers: ['شیر جایگزین', 'سیروپ'] },
    { id: 'M-02', name: 'اسپرسو', category: 'قهوه گرم', priceLabel: 'نمونه: ۱۲۰٬۰۰۰ · واحد نامشخص', availability: 'موجود', modifiers: ['تک‌شات', 'دبل‌شات'] },
    { id: 'M-03', name: 'چیزکیک', category: 'دسر', priceLabel: 'نمونه: ۲۲۰٬۰۰۰ · واحد نامشخص', availability: 'ناموجود', modifiers: ['بدون افزودنی'] },
    { id: 'M-04', name: 'پاستا', category: 'غذای اصلی', priceLabel: 'نمونه: ۳۶۰٬۰۰۰ · واحد نامشخص', availability: 'موجود', modifiers: ['سس اضافه', 'پنیر'] },
    { id: 'M-05', name: 'چای', category: 'نوشیدنی', priceLabel: 'نمونه: ۹۰٬۰۰۰ · واحد نامشخص', availability: 'موجود', modifiers: ['قند', 'نبات'] },
];

const categories = ['قهوه گرم', 'نوشیدنی', 'غذای اصلی', 'دسر', 'میان‌وعده'];
type PendingModifier = { itemId: string; value: string } | null;

export default function RestaurantMenu() {
    const [menu, setMenu] = useState(initialMenu);
    const [query, setQuery] = useState('');
    const [category, setCategory] = useState('همه دسته‌ها');
    const [availability, setAvailability] = useState<'همه' | MenuAvailability>('همه');
    const [selectedId, setSelectedId] = useState<string | null>('M-01');
    const [showCreate, setShowCreate] = useState(false);
    const [newName, setNewName] = useState('');
    const [newCategory, setNewCategory] = useState(categories[0]);
    const [newPrice, setNewPrice] = useState('نمونه · واحد نامشخص');
    const [newModifiers, setNewModifiers] = useState('');
    const [pendingCreate, setPendingCreate] = useState<MenuItem | null>(null);
    const [pendingAvailability, setPendingAvailability] = useState<string | null>(null);
    const [modifierInput, setModifierInput] = useState('');
    const [pendingModifier, setPendingModifier] = useState<PendingModifier>(null);
    const [notice, setNotice] = useState('منو و افزودنی‌ها ساختگی‌اند و فقط در همین صفحه تغییر می‌کنند.');
    const [nextId, setNextId] = useState(6);

    const visible = useMemo(() => menu.filter(item =>
        (category === 'همه دسته‌ها' || item.category === category) &&
        (availability === 'همه' || item.availability === availability) &&
        (!query.trim() || [item.name, item.id, item.category, ...item.modifiers].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [menu, query, category, availability]);

    const selected = menu.find(item => item.id === selectedId) ?? null;

    const prepareCreate = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!newName.trim() || !newPrice.trim()) {
            setNotice('نام قلم و برچسب قیمت نمونه را وارد کنید.');
            return;
        }
        const item: MenuItem = {
            id: 'M-NEW-' + nextId,
            name: newName.trim(),
            category: newCategory,
            priceLabel: newPrice.trim(),
            availability: 'موجود',
            modifiers: newModifiers.split(',').map(value => value.trim()).filter(Boolean),
        };
        setPendingCreate(item);
        setNotice('پیش‌نویس قلم منو آماده بازبینی است و هنوز به فهرست اضافه نشده است.');
    };

    const confirmCreate = () => {
        if (!pendingCreate) return;
        setMenu(current => [pendingCreate, ...current]);
        setSelectedId(pendingCreate.id);
        setNextId(value => value + 1);
        setPendingCreate(null);
        setShowCreate(false);
        setNewName('');
        setNewModifiers('');
        setNewPrice('نمونه · واحد نامشخص');
        setNotice('قلم منوی نمونه پس از تأیید به فهرست محلی اضافه شد؛ ذخیره سروری انجام نشد.');
    };

    const confirmAvailabilityChange = () => {
        if (!pendingAvailability) return;
        const item = menu.find(row => row.id === pendingAvailability);
        if (!item) {
            setPendingAvailability(null);
            return;
        }
        const nextAvailability: MenuAvailability = item.availability === 'موجود' ? 'ناموجود' : 'موجود';
        setMenu(current => current.map(row => row.id === item.id ? { ...row, availability: nextAvailability } : row));
        setPendingAvailability(null);
        setNotice('وضعیت «' + item.name + '» در منوی نمونه به «' + nextAvailability + '» تغییر کرد.');
    };

    const prepareModifier = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!selected || !modifierInput.trim()) return;
        setPendingModifier({ itemId: selected.id, value: modifierInput.trim() });
    };

    const confirmModifier = () => {
        if (!pendingModifier) return;
        setMenu(current => current.map(item => item.id === pendingModifier.itemId
            ? { ...item, modifiers: [...item.modifiers, pendingModifier.value] }
            : item));
        setModifierInput('');
        setPendingModifier(null);
        setNotice('افزودنی نمونه فقط به گزینه‌های محلی قلم اضافه شد.');
    };

    const resetDemo = () => {
        setMenu(initialMenu);
        setQuery('');
        setCategory('همه دسته‌ها');
        setAvailability('همه');
        setSelectedId('M-01');
        setShowCreate(false);
        setNewName('');
        setNewCategory(categories[0]);
        setNewPrice('نمونه · واحد نامشخص');
        setNewModifiers('');
        setPendingCreate(null);
        setPendingAvailability(null);
        setModifierInput('');
        setPendingModifier(null);
        setNextId(6);
        setNotice('منو به داده نمونه اولیه بازگشت.');
    };

    return (
        <>
            <Head title="منو و افزودنی‌ها | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">منو و افزودنی‌ها</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">مدیریت قلم منو، دسته‌بندی، گزینه‌های افزودنی و موجود/ناموجود</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button>
                        <Button onClick={() => { setShowCreate(value => !value); setPendingCreate(null); }}><Plus className="size-4" /> قلم جدید</Button>
                    </div>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    اقلام، قیمت‌ها و افزودنی‌ها ساختگی‌اند. هیچ منوی واقعی، recipe، مواد اولیه یا سفارش آشپزخانه تغییر نمی‌کند؛ همه تعامل‌ها در state محلی همین صفحه هستند.
                </div>

                <section className="grid gap-3 sm:grid-cols-3">
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">کل اقلام</p><p className="mt-1 text-2xl font-bold tabular-nums">{menu.length}</p><p className="text-xs text-muted-foreground">قلم نمونه</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">موجود</p><p className="mt-1 text-2xl font-bold tabular-nums">{menu.filter(item => item.availability === 'موجود').length}</p><p className="text-xs text-muted-foreground">در منوی نمونه</p></CardContent></Card>
                    <Card><CardContent className="p-4"><p className="text-sm text-muted-foreground">ناموجود</p><p className="mt-1 text-2xl font-bold tabular-nums">{menu.filter(item => item.availability === 'ناموجود').length}</p><p className="text-xs text-muted-foreground">در منوی نمونه</p></CardContent></Card>
                </section>

                {showCreate ? <Card>
                    <CardHeader><CardTitle>ایجاد قلم منوی نمونه</CardTitle><CardDescription>قلم ابتدا در پیش‌نویس قرار می‌گیرد و بعد از بازبینی به فهرست محلی اضافه می‌شود.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={prepareCreate} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <label className="grid gap-1.5 text-sm font-medium">نام قلم
                                <input required maxLength={100} value={newName} onChange={event => setNewName(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">دسته‌بندی
                                <select value={newCategory} onChange={event => setNewCategory(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{categories.map(option => <option key={option}>{option}</option>)}</select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">برچسب قیمت نمونه
                                <input required maxLength={80} value={newPrice} onChange={event => setNewPrice(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">افزودنی‌ها (با ویرگول جدا کنید)
                                <input value={newModifiers} onChange={event => setNewModifiers(event.target.value)} placeholder="مثلاً پنیر اضافه، سس" className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <div className="flex flex-wrap justify-end gap-2 sm:col-span-2 xl:col-span-4">
                                <Button type="button" variant="outline" onClick={() => { setShowCreate(false); setPendingCreate(null); }}>انصراف</Button>
                                <Button type="submit">بازبینی قلم</Button>
                            </div>
                        </form>
                    </CardContent>
                </Card> : null}

                {pendingCreate ? <Card className="border-primary/40">
                    <CardHeader><CardTitle>بازبینی قلم منو</CardTitle><CardDescription>مشخصات نمونه را قبل از افزودن بررسی کنید.</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 text-sm">
                            <div><p className="text-muted-foreground">نام</p><p className="font-medium">{pendingCreate.name}</p></div>
                            <div><p className="text-muted-foreground">دسته</p><p className="font-medium">{pendingCreate.category}</p></div>
                            <div><p className="text-muted-foreground">قیمت نمونه</p><p className="font-medium">{pendingCreate.priceLabel}</p></div>
                            <div><p className="text-muted-foreground">افزودنی‌ها</p><p className="font-medium">{pendingCreate.modifiers.join('، ') || 'بدون افزودنی'}</p></div>
                        </div>
                        <div className="flex flex-wrap justify-end gap-2"><Button variant="outline" onClick={() => { setPendingCreate(null); setNotice('پیش‌نویس قلم منو لغو شد.'); }}>انصراف از پیش‌نویس</Button><Button onClick={confirmCreate}><Check className="size-4" /> تأیید و افزودن محلی</Button></div>
                    </CardContent>
                </Card> : null}

                <Card>
                    <CardHeader><CardTitle>جست‌وجو و دسته‌بندی</CardTitle><CardDescription>فیلتر محلی روی اقلام نمونه</CardDescription></CardHeader>
                    <CardContent className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی منو و افزودنی" value={query} onChange={event => setQuery(event.target.value)} placeholder="نام، کد یا افزودنی..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <select aria-label="دسته منو" value={category} onChange={event => setCategory(event.target.value)} className="h-10 rounded-md border bg-background px-3 text-sm"><option>همه دسته‌ها</option>{categories.map(option => <option key={option}>{option}</option>)}</select>
                        <select aria-label="وضعیت دسترس‌پذیری منو" value={availability} onChange={event => setAvailability(event.target.value as 'همه' | MenuAvailability)} className="h-10 rounded-md border bg-background px-3 text-sm"><option value="همه">همه وضعیت‌ها</option><option value="موجود">موجود</option><option value="ناموجود">ناموجود</option></select>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><div className="flex flex-wrap items-center justify-between gap-3"><div><CardTitle>اقلام منو</CardTitle><CardDescription>{visible.length} قلم از {menu.length} نمونه</CardDescription></div><Button variant="ghost" size="sm" onClick={() => { setQuery(''); setCategory('همه دسته‌ها'); setAvailability('همه'); }}>پاک‌کردن فیلترها</Button></div></CardHeader>
                    <CardContent>
                        {visible.length ? <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {visible.map(item => <button key={item.id} type="button" aria-pressed={selectedId === item.id} onClick={() => { setSelectedId(item.id); setPendingAvailability(null); setPendingModifier(null); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === item.id ? 'border-primary bg-muted/30' : '')}>
                                <div className="flex items-start justify-between gap-2"><div className="flex items-center gap-2"><div className="rounded-lg bg-muted p-2"><Utensils className="size-4" /></div><div><h3 className="font-semibold">{item.name}</h3><p className="text-xs text-muted-foreground">{item.category} · {item.id}</p></div></div><Badge variant={item.availability === 'موجود' ? 'secondary' : 'outline'}>{item.availability}</Badge></div>
                                <p className="mt-4 text-sm font-medium tabular-nums">{item.priceLabel}</p><p className="mt-2 text-xs text-muted-foreground">افزودنی‌ها: {item.modifiers.join('، ') || 'بدون افزودنی'}</p>
                            </button>)}
                        </div> : <div className="rounded-lg border border-dashed p-8 text-center"><ChefHat className="mx-auto size-7 text-muted-foreground" /><p className="mt-2 font-medium">قلمی پیدا نشد</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید یا یک قلم نمونه جدید بسازید.</p></div>}
                    </CardContent>
                </Card>

                {selected ? <Card>
                    <CardHeader><CardTitle>جزئیات {selected.name}</CardTitle><CardDescription>{selected.category} · {selected.availability} · {selected.priceLabel}</CardDescription></CardHeader>
                    <CardContent className="space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="font-semibold">افزودنی‌ها و انتخاب‌ها</h3><Badge variant="outline">{selected.modifiers.length} گزینه نمونه</Badge></div>
                        {selected.modifiers.length ? <ul className="flex flex-wrap gap-2">{selected.modifiers.map((modifier, index) => <li key={index} className="rounded-full border px-3 py-1.5 text-sm">{modifier}</li>)}</ul> : <p className="text-sm text-muted-foreground">برای این قلم افزودنی نمونه‌ای تعریف نشده است.</p>}
                        <form onSubmit={prepareModifier} className="grid gap-2 sm:grid-cols-[1fr_auto]">
                            <label className="grid gap-1.5 text-sm font-medium">افزودن گزینه نمونه
                                <input maxLength={80} value={modifierInput} onChange={event => setModifierInput(event.target.value)} placeholder="مثلاً شیر جو دوسر" className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <div className="flex items-end"><Button type="submit" disabled={!modifierInput.trim()}><Plus className="size-4" /> آماده‌سازی افزودنی</Button></div>
                        </form>
                        {pendingModifier?.itemId === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید افزودنی">
                            <p className="text-sm">گزینه «{pendingModifier.value}» به قلم «{selected.name}» اضافه شود؟</p>
                            <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmModifier}>تأیید افزودنی محلی</Button><Button size="sm" variant="outline" onClick={() => setPendingModifier(null)}>انصراف</Button></div>
                        </div> : null}
                        {pendingAvailability === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید تغییر موجودی منو">
                            <p className="text-sm">وضعیت «{selected.name}» از «{selected.availability}» به «{selected.availability === 'موجود' ? 'ناموجود' : 'موجود'}» تغییر کند؟</p>
                            <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmAvailabilityChange}>تأیید تغییر وضعیت</Button><Button size="sm" variant="outline" onClick={() => setPendingAvailability(null)}>انصراف</Button></div>
                        </div> : <Button size="sm" variant="outline" onClick={() => setPendingAvailability(selected.id)}>درخواست تغییر موجود/ناموجود</Button>}
                    </CardContent>
                </Card> : null}

                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
                <p className="text-xs leading-5 text-muted-foreground">در اتصال واقعی، دسته، modifier group، گزینه اجباری/اختیاری، قیمت، دسترس‌پذیری و recipe از قرارداد سرور دریافت می‌شوند؛ تغییر منو نیازمند مجوز، revision، audit و کنترل اثر سفارش‌های باز است.</p>
            </main>
        </>
    );
}
