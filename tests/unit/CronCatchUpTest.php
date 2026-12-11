<?php

declare(strict_types=1);

/**
 * CronRunner::shouldRun — el cron corre por atraso (`next_run_at <= now`), no solo por
 * coincidencia exacta de minuto. Reporte de nsCheckout por nsBus (2026-12-11,
 * 20261211-195746-fa5544): con el master por URL cada 10 minutos (ticks a los :x8),
 * `*\/59` y `0 1 * * *` corrían 0 veces por día.
 *
 * Simula ticks sin base: aplica shouldRun() y, si corre, actualiza la tarea como lo
 * hace runTask() (last_run_at = tick, next_run_at = nextRunAfter(tick)).
 */

use App\Services\CronExpression;
use App\Services\CronRunner;

group('Cron: recuperación por next_run_at (master cada N minutos)');

/**
 * @return int corridas en el período
 */
$simulate = static function (string $schedule, string $from, string $to, int $everyMinutes, int $offset = 0): int {
    $start = new DateTimeImmutable($from);
    $end   = new DateTimeImmutable($to);
    // La tarea se creó antes del período: el panel le calcula next_run_at al guardarla.
    $task = [
        'schedule'    => $schedule,
        'active'      => 1,
        'last_run_at' => null,
        'next_run_at' => CronExpression::nextRunAfter($schedule, $start->modify('-1 minute'))?->format('Y-m-d H:i:s'),
    ];
    $runs = 0;
    for ($t = $start->modify("+{$offset} minutes"); $t < $end; $t = $t->modify("+{$everyMinutes} minutes")) {
        if (CronRunner::shouldRun($task, $t)) {
            $runs++;
            $task['last_run_at'] = $t->format('Y-m-d H:i:s');
            $task['next_run_at'] = CronExpression::nextRunAfter($schedule, $t)?->format('Y-m-d H:i:s');
        }
    }
    return $runs;
};

$day = ['2026-12-12 00:00:00', '2026-12-13 00:00:00'];

it('master cada 10 min a los :x8 — `0 1 * * *` corre 1 vez por día (antes: 0)', function () use ($simulate, $day) {
    assertEquals(1, $simulate('0 1 * * *', $day[0], $day[1], 10, 8));
});

it('master cada 10 min a los :x8 — `*/59` corre 1 vez por hora (antes: 0)', function () use ($simulate, $day) {
    // Las pasadas de :00 y :59 caen entre el mismo par de ticks: se recuperan juntas, una vez.
    assertEquals(24, $simulate('*/59 * * * *', $day[0], $day[1], 10, 8));
});

it('master cada 10 min — `* * * * *` corre en cada tick, sin acumular', function () use ($simulate, $day) {
    assertEquals(144, $simulate('* * * * *', $day[0], $day[1], 10, 8));
});

it('master cada 10 min — `*/30` corre 2 veces por hora', function () use ($simulate, $day) {
    assertEquals(48, $simulate('*/30 * * * *', $day[0], $day[1], 10, 8));
});

it('master por minuto — el comportamiento no cambia', function () use ($simulate, $day) {
    assertEquals(288, $simulate('*/5 * * * *', $day[0], $day[1], 1));
    assertEquals(1, $simulate('0 1 * * *', $day[0], $day[1], 1));
    assertEquals(1440, $simulate('* * * * *', $day[0], $day[1], 1));
});

it('servidor caído 3 horas — una tarea horaria corre UNA vez al volver, no tres', function () {
    $task = ['schedule' => '0 * * * *', 'active' => 1, 'last_run_at' => '2026-12-12 09:00:00', 'next_run_at' => '2026-12-12 10:00:00'];
    assertTrue(CronRunner::shouldRun($task, new DateTimeImmutable('2026-12-12 13:07:00')));
    $task['last_run_at'] = '2026-12-12 13:07:00';
    $task['next_run_at'] = CronExpression::nextRunAfter('0 * * * *', new DateTimeImmutable('2026-12-12 13:07:00'))->format('Y-m-d H:i:s');
    assertEquals('2026-12-12 14:00:00', $task['next_run_at']);
    assertFalse(CronRunner::shouldRun($task, new DateTimeImmutable('2026-12-12 13:08:00')));
});

it('nunca corre dos veces en el mismo minuto', function () {
    $task = ['schedule' => '* * * * *', 'active' => 1, 'last_run_at' => '2026-12-12 10:00:20', 'next_run_at' => '2026-12-12 10:00:00'];
    assertFalse(CronRunner::shouldRun($task, new DateTimeImmutable('2026-12-12 10:00:50')));
});

it('sin next_run_at decide solo por el minuto exacto (como antes)', function () {
    $task = ['schedule' => '0 1 * * *', 'active' => 1, 'last_run_at' => null, 'next_run_at' => null];
    assertFalse(CronRunner::shouldRun($task, new DateTimeImmutable('2026-12-12 01:08:00')));
    assertTrue(CronRunner::shouldRun($task, new DateTimeImmutable('2026-12-12 01:00:00')));
});

it('isOverdue: atrasada solo si está activa y vencida hace más de la gracia', function () {
    $now = new DateTimeImmutable('2026-12-12 10:30:00');
    assertTrue(CronRunner::isOverdue(['active' => 1, 'next_run_at' => '2026-12-12 10:00:00'], $now));
    assertFalse(CronRunner::isOverdue(['active' => 1, 'next_run_at' => '2026-12-12 10:20:00'], $now), 'dentro de la gracia');
    assertFalse(CronRunner::isOverdue(['active' => 0, 'next_run_at' => '2026-12-12 09:00:00'], $now), 'pausada');
    assertFalse(CronRunner::isOverdue(['active' => 1, 'next_run_at' => null], $now), 'sin agenda');
});
