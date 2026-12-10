import { Input } from '@/components/ui/input';
import { useGroupedTypes } from '@/hooks/use-grouped-types';
import { useTranslation } from '@/hooks/use-translation';
import type { InstrumentType, Part } from '@/types/muziekstukken';

export function matrixKey(
    typeId: number,
    note: string | null,
    voice: number,
): string {
    return `type_${typeId}_n${note ?? ''}_v${voice}`;
}

export function parseMatrixKey(
    key: string,
): { typeId: number; note: string | null; voice: number } | null {
    const match = key.match(/^type_(\d+)_n(.*)_v(\d+)$/);
    if (!match) return null;
    return {
        typeId: parseInt(match[1]),
        note: match[2] === '' ? null : match[2],
        voice: parseInt(match[3]),
    };
}

type Props = {
    instrumentTypes: InstrumentType[];
    parts: Part[];
    matrixEdits: Record<string, number>;
    onMatrixChange: (key: string, value: number) => void;
};

export default function PartsMatrix({
    instrumentTypes,
    parts,
    matrixEdits,
    onMatrixChange,
}: Props) {
    const { t } = useTranslation();
    const { families } = useGroupedTypes(instrumentTypes, parts);

    return (
        <div className="space-y-6">
            {/* Conductor part */}
            <div className="space-y-2">
                <h3 className="text-sm font-medium text-muted-foreground">
                    {t('Conductor part')}
                </h3>
                <div className="flex items-center gap-2">
                    <span className="text-sm">{t('Partituur')}</span>
                    <Input
                        type="number"
                        min="0"
                        className="w-[80px]"
                        value={matrixEdits['conductor'] ?? 0}
                        onChange={(e) =>
                            onMatrixChange(
                                'conductor',
                                Math.max(0, parseInt(e.target.value) || 0),
                            )
                        }
                    />
                </div>
            </div>

            {/* Instrument families grid */}
            <div className="grid gap-6 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                {families.map(({ familyName, types }) => (
                    <div key={familyName} className="space-y-2">
                        <h3 className="text-sm font-semibold">{familyName}</h3>
                        <ul className="space-y-1">
                            {types.flatMap(({ type }) => {
                                // One row group per key (note); the unnoted group is always shown
                                const notes = new Set<string>(['']);
                                for (const key of Object.keys(matrixEdits)) {
                                    const parsed = parseMatrixKey(key);
                                    if (parsed?.typeId === type.id) {
                                        notes.add(parsed.note ?? '');
                                    }
                                }

                                return [...notes].sort().flatMap((note) => {
                                    // Show voice N+1 once voice N has an amount
                                    const voices: number[] = [1];
                                    let v = 1;
                                    while (
                                        (matrixEdits[
                                            matrixKey(type.id, note || null, v)
                                        ] ?? 0) > 0
                                    ) {
                                        v++;
                                        voices.push(v);
                                    }

                                    return voices.map((voice) => {
                                        const key = matrixKey(
                                            type.id,
                                            note || null,
                                            voice,
                                        );
                                        return (
                                            <li
                                                key={key}
                                                className="flex items-center justify-between text-sm"
                                            >
                                                <span>
                                                    {type.name}
                                                    {voices.length > 1 &&
                                                        ` ${voice}`}
                                                    {note && (
                                                        <span className="ml-1 text-muted-foreground">
                                                            ({note})
                                                        </span>
                                                    )}
                                                </span>
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    className="w-[70px]"
                                                    value={
                                                        matrixEdits[key] ?? 0
                                                    }
                                                    onChange={(e) =>
                                                        onMatrixChange(
                                                            key,
                                                            Math.max(
                                                                0,
                                                                parseInt(
                                                                    e.target
                                                                        .value,
                                                                ) || 0,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </li>
                                        );
                                    });
                                });
                            })}
                        </ul>
                    </div>
                ))}
            </div>
        </div>
    );
}
