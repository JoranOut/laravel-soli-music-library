import { Head } from '@inertiajs/react';
import { ChevronDown, Download, Eye, Music, Pause, Play } from 'lucide-react';
import { AccentSection } from '@/components/accent-section';
import { YouTubeIcon } from '@/components/icons/youtube';
import { PageBanner } from '@/components/page-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { Track } from '@/hooks/use-audio-player';
import { useAudioPlayer } from '@/hooks/use-audio-player';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import type {
    AudioTrack,
    DashboardPiece,
    OrchestraGroup,
    Part,
} from '@/types/muziekstukken';

type Props = {
    orchestraGroups: OrchestraGroup[];
};

async function handleDownload(partId: number) {
    const response = await fetch(`/parts/${partId}/download-url`);
    const { url } = await response.json();
    window.location.href = url;
}

async function handleView(partId: number) {
    const response = await fetch(`/parts/${partId}/view-url`);
    const { url } = await response.json();
    window.open(url, '_blank');
}

function PieceTitle({ piece, part }: { piece: DashboardPiece; part: Part }) {
    if (part.original_filename !== null) {
        return (
            <button
                type="button"
                className="cursor-pointer text-left font-semibold text-soli-ink hover:text-soli-maroon hover:underline"
                onClick={() => handleView(part.id)}
            >
                {piece.title}
            </button>
        );
    }
    return <span className="font-semibold text-soli-ink">{piece.title}</span>;
}

function InstrumentLabel({ part }: { part: Part }) {
    return (
        <>
            {part.instrument_type.name}
            {part.voice != null && ` ${part.voice}`}
            {part.note && (
                <span className="text-muted-foreground">
                    {' - '}
                    {part.note}
                </span>
            )}
        </>
    );
}

function trackLabel(
    track: AudioTrack,
    t: (key: string) => string,
): { title: string; detail: string | null } {
    const detail = [track.recorded_on, track.orchestra, track.occasion]
        .filter(Boolean)
        .join(' · ');

    return {
        title: track.title ?? t('Audio file'),
        detail: detail || null,
    };
}

function AudioMenu({
    piece,
    t,
    toggle,
    isPlaying,
    isCurrentTrack,
}: {
    piece: DashboardPiece;
    t: (key: string) => string;
    toggle: (track: Track) => void;
    isPlaying: boolean;
    isCurrentTrack: (url: string) => boolean;
}) {
    const tracks = piece.audio_tracks;
    const play = (track: AudioTrack) =>
        toggle({
            title:
                tracks.length > 1 && track.title
                    ? `${piece.title} · ${track.title}`
                    : piece.title,
            composer: track.occasion
                ? [track.orchestra, track.occasion].filter(Boolean).join(' · ')
                : piece.composer,
            url: track.url,
        });
    const playing = (track: AudioTrack) =>
        isPlaying && isCurrentTrack(track.url);

    if (tracks.length === 0) {
        return null;
    }

    if (tracks.length === 1) {
        return (
            <Button variant="ghost" size="icon" onClick={() => play(tracks[0])}>
                {playing(tracks[0]) ? <Pause /> : <Play />}
                <span className="sr-only">{t('Play')}</span>
            </Button>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="sm" className="gap-0.5 px-2">
                    {tracks.some(playing) ? <Pause /> : <Play />}
                    <ChevronDown className="size-3" />
                    <span className="sr-only">{t('Choose a recording')}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80">
                {tracks.map((track) => (
                    <DropdownMenuItem
                        key={track.url}
                        onSelect={() => play(track)}
                    >
                        {playing(track) ? <Pause /> : <Play />}
                        <span className="min-w-0">
                            <span className="block truncate">
                                {trackLabel(track, t).title}
                            </span>
                            {trackLabel(track, t).detail && (
                                <span className="block truncate text-xs text-muted-foreground">
                                    {trackLabel(track, t).detail}
                                </span>
                            )}
                        </span>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function PartActions({
    piece,
    part,
    t,
    toggle,
    isPlaying,
    isCurrentTrack,
}: {
    piece: DashboardPiece;
    part: Part;
    t: (key: string) => string;
    toggle: (track: {
        title: string;
        composer: string | null;
        url: string;
    }) => void;
    isPlaying: boolean;
    isCurrentTrack: (url: string) => boolean;
}) {
    if (part.original_filename === null) {
        return (
            <span className="text-xs text-muted-foreground italic">
                {t('Sheet is not digitally available')}
            </span>
        );
    }

    return (
        <div className="flex items-center justify-end gap-1">
            <Button
                variant="ghost"
                size="icon"
                onClick={() => handleView(part.id)}
            >
                <Eye />
                <span className="sr-only">{t('View')}</span>
            </Button>
            <Button
                variant="ghost"
                size="icon"
                onClick={() => handleDownload(part.id)}
            >
                <Download />
                <span className="sr-only">{t('Download')}</span>
            </Button>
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
            <AudioMenu
                piece={piece}
                t={t}
                toggle={toggle}
                isPlaying={isPlaying}
                isCurrentTrack={isCurrentTrack}
            />
        </div>
    );
}

export default function Welcome({ orchestraGroups }: Props) {
    const { t } = useTranslation();
    const { isPlaying, isCurrentTrack, toggle } = useAudioPlayer();

    return (
        <AppLayout breadcrumbs={[{ title: t('My Music'), href: '/' }]}>
            <Head title={t('My Music')} />
            <div className="space-y-10 p-4 md:p-6">
                <PageBanner
                    eyebrow={t('Library')}
                    title={t('My Music')}
                    className="-mx-4 -mt-4 md:-mx-6 md:-mt-6"
                />

                {orchestraGroups.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('No assignments yet.')}
                    </p>
                ) : (
                    orchestraGroups.map((group) => (
                        <AccentSection
                            key={group.orchestra.id}
                            icon={Music}
                            title={group.orchestra.name}
                        >
                            <div className="-mt-3 flex flex-wrap gap-1">
                                {group.instruments.map((instrument) => (
                                    <Badge
                                        key={instrument.id}
                                        variant="outline"
                                        className="border-soli-line font-normal text-muted-foreground"
                                    >
                                        {instrument.name}
                                    </Badge>
                                ))}
                            </div>

                            {group.pieces.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('No music parts available.')}
                                </p>
                            ) : (
                                <>
                                    {/* Desktop table */}
                                    <div className="hidden overflow-hidden rounded-lg border border-soli-line md:block">
                                        <Table className="table-fixed">
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead className="w-[40%]">
                                                        {t('Piece')}
                                                    </TableHead>
                                                    <TableHead className="w-[25%]">
                                                        {t('Composer')}
                                                    </TableHead>
                                                    <TableHead>
                                                        {t('Instrument')}
                                                    </TableHead>
                                                    <TableHead className="w-48" />
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {group.pieces.flatMap((piece) =>
                                                    piece.parts.map((part) => (
                                                        <TableRow key={part.id}>
                                                            <TableCell>
                                                                <PieceTitle
                                                                    piece={
                                                                        piece
                                                                    }
                                                                    part={part}
                                                                />
                                                            </TableCell>
                                                            <TableCell className="text-muted-foreground">
                                                                {piece.composer ?? (
                                                                    <span className="text-muted-foreground">
                                                                        —
                                                                    </span>
                                                                )}
                                                            </TableCell>
                                                            <TableCell>
                                                                <InstrumentLabel
                                                                    part={part}
                                                                />
                                                            </TableCell>
                                                            <TableCell>
                                                                <PartActions
                                                                    piece={
                                                                        piece
                                                                    }
                                                                    part={part}
                                                                    t={t}
                                                                    toggle={
                                                                        toggle
                                                                    }
                                                                    isPlaying={
                                                                        isPlaying
                                                                    }
                                                                    isCurrentTrack={
                                                                        isCurrentTrack
                                                                    }
                                                                />
                                                            </TableCell>
                                                        </TableRow>
                                                    )),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </div>

                                    {/* Mobile card list */}
                                    <div className="space-y-3 md:hidden">
                                        {group.pieces.flatMap((piece) =>
                                            piece.parts.map((part) => (
                                                <div
                                                    key={part.id}
                                                    className="rounded-lg border border-l-4 border-soli-line border-l-soli-maroon/70 bg-soli-cream p-4"
                                                >
                                                    <div className="flex items-start justify-between gap-2">
                                                        <div className="min-w-0 flex-1 space-y-1">
                                                            <div className="font-medium">
                                                                <PieceTitle
                                                                    piece={
                                                                        piece
                                                                    }
                                                                    part={part}
                                                                />
                                                            </div>
                                                            <div className="text-sm text-muted-foreground">
                                                                <InstrumentLabel
                                                                    part={part}
                                                                />
                                                                {piece.composer && (
                                                                    <>
                                                                        {' '}
                                                                        &middot;{' '}
                                                                        {
                                                                            piece.composer
                                                                        }
                                                                    </>
                                                                )}
                                                            </div>
                                                        </div>
                                                        <div className="shrink-0">
                                                            <PartActions
                                                                piece={piece}
                                                                part={part}
                                                                t={t}
                                                                toggle={toggle}
                                                                isPlaying={
                                                                    isPlaying
                                                                }
                                                                isCurrentTrack={
                                                                    isCurrentTrack
                                                                }
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                            )),
                                        )}
                                    </div>
                                </>
                            )}
                        </AccentSection>
                    ))
                )}
            </div>
        </AppLayout>
    );
}
