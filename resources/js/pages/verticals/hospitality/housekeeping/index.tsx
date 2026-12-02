import { Head } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { ClipboardCheck, RotateCcw, Search, Wrench } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type TaskState = 'در انتظار' | 'در حال انجام' | 'منتظر بازرسی' | 'تکمیل‌شده';
type TaskKind = 'نظافت' | 'بازرسی' | 'تعمیرات';
type Task = {
    id: string;
    room: string;
    title: string;
    kind: TaskKind;
    assignee: string;
    priority: 'عادی' | 'بالا';
    state: TaskState;
    history: string[];
};
type PendingAction = { id: string; next: TaskState } | null;

const initialTasks: Task[] = [
    { id: 'HK-021', room: '۲۰۱', title: 'نظافت کامل اتاق', kind: 'نظافت', assignee: 'تیم نمونه A', priority: 'عادی', state: 'در حال انجام', history: ['وظیفه نمونه به تیم A تخصیص یافت', 'کار نمونه شروع شد'] },
    { id: 'HK-020', room: '۱۰۱', title: 'بازرسی پس از خروج', kind: 'بازرسی', assignee: 'تیم نمونه B', priority: 'بالا', state: 'در انتظار', history: ['وظیفه نمونه ایجاد شد'] },
    { id: 'MT-008', room: '۳۰۱', title: 'بررسی سیستم تهویه', kind: 'تعمیرات', assignee: 'تعمیرات نمونه', priority: 'بالا', state: 'منتظر بازرسی', history: ['کار تعمیر نمونه انجام و برای بررسی ارجاع شد'] },
    { id: 'HK-019', room: '۳۰۲', title: 'آماده‌سازی اتاق', kind: 'نظافت', assignee: 'تیم نمونه A', priority: 'عادی', state: 'تکمیل‌شده', history: ['وظیفه نمونه تکمیل شد'] },
];

const filters: Array<'همه' | TaskState> = ['همه', 'در انتظار', 'در حال انجام', 'منتظر بازرسی', 'تکمیل‌شده'];
const rooms = ['۱۰۱', '۱۰۲', '۲۰۱', '۲۰۲', '۳۰۱', '۳۰۲'];
const teams = ['تیم نمونه A', 'تیم نمونه B', 'تعمیرات نمونه'];

export default function HospitalityHousekeeping() {
    const [tasks, setTasks] = useState(initialTasks);
    const [state, setState] = useState<'همه' | TaskState>('همه');
    const [query, setQuery] = useState('');
    const [showForm, setShowForm] = useState(false);
    const [room, setRoom] = useState(rooms[0]);
    const [title, setTitle] = useState('');
    const [kind, setKind] = useState<TaskKind>('نظافت');
    const [assignee, setAssignee] = useState(teams[0]);
    const [priority, setPriority] = useState<'عادی' | 'بالا'>('عادی');
    const [description, setDescription] = useState('');
    const [nextId, setNextId] = useState(22);
    const [selectedId, setSelectedId] = useState<string | null>('HK-021');
    const [pendingAction, setPendingAction] = useState<PendingAction>(null);
    const [newAssignee, setNewAssignee] = useState(teams[0]);
    const [pendingAssignment, setPendingAssignment] = useState(false);
    const [notice, setNotice] = useState('وظایف، اتاق‌ها و مسئولان ساختگی‌اند؛ وضعیت اتاق واقعی تغییر نمی‌کند.');

    const rows = useMemo(() => tasks.filter(item =>
        (state === 'همه' || item.state === state) &&
        (!query.trim() || [item.id, item.room, item.title, item.assignee, item.kind].some(value =>
            value.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        )),
    ), [tasks, state, query]);

    const selected = tasks.find(item => item.id === selectedId) ?? null;
    const counts = filters.slice(1).map(value => ({ label: value, count: tasks.filter(item => item.state === value).length }));

    const createTask = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!title.trim() || (kind === 'تعمیرات' && !description.trim())) {
            setNotice(kind === 'تعمیرات' ? 'عنوان کار و شرح مشکل تعمیراتی را وارد کنید.' : 'عنوان وظیفه را وارد کنید.');
            return;
        }

        const id = (kind === 'تعمیرات' ? 'MT-' : 'HK-') + String(nextId).padStart(3, '0');
        const item: Task = {
            id,
            room,
            title: title.trim(),
            kind,
            assignee,
            priority,
            state: 'در انتظار',
            history: ['وظیفه نمونه ایجاد شد', 'مسئول نمونه: ' + assignee, ...(description.trim() ? ['یادداشت نمونه: ' + description.trim()] : [])],
        };

        setTasks(current => [item, ...current]);
        setSelectedId(id);
        setNextId(value => value + 1);
        setTitle('');
        setDescription('');
        setShowForm(false);
        setState('همه');
        setQuery('');
        setNotice('وظیفه نمونه ' + id + ' به فهرست محلی اضافه شد؛ اتاق تغییر وضعیت نداده است.');
    };

    const confirmAction = () => {
        if (!pendingAction) return;
        const task = tasks.find(item => item.id === pendingAction.id);
        if (!task) {
            setPendingAction(null);
            return;
        }

        const allowed = (task.state === 'در انتظار' && pendingAction.next === 'در حال انجام')
            || (task.state === 'در حال انجام' && pendingAction.next === 'منتظر بازرسی')
            || (task.state === 'منتظر بازرسی' && pendingAction.next === 'تکمیل‌شده');

        if (!allowed) {
            setNotice('این انتقال وضعیت در سناریوی فعلی مجاز نیست.');
            setPendingAction(null);
            return;
        }

        const historyEntry = 'وضعیت نمونه به «' + pendingAction.next + '» تغییر کرد';
        setTasks(current => current.map(item => item.id === task.id
            ? { ...item, state: pendingAction.next, history: [...item.history, historyEntry] }
            : item));
        setNotice('وظیفه نمونه ' + task.id + ' به «' + pendingAction.next + '» رفت؛ وضعیت اتاق یا سرویس واقعی تغییر نکرد.');
        setPendingAction(null);
    };

    const confirmAssignment = () => {
        if (!selected || !newAssignee.trim() || selected.state === 'تکمیل‌شده') return;
        setTasks(current => current.map(item => item.id === selected.id
            ? { ...item, assignee: newAssignee, history: [...item.history, 'مسئول نمونه به ' + newAssignee + ' تغییر کرد'] }
            : item));
        setPendingAssignment(false);
        setNotice('مسئول وظیفه نمونه ' + selected.id + ' در پیش‌نمایش تغییر کرد.');
    };

    const resetDemo = () => {
        setTasks(initialTasks);
        setState('همه');
        setQuery('');
        setShowForm(false);
        setRoom(rooms[0]);
        setTitle('');
        setKind('نظافت');
        setAssignee(teams[0]);
        setPriority('عادی');
        setDescription('');
        setNextId(22);
        setSelectedId('HK-021');
        setPendingAction(null);
        setNewAssignee(teams[0]);
        setPendingAssignment(false);
        setNotice('تابلوی خانه‌داری به داده نمونه اولیه بازگشت.');
    };

    const nextState: TaskState | null = selected?.state === 'در انتظار' ? 'در حال انجام'
        : selected?.state === 'در حال انجام' ? 'منتظر بازرسی'
        : selected?.state === 'منتظر بازرسی' ? 'تکمیل‌شده'
        : null;

    return (
        <>
            <Head title="خانه‌داری و نگهداری | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2"><h1 className="text-2xl font-bold">خانه‌داری و نگهداری</h1><Badge variant="outline">نمونه نمایشی</Badge></div>
                        <p className="mt-2 text-sm text-muted-foreground">تابلوی کارهای نظافت، بازرسی و تعمیرات با گردش وضعیت و مسئولیت</p>
                    </div>
                    <div className="flex flex-wrap gap-2"><Button variant="outline" onClick={resetDemo}><RotateCcw className="size-4" /> بازنشانی سناریو</Button><Button onClick={() => setShowForm(value => !value)}><ClipboardCheck className="size-4" /> وظیفه جدید</Button></div>
                </header>

                <div className="rounded-xl border border-dashed bg-muted/30 p-4 text-sm leading-6 text-muted-foreground">
                    وظایف، کارکنان و اتاق‌ها ساختگی‌اند. تکمیل کار فقط در سناریوی محلی ثبت می‌شود و اتاق خودکار آماده فروش، آزاد یا قابل تخصیص نمی‌شود.
                </div>

                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="خلاصه وظایف نمونه">
                    {counts.map(item => <Card key={item.label}><CardContent className="p-4"><p className="text-sm text-muted-foreground">{item.label}</p><p className="mt-1 text-2xl font-bold tabular-nums">{item.count}</p><p className="text-xs text-muted-foreground">وظیفه نمونه</p></CardContent></Card>)}
                </section>

                {showForm ? <Card>
                    <CardHeader><CardTitle>ایجاد وظیفه خانه‌داری/نگهداری</CardTitle><CardDescription>نوع کار، اتاق، مسئول و اولویت را انتخاب کنید؛ تغییر فقط محلی است.</CardDescription></CardHeader>
                    <CardContent>
                        <form onSubmit={createTask} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            <label className="grid gap-1.5 text-sm font-medium">نوع کار
                                <select value={kind} onChange={event => setKind(event.target.value as TaskKind)} className="h-10 rounded-md border bg-background px-3 font-normal"><option>نظافت</option><option>بازرسی</option><option>تعمیرات</option></select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">اتاق
                                <select value={room} onChange={event => setRoom(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{rooms.map(value => <option key={value}>{value}</option>)}</select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">مسئول نمونه
                                <select value={assignee} onChange={event => setAssignee(event.target.value)} className="h-10 rounded-md border bg-background px-3 font-normal">{teams.map(value => <option key={value}>{value}</option>)}</select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium sm:col-span-2 xl:col-span-1">عنوان وظیفه
                                <input required maxLength={100} value={title} onChange={event => setTitle(event.target.value)} placeholder="مثلاً نظافت پس از خروج" className="h-10 rounded-md border bg-background px-3 font-normal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">اولویت
                                <select value={priority} onChange={event => setPriority(event.target.value as 'عادی' | 'بالا')} className="h-10 rounded-md border bg-background px-3 font-normal"><option>عادی</option><option>بالا</option></select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium sm:col-span-2 xl:col-span-3">شرح مشکل یا یادداشت (برای تعمیرات الزامی)
                                <input value={description} onChange={event => setDescription(event.target.value)} maxLength={240} placeholder="شرح کار یا مشکل نمونه..." className="h-10 rounded-md border bg-background px-3 font-normal" />
                            </label>
                            <div className="flex flex-wrap justify-end gap-2 sm:col-span-2 xl:col-span-3"><Button type="button" variant="outline" onClick={() => setShowForm(false)}>انصراف</Button><Button type="submit">ایجاد وظیفه نمونه</Button></div>
                        </form>
                    </CardContent>
                </Card> : null}

                <Card>
                    <CardHeader><CardTitle>فهرست وظایف</CardTitle><CardDescription>جست‌وجو با اتاق، شناسه، نوع کار یا مسئول نمونه</CardDescription></CardHeader>
                    <CardContent className="space-y-3">
                        <div className="relative"><Search className="absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><input aria-label="جست‌وجوی وظیفه" value={query} onChange={event => setQuery(event.target.value)} placeholder="اتاق، وظیفه یا مسئول..." className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" /></div>
                        <div className="flex flex-wrap gap-2" aria-label="فیلتر وضعیت وظیفه">{filters.map(value => <Button key={value} size="sm" variant={state === value ? 'default' : 'outline'} aria-pressed={state === value} onClick={() => setState(value)}>{value}</Button>)}</div>
                        {rows.length ? <div className="grid gap-3 lg:grid-cols-2">
                            {rows.map(item => <button key={item.id} type="button" aria-pressed={selectedId === item.id} onClick={() => { setSelectedId(item.id); setPendingAction(null); setPendingAssignment(false); }} className={'rounded-xl border p-4 text-right transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ' + (selectedId === item.id ? 'border-primary bg-muted/30' : '')}>
                                <div className="flex flex-wrap items-start justify-between gap-2"><div><p dir="ltr" className="text-left text-sm font-semibold">{item.id}</p><h3 className="mt-1 font-medium">{item.title}</h3></div><Badge variant="outline">{item.state}</Badge></div>
                                <div className="mt-3 grid grid-cols-2 gap-3 text-sm">
                                    <div><p className="text-xs text-muted-foreground">اتاق</p><p className="mt-1">{item.room}</p></div>
                                    <div><p className="text-xs text-muted-foreground">نوع کار</p><p className="mt-1">{item.kind}</p></div>
                                    <div><p className="text-xs text-muted-foreground">مسئول</p><p className="mt-1">{item.assignee}</p></div>
                                    <div><p className="text-xs text-muted-foreground">اولویت</p><p className="mt-1">{item.priority}</p></div>
                                </div>
                            </button>)}
                        </div> : <div className="rounded-lg border border-dashed p-8 text-center"><p className="font-medium">وظیفه‌ای مطابق فیلترها پیدا نشد.</p><p className="mt-1 text-sm text-muted-foreground">فیلترها را تغییر دهید یا یک وظیفه نمونه بسازید.</p><Button className="mt-3" size="sm" variant="outline" onClick={() => { setQuery(''); setState('همه'); }}>پاک‌کردن فیلترها</Button></div>}
                    </CardContent>
                </Card>

                {selected ? <Card>
                    <CardHeader><CardTitle>جزئیات {selected.id}</CardTitle><CardDescription>اتاق {selected.room} · {selected.kind} · {selected.state}</CardDescription></CardHeader>
                    <CardContent className="space-y-4">
                        {nextState ? <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/40 p-3">
                            <div><p className="text-sm font-medium">مرحله بعدی</p><p className="mt-1 text-xs text-muted-foreground">{selected.state} ← {nextState}</p></div>
                            <Button size="sm" onClick={() => setPendingAction({ id: selected.id, next: nextState })}>{nextState === 'در حال انجام' ? 'شروع کار' : nextState === 'منتظر بازرسی' ? 'ارسال برای بازرسی' : 'تأیید نهایی وظیفه'}</Button>
                        </div> : <p className="text-sm text-muted-foreground">این وظیفه تکمیل شده است.</p>}
                        {pendingAction?.id === selected.id ? <div className="rounded-lg border border-primary/30 bg-muted/40 p-3" role="group" aria-label="تأیید انتقال وظیفه">
                            <p className="text-sm">تغییر وضعیت وظیفه به «{pendingAction.next}» تأیید شود؟</p>
                            <p className="mt-1 text-xs text-muted-foreground">این تأیید فقط در سناریوی محلی اعمال می‌شود.</p>
                            <div className="mt-3 flex flex-wrap gap-2"><Button size="sm" onClick={confirmAction}>تأیید تغییر وضعیت</Button><Button size="sm" variant="outline" onClick={() => setPendingAction(null)}>انصراف</Button></div>
                        </div> : null}

                        {selected.state !== 'تکمیل‌شده' ? <div className="rounded-lg border p-3">
                            <p className="text-sm font-medium">تغییر مسئول نمونه</p>
                            <div className="mt-2 flex flex-wrap gap-2">
                                <select aria-label="مسئول جدید" value={newAssignee} onChange={event => setNewAssignee(event.target.value)} className="h-9 min-w-48 rounded-md border bg-background px-3 text-sm">{teams.map(value => <option key={value}>{value}</option>)}</select>
                                <Button size="sm" variant="outline" onClick={() => setPendingAssignment(true)}>بازبینی تخصیص</Button>
                            </div>
                            {pendingAssignment ? <div className="mt-3 rounded-lg bg-muted/40 p-3" role="group" aria-label="تأیید تغییر مسئول">
                                <p className="text-sm">مسئول از «{selected.assignee}» به «{newAssignee}» تغییر کند؟</p>
                                <div className="mt-2 flex flex-wrap gap-2"><Button size="sm" onClick={confirmAssignment}>تأیید تخصیص نمونه</Button><Button size="sm" variant="outline" onClick={() => setPendingAssignment(false)}>انصراف</Button></div>
                            </div> : null}
                        </div> : null}

                        <div><h3 className="font-semibold">تاریخچه وظیفه</h3><ol className="mt-2 space-y-2 border-r pr-4 text-sm text-muted-foreground">{selected.history.map((entry, index) => <li key={index} className="relative"><span className="absolute -right-[21px] top-1.5 size-2 rounded-full bg-muted-foreground" />{entry}</li>)}</ol></div>
                    </CardContent>
                </Card> : null}

                <div className="flex items-start gap-2 rounded-xl border p-4 text-sm text-muted-foreground"><Wrench className="mt-0.5 size-4 shrink-0" /><span>تخصیص نیرو، بازرسی، ثبت تکمیل کار و تغییر وضعیت اتاق در Backend نیازمند مجوز، revision، idempotency و audit هستند. تکمیل وظیفه به معنی آماده‌بودن اتاق نیست.</span></div>
                <p className="rounded-lg bg-muted/40 p-3 text-sm leading-6 text-muted-foreground" role="status" aria-live="polite">{notice}</p>
            </main>
        </>
    );
}
