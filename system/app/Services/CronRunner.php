<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CronTask;
use Core\Database;
use DateTimeImmutable;

/**
 * Ejecuta las tareas programadas que estén vencidas y registra el resultado.
 */
final class CronRunner
{
    private const OUTPUT_LIMIT = 5000;

    /** Minutos de atraso de `next_run_at` a partir de los cuales el panel marca la tarea como atrasada. */
    public const OVERDUE_GRACE_MINUTES = 15;

    /**
     * Corre todas las tareas activas que corresponda correr en $now (ver shouldRun()).
     *
     * Funciona con cualquier frecuencia del master: por minuto desde el SO o cada N minutos
     * por URL (EasyCron, cron del hosting). Una pasada perdida se recupera en el tick
     * siguiente, una sola vez.
     *
     * @return array<int,array<string,mixed>> Resumen de lo ejecutado.
     */
    public static function runDue(DateTimeImmutable $now, string $trigger = 'cron'): array
    {
        // Lock anti-solapamiento: si otra corrida está en curso, se omite esta.
        $lockFile = BASE_PATH . '/storage/cache/cron.lock';
        $lock = @fopen($lockFile, 'c');
        if ($lock !== false && !flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return [];
        }

        // Throttle: si pasó menos de `cron.min_interval` segundos desde el último tick, se omite.
        $minInterval = (int) (Settings::get('cron.min_interval', 0) ?? 0);
        if ($minInterval > 0) {
            $lastTick = (string) (Settings::get('cron.last_tick', '') ?? '');
            if ($lastTick !== '') {
                $elapsed = $now->getTimestamp() - (new DateTimeImmutable($lastTick))->getTimestamp();
                if ($elapsed < $minInterval) {
                    if ($lock !== false) {
                        flock($lock, LOCK_UN);
                        fclose($lock);
                    }
                    return [];
                }
            }
            Settings::set('cron.last_tick', $now->format('Y-m-d H:i:s'), 'cron');
        }

        try {
            $ran = [];
            // Orden por prioridad (mayor primero), luego por id.
            $tasks = Database::select('SELECT * FROM cron_tasks WHERE active = 1 ORDER BY priority DESC, id ASC');

            foreach ($tasks as $task) {
                if (!self::shouldRun($task, $now)) {
                    // Tarea sin next_run_at (sembrada por SQL, de antes de 1.21): se agenda
                    // para que los ticks siguientes la recuperen aunque no caigan en su minuto.
                    if (empty($task['next_run_at'])) {
                        $next = CronExpression::nextRunAfter((string) $task['schedule'], $now);
                        if ($next !== null) {
                            CronTask::update((int) $task['id'], ['next_run_at' => $next->format('Y-m-d H:i:s')]);
                        }
                    }
                    continue;
                }

                $ran[] = self::runTask($task, $now, $trigger);
            }

            return $ran;
        } finally {
            if ($lock !== false) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * ¿Corre esta tarea en el tick $now?
     *
     * Sí si la expresión coincide con el minuto de $now, o si `next_run_at` ya pasó (el
     * master no llegó en ese minuto: cron por URL cada N minutos, o el servidor estuvo
     * caído). Después de correr, runTask() recalcula `next_run_at` desde $now, así que
     * varias pasadas perdidas se recuperan con UNA corrida. Nunca dos veces en el mismo minuto.
     *
     * @param array<string,mixed> $task
     */
    public static function shouldRun(array $task, DateTimeImmutable $now): bool
    {
        if (!empty($task['last_run_at'])) {
            $last = new DateTimeImmutable((string) $task['last_run_at']);
            if ($last->format('Y-m-d H:i') === $now->format('Y-m-d H:i')) {
                return false;
            }
        }

        if (CronExpression::isDue((string) $task['schedule'], $now)) {
            return true;
        }

        if (!empty($task['next_run_at'])) {
            return new DateTimeImmutable((string) $task['next_run_at']) <= $now;
        }

        return false;
    }

    /**
     * ¿La tarea está atrasada? Activa y con `next_run_at` vencido hace más de $graceMinutes.
     * Con el master andando eso no pasa (shouldRun la recupera en el tick siguiente): si se
     * ve, el master no está llegando o llega con menos frecuencia que la gracia.
     *
     * @param array<string,mixed> $task
     */
    public static function isOverdue(array $task, DateTimeImmutable $now, int $graceMinutes = self::OVERDUE_GRACE_MINUTES): bool
    {
        if ((int) ($task['active'] ?? 0) !== 1 || empty($task['next_run_at'])) {
            return false;
        }
        $next = new DateTimeImmutable((string) $task['next_run_at']);
        return $next < $now->modify('-' . $graceMinutes . ' minutes');
    }

    /**
     * Ejecuta una tarea concreta (también usado por "ejecutar ahora" desde el panel).
     *
     * @param array<string,mixed> $task
     * @return array<string,mixed>
     */
    public static function runTask(array $task, ?DateTimeImmutable $now = null, string $trigger = 'manual'): array
    {
        $now = $now ?? new DateTimeImmutable('now');
        $command = (string) $task['command'];
        $startedMs = microtime(true);

        // Timeout por tarea (0 = sin límite).
        $timeout = (int) ($task['timeout'] ?? 0);
        if ($timeout > 0) {
            @set_time_limit($timeout);
        }

        // Tres tipos de comando: `url:` (HTTP), `job:` (job interno) o shell.
        if (preg_match('/^url:\s*(.+)$/i', trim($command), $m)) {
            [$code, $outStr] = self::runUrl(trim($m[1]), $timeout);
        } elseif (preg_match('/^job:(.+)$/', trim($command), $m)) {
            $r = Jobs::run(trim($m[1]));
            $outStr = (string) $r['output'];
            $code = (int) $r['code'];
        } else {
            $output = [];
            $code = 0;
            exec($command . ' 2>&1', $output, $code);
            $outStr = trim(implode("\n", $output));
        }

        if (strlen($outStr) > self::OUTPUT_LIMIT) {
            $outStr = substr($outStr, 0, self::OUTPUT_LIMIT) . "\n...(truncado)";
        }

        $status = $code === 0 ? 'success' : 'failed';
        $next = CronExpression::nextRunAfter((string) $task['schedule'], $now);

        CronTask::update((int) $task['id'], [
            'last_run_at' => $now->format('Y-m-d H:i:s'),
            'last_status' => $status,
            'last_output' => $outStr,
            'next_run_at' => $next?->format('Y-m-d H:i:s'),
        ]);

        $durationMs = (int) round((microtime(true) - $startedMs) * 1000);

        Database::insert(
            'INSERT INTO cron_runs (task_id, started_at, finished_at, status, trigger_type, exit_code, duration_ms, output)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $task['id'],
                $now->format('Y-m-d H:i:s'),
                date('Y-m-d H:i:s'),
                $status,
                $trigger,
                $code,
                $durationMs,
                $outStr,
            ]
        );

        return [
            'id'     => (int) $task['id'],
            'name'   => (string) $task['name'],
            'status' => $status,
            'code'   => $code,
        ];
    }

    /**
     * Ejecuta una tarea tipo URL (HTTP) vía App\Services\Http (con reintentos).
     * Formatos: `<url>` (GET) · `POST <url> [json]` · `GET|PUT|DELETE <url> [body]`.
     * Éxito (code 0) = respuesta 2xx.
     *
     * @return array{0:int,1:string} [exitCode, output]
     */
    private static function runUrl(string $spec, int $timeout): array
    {
        $method = 'GET';
        if (preg_match('/^(GET|POST|PUT|DELETE|PATCH)\s+(.*)$/i', $spec, $mm)) {
            $method = strtoupper($mm[1]);
            $spec = trim($mm[2]);
        }

        // Separa URL de un cuerpo opcional (primer espacio).
        $parts = preg_split('/\s+/', $spec, 2) ?: [$spec];
        $url = $parts[0];
        $bodyRaw = $parts[1] ?? null;

        $opts = ['timeout' => $timeout > 0 ? $timeout : 30, 'retries' => 2];
        if ($bodyRaw !== null && trim($bodyRaw) !== '') {
            $decoded = json_decode($bodyRaw, true);
            if (is_array($decoded)) {
                $opts['json'] = $decoded;
            } else {
                $opts['body'] = $bodyRaw;
            }
        }

        $res = Http::request($method, $url, $opts);
        $code = $res['ok'] ? 0 : 1;
        $out = 'HTTP ' . $res['status']
            . ($res['error'] !== '' ? ' · ' . $res['error'] : '')
            . ' · intentos=' . ($res['attempts'] ?? 1)
            . ($res['body'] !== '' ? "\n" . $res['body'] : '');

        return [$code, $out];
    }
}
