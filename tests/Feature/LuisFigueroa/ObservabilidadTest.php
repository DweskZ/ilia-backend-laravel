<?php

namespace Tests\Feature\LuisFigueroa;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** IS-803 · Tema 4.4 · Luis Figueroa: readiness and correlation id. */
class ObservabilidadTest extends TestCase
{
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = tempnam(sys_get_temp_dir(), 'obs');
        config([
            'app.instance_id' => 'api-a',
            'logging.channels.luisfigueroa_observabilidad.with.stream' => $this->log,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->log);
        parent::tearDown();
    }

    public function test_ready_responde_200_si_la_base_de_datos_responde(): void
    {
        $this->getJson('/api/ready')
            ->assertOk()
            ->assertExactJson(['ready' => true, 'checks' => ['database' => 'ok'], 'instance' => 'api-a']);
    }

    public function test_ready_responde_503_sin_detalles_internos_si_la_base_de_datos_falla(): void
    {
        config(['database.connections.sqlite.database' => '/ruta/inexistente/ilia.sqlite']);
        DB::purge('sqlite');

        $respuesta = $this->getJson('/api/ready', ['X-Correlation-ID' => 'prueba-ready-503'])
            ->assertStatus(503)
            ->assertExactJson(['ready' => false, 'checks' => ['database' => 'unavailable'], 'instance' => 'api-a']);

        $this->assertStringNotContainsString('inexistente', $respuesta->getContent());
        $this->assertStringContainsString('"correlation_id":"prueba-ready-503"', file_get_contents($this->log));
        $this->assertStringContainsString('dependencia no disponible', file_get_contents($this->log));
    }

    public function test_health_sigue_en_200_aunque_la_base_de_datos_falle(): void
    {
        config(['database.connections.sqlite.database' => '/ruta/inexistente/ilia.sqlite']);
        DB::purge('sqlite');

        $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_propaga_el_correlation_id_recibido_y_lo_registra(): void
    {
        $this->getJson('/api/health', ['X-Correlation-ID' => 'cli-obs-0001'])
            ->assertOk()
            ->assertHeader('X-Correlation-ID', 'cli-obs-0001');

        $linea = json_decode(trim(file_get_contents($this->log)), true);
        $this->assertSame('cli-obs-0001', $linea['context']['correlation_id']);
        $this->assertSame('/api/health', $linea['context']['ruta']);
        $this->assertSame(200, $linea['context']['estado']);
        $this->assertSame('api-a', $linea['context']['instance']);
    }

    public function test_genera_un_correlation_id_si_falta_o_no_es_valido(): void
    {
        $id = $this->getJson('/api/health', ['X-Correlation-ID' => 'mal id!'])
            ->assertOk()
            ->headers->get('X-Correlation-ID');

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $id);
    }
}
