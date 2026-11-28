<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class BackupController extends Controller
{
    /**
     * Feature 25 — one-click backup: every database table exported as one
     * JSON file the admin can download and keep. Works on sqlite + pgsql.
     */
    public function download(): Response
    {
        $driver = DB::connection()->getDriverName();
        $tables = $driver === 'pgsql'
            ? collect(DB::select("SELECT tablename AS name FROM pg_tables WHERE schemaname = 'public'"))->pluck('name')
            : collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"))->pluck('name');

        $data = [
            'app' => 'midwife-attendance',
            'exported_at' => now()->toIso8601String(),
            'tables' => [],
        ];
        foreach ($tables as $table) {
            $data['tables'][$table] = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
        }

        $name = 'midwife-backup-' . now()->format('Y-m-d-His') . '.json';

        return response(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            200,
            [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="' . $name . '"',
            ]
        );
    }
}
