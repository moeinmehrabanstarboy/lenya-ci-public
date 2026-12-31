import { useEffect, useMemo, useState } from 'react';
import {
    BedDouble,
    Boxes,
    BriefcaseBusiness,
    Building2,
    Factory,
    Gamepad2,
    HardHat,
    Package,
    Search,
    Store,
    Utensils,
    type LucideIcon,
} from 'lucide-react';

import type { WorkspaceFamilyOption, WorkspaceProfileOption } from '@/types';

type Props = {
    families: WorkspaceFamilyOption[];
    profiles: WorkspaceProfileOption[];
    selectedProfileId: string;
    onSelect: (profileId: string) => void;
    onFamilyChange: () => void;
};

const FAMILY_ICONS: Record<WorkspaceFamilyOption['id'], LucideIcon> = {
    commercial: Store,
    industrial: Factory,
    contracting: HardHat,
};

const MODULE_ICONS: Record<string, LucideIcon> = {
    store: Store,
    restaurant: Utensils,
    gaming: Gamepad2,
    hospitality: BedDouble,
    rental: Package,
    industry_workflows: BriefcaseBusiness,
    manufacturing: Factory,
    inventory: Boxes,
    projects: BriefcaseBusiness,
    finance: Building2,
};

const POPULAR_PROFILES: Record<WorkspaceFamilyOption['id'], string[]> = {
    commercial: [
        'commercial.retail',
        'commercial.restaurant',
        'commercial.cafe',
        'commercial.auto_service',
        'commercial.medical_practice',
        'commercial.beauty_clinic',
    ],
    industrial: [],
    contracting: [],
};

const SEARCH_ALIASES: Record<string, string[]> = {
    'commercial.retail': [
        'مغازه',
        'سوپرمارکت',
        'سوپر مارکت',
        'بقالی',
        'خواربار',
        'خرده فروشی',
        'فروش کالا',
    ],
    'commercial.restaurant': ['فست فود', 'فست‌فود', 'غذاخوری', 'تهیه غذا'],
    'commercial.cafe': ['کافی شاپ', 'کافی‌شاپ', 'قهوه فروشی'],
    'commercial.gaming_center': ['گیم نت', 'مرکز بازی', 'بازی کامپیوتری'],
    'commercial.auto_service': ['تعمیرگاه', 'مکانیکی', 'صافکاری', 'اتو سرویس'],
    'commercial.sports_facility': ['باشگاه', 'سالن ورزش', 'ورزشگاه'],
    'commercial.medical_practice': ['مطب', 'پزشک', 'درمانگاه'],
    'commercial.beauty_clinic': [
        'سالن زیبایی',
        'کلینیک زیبایی',
        'خدمات زیبایی',
    ],
    'commercial.hair_salon': ['آرایشگاه', 'پیرایشگاه', 'سالن مو'],
    'commercial.insurance_agency': ['بیمه', 'نمایندگی بیمه'],
    'commercial.distribution': ['پخش', 'عمده فروشی', 'توزیع'],
    'industrial.bakery_grains': ['نانوایی', 'آسیاب', 'آرد'],
    'industrial.recycling': ['بازیافت', 'ضایعات'],
    'industrial.wood_mdf': ['ام دی اف', 'ام‌دی‌اف', 'نجاری', 'چوب'],
    'industrial.stone_processing': ['سنگبری', 'سنگ‌بری', 'سنگ فروشی'],
    'contracting.independent': ['پیمانکار', 'پیمانکار مستقل'],
    'contracting.company': ['شرکت پیمانکاری', 'پیمانکاری'],
    'contracting.project_team': ['گروه پروژه', 'تیمی', 'پروژه ای'],
};

const normalizeSearch = (value: string) =>
    value
        .normalize('NFKC')
        .toLocaleLowerCase()
        .replace(/[ي]/g, 'ی')
        .replace(/[ك]/g, 'ک')
        .replace(/[\u200c\u200e\u200f]|\p{M}/gu, '')
        .replace(/\s+/g, '');

export default function BusinessProfilePicker({
    families,
    profiles,
    selectedProfileId,
    onSelect,
    onFamilyChange,
}: Props) {
    const selectedProfile =
        profiles.find((profile) => profile.id === selectedProfileId) ?? null;
    const [activeFamily, setActiveFamily] = useState<
        WorkspaceFamilyOption['id'] | ''
    >(selectedProfile?.family ?? '');
    const [query, setQuery] = useState('');
    const [showAllProfiles, setShowAllProfiles] = useState(false);

    useEffect(() => {
        if (selectedProfile) setActiveFamily(selectedProfile.family);
    }, [selectedProfile?.id, selectedProfile?.family]);

    const normalizedQuery = normalizeSearch(query);
    const searchResults = useMemo(() => {
        if (normalizedQuery.length < 2) return [];

        return profiles
            .filter((profile) => {
                const searchable = [
                    profile.id,
                    profile.name,
                    profile.name_en,
                    profile.description,
                    ...(SEARCH_ALIASES[profile.id] ?? []),
                ]
                    .map(normalizeSearch)
                    .join('');

                return searchable.includes(normalizedQuery);
            })
            .slice(0, 5);
    }, [normalizedQuery, profiles]);

    const familyProfiles = useMemo(
        () => profiles.filter((profile) => profile.family === activeFamily),
        [activeFamily, profiles],
    );
    const popularProfiles = useMemo(() => {
        const ids =
            POPULAR_PROFILES[activeFamily as WorkspaceFamilyOption['id']] ?? [];
        return ids
            .map((id) => familyProfiles.find((profile) => profile.id === id))
            .filter((profile): profile is WorkspaceProfileOption =>
                Boolean(profile),
            );
    }, [activeFamily, familyProfiles]);
    const visibleProfiles =
        activeFamily === 'commercial' && !showAllProfiles
            ? popularProfiles
            : familyProfiles;

    function chooseFamily(familyId: WorkspaceFamilyOption['id']) {
        if (selectedProfile && selectedProfile.family !== familyId)
            onFamilyChange();
        setActiveFamily(familyId);
        setShowAllProfiles(false);
        setQuery('');
    }

    function chooseProfile(profileId: string) {
        const profile = profiles.find((item) => item.id === profileId);
        if (!profile) return;
        setActiveFamily(profile.family);
        setShowAllProfiles(false);
        setQuery('');
        onSelect(profile.id);
    }

    return (
        <section
            className="workspace-profile-picker"
            aria-label="انتخاب نوع فعالیت"
        >
            <div className="workspace-profile-picker__search">
                <label htmlFor="workspace-profile-search">
                    <span>نوع کسب‌وکار خود را جست‌وجو کنید</span>
                    <span className="workspace-profile-picker__search-hint">
                        نام شغل یا حوزه فعالیت را وارد کنید
                    </span>
                </label>
                <div className="workspace-profile-picker__search-control">
                    <Search aria-hidden="true" className="size-5" />
                    <input
                        id="workspace-profile-search"
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="مثلاً فروشگاه پوشاک، رستوران، تعمیرگاه..."
                        autoComplete="off"
                        aria-describedby="workspace-profile-search-help"
                    />
                    {query && (
                        <button
                            type="button"
                            className="workspace-profile-picker__clear"
                            onClick={() => setQuery('')}
                            aria-label="پاک کردن جست‌وجو"
                        >
                            پاک‌کردن
                        </button>
                    )}
                </div>
                <p
                    id="workspace-profile-search-help"
                    className="workspace-profile-picker__assistive"
                    aria-live="polite"
                >
                    {query.length < 2
                        ? 'برای جست‌وجو حداقل دو نویسه وارد کنید.'
                        : searchResults.length > 0
                          ? searchResults.length +
                            ' پیشنهاد نخست نمایش داده شده است.'
                          : 'نتیجه‌ای پیدا نشد؛ عبارت دیگری را امتحان کنید.'}
                </p>
            </div>

            {normalizedQuery.length >= 2 ? (
                <div className="workspace-profile-picker__results">
                    <div className="workspace-profile-picker__section-heading">
                        <div>
                            <h3>نتایج جست‌وجو</h3>
                            <p>نزدیک‌ترین فعالیت‌ها به عبارت شما</p>
                        </div>
                        <span>
                            {searchResults.length
                                ? 'حداکثر ۵ مورد'
                                : 'بدون نتیجه'}
                        </span>
                    </div>
                    {searchResults.length > 0 ? (
                        <div className="workspace-profile-picker__grid">
                            {searchResults.map((profile) => {
                                const Icon =
                                    MODULE_ICONS[profile.primary_module] ??
                                    Building2;
                                const selected =
                                    profile.id === selectedProfileId;
                                return (
                                    <button
                                        key={profile.id}
                                        type="button"
                                        aria-pressed={selected}
                                        onClick={() =>
                                            chooseProfile(profile.id)
                                        }
                                        className="workspace-profile-picker__profile"
                                    >
                                        <span className="workspace-profile-picker__profile-icon">
                                            <Icon
                                                aria-hidden="true"
                                                className="size-5"
                                                strokeWidth={1.8}
                                            />
                                        </span>
                                        <span className="workspace-profile-picker__profile-copy">
                                            <strong>{profile.name}</strong>
                                            <small>{profile.description}</small>
                                        </span>
                                        <span
                                            className="workspace-profile-picker__profile-check"
                                            aria-hidden="true"
                                        >
                                            {selected ? '✓' : 'انتخاب'}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    ) : (
                        <div className="workspace-profile-picker__empty">
                            فعالیتی با این عبارت پیدا نشد. نام کوتاه‌تر یا دسته
                            اصلی کسب‌وکار را امتحان کنید.
                        </div>
                    )}
                </div>
            ) : (
                <>
                    <div className="workspace-profile-picker__section-heading">
                        <div>
                            <h3>از کدام حوزه فعالیت می‌کنید؟</h3>
                            <p>
                                یک دسته انتخاب کنید تا گزینه‌های مرتبط نمایش داده
                                شوند.
                            </p>
                        </div>
                        <span>۳ دسته اصلی</span>
                    </div>
                    <div className="workspace-profile-picker__categories">
                        {families.map((family) => {
                            const Icon = FAMILY_ICONS[family.id];
                            const count = profiles.filter(
                                (profile) => profile.family === family.id,
                            ).length;
                            const selected = activeFamily === family.id;
                            return (
                                <button
                                    key={family.id}
                                    type="button"
                                    aria-pressed={selected}
                                    onClick={() => chooseFamily(family.id)}
                                    className="workspace-profile-picker__category"
                                >
                                    <span className="workspace-profile-picker__category-icon">
                                        <Icon
                                            aria-hidden="true"
                                            className="size-6"
                                            strokeWidth={1.8}
                                        />
                                    </span>
                                    <span className="workspace-profile-picker__category-copy">
                                        <strong>{family.name}</strong>
                                        <small>{count} نوع فعالیت</small>
                                        <span>{family.description}</span>
                                    </span>
                                    <span
                                        className="workspace-profile-picker__category-state"
                                        aria-hidden="true"
                                    >
                                        {selected ? '✓' : '←'}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                    {activeFamily ? (
                        <div className="workspace-profile-picker__results">
                            <div className="workspace-profile-picker__section-heading">
                                <div>
                                    <h3>
                                        {
                                            families.find(
                                                (item) =>
                                                    item.id === activeFamily,
                                            )?.name
                                        }
                                        {activeFamily === 'commercial' &&
                                        !showAllProfiles
                                            ? ' · گزینه‌های پرکاربرد'
                                            : ' · انتخاب نوع فعالیت'}
                                    </h3>
                                    <p>
                                        {activeFamily === 'commercial' &&
                                        !showAllProfiles
                                            ? 'برای شروع، رایج‌ترین گزینه‌ها را می‌بینید؛ بقیه را هم می‌توانید جست‌وجو کنید.'
                                            : 'کارت متناسب با فعالیت مجموعه را انتخاب کنید.'}
                                    </p>
                                </div>
                                {activeFamily === 'commercial' && (
                                    <span>
                                        {showAllProfiles
                                            ? familyProfiles.length
                                            : popularProfiles.length}{' '}
                                        از {familyProfiles.length}
                                    </span>
                                )}
                            </div>
                            <div className="workspace-profile-picker__grid">
                                {visibleProfiles.map((profile) => {
                                    const Icon =
                                        MODULE_ICONS[profile.primary_module] ??
                                        Building2;
                                    const selected =
                                        profile.id === selectedProfileId;
                                    return (
                                        <button
                                            key={profile.id}
                                            type="button"
                                            aria-pressed={selected}
                                            onClick={() =>
                                                chooseProfile(profile.id)
                                            }
                                            className="workspace-profile-picker__profile"
                                        >
                                            <span className="workspace-profile-picker__profile-icon">
                                                <Icon
                                                    aria-hidden="true"
                                                    className="size-5"
                                                    strokeWidth={1.8}
                                                />
                                            </span>
                                            <span className="workspace-profile-picker__profile-copy">
                                                <strong>{profile.name}</strong>
                                                <small>
                                                    {profile.description}
                                                </small>
                                            </span>
                                            <span
                                                className="workspace-profile-picker__profile-check"
                                                aria-hidden="true"
                                            >
                                                {selected ? '✓' : 'انتخاب'}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                            {activeFamily === 'commercial' &&
                                familyProfiles.length >
                                    popularProfiles.length && (
                                    <button
                                        type="button"
                                        className="workspace-profile-picker__show-all"
                                        aria-expanded={showAllProfiles}
                                        onClick={() =>
                                            setShowAllProfiles(
                                                (current) => !current,
                                            )
                                        }
                                    >
                                        {showAllProfiles
                                            ? 'نمایش گزینه‌های پرکاربرد'
                                            : 'مشاهده همه ' +
                                              familyProfiles.length +
                                              ' فعالیت تجاری'}
                                    </button>
                                )}
                        </div>
                    ) : (
                        <p className="workspace-profile-picker__empty">
                            دسته‌ای را انتخاب کنید یا از جست‌وجوی بالا کمک بگیرید.
                        </p>
                    )}
                </>
            )}
        </section>
    );
}
