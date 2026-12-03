<?php

namespace Tests\Feature\LuisFigueroa;

use App\Events\LuisFigueroa\SolicitudCreada;
use App\Listeners\LuisFigueroa\NotificarResponsable;
use App\Listeners\LuisFigueroa\RegistrarAuditoria;
use App\Models\AuditoriaSolicitud;
use App\Models\Solicitud;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** IS-803 · Tema 3.4 · Luis Figueroa: SolicitudCreada is emitted only after persisting. */
class EventoSolicitudCreadaTest extends TestCase
{
    use RefreshDatabase;

    private const CID = 'cid-reactivo-0001';

    private function crear(array $datos = ['asunto' => 'Solicitud de prueba'], string $cid = self::CID)
    {
        return $this->postJson('/api/solicitudes', $datos, ['X-Correlation-ID' => $cid]);
    }

    public function test_crea_la_solicitud_y_emite_el_evento_una_vez(): void
    {
        Event::fake([SolicitudCreada::class]);

        $r = $this->crear()
            ->assertCreated()
            ->assertHeader('X-Correlation-ID', self::CID)
            ->assertJsonPath('estado', 'pendiente')
            ->assertJsonPath('evento', 'SolicitudCreada')
            ->assertJsonPath('correlation_id', self::CID);

        $this->assertDatabaseHas('solicitud', ['id' => $r->json('id'), 'correlation_id' => self::CID]);

        Event::assertDispatchedTimes(SolicitudCreada::class, 1);
        Event::assertDispatched(SolicitudCreada::class, fn (SolicitudCreada $e) => $e->solicitudId === $r->json('id')
            && $e->correlationId === self::CID
            && $e->eventoId === $r->json('evento_id'));
    }

    public function test_ambos_listeners_estan_registrados(): void
    {
        Event::fake([SolicitudCreada::class]);

        Event::assertListening(SolicitudCreada::class, RegistrarAuditoria::class);
        Event::assertListening(SolicitudCreada::class, NotificarResponsable::class);
    }

    public function test_auditoria_sincrona_se_guarda_con_el_mismo_correlation_id(): void
    {
        Queue::fake();

        $r = $this->crear()->assertCreated();

        $this->assertDatabaseHas('auditoria_solicitud', [
            'solicitud_id' => $r->json('id'),
            'evento_id' => $r->json('evento_id'),
            'correlation_id' => self::CID,
            'evento' => 'SolicitudCreada',
        ]);
    }

    public function test_la_notificacion_se_encola(): void
    {
        Queue::fake();

        $this->crear()->assertCreated();

        Queue::assertPushed(CallQueuedListener::class, fn ($job) => $job->class === NotificarResponsable::class);
        Queue::assertPushed(CallQueuedListener::class, 1);
    }

    public function test_422_sin_asunto_no_emite_evento_ni_guarda(): void
    {
        Event::fake([SolicitudCreada::class]);

        $this->crear(['descripcion' => 'sin asunto'])
            ->assertStatus(422)
            ->assertJsonPath('errores.asunto.0', 'El asunto es obligatorio.');

        Event::assertNotDispatched(SolicitudCreada::class);
        $this->assertDatabaseCount('solicitud', 0);
    }

    public function test_503_si_falla_la_persistencia_sin_evento_ni_detalle_tecnico(): void
    {
        Event::fake([SolicitudCreada::class]);
        Schema::drop('auditoria_solicitud');
        Schema::drop('solicitud');

        $r = $this->crear()
            ->assertStatus(503)
            ->assertHeader('X-Correlation-ID', self::CID)
            ->assertJsonPath('mensaje', 'No fue posible registrar la solicitud.')
            ->assertJsonPath('correlation_id', self::CID);

        Event::assertNotDispatched(SolicitudCreada::class);
        $this->assertStringNotContainsStringIgnoringCase('sql', $r->getContent());
        $this->assertStringNotContainsString('no such table', $r->getContent());
    }

    public function test_503_si_no_hay_conexion_con_la_base_de_datos(): void
    {
        Event::fake([SolicitudCreada::class]);
        DB::shouldReceive('transaction')->once()->andThrow(new \PDOException('SQLSTATE[08006] connection refused'));

        $r = $this->crear()
            ->assertStatus(503)
            ->assertJsonPath('mensaje', 'No fue posible registrar la solicitud.');

        Event::assertNotDispatched(SolicitudCreada::class);
        $this->assertStringNotContainsString('SQLSTATE', $r->getContent());
    }

    public function test_dos_solicitudes_generan_eventos_y_auditorias_independientes(): void
    {
        Queue::fake();

        $a = $this->crear(['asunto' => 'Primera solicitud'], 'cid-reactivo-aaaa')->assertCreated();
        $b = $this->crear(['asunto' => 'Segunda solicitud'], 'cid-reactivo-bbbb')->assertCreated();

        $this->assertNotSame($a->json('evento_id'), $b->json('evento_id'));
        $this->assertSame(2, Solicitud::count());
        $this->assertSame(2, AuditoriaSolicitud::count());
        $this->assertDatabaseHas('auditoria_solicitud', ['evento_id' => $a->json('evento_id'), 'correlation_id' => 'cid-reactivo-aaaa']);
        $this->assertDatabaseHas('auditoria_solicitud', ['evento_id' => $b->json('evento_id'), 'correlation_id' => 'cid-reactivo-bbbb']);
    }
}
