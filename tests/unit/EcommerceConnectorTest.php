<?php

declare(strict_types=1);

/**
 * Conector genérico de tiendas de ecommerce (capa system). No requiere DB ni red:
 * verifica el registro de plataformas, el factory y la resolución de bases/auth
 * de cada driver vía reflexión.
 */

use App\Services\Ecommerce\StoreConnector;
use App\Services\Ecommerce\StoreConnectorFactory;
use App\Services\Ecommerce\NubixstoreConnector;

group('Ecommerce — conector de tiendas');

/** Helper: invoca un método protegido de un conector. */
$call = static function (object $obj, string $method): mixed {
    $m = new ReflectionMethod($obj, $method);
    $m->setAccessible(true);
    return $m->invoke($obj);
};

it('el registro incluye las plataformas soportadas', function () {
    $p = StoreConnectorFactory::platforms();
    foreach (['nubixstore', 'shopify', 'tiendanube', 'woocommerce', 'magento'] as $k) {
        assertTrue(in_array($k, $p, true), "falta plataforma {$k}");
    }
});

it('la plataforma por defecto es nubixstore', function () {
    assertEquals('nubixstore', StoreConnectorFactory::defaultPlatform());
});

it('el factory crea un StoreConnector válido', function () {
    $c = StoreConnectorFactory::make('nubixstore', [
        'base_url' => 'https://demo.tienda.com', 'user' => 'u', 'password' => 'p', 'api_key' => 'k',
    ]);
    assertTrue($c instanceof StoreConnector);
    assertEquals('nubixstore', $c->platform());
});

it('el driver de nubixstore declara la versión del manual', function () {
    assertEquals('2.1', NubixstoreConnector::API_MANUAL_VERSION);
});

it('nubixstore arma la base con sufijo /api', function () use ($call) {
    $c = StoreConnectorFactory::make('nubixstore', ['base_url' => 'https://demo.tienda.com']);
    assertEquals('https://demo.tienda.com/api', $call($c, 'apiBase'));
});

it('shopify resuelve base y header de auth', function () use ($call) {
    $c = StoreConnectorFactory::make('shopify', ['shop' => 'mi-tienda', 'access_token' => 'tok']);
    assertEquals('https://mi-tienda.myshopify.com/admin/api/2024-04', $call($c, 'apiBase'));
    $h = $call($c, 'authHeaders');
    assertContains('X-Shopify-Access-Token: tok', implode("\n", $h));
});

it('tiendanube resuelve base con store_id', function () use ($call) {
    $c = StoreConnectorFactory::make('tiendanube', ['store_id' => '123', 'access_token' => 't']);
    assertEquals('https://api.tiendanube.com/v1/123', $call($c, 'apiBase'));
});

it('woocommerce usa Basic auth', function () use ($call) {
    $c = StoreConnectorFactory::make('woocommerce', ['site' => 'https://shop.com', 'consumer_key' => 'ck', 'consumer_secret' => 'cs']);
    assertEquals('https://shop.com/wp-json/wc/v3', $call($c, 'apiBase'));
    $h = implode("\n", $call($c, 'authHeaders'));
    assertContains('Authorization: Basic ' . base64_encode('ck:cs'), $h);
});

it('magento resuelve base /rest/{store}/V1', function () use ($call) {
    $c = StoreConnectorFactory::make('magento', ['site' => 'https://shop.com', 'access_token' => 't']);
    assertEquals('https://shop.com/rest/default/V1', $call($c, 'apiBase'));
});

it('una plataforma desconocida lanza InvalidArgumentException', function () {
    try {
        StoreConnectorFactory::make('inexistente', []);
        throw new RuntimeException('debió lanzar');
    } catch (InvalidArgumentException) {
        return; // ok
    }
});

// ── nubixstore: regla de éxito y renovación de token (transporte falso, sin red) ──
// Referencia API 2.6.0: éxito = status === 0 y HTTP 2xx; un token rechazado llega con HTTP 200 y code 903 (BUG-513).

/**
 * Conector nubixstore con transporte falso. $script es una cola de respuestas
 * ['status'=>int,'body'=>string]; cada request consume una y queda anotada en $log.
 * @param array<int,array{status:int,body:string}> $script
 * @param array<int,array{method:string,url:string,headers:array<int,string>}> $log
 */
$fakeNs = static function (array &$script, array &$log): NubixstoreConnector {
    $c = StoreConnectorFactory::make('nubixstore', [
        'base_url' => 'https://demo.tienda.com', 'user' => 'u', 'password' => 'p', 'api_key' => 'k',
    ]);
    $c->withTransport(static function (string $m, string $url, array $h, ?string $b) use (&$script, &$log): array {
        $log[] = ['method' => $m, 'url' => $url, 'headers' => $h];
        return array_shift($script) ?? ['error' => 'sin respuesta en el guion'];
    });
    return $c;
};
$login = static fn (string $tok = 'TOK1'): array => ['status' => 200,
    'body' => json_encode(['code' => 900, 'status' => 0, 'access_token' => $tok, 'expires_in' => time() + 86400])];
$okBody = static fn (array $extra = []): array => ['status' => 200,
    'body' => json_encode(['code' => 900, 'status' => 0, 'msg' => ''] + $extra)];

it('nubixstore: status 0 con HTTP 200 es éxito', function () use ($fakeNs, $login, $okBody) {
    $script = [$login(), $okBody(['orders' => []])];
    $log = [];
    $r = $fakeNs($script, $log)->getOrders();
    assertTrue($r['ok']);
    assertNull($r['error']);
});

it('nubixstore: HTTP 200 con status de error NO es éxito y el error lleva el code', function () use ($fakeNs, $login) {
    $script = [$login(), ['status' => 200, 'body' => '{"code":704,"status":2,"msg":"Marca inexistente"}']];
    $log = [];
    $r = $fakeNs($script, $log)->getProducts(['brand' => 'x']);
    assertFalse($r['ok'], 'un status 2 con HTTP 200 no puede ser éxito');
    assertContains('code 704', (string) $r['error']);
});

it('nubixstore: el 911 (IP no habilitada, API 2.7.0) informa la IP y no reintenta', function () use ($fakeNs, $login) {
    $script = [$login(), ['status' => 403, 'body' => '{"code":911,"status":2,"msg":"IP no habilitada","IP":"203.0.113.7"}']];
    $log = [];
    $r = $fakeNs($script, $log)->getOrders();
    assertFalse($r['ok']);
    assertContains('code 911, IP 203.0.113.7', (string) $r['error']);
    assertEquals(2, count($log), 'un 911 no relogea ni reintenta');
});
it('nubixstore: HTTP 400 con status 0 NO es éxito', function () use ($fakeNs, $login) {
    $script = [$login(), ['status' => 400, 'body' => '{"code":900,"status":0,"msg":""}']];
    $log = [];
    assertFalse($fakeNs($script, $log)->getCustomers()['ok']);
});

it('nubixstore: "EXITO" (API vieja) es éxito; HTML con 200 no', function () use ($fakeNs, $login) {
    $script = [$login(), ['status' => 200, 'body' => '{"status":"EXITO","msg":"ok"}'],
        ['status' => 200, 'body' => '<html>home</html>']];
    $log = [];
    $c = $fakeNs($script, $log);
    assertTrue($c->getStock()['ok']);
    assertFalse($c->getStock()['ok'], 'HTML de una redirección (BUG-522) no es éxito');
});

it('nubixstore: ante code 903 reloguea y reintenta una sola vez', function () use ($fakeNs, $login, $okBody) {
    $script = [$login('VIEJO'), ['status' => 200, 'body' => '{"code":903,"status":2,"msg":"Token vacío"}'],
        $login('NUEVO'), $okBody()];
    $log = [];
    $r = $fakeNs($script, $log)->getOrder(15);
    assertTrue($r['ok'], 'después del relogin la llamada tiene que salir bien');
    assertCount(4, $log);
    assertContains('usuarios/token', $log[2]['url']);
    assertContains('Authorization: Bearer NUEVO', implode("\n", $log[3]['headers']));
});

it('nubixstore: un 903 persistente no reintenta en loop', function () use ($fakeNs, $login) {
    $t903 = ['status' => 200, 'body' => '{"code":903,"msg":"Token vacío"}'];
    $script = [$login(), $t903, $login(), $t903, $t903];
    $log = [];
    $r = $fakeNs($script, $log)->getOrders();
    assertFalse($r['ok']);
    assertContains('code 903', (string) $r['error']);
    assertCount(4, $log, 'login + llamada + relogin + reintento, nada más');
});

it('nubixstore: login rechazado con HTTP 200 corta con 401', function () use ($fakeNs) {
    $script = [['status' => 200, 'body' => '{"code":907,"status":2,"msg":"Login incorrecto"}']];
    $log = [];
    $r = $fakeNs($script, $log)->getOrders();
    assertFalse($r['ok']);
    assertEquals(401, $r['status']);
    assertCount(1, $log, 'sin token no se llama al endpoint');
});

it('nubixstore: put/delete también se autentican', function () use ($fakeNs, $login, $okBody) {
    $script = [$login(), $okBody(), $okBody()];
    $log = [];
    $c = $fakeNs($script, $log);
    assertTrue($c->put('pedidos/order/1', ['notes' => 'x'])['ok']);
    assertTrue($c->delete('cupones/cupon/1')['ok']);
    assertContains('Authorization: Bearer TOK1', implode("\n", $log[1]['headers']));
    assertContains('Authorization: Bearer TOK1', implode("\n", $log[2]['headers']));
});

it('nubixstore: expires_in relativo no fuerza un login por llamada', function () use ($fakeNs, $okBody) {
    $script = [['status' => 200, 'body' => '{"code":900,"status":0,"access_token":"T","expires_in":86400}'],
        $okBody(), $okBody()];
    $log = [];
    $c = $fakeNs($script, $log);
    $c->getOrders();
    $c->getOrders();
    assertCount(3, $log, 'un solo login para dos llamadas');
});
