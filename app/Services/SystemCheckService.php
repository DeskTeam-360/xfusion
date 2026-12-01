<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * One answer to "is everything installed and up to date?" for Admin > System check:
 *   - the WordPress plugin version (as the plugin reported it) against the one Laravel expects;
 *   - Laravel migrations that have not been run;
 *   - the shared-database tables and columns FUSION needs (SchemaChecker).
 * Read-only.
 */
class SystemCheckService
{
    public function __construct(private readonly SchemaChecker $schema) {}

    /**
     * @return array{
     *   ok: bool,
     *   system: array{version: ?string, updated: ?int},
     *   plugin: array{status: string, installed: ?string, expected: string, since: ?int},
     *   migrations: array{status: string, pending: list<string>},
     *   schema: array{ok: bool, tables: list<array<string, mixed>>}
     * }
     */
    public function run(): array
    {
        $plugin = $this->plugin();
        $migrations = $this->migrations();
        $schema = $this->schema->run();

        return [
            // Migrations are shown but do not decide ok: this database was largely built from SQL files, so
            // migrations can be "pending" although their tables exist (the schema check is what counts).
            'ok' => $plugin['status'] === 'ok' && $schema['ok'],
            'system' => $this->systemVersion(),
            'plugin' => $plugin,
            'migrations' => $migrations,
            'schema' => $schema,
        ];
    }

    /**
     * The FUSION system version (the whole system, set by hand in WordPress: Settings > FUSION System Version),
     * for tracking what is live. Informational: it takes no part in the ok/problem result.
     *
     * @return array{version: ?string, updated: ?int}
     */
    public function systemVersion(): array
    {
        try {
            $options = DB::table('wp_options')
                ->whereIn('option_name', ['xfusion_system_version', 'xfusion_system_version_updated'])
                ->pluck('option_value', 'option_name');

            return [
                'version' => trim((string) ($options['xfusion_system_version'] ?? '')) ?: null,
                'updated' => isset($options['xfusion_system_version_updated']) ? (int) $options['xfusion_system_version_updated'] : null,
            ];
        } catch (\Throwable $e) {
            return ['version' => null, 'updated' => null];
        }
    }

    /**
     * status: ok (same version) | outdated (WordPress runs an older plugin than Laravel expects) |
     * newer (WordPress runs a newer one; bump config/fusion_schema.php) | unknown (the plugin never
     * reported, e.g. not updated since this feature was added, or wp_options cannot be read).
     */
    private function plugin(): array
    {
        $expected = (string) config('fusion_schema.plugin_version', '');
        $installed = null;
        $since = null;

        try {
            $options = DB::table('wp_options')
                ->whereIn('option_name', ['xfusion_plugin_version', 'xfusion_plugin_version_since'])
                ->pluck('option_value', 'option_name');
            $installed = trim((string) ($options['xfusion_plugin_version'] ?? '')) ?: null;
            $since = isset($options['xfusion_plugin_version_since']) ? (int) $options['xfusion_plugin_version_since'] : null;
        } catch (\Throwable $e) {
            // leave unknown
        }

        $status = 'unknown';
        if ($installed !== null && $expected !== '') {
            $cmp = version_compare($installed, $expected);
            $status = $cmp === 0 ? 'ok' : ($cmp < 0 ? 'outdated' : 'newer');
        }

        return ['status' => $status, 'installed' => $installed, 'expected' => $expected, 'since' => $since];
    }

    /** status: ok | pending | unknown (the migrations table could not be read). */
    private function migrations(): array
    {
        try {
            $migrator = app('migrator');
            $repository = $migrator->getRepository();
            $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
            $ran = $repository->repositoryExists() ? $repository->getRan() : [];
            $pending = array_values(array_diff(array_keys($files), $ran));
        } catch (\Throwable $e) {
            return ['status' => 'unknown', 'pending' => []];
        }

        return ['status' => $pending === [] ? 'ok' : 'pending', 'pending' => $pending];
    }
}
