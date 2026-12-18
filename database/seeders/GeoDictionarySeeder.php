<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GeoDictionarySeeder extends Seeder
{
    public function run(): void
    {
        $russia = $this->seedCountries();
        $regionMap = $this->seedRussianRegions($russia);
        $this->seedRussianCities($regionMap);
    }

    private function seedCountries(): Country
    {
        $rows = [
            ['name' => 'Россия', 'iso2' => 'RU', 'slug' => Country::SLUG_RUSSIA, 'has_region_directory' => true, 'sort_order' => 1, 'pochta_country_code' => null],
            // PTM-2 codes from https://tariff.pochta.ru/v2/dictionary/country
            ['name' => 'Армения', 'iso2' => 'AM', 'slug' => 'armenia', 'has_region_directory' => false, 'sort_order' => 2, 'pochta_country_code' => 51],
            ['name' => 'Казахстан', 'iso2' => 'KZ', 'slug' => 'kazakhstan', 'has_region_directory' => false, 'sort_order' => 3, 'pochta_country_code' => 398],
            ['name' => 'Киргизия', 'iso2' => 'KG', 'slug' => 'kyrgyzstan', 'has_region_directory' => false, 'sort_order' => 4, 'pochta_country_code' => 417],
            ['name' => 'Индия', 'iso2' => 'IN', 'slug' => 'india', 'has_region_directory' => false, 'sort_order' => 5, 'pochta_country_code' => 356],
            ['name' => 'Таиланд', 'iso2' => 'TH', 'slug' => 'thailand', 'has_region_directory' => false, 'sort_order' => 6, 'pochta_country_code' => 764],
        ];

        $russia = null;

        foreach ($rows as $row) {
            $country = Country::query()->firstOrNew(['slug' => $row['slug']]);
            $country->fill([
                'name' => $row['name'],
                'iso2' => $row['iso2'],
                'has_region_directory' => $row['has_region_directory'],
                'is_active' => true,
                'sort_order' => $row['sort_order'],
            ]);
            // Do not overwrite admin-edited PTM-2 codes.
            if ($country->pochta_country_code === null && $row['pochta_country_code'] !== null) {
                $country->pochta_country_code = $row['pochta_country_code'];
            }
            $country->save();

            if ($country->slug === Country::SLUG_RUSSIA) {
                $russia = $country;
            }
        }

        return $russia;
    }

    /**
     * @return array<string, Region> keyed by normalized alias/name
     */
    private function seedRussianRegions(Country $russia): array
    {
        $items = require database_path('data/russian_regions.php');
        $map = [];
        $sort = 0;

        foreach ($items as $item) {
            $sort++;
            $region = Region::query()->updateOrCreate(
                [
                    'country_id' => $russia->id,
                    'region_code' => $item['code'],
                ],
                [
                    'name' => $item['name'],
                    'fias_id' => $item['fias_id'],
                    'is_active' => true,
                    'is_manual' => false,
                    'sort_order' => $sort,
                ]
            );

            $keys = array_merge([$item['name']], $item['aliases'] ?? []);
            foreach ($keys as $key) {
                $map[$this->normalize($key)] = $region;
            }
        }

        return $map;
    }

    /**
     * Cities with city status (город) from open dataset matched to FIAS region codes.
     * Full GAR LEVEL=5/6 import: php artisan geo:import-gar {path}
     *
     * @param  array<string, Region>  $regionMap
     */
    private function seedRussianCities(array $regionMap): void
    {
        $path = database_path('data/russian-cities-opendata.json');
        if (! is_file($path)) {
            $this->command?->warn('russian-cities-opendata.json missing — cities not seeded.');

            return;
        }

        $cities = json_decode((string) file_get_contents($path), true);
        if (! is_array($cities)) {
            return;
        }

        $inserted = 0;
        $skipped = 0;

        DB::transaction(function () use ($cities, $regionMap, &$inserted, &$skipped) {
            foreach ($cities as $row) {
                $name = trim((string) ($row['name'] ?? ''));
                $subject = trim((string) ($row['subject'] ?? ''));
                if ($name === '' || $subject === '') {
                    $skipped++;

                    continue;
                }

                $region = $regionMap[$this->normalize($subject)] ?? null;
                if ($region === null) {
                    $skipped++;

                    continue;
                }

                // Do not overwrite manually added cities with the same name in the region.
                $existingManual = City::query()
                    ->where('region_id', $region->id)
                    ->where('name', $name)
                    ->where('is_manual', true)
                    ->exists();

                if ($existingManual) {
                    $skipped++;

                    continue;
                }

                City::query()->updateOrCreate(
                    [
                        'region_id' => $region->id,
                        'name' => $name,
                        'is_manual' => false,
                    ],
                    [
                        'type_name' => 'г',
                        'gar_level' => 5,
                        'is_active' => true,
                        'sort_order' => 0,
                    ]
                );
                $inserted++;
            }
        });

        $this->command?->info("Cities upserted: {$inserted}, skipped: {$skipped}");
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace(['ё', '—', '–'], ['е', '-', '-'], $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return $value;
    }
}
