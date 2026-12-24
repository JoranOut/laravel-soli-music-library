import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronDown,
    ChevronUp,
    Filter,
    Pause,
    Play,
    Plus,
    Search,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { DateView } from '@/components/date-view';
import { YouTubeIcon } from '@/components/icons/youtube';
import { PageBanner } from '@/components/page-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useAudioPlayer } from '@/hooks/use-audio-player';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type {
    InstrumentType,
    Orchestra,
    PaginatedData,
    Piece,
} from '@/types/muziekstukken';

const INSTRUMENTS_STORAGE_KEY = 'muziekstukken-instruments-filter';

function groupByFamily(types: InstrumentType[]) {
    const map = new Map<string, InstrumentType[]>();
    for (const t of types) {
        const name = t.instrument_family?.name ?? '';
        if (!map.has(name)) map.set(name, []);
        map.get(name)!.push(t);
    }
    return Array.from(map.entries())
        .map(([name, types]) => ({
            name,
            types: types.toSorted((a, b) => a.name.localeCompare(b.name)),
        }))
        .toSorted((a, b) => a.name.localeCompare(b.name));
}

type Props = {
    pieces: PaginatedData<Piece>;
    orchestras: Orchestra[];
    instrumentTypes: InstrumentType[];
    filterOptions: {
        composers: string[];
        arrangers: string[];
        publishers: string[];
        musicTypes: string[];
        genres: string[];
        difficulties: string[];
        boughtFors: string[];
        boughtForOccasions: string[];
        statuses: string[];
    };
    filters: {
        search?: string;
        orchestra?: string;
        include_past_speelperiodes?: string;
        instruments?: string;
        composer?: string;
        arranger?: string;
        publisher?: string;
        music_type?: string;
        genre?: string;
        difficulty?: string;
        bought_for?: string;
        bought_for_occasion?: string;
        status?: string;
        audio?: 'with' | 'without';
        buy_date_from?: string;
        buy_date_to?: string;
    };
    sort: Sort;
    perPage: number;
    perPageOptions: number[];
    canEdit: boolean;
};

type SortColumn =
    | 'archive_number'
    | 'title'
    | 'composer'
    | 'arranger'
    | 'publisher'
    | 'music_type'
    | 'difficulty'
    | 'buy_date'
    | 'audio';

type Sort = { column: SortColumn; direction: 'asc' | 'desc' };

const SORT_COLUMNS: { column: SortColumn; label: string }[] = [
    { column: 'title', label: 'Title' },
    { column: 'composer', label: 'Composer' },
    { column: 'arranger', label: 'Arranger' },
    { column: 'archive_number', label: 'Archive number' },
    { column: 'publisher', label: 'Publisher' },
    { column: 'music_type', label: 'Music type' },
    { column: 'difficulty', label: 'Difficulty' },
    { column: 'buy_date', label: 'Buy date' },
    { column: 'audio', label: 'Audio' },
];

function Empty() {
    return <span className="text-muted-foreground/40">—</span>;
}

function AudioButtons({ piece }: { piece: Piece }) {
    const { t } = useTranslation();
    const { isPlaying, isCurrentTrack, toggle } = useAudioPlayer();

    return (
        <>
            {piece.audio_youtube_url && (
                <Button variant="ghost" size="icon" asChild>
                    <a
                        href={piece.audio_youtube_url}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <YouTubeIcon />
                        <span className="sr-only">{t('Open on YouTube')}</span>
                    </a>
                </Button>
            )}
            {piece.audio_url && (
                <span
                    className="relative inline-flex"
                    title={
                        (piece.audio_count ?? 0) > 1
                            ? t(':count recordings', {
                                  count: piece.audio_count!,
                              })
                            : undefined
                    }
                >
                    <Button
                        variant="ghost"
                        size="icon"
                        onClick={() =>
                            toggle({
                                title: piece.title,
                                composer: piece.composer,
                                url: piece.audio_url!,
                            })
                        }
                    >
                        {isCurrentTrack(piece.audio_url) && isPlaying ? (
                            <Pause />
                        ) : (
                            <Play />
                        )}
                        <span className="sr-only">{t('Play')}</span>
                    </Button>
                    {(piece.audio_count ?? 0) > 1 && (
                        <span
                            aria-hidden
                            className="pointer-events-none absolute top-0.5 right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-muted px-1 text-[10px] leading-none font-medium text-muted-foreground"
                        >
                            {piece.audio_count}
                        </span>
                    )}
                </span>
            )}
        </>
    );
}

function SortableHead({
    column,
    label,
    sort,
    onSort,
}: {
    column: SortColumn;
    label: string;
    sort: Sort;
    onSort: (column: SortColumn) => void;
}) {
    const active = sort.column === column;
    const Icon = !active
        ? ArrowUpDown
        : sort.direction === 'asc'
          ? ArrowUp
          : ArrowDown;

    return (
        <TableHead
            aria-sort={
                active
                    ? sort.direction === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : undefined
            }
        >
            <button
                type="button"
                onClick={() => onSort(column)}
                className={`-mx-1 inline-flex items-center gap-1 rounded px-1 whitespace-nowrap hover:text-soli-maroon ${active ? 'text-soli-maroon' : ''}`}
            >
                {label}
                <Icon
                    className={`size-3.5 ${active ? '' : 'text-muted-foreground/50'}`}
                />
            </button>
        </TableHead>
    );
}

export default function Index({
    pieces,
    orchestras,
    instrumentTypes,
    filterOptions,
    filters,
    sort,
    perPage,
    perPageOptions,
    canEdit,
}: Props) {
    const { t } = useTranslation();
    // Instruments filter state: { instrumentTypeId: minVoiceCount }
    const [instrumentVoices, setInstrumentVoices] = useState<
        Record<string, number>
    >(() => {
        try {
            const stored = localStorage.getItem(INSTRUMENTS_STORAGE_KEY);
            if (!stored) return {};
            const parsed = JSON.parse(stored);
            // Handle legacy format (array of IDs)
            if (Array.isArray(parsed)) {
                const voices: Record<string, number> = {};
                for (const id of parsed) voices[id.toString()] = 1;
                return voices;
            }
            return parsed;
        } catch {
            return {};
        }
    });
    const [instrumentDialogOpen, setInstrumentDialogOpen] = useState(false);
    const [dialogVoices, setDialogVoices] = useState<Record<string, number>>(
        {},
    );

    // More filters toggle — auto-expand when any are active
    const [showMoreFilters, setShowMoreFilters] = useState(
        () =>
            !!(
                filters.composer ||
                filters.arranger ||
                filters.publisher ||
                filters.music_type ||
                filters.genre ||
                filters.difficulty ||
                filters.bought_for ||
                filters.bought_for_occasion ||
                filters.status ||
                filters.audio ||
                filters.buy_date_from ||
                filters.buy_date_to
            ),
    );

    // Navigate with filters, preserving all current filters
    function navigate(overrides: Record<string, string | undefined>) {
        const params: Record<string, string | undefined> = {};
        for (const [key, value] of Object.entries({
            ...filters,
            ...sortParams(sort),
            ...perPageParams(perPage),
            ...overrides,
        })) {
            params[key] = value || undefined;
        }
        router.get('/muziekstukken', params, {
            preserveState: true,
            replace: true,
        });
    }

    // Title ascending is the server default, so it stays out of the URL
    function sortParams(next: Sort): Record<string, string | undefined> {
        const isDefault = next.column === 'title' && next.direction === 'asc';
        return {
            sort: isDefault ? undefined : next.column,
            direction: isDefault ? undefined : next.direction,
        };
    }

    function perPageParams(value: number): Record<string, string | undefined> {
        return {
            per_page:
                value === perPageOptions[0] ? undefined : value.toString(),
        };
    }

    // Changing the sort leaves out the page, so it starts again at page 1
    function handleSort(column: SortColumn) {
        const direction =
            sort.column === column && sort.direction === 'asc' ? 'desc' : 'asc';
        navigate(sortParams({ column, direction }));
    }

    function serializeVoices(
        voices: Record<string, number>,
    ): string | undefined {
        const entries = Object.entries(voices).filter(([, v]) => v > 0);
        if (entries.length === 0) return undefined;
        return entries.map(([id, v]) => `${id}:${v}`).join(',');
    }

    // On first load: sync localStorage → URL if URL has no instruments param
    const initialSyncDone = useRef(false);
    useEffect(() => {
        if (initialSyncDone.current) return;
        initialSyncDone.current = true;
        const hasVoices = Object.values(instrumentVoices).some((v) => v > 0);
        if (!filters.instruments && hasVoices) {
            navigate({ instruments: serializeVoices(instrumentVoices) });
        }
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    const familyGroups = groupByFamily(instrumentTypes);

    const moreFilterCount = [
        filters.composer,
        filters.arranger,
        filters.publisher,
        filters.music_type,
        filters.genre,
        filters.difficulty,
        filters.bought_for,
        filters.bought_for_occasion,
        filters.status,
        filters.audio,
        filters.buy_date_from || filters.buy_date_to,
    ].filter(Boolean).length;

    const hasAnyFilter = Object.values(filters).some(Boolean);

    function clearAllFilters() {
        setInstrumentVoices({});
        localStorage.removeItem(INSTRUMENTS_STORAGE_KEY);
        setShowMoreFilters(false);
        router.get(
            '/muziekstukken',
            { ...sortParams(sort), ...perPageParams(perPage) },
            {
                preserveState: true,
                replace: true,
            },
        );
    }

    function handleSearch(search: string) {
        navigate({ search: search || undefined });
    }

    function handleOrchestraFilter(orchestra: string) {
        navigate({
            orchestra: orchestra || undefined,
            include_past_speelperiodes: orchestra
                ? filters.include_past_speelperiodes
                : undefined,
        });
    }

    function openInstrumentDialog() {
        setDialogVoices({ ...instrumentVoices });
        setInstrumentDialogOpen(true);
    }

    function applyInstrumentFilter(voices: Record<string, number>) {
        setInstrumentVoices(voices);
        localStorage.setItem(INSTRUMENTS_STORAGE_KEY, JSON.stringify(voices));
        setInstrumentDialogOpen(false);
        navigate({ instruments: serializeVoices(voices) });
    }

    return (
        <AppLayout
            breadcrumbs={[{ title: t('All Pieces'), href: '/muziekstukken' }]}
        >
            <Head title={t('All Pieces')} />
            <div className="space-y-6 p-6">
                <PageBanner
                    eyebrow={t(':count pieces', { count: pieces.total })}
                    title={t('All Pieces')}
                >
                    {canEdit && (
                        <Button asChild>
                            <Link href="/muziekstukken/create">
                                <Plus />
                                {t('New piece')}
                            </Link>
                        </Button>
                    )}
                </PageBanner>

                <div className="space-y-4 rounded-lg border border-soli-line bg-soli-cream p-4">
                    <div className="flex flex-wrap items-end gap-4">
                        <div className="relative w-full sm:max-w-sm">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-soli-maroon/70" />
                            <Input
                                placeholder={t('Search...')}
                                aria-label={t('Search...')}
                                defaultValue={filters.search ?? ''}
                                onChange={(e) => handleSearch(e.target.value)}
                                className="pl-9"
                            />
                        </div>
                        <div className="w-full space-y-1 sm:w-auto">
                            <Label>{t('In use by')}</Label>
                            <Select
                                value={filters.orchestra ?? ''}
                                onChange={(e) =>
                                    handleOrchestraFilter(e.target.value)
                                }
                                className="sm:max-w-[200px]"
                            >
                                <option value="">{t('All orchestras')}</option>
                                {orchestras.map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.name}
                                    </option>
                                ))}
                            </Select>
                        </div>
                        {filters.orchestra && (
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={
                                        filters.include_past_speelperiodes ===
                                        '1'
                                    }
                                    onCheckedChange={(checked) =>
                                        navigate({
                                            include_past_speelperiodes: checked
                                                ? '1'
                                                : undefined,
                                        })
                                    }
                                />
                                {t('Include past play periods')}
                            </label>
                        )}
                        <Button
                            variant="outline"
                            onClick={openInstrumentDialog}
                        >
                            <Filter className="h-4 w-4" />
                            {Object.values(instrumentVoices).some((v) => v > 0)
                                ? `${t('Parts')} (${Object.values(instrumentVoices).filter((v) => v > 0).length})`
                                : t('Filter by parts')}
                        </Button>
                        <Button
                            variant="ghost"
                            onClick={() => setShowMoreFilters((v) => !v)}
                        >
                            {showMoreFilters ? (
                                <ChevronUp className="h-4 w-4" />
                            ) : (
                                <ChevronDown className="h-4 w-4" />
                            )}
                            {moreFilterCount > 0
                                ? `${t('More filters')} (${moreFilterCount})`
                                : t('More filters')}
                        </Button>
                        {hasAnyFilter && (
                            <Button variant="ghost" onClick={clearAllFilters}>
                                <X className="h-4 w-4" />
                                {t('Clear filters')}
                            </Button>
                        )}
                    </div>

                    {showMoreFilters && (
                        <div
                            data-testid="more-filters"
                            className="grid grid-cols-1 gap-4 sm:flex sm:flex-wrap sm:items-end"
                        >
                            <div className="space-y-1">
                                <Label>{t('Composer')}</Label>
                                <Combobox
                                    options={[
                                        { value: '', label: t('All') },
                                        ...filterOptions.composers.map((v) => ({
                                            value: v,
                                            label: v,
                                        })),
                                    ]}
                                    value={filters.composer ?? ''}
                                    onChange={(v) =>
                                        navigate({
                                            composer: v || undefined,
                                        })
                                    }
                                    placeholder={t('All')}
                                />
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Arranger')}</Label>
                                <Combobox
                                    options={[
                                        { value: '', label: t('All') },
                                        ...filterOptions.arrangers.map((v) => ({
                                            value: v,
                                            label: v,
                                        })),
                                    ]}
                                    value={filters.arranger ?? ''}
                                    onChange={(v) =>
                                        navigate({
                                            arranger: v || undefined,
                                        })
                                    }
                                    placeholder={t('All')}
                                />
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Publisher')}</Label>
                                <Combobox
                                    options={[
                                        { value: '', label: t('All') },
                                        ...filterOptions.publishers.map(
                                            (v) => ({
                                                value: v,
                                                label: v,
                                            }),
                                        ),
                                    ]}
                                    value={filters.publisher ?? ''}
                                    onChange={(v) =>
                                        navigate({
                                            publisher: v || undefined,
                                        })
                                    }
                                    placeholder={t('All')}
                                />
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Music type')}</Label>
                                <Select
                                    value={filters.music_type ?? ''}
                                    onChange={(e) =>
                                        navigate({
                                            music_type:
                                                e.target.value || undefined,
                                        })
                                    }
                                >
                                    <option value="">{t('All')}</option>
                                    {filterOptions.musicTypes.map((v) => (
                                        <option key={v} value={v}>
                                            {v}
                                        </option>
                                    ))}
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Genre')}</Label>
                                <Select
                                    value={filters.genre ?? ''}
                                    onChange={(e) =>
                                        navigate({
                                            genre: e.target.value || undefined,
                                        })
                                    }
                                >
                                    <option value="">{t('All')}</option>
                                    {filterOptions.genres.map((v) => (
                                        <option key={v} value={v}>
                                            {v}
                                        </option>
                                    ))}
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Difficulty')}</Label>
                                <Select
                                    value={filters.difficulty ?? ''}
                                    onChange={(e) =>
                                        navigate({
                                            difficulty:
                                                e.target.value || undefined,
                                        })
                                    }
                                >
                                    <option value="">{t('All')}</option>
                                    {filterOptions.difficulties.map((v) => (
                                        <option key={v} value={v}>
                                            {v}
                                        </option>
                                    ))}
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Bought for')}</Label>
                                <Combobox
                                    options={[
                                        { value: '', label: t('All') },
                                        ...filterOptions.boughtFors.map(
                                            (v) => ({
                                                value: v,
                                                label: v,
                                            }),
                                        ),
                                    ]}
                                    value={filters.bought_for ?? ''}
                                    onChange={(v) =>
                                        navigate({
                                            bought_for: v || undefined,
                                        })
                                    }
                                    placeholder={t('All')}
                                />
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Bought for occasion')}</Label>
                                <Combobox
                                    options={[
                                        { value: '', label: t('All') },
                                        ...filterOptions.boughtForOccasions.map(
                                            (v) => ({
                                                value: v,
                                                label: v,
                                            }),
                                        ),
                                    ]}
                                    value={filters.bought_for_occasion ?? ''}
                                    onChange={(v) =>
                                        navigate({
                                            bought_for_occasion: v || undefined,
                                        })
                                    }
                                    placeholder={t('All')}
                                />
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Status')}</Label>
                                <Select
                                    value={filters.status ?? ''}
                                    onChange={(e) =>
                                        navigate({
                                            status: e.target.value || undefined,
                                        })
                                    }
                                >
                                    <option value="">{t('All')}</option>
                                    {filterOptions.statuses.map((v) => (
                                        <option key={v} value={v}>
                                            {v}
                                        </option>
                                    ))}
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Audio')}</Label>
                                <Select
                                    value={filters.audio ?? ''}
                                    onChange={(e) =>
                                        navigate({
                                            audio: e.target.value || undefined,
                                        })
                                    }
                                >
                                    <option value="">{t('All')}</option>
                                    <option value="with">
                                        {t('With audio')}
                                    </option>
                                    <option value="without">
                                        {t('Without audio')}
                                    </option>
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Buy date from')}</Label>
                                <Input
                                    type="date"
                                    value={filters.buy_date_from ?? ''}
                                    onChange={(e) =>
                                        navigate({
                                            buy_date_from:
                                                e.target.value || undefined,
                                        })
                                    }
                                />
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Buy date to')}</Label>
                                <Input
                                    type="date"
                                    value={filters.buy_date_to ?? ''}
                                    onChange={(e) =>
                                        navigate({
                                            buy_date_to:
                                                e.target.value || undefined,
                                        })
                                    }
                                />
                            </div>
                        </div>
                    )}
                </div>

                <div className="flex items-center gap-2 md:hidden">
                    <Label htmlFor="mobile-sort" className="shrink-0">
                        {t('Sort by')}
                    </Label>
                    <Select
                        id="mobile-sort"
                        value={sort.column}
                        onChange={(e) =>
                            navigate(
                                sortParams({
                                    column: e.target.value as SortColumn,
                                    direction: sort.direction,
                                }),
                            )
                        }
                    >
                        {SORT_COLUMNS.map(({ column, label }) => (
                            <option key={column} value={column}>
                                {t(label)}
                            </option>
                        ))}
                    </Select>
                    <Button
                        variant="outline"
                        size="icon"
                        className="shrink-0"
                        data-testid="sort-direction"
                        onClick={() => handleSort(sort.column)}
                    >
                        {sort.direction === 'asc' ? <ArrowUp /> : <ArrowDown />}
                        <span className="sr-only">
                            {sort.direction === 'asc'
                                ? t('Ascending')
                                : t('Descending')}
                        </span>
                    </Button>
                </div>

                <ul data-testid="piece-cards" className="space-y-2 md:hidden">
                    {pieces.data.length === 0 && (
                        <li className="rounded-lg border border-soli-line p-4 text-center text-sm text-muted-foreground">
                            {Object.values(filters).some(Boolean)
                                ? t('No pieces found with the applied filters.')
                                : t('No pieces found.')}
                        </li>
                    )}
                    {pieces.data.map((piece) => (
                        <li
                            key={piece.id}
                            className="flex items-start gap-2 rounded-lg border border-l-4 border-soli-line border-l-soli-maroon/70 bg-soli-cream p-3"
                        >
                            <div className="min-w-0 flex-1 space-y-1">
                                <Link
                                    href={`/muziekstukken/${piece.id}`}
                                    className="block font-semibold text-soli-ink hover:text-soli-maroon hover:underline"
                                >
                                    {piece.title}
                                </Link>
                                <p className="text-sm text-muted-foreground">
                                    {[
                                        piece.composer,
                                        piece.arranger &&
                                            `${t('arr.')} ${piece.arranger}`,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ') || <Empty />}
                                </p>
                                {(piece.archive_number != null ||
                                    piece.orchestras.length > 0) && (
                                    <div className="flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                                        {piece.archive_number != null && (
                                            <span className="mr-1 rounded bg-soli-sand/70 px-1.5 py-0.5 font-semibold text-soli-maroon tabular-nums">
                                                #{piece.archive_number}
                                            </span>
                                        )}
                                        {piece.orchestras.map((o) => (
                                            <Badge
                                                key={o.id}
                                                variant="secondary"
                                                className="bg-soli-maroon/10 text-soli-maroon"
                                            >
                                                {o.abbreviation || o.name}
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                            </div>
                            <div className="flex shrink-0">
                                <AudioButtons piece={piece} />
                            </div>
                        </li>
                    ))}
                </ul>

                <div
                    data-testid="piece-table"
                    className="hidden overflow-hidden rounded-lg border border-soli-line md:block"
                >
                    <Table>
                        <TableHeader className="[&_th]:h-11 [&_th]:text-xs [&_th]:font-semibold [&_th]:tracking-wide [&_th]:text-soli-ink [&_th]:uppercase [&_th_button]:uppercase">
                            <TableRow>
                                <SortableHead
                                    column="archive_number"
                                    label={t('Archive number')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                                <SortableHead
                                    column="title"
                                    label={t('Title')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                                <SortableHead
                                    column="composer"
                                    label={t('Composer')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                                <SortableHead
                                    column="arranger"
                                    label={t('Arranger')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                                <SortableHead
                                    column="publisher"
                                    label={t('Publisher')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                                <SortableHead
                                    column="music_type"
                                    label={t('Music type')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                                <TableHead>{t('Genre')}</TableHead>
                                <SortableHead
                                    column="difficulty"
                                    label={t('Difficulty')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                                <SortableHead
                                    column="buy_date"
                                    label={t('Buy date')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                                <TableHead>{t('In use by')}</TableHead>
                                <SortableHead
                                    column="audio"
                                    label={t('Audio')}
                                    sort={sort}
                                    onSort={handleSort}
                                />
                            </TableRow>
                        </TableHeader>
                        <TableBody className="[&_td]:py-2.5">
                            {pieces.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={11}
                                        className="text-center text-muted-foreground"
                                    >
                                        {Object.values(filters).some(Boolean)
                                            ? t(
                                                  'No pieces found with the applied filters.',
                                              )
                                            : t('No pieces found.')}
                                    </TableCell>
                                </TableRow>
                            )}
                            {pieces.data.map((piece) => (
                                <TableRow key={piece.id}>
                                    <TableCell>
                                        {piece.archive_number != null ? (
                                            <span className="rounded bg-soli-sand/70 px-1.5 py-0.5 text-xs font-semibold text-soli-maroon tabular-nums">
                                                {piece.archive_number}
                                            </span>
                                        ) : (
                                            <Empty />
                                        )}
                                    </TableCell>
                                    <TableCell className="min-w-56 font-semibold">
                                        <Link
                                            href={`/muziekstukken/${piece.id}`}
                                            className="text-soli-ink hover:text-soli-maroon hover:underline"
                                        >
                                            {piece.title}
                                        </Link>
                                    </TableCell>
                                    <TableCell className="min-w-36">
                                        {piece.composer ?? <Empty />}
                                    </TableCell>
                                    <TableCell className="min-w-36 text-muted-foreground">
                                        {piece.arranger ?? <Empty />}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {piece.publisher ?? <Empty />}
                                    </TableCell>
                                    <TableCell>
                                        {piece.music_type ?? <Empty />}
                                    </TableCell>
                                    <TableCell>
                                        {piece.genre?.length ? (
                                            <span className="text-xs text-muted-foreground">
                                                {piece.genre.join(', ')}
                                            </span>
                                        ) : (
                                            <Empty />
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {piece.difficulty ?? <Empty />}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap text-muted-foreground tabular-nums">
                                        <DateView value={piece.buy_date} />
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap items-center gap-1">
                                            {piece.orchestras.map((o) => (
                                                <Badge
                                                    key={o.id}
                                                    variant="secondary"
                                                    className="bg-soli-maroon/10 text-soli-maroon"
                                                >
                                                    {o.abbreviation || o.name}
                                                </Badge>
                                            ))}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <AudioButtons piece={piece} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-4">
                    <label className="flex items-center gap-2 text-sm text-muted-foreground">
                        {t('Results per page')}
                        <Select
                            value={perPage.toString()}
                            onChange={(e) =>
                                navigate(
                                    perPageParams(parseInt(e.target.value)),
                                )
                            }
                            className="w-[80px]"
                        >
                            {perPageOptions.map((option) => (
                                <option key={option} value={option}>
                                    {option}
                                </option>
                            ))}
                        </Select>
                    </label>
                    {pieces.last_page > 1 && (
                        <div className="flex flex-wrap items-center gap-2">
                            {pieces.links.map((link, i) => (
                                <Button
                                    key={i}
                                    variant={
                                        link.active ? 'default' : 'outline'
                                    }
                                    size="sm"
                                    disabled={!link.url}
                                    asChild={!!link.url}
                                >
                                    {link.url ? (
                                        <Link
                                            href={link.url}
                                            dangerouslySetInnerHTML={{
                                                __html: link.label,
                                            }}
                                        />
                                    ) : (
                                        <span
                                            dangerouslySetInnerHTML={{
                                                __html: link.label,
                                            }}
                                        />
                                    )}
                                </Button>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            <Dialog
                open={instrumentDialogOpen}
                onOpenChange={(open) => {
                    if (!open) setInstrumentDialogOpen(false);
                }}
            >
                <DialogContent className="max-w-6xl">
                    <DialogHeader>
                        <DialogTitle>{t('Filter by parts')}</DialogTitle>
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'Enter the minimum number of voices per instrument. For example, 3 for Klarinet means pieces must have Klarinet 1, 2, and 3. Use 0 for no filter.',
                            )}
                        </p>
                    </DialogHeader>
                    <div className="columns-1 gap-6 sm:columns-3 lg:columns-5">
                        {familyGroups.map((group) => (
                            <div
                                key={group.name}
                                className="mb-4 break-inside-avoid"
                            >
                                <h4 className="mb-2 text-sm font-semibold">
                                    {group.name}
                                </h4>
                                <div className="space-y-1">
                                    {group.types.map((type) => (
                                        <div
                                            key={type.id}
                                            className="flex items-center justify-between gap-2 text-sm"
                                        >
                                            <span>{type.name}</span>
                                            <Input
                                                type="number"
                                                min="0"
                                                className="w-[60px]"
                                                value={
                                                    dialogVoices[
                                                        type.id.toString()
                                                    ] ?? 0
                                                }
                                                onChange={(e) =>
                                                    setDialogVoices((prev) => ({
                                                        ...prev,
                                                        [type.id.toString()]:
                                                            Math.max(
                                                                0,
                                                                parseInt(
                                                                    e.target
                                                                        .value,
                                                                ) || 0,
                                                            ),
                                                    }))
                                                }
                                            />
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button
                            variant="outline"
                            onClick={() => setDialogVoices({})}
                        >
                            {t('Clear')}
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setInstrumentDialogOpen(false)}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button
                            onClick={() => applyInstrumentFilter(dialogVoices)}
                        >
                            {t('Apply')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
