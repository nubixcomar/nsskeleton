<?php

declare(strict_types=1);

/**
 * Core\Menu — override del menú del backend desde `config/overrides/menu.php`.
 * Pedido de nsCheckout (2026-12-10): para sumar un grupo propio había que editar
 * `config/menu.php`, que es core.
 */

use Core\Menu;

group('Menú · override del proyecto');

$base = [
    'top'    => [['/admin', 'Dashboard', 'dashboard.view', 'home']],
    'groups' => [
        ['title' => 'Usuarios', 'icon' => 'users', 'items' => [['/admin/users', 'Admins', 'admins.manage', 'user']]],
        ['title' => 'Sistema', 'icon' => 'server', 'items' => [
            ['/admin/backup', 'Backups', 'backup.manage', 'archive'],
            ['/admin/webhooks', 'Webhooks', 'api.manage', 'bolt'],
        ]],
    ],
];

it('sin override devuelve el menú del core tal cual', function () use ($base) {
    assertEquals($base, Menu::apply($base, []));
});

it('groups_prepend pone un grupo del proyecto arriba sin perder los del core', function () use ($base) {
    $m = Menu::apply($base, ['groups_prepend' => [['title' => 'Checkouts', 'icon' => 'cart', 'items' => [['/admin/checkouts', 'Checkouts', 'x', 'cart']]]]]);
    assertEquals(['Checkouts', 'Usuarios', 'Sistema'], array_column($m['groups'], 'title'));
});

it('groups_append y top_prepend/top_append agregan en los extremos', function () use ($base) {
    $m = Menu::apply($base, [
        'groups_append' => [['title' => 'Extra', 'items' => [['/admin/x', 'X', 'x', 'grid']]]],
        'top_prepend'   => [['/admin/a', 'A', 'a', 'grid']],
        'top_append'    => [['/admin/z', 'Z', 'z', 'grid']],
    ]);
    assertEquals(['Usuarios', 'Sistema', 'Extra'], array_column($m['groups'], 'title'));
    assertEquals(['/admin/a', '/admin', '/admin/z'], array_column($m['top'], 0));
});

it('items_append suma ítems a un grupo existente, o lo crea si no existe', function () use ($base) {
    $m = Menu::apply($base, ['items_append' => [
        'Sistema' => [['/admin/pagos', 'Pagos', 'pagos.view', 'cash']],
        'Nuevo'   => [['/admin/n', 'N', 'n', 'grid']],
    ]]);
    assertEquals(['/admin/backup', '/admin/webhooks', '/admin/pagos'], array_column($m['groups'][1]['items'], 0));
    assertEquals('Nuevo', $m['groups'][2]['title']);
});

it('hide saca ítems por path y elimina grupos que quedan vacíos', function () use ($base) {
    $m = Menu::apply($base, ['hide' => ['/admin/webhooks', '/admin/users']]);
    assertEquals(['Sistema'], array_column($m['groups'], 'title'));
    assertEquals(['/admin/backup'], array_column($m['groups'][0]['items'], 0));
});

it('groups reemplaza todo (control total) y se combina con las demás operaciones', function () use ($base) {
    $m = Menu::apply($base, [
        'groups'         => [['title' => 'Solo', 'items' => [['/admin/s', 'S', 's', 'grid']]]],
        'groups_prepend' => [['title' => 'Primero', 'items' => [['/admin/p', 'P', 'p', 'grid']]]],
    ]);
    assertEquals(['Primero', 'Solo'], array_column($m['groups'], 'title'));
    assertEquals($base['top'], $m['top'], 'top no se toca si el override no lo menciona');
});

it('config() = menú del core + override del proyecto (si hay)', function () {
    $core = require BASE_PATH . '/config/menu.php';
    $overFile = BASE_PATH . '/config/overrides/menu.php';
    $over = is_file($overFile) ? require $overFile : [];
    assertEquals(Menu::apply($core, is_array($over) ? $over : []), Menu::config());
});
