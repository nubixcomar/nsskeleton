<?php

declare(strict_types=1);

namespace Core;

/**
 * Menú del backend con OVERRIDE de la app (`config/menu.php` + `config/overrides/menu.php`).
 *
 * El merge genérico de `Core\Config` reemplaza las listas enteras: para sumar un grupo habría
 * que copiar todo el menú, y los ítems nuevos que traiga el core en un update no llegarían.
 * Por eso el menú tiene su propio cargador, con operaciones explícitas. El override devuelve un
 * array con cualquiera de estas claves (todas opcionales; se aplican en este orden):
 *
 *   'top'            => [...]   reemplaza la fila superior entera
 *   'groups'         => [...]   reemplaza TODOS los grupos (control total; pierde los del core)
 *   'top_prepend'    => [[path, label, permiso, icono], ...]
 *   'top_append'     => [...]
 *   'groups_prepend' => [['title' => 'Mi grupo', 'icon' => 'grid', 'items' => [...]], ...]
 *   'groups_append'  => [...]
 *   'items_append'   => ['Sistema' => [[path, label, permiso, icono], ...]]   (por título de grupo;
 *                        si el grupo no existe, se crea al final)
 *   'hide'           => ['/admin/webhooks', ...]   saca ítems por path (y los grupos que queden vacíos)
 *
 * Un override que no devuelve array se ignora. Lo leen el layout admin y `Breadcrumb`.
 */
final class Menu
{
    /** @return array{top:array<int,array<int,string>>,groups:array<int,array<string,mixed>>} */
    public static function config(): array
    {
        $coreFile = BASE_PATH . '/config/menu.php';
        $overFile = BASE_PATH . '/config/overrides/menu.php';

        $base = is_file($coreFile) ? require $coreFile : [];
        $over = is_file($overFile) ? require $overFile : [];

        return self::apply(is_array($base) ? $base : [], is_array($over) ? $over : []);
    }

    /**
     * Aplica un override sobre un menú base. Pública para poder probarla sin archivos.
     * @param array<string,mixed> $base
     * @param array<string,mixed> $over
     * @return array{top:array<int,array<int,string>>,groups:array<int,array<string,mixed>>}
     */
    public static function apply(array $base, array $over): array
    {
        $top    = array_values((array) ($over['top'] ?? $base['top'] ?? []));
        $groups = array_values((array) ($over['groups'] ?? $base['groups'] ?? []));

        $top    = array_merge(array_values((array) ($over['top_prepend'] ?? [])), $top, array_values((array) ($over['top_append'] ?? [])));
        $groups = array_merge(array_values((array) ($over['groups_prepend'] ?? [])), $groups, array_values((array) ($over['groups_append'] ?? [])));

        foreach ((array) ($over['items_append'] ?? []) as $title => $items) {
            $found = false;
            foreach ($groups as $i => $g) {
                if (($g['title'] ?? null) === $title) {
                    $groups[$i]['items'] = array_merge(array_values((array) ($g['items'] ?? [])), array_values((array) $items));
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $groups[] = ['title' => (string) $title, 'icon' => 'grid', 'items' => array_values((array) $items)];
            }
        }

        $hide = array_map('strval', (array) ($over['hide'] ?? []));
        if ($hide !== []) {
            $keep = static fn (mixed $it): bool => !is_array($it) || !in_array((string) ($it[0] ?? ''), $hide, true);
            $top = array_values(array_filter($top, $keep));
            foreach ($groups as $i => $g) {
                $groups[$i]['items'] = array_values(array_filter((array) ($g['items'] ?? []), $keep));
            }
            $groups = array_values(array_filter($groups, static fn (array $g): bool => $g['items'] !== []));
        }

        return ['top' => $top, 'groups' => $groups];
    }
}
