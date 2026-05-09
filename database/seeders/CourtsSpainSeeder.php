<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * CourtsSpainSeeder.
 *
 * Cataloga ~50 juzgados/tribunales representativos del territorio español.
 * Idempotente: usa updateOrInsert por `name`, así que volver a ejecutarlo
 * no duplica registros y refresca metadatos.
 *
 * Reglas:
 *   - Sin emails reales (todos null o @example.com cuando se rellene).
 *   - Sin teléfonos reales (todos null en este seed).
 *   - Sin datos personales: solo organismos públicos.
 */
class CourtsSpainSeeder extends Seeder
{
    public function run(): void
    {
        $rows = array_merge(
            $this->topCourts(),
            $this->superiorCourtsByCcaa(),
            $this->provincialAudiences(),
            $this->firstInstanceCourts(),
            $this->instructionCourts(),
            $this->socialCourts(),
            $this->mercantileCourts(),
            $this->familyCourts(),
        );

        $now = now();

        foreach ($rows as $row) {
            DB::table('courts')->updateOrInsert(
                ['name' => $row['name']],
                array_merge($row, [
                    'address' => $row['address'] ?? null,
                    'phone' => $row['phone'] ?? null,
                    'email' => $row['email'] ?? null,
                    'notes' => $row['notes'] ?? null,
                    'judicial_district' => $row['judicial_district'] ?? null,
                    'updated_at' => $now,
                    'created_at' => $row['created_at'] ?? $now,
                ])
            );
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function topCourts(): array
    {
        return [
            ['name' => 'Tribunal Supremo — Sala Primera (Civil)', 'type' => 'ts', 'jurisdiction' => 'civil', 'city' => 'Madrid'],
            ['name' => 'Tribunal Supremo — Sala Segunda (Penal)', 'type' => 'ts', 'jurisdiction' => 'penal', 'city' => 'Madrid'],
            ['name' => 'Tribunal Supremo — Sala Tercera (Contencioso-Administrativo)', 'type' => 'ts', 'jurisdiction' => 'contencioso', 'city' => 'Madrid'],
            ['name' => 'Tribunal Supremo — Sala Cuarta (Social)', 'type' => 'ts', 'jurisdiction' => 'social', 'city' => 'Madrid'],
            ['name' => 'Audiencia Nacional — Sala de lo Penal', 'type' => 'an', 'jurisdiction' => 'penal', 'city' => 'Madrid'],
            ['name' => 'Audiencia Nacional — Sala de lo Contencioso-Administrativo', 'type' => 'an', 'jurisdiction' => 'contencioso', 'city' => 'Madrid'],
        ];
    }

    /**
     * 17 Tribunales Superiores de Justicia (uno por CCAA).
     *
     * @return array<int, array<string, mixed>>
     */
    private function superiorCourtsByCcaa(): array
    {
        $tsj = [
            ['Andalucía',         'Granada'],
            ['Aragón',            'Zaragoza'],
            ['Asturias',          'Oviedo'],
            ['Illes Balears',     'Palma'],
            ['Canarias',          'Las Palmas de Gran Canaria'],
            ['Cantabria',         'Santander'],
            ['Castilla-La Mancha', 'Albacete'],
            ['Castilla y León',   'Burgos'],
            ['Cataluña',          'Barcelona'],
            ['Comunidad Valenciana', 'Valencia'],
            ['Extremadura',       'Cáceres'],
            ['Galicia',           'A Coruña'],
            ['La Rioja',          'Logroño'],
            ['Madrid',            'Madrid'],
            ['Región de Murcia',  'Murcia'],
            ['Comunidad Foral de Navarra', 'Pamplona'],
            ['País Vasco',        'Bilbao'],
        ];

        $rows = [];
        foreach ($tsj as [$ccaa, $city]) {
            $rows[] = [
                'name' => "Tribunal Superior de Justicia de {$ccaa} — Sala de lo Civil y Penal",
                'type' => 'tsj',
                'jurisdiction' => 'civil',
                'city' => $city,
            ];
            $rows[] = [
                'name' => "Tribunal Superior de Justicia de {$ccaa} — Sala de lo Contencioso-Administrativo",
                'type' => 'tsj',
                'jurisdiction' => 'contencioso',
                'city' => $city,
            ];
        }

        return $rows;
    }

    /**
     * Audiencias Provinciales — muestra representativa de capitales de provincia.
     *
     * @return array<int, array<string, mixed>>
     */
    private function provincialAudiences(): array
    {
        $cities = [
            'Madrid', 'Barcelona', 'Sevilla', 'Valencia', 'Zaragoza',
            'Málaga', 'Bilbao', 'A Coruña', 'Granada', 'Murcia',
            'Alicante', 'Valladolid', 'Pamplona', 'Las Palmas de Gran Canaria',
            'Santa Cruz de Tenerife', 'Oviedo', 'Santander', 'Toledo',
            'Cáceres', 'Badajoz', 'Burgos', 'Salamanca', 'Lleida',
            'Tarragona', 'Girona',
        ];

        $rows = [];
        foreach ($cities as $city) {
            $rows[] = [
                'name' => "Audiencia Provincial de {$city} — Sección Civil",
                'type' => 'audiencia_provincial',
                'jurisdiction' => 'civil',
                'city' => $city,
            ];
            $rows[] = [
                'name' => "Audiencia Provincial de {$city} — Sección Penal",
                'type' => 'audiencia_provincial',
                'jurisdiction' => 'penal',
                'city' => $city,
            ];
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function firstInstanceCourts(): array
    {
        $cities = ['Madrid', 'Barcelona', 'Sevilla', 'Valencia'];
        $rows = [];
        foreach ($cities as $city) {
            for ($n = 1; $n <= 3; $n++) {
                $rows[] = [
                    'name' => "Juzgado de 1ª Instancia nº {$n} de {$city}",
                    'type' => 'juzgado_instancia',
                    'jurisdiction' => 'civil',
                    'city' => $city,
                    'judicial_district' => $city,
                ];
            }
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function instructionCourts(): array
    {
        $cities = ['Madrid', 'Barcelona', 'Sevilla', 'Valencia'];
        $rows = [];
        foreach ($cities as $city) {
            for ($n = 1; $n <= 2; $n++) {
                $rows[] = [
                    'name' => "Juzgado de Instrucción nº {$n} de {$city}",
                    'type' => 'juzgado_instruccion',
                    'jurisdiction' => 'penal',
                    'city' => $city,
                    'judicial_district' => $city,
                ];
            }
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function socialCourts(): array
    {
        $cities = ['Madrid', 'Barcelona', 'Sevilla', 'Valencia'];
        $rows = [];
        foreach ($cities as $city) {
            $rows[] = [
                'name' => "Juzgado de lo Social nº 1 de {$city}",
                'type' => 'juzgado_social',
                'jurisdiction' => 'social',
                'city' => $city,
                'judicial_district' => $city,
            ];
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function mercantileCourts(): array
    {
        $cities = ['Madrid', 'Barcelona', 'Sevilla', 'Valencia'];
        $rows = [];
        foreach ($cities as $city) {
            $rows[] = [
                'name' => "Juzgado de lo Mercantil nº 1 de {$city}",
                'type' => 'juzgado_mercantil',
                'jurisdiction' => 'mercantil',
                'city' => $city,
                'judicial_district' => $city,
            ];
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function familyCourts(): array
    {
        $cities = ['Madrid', 'Barcelona', 'Sevilla', 'Valencia'];
        $rows = [];
        foreach ($cities as $city) {
            $rows[] = [
                'name' => "Juzgado de Familia nº 1 de {$city}",
                'type' => 'juzgado_familia',
                'jurisdiction' => 'civil',
                'city' => $city,
                'judicial_district' => $city,
            ];
        }

        return $rows;
    }
}
