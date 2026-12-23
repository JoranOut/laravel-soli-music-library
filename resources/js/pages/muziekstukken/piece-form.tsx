import { useForm, usePage } from '@inertiajs/react';
import { Headphones } from 'lucide-react';
import type { ReactNode } from 'react';
import { forwardRef, useEffect, useImperativeHandle } from 'react';
import { AccentSection } from '@/components/accent-section';
import { YouTubeIcon } from '@/components/icons/youtube';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import type { Orchestra, Piece } from '@/types/muziekstukken';

export type PieceFormData = {
    title: string;
    composer: string;
    arranger: string;
    publisher: string;
    difficulty: string;
    notes: string;
    bought_for: string;
    bought_for_occasion: string;
    buy_date: string;
    genre: string[];
    music_type: string;
    archive_number: string;
    status: string;
    audio_youtube_url: string;
    orchestras: number[];
};

export type PieceFormHandle = {
    getData: () => PieceFormData;
    isDirty: boolean;
};

type Props = {
    piece?: Piece;
    orchestras: Orchestra[];
    action?: string;
    method?: 'post' | 'put';
    canEditAllFields?: boolean;
    showOrchestraCheckboxes?: boolean;
    genreSuggestions?: string[];
    musicTypeSuggestions?: string[];
    composerSuggestions?: string[];
    arrangerSuggestions?: string[];
    publisherSuggestions?: string[];
    difficultySuggestions?: string[];
    boughtForSuggestions?: string[];
    boughtForOccasionSuggestions?: string[];
    defaultArchiveNumber?: string;
    onDirtyChange?: (dirty: boolean) => void;
    onStatusChange?: (status: string) => void;
    renderAudioMp3?: ReactNode;
};

function toOptions(values: string[]) {
    return values.map((v) => ({ value: v, label: v }));
}

function FieldGroup({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <fieldset className="border-t border-soli-sand p-4 first:border-t-0 sm:p-5">
            <legend className="sr-only">{title}</legend>
            <p
                aria-hidden
                className="mb-3 text-xs font-semibold tracking-widest text-soli-maroon uppercase"
            >
                {title}
            </p>
            {children}
        </fieldset>
    );
}

function FormField({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
    );
}

const PieceForm = forwardRef<PieceFormHandle, Props>(function PieceForm(
    {
        piece,
        orchestras,
        action,
        method,
        canEditAllFields = true,
        showOrchestraCheckboxes = true,
        genreSuggestions = [],
        musicTypeSuggestions = [],
        composerSuggestions = [],
        arrangerSuggestions = [],
        publisherSuggestions = [],
        difficultySuggestions = [],
        boughtForSuggestions = [],
        boughtForOccasionSuggestions = [],
        defaultArchiveNumber,
        onDirtyChange,
        onStatusChange,
        renderAudioMp3,
    },
    ref,
) {
    const { t } = useTranslation();
    const pageErrors = usePage().props.errors ?? {};

    const { data, setData, post, put, processing, isDirty } = useForm({
        title: piece?.title ?? '',
        composer: piece?.composer ?? '',
        arranger: piece?.arranger ?? '',
        publisher: piece?.publisher ?? '',
        difficulty: piece?.difficulty ?? '',
        notes: piece?.notes ?? '',
        bought_for: piece?.bought_for ?? '',
        bought_for_occasion: piece?.bought_for_occasion ?? '',
        buy_date: piece?.buy_date ?? '',
        genre: piece?.genre ?? ([] as string[]),
        music_type: piece?.music_type ?? '',
        archive_number: piece?.archive_number ?? defaultArchiveNumber ?? '',
        status: piece?.status ?? 'besteld',
        audio_youtube_url: piece?.audio_youtube_url ?? '',
        orchestras: piece?.orchestras.map((o) => o.id) ?? ([] as number[]),
    });

    useImperativeHandle(ref, () => ({
        getData: () => data,
        isDirty,
    }));

    useEffect(() => {
        onDirtyChange?.(isDirty);
    }, [isDirty, onDirtyChange]);

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        if (!action || !method) return;
        if (method === 'post') {
            post(action);
        } else {
            put(action, { preserveScroll: true });
        }
    }

    function toggleOrchestra(id: number) {
        setData(
            'orchestras',
            data.orchestras.includes(id)
                ? data.orchestras.filter((o) => o !== id)
                : [...data.orchestras, id],
        );
    }

    function toggleGenre(genre: string) {
        setData(
            'genre',
            data.genre.includes(genre)
                ? data.genre.filter((g) => g !== genre)
                : [...data.genre, genre],
        );
    }

    // Merge suggestions with current selections to show all relevant options
    const allGenreOptions = [
        ...new Set([...genreSuggestions, ...data.genre]),
    ].sort();

    const showSubmitButton = !!action;

    return (
        <form onSubmit={handleSubmit} className="space-y-4">
            {canEditAllFields ? (
                <>
                    <div className="rounded-lg border border-soli-line bg-soli-cream">
                        <FieldGroup title={t('General')}>
                            <div className="grid gap-4 sm:grid-cols-[10rem_1fr_12rem]">
                                <FormField
                                    id="archive_number"
                                    label={t('Archive number')}
                                    error={pageErrors.archive_number}
                                >
                                    <Input
                                        id="archive_number"
                                        value={data.archive_number}
                                        onChange={(e) =>
                                            setData(
                                                'archive_number',
                                                e.target.value,
                                            )
                                        }
                                        placeholder={t(
                                            'Enter an archive number',
                                        )}
                                    />
                                </FormField>
                                <FormField
                                    id="title"
                                    label={`${t('Title')} *`}
                                    error={pageErrors.title}
                                >
                                    <Input
                                        id="title"
                                        value={data.title}
                                        onChange={(e) =>
                                            setData('title', e.target.value)
                                        }
                                        placeholder={t('Enter a title')}
                                        required
                                    />
                                </FormField>
                                <FormField
                                    id="status"
                                    label={t('Status')}
                                    error={pageErrors.status}
                                >
                                    <Select
                                        id="status"
                                        value={data.status}
                                        onChange={(e) => {
                                            setData('status', e.target.value);
                                            onStatusChange?.(e.target.value);
                                        }}
                                    >
                                        <option value="besteld">
                                            {t('Besteld')}
                                        </option>
                                        <option value="analoog">
                                            {t('Analoog')}
                                        </option>
                                        <option value="digitaal">
                                            {t('Digitaal')}
                                        </option>
                                    </Select>
                                </FormField>
                            </div>
                        </FieldGroup>

                        <FieldGroup title={t('Creators')}>
                            <div className="grid gap-4 sm:grid-cols-2 md:grid-cols-3">
                                <FormField
                                    id="composer"
                                    label={t('Composer')}
                                    error={pageErrors.composer}
                                >
                                    <Combobox
                                        options={toOptions(composerSuggestions)}
                                        value={data.composer}
                                        onChange={(v) => setData('composer', v)}
                                        placeholder={t('Enter a composer')}
                                        allowCustom
                                    />
                                </FormField>
                                <FormField
                                    id="arranger"
                                    label={t('Arranger')}
                                    error={pageErrors.arranger}
                                >
                                    <Combobox
                                        options={toOptions(arrangerSuggestions)}
                                        value={data.arranger}
                                        onChange={(v) => setData('arranger', v)}
                                        placeholder={t('Enter an arranger')}
                                        allowCustom
                                    />
                                </FormField>
                                <FormField
                                    id="publisher"
                                    label={t('Publisher')}
                                    error={pageErrors.publisher}
                                >
                                    <Combobox
                                        options={toOptions(
                                            publisherSuggestions,
                                        )}
                                        value={data.publisher}
                                        onChange={(v) =>
                                            setData('publisher', v)
                                        }
                                        placeholder={t('Enter a publisher')}
                                        allowCustom
                                    />
                                </FormField>
                            </div>
                        </FieldGroup>

                        <FieldGroup title={t('Classification')}>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    id="music_type"
                                    label={t('Music type')}
                                    error={pageErrors.music_type}
                                >
                                    <Combobox
                                        options={toOptions(
                                            musicTypeSuggestions,
                                        )}
                                        value={data.music_type}
                                        onChange={(v) =>
                                            setData('music_type', v)
                                        }
                                        placeholder={t('Choose a music type')}
                                    />
                                </FormField>
                                <FormField
                                    id="difficulty"
                                    label={t('Difficulty')}
                                    error={pageErrors.difficulty}
                                >
                                    <Combobox
                                        options={toOptions(
                                            difficultySuggestions,
                                        )}
                                        value={data.difficulty}
                                        onChange={(v) =>
                                            setData('difficulty', v)
                                        }
                                        placeholder={t('Enter a difficulty')}
                                        allowCustom
                                    />
                                </FormField>
                            </div>
                        </FieldGroup>

                        <FieldGroup title={t('Purchase')}>
                            <div className="grid gap-4 sm:grid-cols-2 md:grid-cols-[1fr_1fr_12rem]">
                                <FormField
                                    id="bought_for"
                                    label={t('Bought for')}
                                    error={pageErrors.bought_for}
                                >
                                    <Combobox
                                        options={toOptions(
                                            boughtForSuggestions,
                                        )}
                                        value={data.bought_for}
                                        onChange={(v) =>
                                            setData('bought_for', v)
                                        }
                                        placeholder={t(
                                            'Enter who it was bought for',
                                        )}
                                        allowCustom
                                    />
                                </FormField>
                                <FormField
                                    id="bought_for_occasion"
                                    label={t('Bought for occasion')}
                                    error={pageErrors.bought_for_occasion}
                                >
                                    <Combobox
                                        options={toOptions(
                                            boughtForOccasionSuggestions,
                                        )}
                                        value={data.bought_for_occasion}
                                        onChange={(v) =>
                                            setData('bought_for_occasion', v)
                                        }
                                        placeholder={t('Enter an occasion')}
                                        allowCustom
                                    />
                                </FormField>
                                <FormField
                                    id="buy_date"
                                    label={t('Buy date')}
                                    error={pageErrors.buy_date}
                                >
                                    <Input
                                        id="buy_date"
                                        type="date"
                                        value={data.buy_date}
                                        onChange={(e) =>
                                            setData('buy_date', e.target.value)
                                        }
                                    />
                                </FormField>
                            </div>
                        </FieldGroup>

                        <FieldGroup title={t('Genre')}>
                            <div className="space-y-2">
                                {data.genre.length > 0 && (
                                    <div className="flex flex-wrap gap-1">
                                        {data.genre.map((g) => (
                                            <Badge
                                                key={g}
                                                variant="secondary"
                                                className="cursor-pointer bg-soli-sand text-soli-ink hover:bg-soli-sand/70"
                                                onClick={() => toggleGenre(g)}
                                            >
                                                {g} &times;
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                                <Combobox
                                    options={allGenreOptions
                                        .filter((g) => !data.genre.includes(g))
                                        .map((g) => ({ value: g, label: g }))}
                                    value=""
                                    onChange={(v) => {
                                        const trimmed = v.trim();
                                        if (
                                            trimmed &&
                                            !data.genre.includes(trimmed)
                                        ) {
                                            setData('genre', [
                                                ...data.genre,
                                                trimmed,
                                            ]);
                                        }
                                    }}
                                    placeholder={t('Choose a genre')}
                                />
                                {pageErrors.genre && (
                                    <p className="text-sm text-destructive">
                                        {pageErrors.genre}
                                    </p>
                                )}
                            </div>
                        </FieldGroup>

                        <FieldGroup title={t('Notes')}>
                            <Textarea
                                id="notes"
                                aria-label={t('Notes')}
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                                placeholder={t('Write any notes here')}
                                rows={3}
                            />
                            {pageErrors.notes && (
                                <p className="mt-2 text-sm text-destructive">
                                    {pageErrors.notes}
                                </p>
                            )}
                        </FieldGroup>
                    </div>
                    <div className="pt-6">
                        <AccentSection icon={Headphones} title={t('Audio')}>
                            <div className="space-y-2">
                                <Label htmlFor="audio_youtube_url">
                                    YouTube
                                </Label>
                                <div className="relative">
                                    <YouTubeIcon
                                        aria-hidden
                                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-soli-maroon/70"
                                    />
                                    <Input
                                        id="audio_youtube_url"
                                        value={data.audio_youtube_url}
                                        onChange={(e) =>
                                            setData(
                                                'audio_youtube_url',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="https://www.youtube.com/watch?v=..."
                                        className="pl-9"
                                    />
                                </div>
                                {pageErrors.audio_youtube_url && (
                                    <p className="text-sm text-destructive">
                                        {pageErrors.audio_youtube_url}
                                    </p>
                                )}
                            </div>

                            {piece && renderAudioMp3 && (
                                <div className="space-y-2">
                                    <Label>MP3</Label>
                                    {renderAudioMp3}
                                </div>
                            )}
                            {!piece && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'MP3 audio and parts can be added after saving.',
                                    )}
                                </p>
                            )}
                        </AccentSection>
                    </div>
                </>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-1">
                        <Label>{t('Title')}</Label>
                        <p className="text-sm">{piece?.title || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Composer')}</Label>
                        <p className="text-sm">{piece?.composer || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Arranger')}</Label>
                        <p className="text-sm">{piece?.arranger || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Publisher')}</Label>
                        <p className="text-sm">{piece?.publisher || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Difficulty')}</Label>
                        <p className="text-sm">{piece?.difficulty || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Bought for')}</Label>
                        <p className="text-sm">{piece?.bought_for || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Bought for occasion')}</Label>
                        <p className="text-sm">
                            {piece?.bought_for_occasion || '-'}
                        </p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Buy date')}</Label>
                        <p className="text-sm">{piece?.buy_date || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Archive number')}</Label>
                        <p className="text-sm">
                            {piece?.archive_number || '-'}
                        </p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Music type')}</Label>
                        <p className="text-sm">{piece?.music_type || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Status')}</Label>
                        <p className="text-sm">{piece?.status || '-'}</p>
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Genre')}</Label>
                        <div className="flex flex-wrap gap-1">
                            {piece?.genre && piece.genre.length > 0 ? (
                                piece.genre.map((g) => (
                                    <Badge key={g} variant="secondary">
                                        {g}
                                    </Badge>
                                ))
                            ) : (
                                <p className="text-sm">-</p>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {showOrchestraCheckboxes && (
                <div className="space-y-2">
                    <Label>{t('In use by')}</Label>
                    <div className="flex flex-wrap gap-4">
                        {orchestras.map((orchestra) => (
                            <label
                                key={orchestra.id}
                                className="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    checked={data.orchestras.includes(
                                        orchestra.id,
                                    )}
                                    onCheckedChange={() =>
                                        toggleOrchestra(orchestra.id)
                                    }
                                />
                                {orchestra.name}
                            </label>
                        ))}
                    </div>
                    {pageErrors.orchestras && (
                        <p className="text-sm text-destructive">
                            {pageErrors.orchestras}
                        </p>
                    )}
                </div>
            )}

            {showSubmitButton && (
                <Button type="submit" disabled={processing}>
                    {t('Save')}
                </Button>
            )}
        </form>
    );
});

export default PieceForm;
