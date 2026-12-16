<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use Illuminate\Console\Command;
use XMLReader;

/**
 * Import Russian cities from official GAR/FIAS AS_ADDR_OBJ XML.
 *
 * Download full or regional dump from https://fias-file.nalog.ru/ (ФНС ГАР),
 * then run: php artisan geo:import-gar /path/to/AS_ADDR_OBJ_*.XML
 *
 * Imports only actual/active city-level objects (LEVEL=5, typename г/Город).
 * Does not delete is_manual cities. Upserts by fias_id.
 */
class ImportGarCitiesCommand extends Command
{
    protected $signature = 'geo:import-gar
        {path : Path to AS_ADDR_OBJ XML file or directory with such files}
        {--region= : Limit to FIAS region_code (e.g. 77)}
        {--dry-run : Parse without writing}';

    protected $description = 'Import Russian cities from GAR/FIAS AS_ADDR_OBJ XML';

    public function handle(): int
    {
        $path = $this->argument('path');
        $files = $this->resolveFiles($path);
        if ($files === []) {
            $this->error('No AS_ADDR_OBJ XML files found.');

            return self::FAILURE;
        }

        $russia = Country::query()->where('slug', Country::SLUG_RUSSIA)->first();
        if (! $russia) {
            $this->error('Russia country missing. Run GeoDictionarySeeder first.');

            return self::FAILURE;
        }

        $regions = Region::query()
            ->where('country_id', $russia->id)
            ->whereNotNull('region_code')
            ->get()
            ->keyBy('region_code');

        $limitRegion = $this->option('region');
        $dry = (bool) $this->option('dry-run');
        $imported = 0;
        $skipped = 0;

        foreach ($files as $file) {
            $this->info('Reading '.$file);
            [$i, $s] = $this->importFile($file, $regions, $limitRegion, $dry);
            $imported += $i;
            $skipped += $s;
        }

        $this->info("Done. imported={$imported} skipped={$skipped} dry-run=".($dry ? 'yes' : 'no'));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function resolveFiles(string $path): array
    {
        if (is_file($path)) {
            return [$path];
        }

        if (! is_dir($path)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $name = $file->getFilename();
            if (preg_match('/AS_ADDR_OBJ.*\.XML$/i', $name)) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @param  \Illuminate\Support\Collection<string, Region>  $regions
     * @return array{0: int, 1: int}
     */
    private function importFile(string $file, $regions, ?string $limitRegion, bool $dry): array
    {
        $reader = new XMLReader;
        if (! $reader->open($file)) {
            $this->warn('Cannot open '.$file);

            return [0, 0];
        }

        $imported = 0;
        $skipped = 0;

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'OBJECT') {
                continue;
            }

            $level = (int) $reader->getAttribute('LEVEL');
            $isActual = (string) $reader->getAttribute('ISACTUAL');
            $isActive = (string) $reader->getAttribute('ISACTIVE');
            $typeName = (string) $reader->getAttribute('TYPENAME');
            $name = trim((string) $reader->getAttribute('NAME'));
            $guid = (string) $reader->getAttribute('OBJECTGUID');
            $objectId = (string) $reader->getAttribute('OBJECTID');

            // LEVEL 5 = city in GAR. Keep only «г» / city type names.
            if ($level !== 5) {
                $skipped++;

                continue;
            }

            if ($isActual !== '1' || $isActive !== '1') {
                $skipped++;

                continue;
            }

            $typeNorm = mb_strtolower(trim($typeName));
            if (! in_array($typeNorm, ['г', 'г.', 'город'], true)) {
                $skipped++;

                continue;
            }

            if ($name === '' || $guid === '') {
                $skipped++;

                continue;
            }

            // REGIONCODE is not always on ADDR_OBJ; infer from path folder or attribute if present.
            $regionCode = $reader->getAttribute('REGIONCODE')
                ?: $this->regionCodeFromPath($file);

            if ($limitRegion && $regionCode !== $limitRegion) {
                $skipped++;

                continue;
            }

            if (! $regionCode || ! $regions->has($regionCode)) {
                $skipped++;

                continue;
            }

            /** @var Region $region */
            $region = $regions->get($regionCode);

            if ($dry) {
                $imported++;

                continue;
            }

            City::query()->updateOrCreate(
                ['fias_id' => $guid],
                [
                    'region_id' => $region->id,
                    'name' => $name,
                    'type_name' => $typeName !== '' ? $typeName : 'г',
                    'gar_level' => 5,
                    'is_active' => true,
                    'is_manual' => false,
                    'sort_order' => 0,
                ]
            );

            if ($region->fias_id === null && $level === 1) {
                // no-op: regions imported separately
            }

            unset($objectId);
            $imported++;
        }

        $reader->close();

        return [$imported, $skipped];
    }

    private function regionCodeFromPath(string $file): ?string
    {
        if (preg_match('#(?:/|\\\\)(\d{2})(?:/|\\\\)#', $file, $m)) {
            return $m[1];
        }

        return null;
    }
}
