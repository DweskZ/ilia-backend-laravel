<?php

namespace Tests\Feature\LuisFigueroa;

use Tests\TestCase;

/** IS-803 · Tema 4.1 · Luis Figueroa */
class SaludTest extends TestCase
{
    public function test_health_responde_ok_con_la_instancia(): void
    {
        config(['app.instance_id' => 'api-a']);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'instance' => 'api-a']);
    }

    public function test_sin_instance_id_usa_el_nombre_del_equipo(): void
    {
        config(['app.instance_id' => null]);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('instance', gethostname());
    }
}
