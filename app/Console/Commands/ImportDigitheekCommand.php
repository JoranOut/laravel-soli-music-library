<?php

namespace App\Console\Commands;

use App\Models\Genre;
use App\Models\InstrumentType;
use App\Models\MusicType;
use App\Models\Piece;
use App\Services\Digitheek\DigitheekRowMapper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;

class ImportDigitheekCommand extends Command
{
    protected $signature = 'music:import-digitheek
        {file : Path to the DigiTheek .xlsx export}
        {--dry-run : Report what would be imported without writing}';

    protected $description = 'Import analogue pieces and their part counts from the legacy DigiTheek export';

    public function handle(): int
    {
        $file = $this->argument('file');
        if (! is_readable($file)) {
            $this->error("Cannot read {$file}");

            return self::FAILURE;
        }

        $typeIds = InstrumentType::pluck('id', 'name');
        $missing = array_diff(DigitheekRowMapper::partTypeNames(), $typeIds->keys()->all());
        if ($missing !== []) {
            $this->error('Missing instrument types: '.implode(', ', $missing));

            return self::FAILURE;
        }

        $mapper = new DigitheekRowMapper(
            Genre::orderBy('sort_order')->pluck('name')->all(),
            MusicType::orderBy('sort_order')->pluck('name')->all(),
        );
        $existing = Piece::withTrashed()->whereNotNull('archive_number')->pluck('archive_number')->flip();
        $dryRun = (bool) $this->option('dry-run');

        $imported = 0;
        $partCount = 0;
        $skipped = [];
        $warnings = [];
        $seen = [];

        foreach ($this->rows($file) as $line => $row) {
            $mapped = $mapper->map($row);
            $label = "row {$line}".($mapped['archive_number'] ? " (#{$mapped['archive_number']})" : '');

            if ($mapped['skip'] !== null) {
                $skipped[] = "{$label}: {$mapped['skip']}";

                continue;
            }
            if ($existing->has($mapped['archive_number']) || isset($seen[$mapped['archive_number']])) {
                $skipped[] = "{$label}: archive number already exists";

                continue;
            }
            $seen[$mapped['archive_number']] = true;

            foreach ($mapped['warnings'] as $warning) {
                $warnings[] = "{$label}: {$warning}";
            }

            if (! $dryRun) {
                DB::transaction(function () use ($mapped, $typeIds) {
                    $piece = Piece::create($mapped['piece']);
                    foreach ($mapped['parts'] as $part) {
                        $piece->parts()->create([
                            'instrument_type_id' => $typeIds[$part['type']],
                            'is_conductor' => $part['is_conductor'],
                            'voice' => $part['voice'],
                            'note' => $part['note'],
                            'amount_bought' => $part['amount'],
                        ]);
                    }
                });
            }

            $imported++;
            $partCount += count($mapped['parts']);
        }

        foreach ($skipped as $line) {
            $this->line("<comment>skipped</comment> {$line}");
        }
        foreach ($warnings as $line) {
            $this->line("<comment>warning</comment> {$line}");
        }

        $verb = $dryRun ? 'Would import' : 'Imported';
        $this->info("{$verb} {$imported} pieces with {$partCount} parts; skipped ".count($skipped).', '.count($warnings).' warnings');

        return self::SUCCESS;
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function rows(string $file): \Generator
    {
        $reader = new Reader;
        $reader->open($file);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $header = null;
                foreach ($sheet->getRowIterator() as $index => $row) {
                    $values = $row->toArray();
                    if ($header === null) {
                        $header = array_map(fn ($h) => is_string($h) ? trim($h) : $h, $values);

                        continue;
                    }
                    $assoc = [];
                    foreach ($header as $i => $name) {
                        if (is_string($name) && $name !== '') {
                            $assoc[$name] = $values[$i] ?? null;
                        }
                    }
                    yield $index => $assoc;
                }

                break;
            }
        } finally {
            $reader->close();
        }
    }
}
