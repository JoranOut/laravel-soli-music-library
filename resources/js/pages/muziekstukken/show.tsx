import { Head, Link, router } from '@inertiajs/react';
import {
    Check,
    ChevronDown,
    Copy,
    Download,
    ExternalLink,
    History,
    Pause,
    Pencil,
    Play,
    Plus,
    Printer,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { BatchPrintDialog } from '@/components/batch-print-dialog';
import { DateView } from '@/components/date-view';
import { FamilyPartsGrid, VoiceLabel } from '@/components/family-parts-grid';
import { Heading } from '@/components/heading';
import { YouTubeIcon } from '@/components/icons/youtube';
import { PageBanner } from '@/components/page-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { ComboboxOption } from '@/components/ui/combobox';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useAudioPlayer } from '@/hooks/use-audio-player';
import { useGroupedTypes } from '@/hooks/use-grouped-types';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type {
    InstrumentType,
    Orchestra,
    Part,
    Piece,
} from '@/types/muziekstukken';

type Recording = {
    id: number;
    title: string;
    recorded_on: string | null;
    occasion: string | null;
    orchestra: string | null;
    url: string;
};

type Props = {
    piece: Piece;
    parts: Part[];
    audioUrl: string | null;
    recordings: Recording[];
    instrumentTypes: InstrumentType[];
    orchestras: Orchestra[];
    canEdit: boolean;
    canEditSpeelperiodes: boolean;
    canCreateSpeelperiodes: boolean;
};

const valueOutlineClass =
    'group outline-1 -outline-offset-1 outline-transparent transition-colors hover:outline-soli-gold focus-visible:outline-soli-maroon data-[state=open]:outline-soli-maroon';
const valueBlockClass = `${valueOutlineClass} flex w-full items-center justify-between gap-2 rounded-md bg-soli-paper px-2 py-1 text-left text-sm`;
const valueChipClass = `${valueOutlineClass} inline-flex items-center gap-1 rounded-md bg-soli-paper px-2 py-0.5 text-xs font-medium`;
const hoverIconClass =
    'size-3.5 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100 group-data-[state=open]:opacity-100';

/**
 * Copies a value, or offers a menu with copy and "find similar" when `filter` names the
 * /muziekstukken query parameter(s) that match it. Several parameters all get the value (a date range of one day).
 */
function ValueMenu({
    value,
    filter,
    className,
}: {
    value: string;
    filter?: string | string[];
    className: string;
}) {
    const { t } = useTranslation();
    const [copied, setCopied] = useState(false);

    async function copy() {
        await navigator.clipboard.writeText(value);
        setCopied(true);
        setTimeout(() => setCopied(false), 1500);
    }

    function findSimilar() {
        const params = new URLSearchParams(
            [filter ?? []].flat().map((name) => [name, value]),
        );
        window.open(
            `/muziekstukken?${params}`,
            '_blank',
            'noopener,noreferrer',
        );
    }

    const content = (icon: ReactNode) => (
        <>
            <span className="min-w-0 break-words">{value}</span>
            {copied ? (
                <Check className="size-3.5 shrink-0 text-soli-maroon" />
            ) : (
                icon
            )}
            <span className="sr-only" aria-live="polite">
                {copied ? t('Copied') : ''}
            </span>
        </>
    );

    if (!filter) {
        return (
            <button
                type="button"
                onClick={copy}
                title={t('Copy value')}
                className={className}
            >
                {content(<Copy className={hoverIconClass} />)}
            </button>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger className={className}>
                {content(<ChevronDown className={hoverIconClass} />)}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                <DropdownMenuItem onSelect={copy}>
                    <Copy />
                    {t('Copy value')}
                </DropdownMenuItem>
                <DropdownMenuItem onSelect={findSimilar}>
                    <Search />
                    {t('Find similar')}
                    <ExternalLink className="ml-auto size-3" />
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function Field({
    label,
    value,
    filter,
}: {
    label: string;
    value: string | null;
    filter?: string | string[];
}) {
    return (
        <div className="space-y-1">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd>
                {value ? (
                    <ValueMenu
                        value={value}
                        filter={filter}
                        className={valueBlockClass}
                    />
                ) : (
                    <div className="rounded-md bg-soli-paper px-2 py-1 text-sm text-muted-foreground">
                        &mdash;
                    </div>
                )}
            </dd>
        </div>
    );
}

function PartsOverview({
    parts,
    instrumentTypes,
    t,
}: {
    parts: Part[];
    instrumentTypes: InstrumentType[];
    t: (key: string) => string;
}) {
    const { conductorParts, families } = useGroupedTypes(
        instrumentTypes,
        parts,
    );

    return (
        <div className="mt-4 space-y-6">
            {conductorParts.length > 0 && (
                <div className="space-y-2">
                    <h3 className="text-sm font-semibold">
                        {t('Conductor part')}
                    </h3>
                    <div className="flex flex-wrap gap-2">
                        {conductorParts.map((part) => (
                            <div
                                key={part.id}
                                className="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-sm"
                            >
                                {part.view_url ? (
                                    <a
                                        href={part.view_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="hover:underline"
                                    >
                                        {part.original_filename ??
                                            t('Partituur')}
                                    </a>
                                ) : (
                                    <span>
                                        {part.original_filename ??
                                            t('Partituur')}
                                    </span>
                                )}
                                <span className="text-muted-foreground">
                                    {part.amount_bought ?? 1}&times;
                                </span>
                                {part.download_url && (
                                    <a href={part.download_url} download>
                                        <Download className="size-4 text-muted-foreground hover:text-foreground" />
                                        <span className="sr-only">
                                            {t('Download')}
                                        </span>
                                    </a>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            )}

            <FamilyPartsGrid
                families={families}
                showEmptyTypes
                renderEmptyType={(type) => (
                    <li className="flex items-center justify-between text-sm text-muted-foreground/80">
                        <span>{type.name}</span>
                        <span>0&times;</span>
                    </li>
                )}
                renderRow={(group) => {
                    const totalBought = group.parts.reduce(
                        (sum, p) => sum + (p.amount_bought ?? 1),
                        0,
                    );
                    const singlePart =
                        group.parts.length === 1 ? group.parts[0] : null;
                    return (
                        <li className="flex items-center justify-between gap-2 text-sm">
                            {singlePart?.view_url ? (
                                <a
                                    href={singlePart.view_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="hover:underline"
                                >
                                    <VoiceLabel group={group} />
                                </a>
                            ) : (
                                <VoiceLabel group={group} />
                            )}
                            <span className="flex items-center gap-2">
                                <span className="text-muted-foreground">
                                    {totalBought}&times;
                                </span>
                                {singlePart?.download_url ? (
                                    <a href={singlePart.download_url} download>
                                        <Download className="size-4 text-muted-foreground hover:text-foreground" />
                                        <span className="sr-only">
                                            {t('Download')}
                                        </span>
                                    </a>
                                ) : (
                                    <span className="size-4" />
                                )}
                            </span>
                        </li>
                    );
                }}
            />
        </div>
    );
}

export default function Show({
    piece,
    parts,
    audioUrl,
    recordings,
    instrumentTypes,
    orchestras,
    canEdit,
    canCreateSpeelperiodes,
}: Props) {
    const { t } = useTranslation();
    const { isPlaying, isCurrentTrack, toggle } = useAudioPlayer();
    const [showPreviousSpeelperiodes, setShowPreviousSpeelperiodes] =
        useState(false);
    const [batchPrintOpen, setBatchPrintOpen] = useState(false);
    const [speelperiodeDialogOpen, setSpeelperiodeDialogOpen] = useState(false);
    const [speelperiodeForm, setSpeelperiodeForm] = useState({
        orchestra_id: '',
        van: '',
        tot: '',
        details: '',
    });
    const [submitting, setSubmitting] = useState(false);

    const orchestraOptions: ComboboxOption[] = orchestras.map((o) => ({
        value: o.id.toString(),
        label: o.name,
    }));

    function submitSpeelperiode() {
        if (!speelperiodeForm.orchestra_id) return;
        setSubmitting(true);
        router.post(
            `/muziekstukken/${piece.id}/speelperiodes`,
            {
                orchestra_id: Number(speelperiodeForm.orchestra_id),
                van: speelperiodeForm.van || null,
                tot: speelperiodeForm.tot || null,
                details: speelperiodeForm.details || null,
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSubmitting(false);
                    setSpeelperiodeDialogOpen(false);
                },
            },
        );
    }

    const today = new Date().toISOString().split('T')[0];
    const isPast = (u: { tot?: string | null }) => !!u.tot && u.tot < today;
    const currentSpeelperiodes = (piece.speelperiodes ?? []).filter(
        (u) => !isPast(u),
    );
    const previousSpeelperiodes = (piece.speelperiodes ?? []).filter((u) =>
        isPast(u),
    );
    const visibleSpeelperiodes = showPreviousSpeelperiodes
        ? [...currentSpeelperiodes, ...previousSpeelperiodes]
        : currentSpeelperiodes;

    return (
        <AppLayout
            breadcrumbs={[
                { title: t('All Pieces'), href: '/muziekstukken' },
                {
                    title: `${piece.archive_number ? piece.archive_number + ' — ' : ''}${piece.title}`,
                    href: `/muziekstukken/${piece.id}`,
                },
            ]}
        >
            <Head title={piece.title} />
            <div className="space-y-10 p-6">
                <PageBanner
                    eyebrow={
                        [piece.composer, piece.arranger]
                            .filter(Boolean)
                            .join(' · ') || t('Piece')
                    }
                    title={`${piece.archive_number ? piece.archive_number + ' — ' : ''}${piece.title}`}
                >
                    {canCreateSpeelperiodes && (
                        <Button
                            variant="outline"
                            onClick={() => {
                                setSpeelperiodeForm({
                                    orchestra_id: '',
                                    van: '',
                                    tot: '',
                                    details: '',
                                });
                                setSpeelperiodeDialogOpen(true);
                            }}
                        >
                            <Plus />
                            {t('Add play period')}
                        </Button>
                    )}
                    {canEdit && parts.some((p) => p.download_url) && (
                        <Button
                            variant="outline"
                            onClick={() => setBatchPrintOpen(true)}
                        >
                            <Printer />
                            {t('Drukklaar maken')}
                        </Button>
                    )}
                    {canEdit && (
                        <Button variant="outline" size="icon" asChild>
                            <Link href={`/muziekstukken/${piece.id}/edit`}>
                                <Pencil />
                            </Link>
                        </Button>
                    )}
                </PageBanner>
                {/* Piece metadata */}
                <section className="space-y-6">
                    <dl className="grid gap-4 sm:grid-cols-2 md:grid-cols-3">
                        <Field
                            label={t('Status')}
                            value={piece.status}
                            filter="status"
                        />
                        <Field
                            label={t('Composer')}
                            value={piece.composer}
                            filter="composer"
                        />
                        <Field
                            label={t('Arranger')}
                            value={piece.arranger}
                            filter="arranger"
                        />
                        <Field
                            label={t('Publisher')}
                            value={piece.publisher}
                            filter="publisher"
                        />
                        <Field
                            label={t('Difficulty')}
                            value={piece.difficulty}
                            filter="difficulty"
                        />
                        <Field
                            label={t('Music type')}
                            value={piece.music_type}
                            filter="music_type"
                        />
                        <Field
                            label={t('Bought for')}
                            value={piece.bought_for}
                            filter="bought_for"
                        />
                        <Field
                            label={t('Bought for occasion')}
                            value={piece.bought_for_occasion}
                            filter="bought_for_occasion"
                        />
                        <Field
                            label={t('Buy date')}
                            value={piece.buy_date}
                            filter={['buy_date_from', 'buy_date_to']}
                        />
                        <Field
                            label={t('Archive number')}
                            value={piece.archive_number}
                        />
                    </dl>

                    <div className="space-y-1">
                        <dt className="text-sm text-muted-foreground">
                            {t('Genre')}
                        </dt>
                        <dd className="flex flex-wrap gap-1">
                            {piece.genre && piece.genre.length > 0 ? (
                                piece.genre.map((g) => (
                                    <ValueMenu
                                        key={g}
                                        value={g}
                                        filter="genre"
                                        className={valueChipClass}
                                    />
                                ))
                            ) : (
                                <span className="text-sm text-muted-foreground">
                                    &mdash;
                                </span>
                            )}
                        </dd>
                    </div>

                    <div className="space-y-1">
                        <dt className="text-sm text-muted-foreground">
                            {t('Notes')}
                        </dt>
                        <dd className="text-sm whitespace-pre-line">
                            {piece.notes || (
                                <span className="text-muted-foreground">
                                    &mdash;
                                </span>
                            )}
                        </dd>
                    </div>

                    {/* In use by */}
                    {visibleSpeelperiodes.length > 0 && (
                        <div className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <dt className="text-sm text-muted-foreground">
                                    {t('In use by')}
                                </dt>
                                {previousSpeelperiodes.length > 0 && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            setShowPreviousSpeelperiodes(
                                                (v) => !v,
                                            )
                                        }
                                    >
                                        <History />
                                        {showPreviousSpeelperiodes
                                            ? t('Hide previous play periods')
                                            : t('Show previous play periods')}
                                    </Button>
                                )}
                            </div>
                            <dd className="flex flex-wrap gap-2">
                                {visibleSpeelperiodes.map((u) => (
                                    <div
                                        key={u.id}
                                        className="flex items-center gap-1.5"
                                    >
                                        <Badge
                                            variant={
                                                isPast(u)
                                                    ? 'outline'
                                                    : 'secondary'
                                            }
                                        >
                                            {u.orchestra.name}
                                        </Badge>
                                        <span className="text-xs text-muted-foreground">
                                            <DateView value={u.van} /> &ndash;{' '}
                                            {u.tot ? (
                                                <DateView value={u.tot} />
                                            ) : (
                                                t('present')
                                            )}
                                        </span>
                                        {u.details && (
                                            <span className="text-xs text-muted-foreground italic">
                                                {u.details}
                                            </span>
                                        )}
                                    </div>
                                ))}
                            </dd>
                        </div>
                    )}
                </section>

                {/* Audio */}
                {(piece.audio_youtube_url ||
                    audioUrl ||
                    recordings.length > 0) && (
                    <section className="space-y-6">
                        <Heading title={t('Audio')} />
                        <div className="flex flex-wrap gap-2">
                            {piece.audio_youtube_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <a
                                        href={piece.audio_youtube_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <YouTubeIcon />
                                        {t('Open on YouTube')}
                                    </a>
                                </Button>
                            )}
                            {audioUrl && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        toggle({
                                            title: piece.title,
                                            composer: piece.composer,
                                            url: audioUrl,
                                        })
                                    }
                                >
                                    {isCurrentTrack(audioUrl) && isPlaying ? (
                                        <Pause />
                                    ) : (
                                        <Play />
                                    )}
                                    {isCurrentTrack(audioUrl) && isPlaying
                                        ? t('Pause')
                                        : t('Play')}
                                </Button>
                            )}
                        </div>
                        {recordings.length > 0 && (
                            <div className="space-y-2">
                                <h3 className="text-sm font-medium">
                                    {t('Concert recording')}
                                </h3>
                                <ul className="divide-y divide-soli-line overflow-hidden rounded-lg border border-soli-line">
                                    {recordings.map((recording) => {
                                        const playing =
                                            isCurrentTrack(recording.url) &&
                                            isPlaying;

                                        return (
                                            <li
                                                key={recording.id}
                                                className="flex items-center gap-3 px-3 py-2 text-sm"
                                            >
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={
                                                        playing
                                                            ? t('Pause')
                                                            : t('Play')
                                                    }
                                                    onClick={() =>
                                                        toggle({
                                                            title: piece.title,
                                                            composer: [
                                                                recording.orchestra,
                                                                recording.occasion,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · '),
                                                            url: recording.url,
                                                        })
                                                    }
                                                >
                                                    {playing ? (
                                                        <Pause />
                                                    ) : (
                                                        <Play />
                                                    )}
                                                </Button>
                                                <span className="w-24 shrink-0 text-muted-foreground tabular-nums">
                                                    <DateView
                                                        value={
                                                            recording.recorded_on
                                                        }
                                                    />
                                                </span>
                                                <span
                                                    className="min-w-0 flex-1 truncate"
                                                    title={recording.title}
                                                >
                                                    {[
                                                        recording.orchestra,
                                                        recording.occasion,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </span>
                                                {recordings.length > 1 && (
                                                    <span className="truncate text-muted-foreground">
                                                        {recording.title}
                                                    </span>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        )}
                    </section>
                )}

                {/* Parts */}
                <section className="space-y-6">
                    <Heading title={t('Parts')} />
                    <Tabs defaultValue="overview">
                        <TabsList>
                            <TabsTrigger value="overview">
                                {t('Overview')}
                            </TabsTrigger>
                            <TabsTrigger value="list">{t('List')}</TabsTrigger>
                        </TabsList>

                        <TabsContent value="overview">
                            <PartsOverview
                                parts={parts}
                                instrumentTypes={instrumentTypes}
                                t={t}
                            />
                        </TabsContent>

                        <TabsContent value="list">
                            {parts.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('No parts uploaded yet.')}
                                </p>
                            ) : (
                                <div className="overflow-hidden rounded-lg border border-soli-line">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>
                                                    {t('Instrument')}
                                                </TableHead>
                                                <TableHead>
                                                    {t('Original filename')}
                                                </TableHead>
                                                <TableHead>
                                                    {t('Voice')}
                                                </TableHead>
                                                <TableHead>
                                                    {t('Amount bought')}
                                                </TableHead>
                                                <TableHead>
                                                    {t('Partituur')}
                                                </TableHead>
                                                <TableHead className="w-0" />
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {parts.map((part) => (
                                                <TableRow key={part.id}>
                                                    <TableCell>
                                                        {part.view_url ? (
                                                            <a
                                                                href={
                                                                    part.view_url
                                                                }
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className="hover:underline"
                                                            >
                                                                {
                                                                    part
                                                                        .instrument_type
                                                                        .name
                                                                }
                                                            </a>
                                                        ) : (
                                                            part.instrument_type
                                                                .name
                                                        )}
                                                        {part.note && (
                                                            <span className="text-muted-foreground">
                                                                {' - '}
                                                                {part.note}
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-muted-foreground">
                                                        {part.view_url ? (
                                                            <a
                                                                href={
                                                                    part.view_url
                                                                }
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className="hover:underline"
                                                            >
                                                                {
                                                                    part.original_filename
                                                                }
                                                            </a>
                                                        ) : (
                                                            (part.original_filename ?? (
                                                                <span>
                                                                    &mdash;
                                                                </span>
                                                            ))
                                                        )}
                                                    </TableCell>
                                                    <TableCell>
                                                        {part.voice ?? (
                                                            <span className="text-muted-foreground">
                                                                &mdash;
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell>
                                                        {part.amount_bought ?? (
                                                            <span className="text-muted-foreground">
                                                                &mdash;
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell>
                                                        {part.is_conductor ? (
                                                            <Badge>
                                                                {t('Yes')}
                                                            </Badge>
                                                        ) : (
                                                            <span className="text-muted-foreground">
                                                                {t('No')}
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell>
                                                        {part.download_url && (
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                asChild
                                                            >
                                                                <a
                                                                    href={
                                                                        part.download_url
                                                                    }
                                                                    download
                                                                >
                                                                    <Download />
                                                                    <span className="sr-only">
                                                                        {t(
                                                                            'Download',
                                                                        )}
                                                                    </span>
                                                                </a>
                                                            </Button>
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                        </TabsContent>
                    </Tabs>
                </section>
            </div>
            <BatchPrintDialog
                open={batchPrintOpen}
                onOpenChange={setBatchPrintOpen}
                parts={parts}
                instrumentTypes={instrumentTypes}
            />
            <Dialog
                open={speelperiodeDialogOpen}
                onOpenChange={(open) => {
                    if (!open) setSpeelperiodeDialogOpen(false);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Add play period')}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div className="space-y-2">
                            <Label>{t('Orchestras')}</Label>
                            <Combobox
                                options={orchestraOptions}
                                value={speelperiodeForm.orchestra_id}
                                onChange={(v) =>
                                    setSpeelperiodeForm((f) => ({
                                        ...f,
                                        orchestra_id: v,
                                    }))
                                }
                            />
                        </div>
                        <div className="space-y-2">
                            <Label>{t('From')}</Label>
                            <Input
                                type="date"
                                value={speelperiodeForm.van}
                                onChange={(e) =>
                                    setSpeelperiodeForm((f) => ({
                                        ...f,
                                        van: e.target.value,
                                    }))
                                }
                            />
                        </div>
                        <div className="space-y-2">
                            <Label>{t('Until')}</Label>
                            <Input
                                type="date"
                                value={speelperiodeForm.tot}
                                onChange={(e) =>
                                    setSpeelperiodeForm((f) => ({
                                        ...f,
                                        tot: e.target.value,
                                    }))
                                }
                            />
                        </div>
                        <div className="space-y-2">
                            <Label>{t('Details')}</Label>
                            <Input
                                value={speelperiodeForm.details}
                                onChange={(e) =>
                                    setSpeelperiodeForm((f) => ({
                                        ...f,
                                        details: e.target.value,
                                    }))
                                }
                                placeholder={t('Details')}
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            onClick={submitSpeelperiode}
                            disabled={
                                submitting || !speelperiodeForm.orchestra_id
                            }
                        >
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
