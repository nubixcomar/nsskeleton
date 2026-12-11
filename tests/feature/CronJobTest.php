<?php

declare(strict_types=1);

use App\Services\CronRunner;
use Core\Database;

group('Cron jobs + lock (feature · requiere MySQL)');

it('runTask ejecuta un job interno y registra la corrida', function () {
    try {
        Database::connection();
    } catch (\Throwable) {
        return 'skip';
    }

    $id = Database::insert(
        'INSERT INTO cron_tasks (name, command, schedule, active) VALUES (?, ?, ?, 1)',
        ['Test ping', 'job:demo:ping', '*/5 * * * *']
    );
    $task = Database::selectOne('SELECT * FROM cron_tasks WHERE id = ?', [$id]);

    $result = CronRunner::runTask($task);
    assertEquals('success', $result['status']);

    $task2 = Database::selectOne('SELECT last_output, last_status FROM cron_tasks WHERE id = ?', [$id]);
    assertEquals('success', $task2['last_status']);
    assertContains('pong', (string) $task2['last_output']);

    $run = Database::selectOne('SELECT * FROM cron_runs WHERE task_id = ? ORDER BY id DESC LIMIT 1', [$id]);
    assertNotNull($run);

    Database::run('DELETE FROM cron_tasks WHERE id = ?', [$id]); // cron_runs cae por FK
});

it('el lock evita el solapamiento de runDue', function () {
    try {
        Database::connection();
    } catch (\Throwable) {
        return 'skip';
    }

    $lockFile = BASE_PATH . '/storage/cache/cron.lock';
    @mkdir(dirname($lockFile), 0775, true);
    $held = fopen($lockFile, 'c');
    assertTrue($held !== false);
    flock($held, LOCK_EX); // simula otra corrida en curso

    $ran = CronRunner::runDue(new DateTimeImmutable('now'));
    assertEquals([], $ran, 'con el lock tomado, runDue debe omitirse');

    flock($held, LOCK_UN);
    fclose($held);
});

itDb('runDue recupera una tarea atrasada aunque el tick no caiga en su minuto, y agenda las que no tienen next_run_at', function () {
    try {
        // Solo nuestras tareas: las reales del entorno quedan pausadas (la transacción lo revierte).
        Database::run('UPDATE cron_tasks SET active = 0');
        \App\Services\Settings::set('cron.min_interval', '0', 'cron');

        $now = new DateTimeImmutable('now');
        $schedule = '0 1 1 1 *'; // 1 de enero 01:00: no coincide con el minuto del test (salvo esa noche)
        if (\App\Services\CronExpression::isDue($schedule, $now)) {
            return 'skip';
        }

        $atrasada = Database::insert(
            'INSERT INTO cron_tasks (name, command, schedule, active, next_run_at) VALUES (?, ?, ?, 1, ?)',
            ['tmp-atrasada', 'job:demo:ping', $schedule, $now->modify('-25 minutes')->format('Y-m-d H:i:s')]
        );
        $sinAgenda = Database::insert(
            'INSERT INTO cron_tasks (name, command, schedule, active) VALUES (?, ?, ?, 1)',
            ['tmp-sin-agenda', 'job:demo:ping', $schedule]
        );

        $ran = CronRunner::runDue($now);
        $ids = array_column($ran, 'id');
        assertEquals([$atrasada], $ids, 'corre solo la atrasada');

        $a = Database::selectOne('SELECT next_run_at, last_status FROM cron_tasks WHERE id = ?', [$atrasada]);
        assertEquals('success', $a['last_status']);
        assertTrue(new DateTimeImmutable((string) $a['next_run_at']) > $now, 'recalcula next_run_at hacia adelante');

        $s = Database::selectOne('SELECT next_run_at, last_run_at FROM cron_tasks WHERE id = ?', [$sinAgenda]);
        assertNull($s['last_run_at'], 'la que no tenía agenda no corre');
        assertNotNull($s['next_run_at'], 'pero queda agendada');

        assertEquals([], CronRunner::runDue($now), 'un segundo tick en el mismo minuto no corre nada');
    } finally {
        \App\Services\Settings::flush();
    }
});
