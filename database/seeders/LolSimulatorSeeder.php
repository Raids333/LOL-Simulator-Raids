<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class LolSimulatorSeeder extends Seeder
{
    public function run(): void
    {
        if (! User::where('role', User::ROLE_ADMIN)->exists()) {
            User::updateOrCreate(
                ['email' => 'admin@lol-simulator.local'],
                [
                    'name' => 'Administrator',
                    'password' => Hash::make('password'),
                    'role' => User::ROLE_ADMIN,
                ]
            );
        }

        if (DB::table('regions')->count() > 0) {
            return;
        }

        $sqlPath = database_path('sql/seed.sql');
        $sql = file_get_contents($sqlPath);
        if ($sql === false) {
            throw new \RuntimeException("Cannot read seed file: {$sqlPath}");
        }

        // Strip a UTF-8 BOM — MySQL chokes on it before the first statement.
        $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql);

        // Strip USE `lol_simulator`; and SQL single-line comments
        $lines = preg_split('/\R/', $sql) ?: [];
        $filtered = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--') || preg_match('/^USE\s+/i', $trimmed)) {
                continue;
            }
            $filtered[] = $line;
        }
        $cleanSql = implode("\n", $filtered);

        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            $cleanSql = preg_replace(
                "/CONCAT\('([^']*)',\s*`([^`]+)`,\s*'([^']*)'\)/i",
                "'$1' || `$2` || '$3'",
                $cleanSql
            ) ?? $cleanSql;
        }

        DB::unprepared($cleanSql);
    }
}
