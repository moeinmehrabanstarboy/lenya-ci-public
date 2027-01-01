import { Link, usePage } from '@inertiajs/react';
import OperationsLivePage from '@/components/workspaces/operations/operations-live-page';

type PageProps = { workspace?: { id: number } };

export default function StorePurchasesLive() {
    const props = usePage().props as unknown as PageProps;
    return (
        <div className="space-y-4">
            {props.workspace?.id && (
                <div
                    dir="rtl"
                    className="mx-auto flex max-w-7xl justify-end px-4 pt-4 md:px-8"
                >
                    <Link
                        href={
                            '/workspaces/' +
                            props.workspace.id +
                            '/operations/procurement'
                        }
                        className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                    >
                        درخواست‌های خرید سازمانی
                    </Link>
                    <Link
                        href={
                            '/workspaces/' +
                            props.workspace.id +
                            '/store/purchase-payments'
                        }
                        className="rounded-md border px-3 py-2 text-sm hover:bg-muted"
                    >
                        مشاهده و ثبت پرداخت‌های خرید
                    </Link>
                </div>
            )}
            <OperationsLivePage section="purchasing" />
        </div>
    );
}
