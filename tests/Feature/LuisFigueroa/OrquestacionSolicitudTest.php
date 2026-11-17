<?php

namespace Tests\Feature\LuisFigueroa;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrquestacionSolicitudTest extends TestCase
{
    private const USUARIOS = 'http://127.0.0.1:8081/usuarios/7';

    private const ESTADOS = 'http://127.0.0.1:8082/estados/101';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.luisfigueroa.usuarios_url' => 'http://127.0.0.1:8081',
            'services.luisfigueroa.estados_url' => 'http://127.0.0.1:8082',
        ]);
    }

    private function serviciosOk(): void
    {
        Http::fake([
            self::USUARIOS => Http::response(['id' => 7, 'nombre' => 'Ana']),
            self::ESTADOS => Http::response(['solicitud_id' => 101, 'estado' => 'pendiente']),
        ]);
    }

    public function test_flujo_normal_compone_la_respuesta_unificada(): void
    {
        $this->serviciosOk();

        $r = $this->getJson('/api/resumen-solicitud/101')
            ->assertOk()
            ->assertJsonPath('solicitud_id', 101)
            ->assertJsonPath('usuario.id', 7)
            ->assertJsonPath('usuario.nombre', 'Ana')
            ->assertJsonPath('estado', 'pendiente');

        $cid = $r->json('correlation_id');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $cid, 'generates a UUID when none is sent');
        $r->assertHeader('X-Correlation-ID', $cid);
        Http::assertSentCount(2);
    }

    public function test_propaga_el_correlation_id_recibido_a_ambos_servicios(): void
    {
        $this->serviciosOk();

        $this->getJson('/api/resumen-solicitud/101', ['X-Correlation-ID' => 'cli-postman-0001'])
            ->assertOk()
            ->assertJsonPath('correlation_id', 'cli-postman-0001')
            ->assertHeader('X-Correlation-ID', 'cli-postman-0001');

        Http::assertSent(fn (Request $req) => $req->url() === self::USUARIOS && $req->header('X-Correlation-ID') === ['cli-postman-0001']);
        Http::assertSent(fn (Request $req) => $req->url() === self::ESTADOS && $req->header('X-Correlation-ID') === ['cli-postman-0001']);
    }

    public function test_correlation_id_invalido_se_reemplaza(): void
    {
        $this->serviciosOk();

        $cid = $this->getJson('/api/resumen-solicitud/101', ['X-Correlation-ID' => 'x y'])->json('correlation_id');

        $this->assertNotSame('x y', $cid);
    }

    public function test_servicio_de_estados_con_error_devuelve_502_controlado(): void
    {
        Http::fake([
            self::USUARIOS => Http::response(['id' => 7, 'nombre' => 'Ana']),
            self::ESTADOS => Http::response(['error' => 'boom'], 500),
        ]);

        $this->getJson('/api/resumen-solicitud/101')
            ->assertStatus(502)
            ->assertJsonPath('servicio', 'estados')
            ->assertJsonStructure(['mensaje', 'servicio', 'correlation_id'])
            ->assertJsonMissingPath('exception')
            ->assertJsonMissingPath('trace');
    }

    public function test_servicio_de_usuarios_caido_devuelve_502_sin_trazas(): void
    {
        Http::fake([
            self::USUARIOS => fn () => throw new ConnectionException('cURL error 7: Failed to connect to 127.0.0.1 port 8081'),
            self::ESTADOS => Http::response(['solicitud_id' => 101, 'estado' => 'pendiente']),
        ]);

        $r = $this->getJson('/api/resumen-solicitud/101')
            ->assertStatus(502)
            ->assertJsonPath('servicio', 'usuarios');

        $this->assertStringNotContainsString('cURL', $r->getContent());
        $this->assertStringNotContainsString('8081', $r->getContent());
        Http::assertSentCount(0);
    }

    public function test_respuesta_con_formato_inesperado_devuelve_502(): void
    {
        Http::fake([
            self::USUARIOS => Http::response(['id' => 7]),
            self::ESTADOS => Http::response(['solicitud_id' => 101, 'estado' => 'pendiente']),
        ]);

        $this->getJson('/api/resumen-solicitud/101')->assertStatus(502)->assertJsonPath('servicio', 'usuarios');
    }

    public function test_solicitud_desconocida_devuelve_404_sin_consultar_servicios(): void
    {
        Http::fake();

        $this->getJson('/api/resumen-solicitud/999')->assertNotFound()->assertJsonStructure(['mensaje', 'correlation_id']);

        Http::assertNothingSent();
    }
}
