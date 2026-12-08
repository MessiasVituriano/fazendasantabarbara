<?php

namespace Tests\Feature;

use App\Jobs\ProcessarEstimativaPeso;
use App\Models\Animal;
use App\Models\EstimativaPeso;
use App\Models\Fazenda;
use App\Models\Pesagem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EstimativaPesoTest extends TestCase
{
    use RefreshDatabase;

    private const URL_VISAO = 'http://visao.test/v1/estimativas';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'pecuaria.estimativa_peso.ativa' => true,
            'pecuaria.estimativa_peso.fila_conexao' => null,
            'pecuaria.estimativa_peso.fila' => 'estimativas',
            'services.visao.url' => 'http://visao.test',
            'services.visao.token' => 'segredo',
        ]);
    }

    private function enviar(Animal $animal, array $extra = [])
    {
        return $this->post("/api/animais/{$animal->id}/estimativas-peso", [
            'foto' => UploadedFile::fake()->image('lateral.jpg', 2000, 1500),
            'uuid' => (string) Str::uuid(),
            'capturada_em' => now()->subMinutes(10)->toIso8601String(),
            'metadados_camera' => json_encode(['origem' => 'camera', 'nitidez' => 42.5]),
            ...$extra,
        ], ['Accept' => 'application/json']);
    }

    private function processar(EstimativaPeso $estimativa): void
    {
        app()->call([new ProcessarEstimativaPeso($estimativa->id, $estimativa->fazenda_id), 'handle']);
    }

    public function test_envio_aceito_grava_foto_como_estimativa_e_enfileira_processamento(): void
    {
        Storage::fake('public');
        Queue::fake([ProcessarEstimativaPeso::class]);
        $boi = Animal::factory()->create();

        $this->enviar($boi)
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'PENDENTE')
            ->assertJsonPath('data.origem', 'FOTO_LATERAL')
            ->assertJsonPath('data.estimado', true)
            ->assertJsonPath('data.peso_estimado_kg', null);

        $estimativa = EstimativaPeso::sole();
        $this->assertSame($this->usuarioLogado->id, $estimativa->usuario_id);
        $this->assertSame(['origem' => 'camera', 'nitidez' => 42.5], $estimativa->metadados_camera);
        $this->assertSame(1600, $estimativa->largura);
        Storage::disk('public')->assertExists($estimativa->caminho);
        $this->assertStringStartsWith("fazendas/1/estimativas-peso/{$boi->id}/", $estimativa->caminho);

        Queue::assertPushedOn('estimativas', ProcessarEstimativaPeso::class,
            fn (ProcessarEstimativaPeso $job) => $job->estimativaId === $estimativa->id && $job->fazendaId === 1);
        $this->assertSame(0, Pesagem::count());
    }

    public function test_reenvio_do_mesmo_uuid_devolve_o_registro_sem_duplicar(): void
    {
        Storage::fake('public');
        Queue::fake([ProcessarEstimativaPeso::class]);
        $boi = Animal::factory()->create();
        $uuid = (string) Str::uuid();

        $id = $this->enviar($boi, ['uuid' => $uuid])->assertStatus(202)->json('data.id');
        $this->enviar($boi, ['uuid' => $uuid])->assertOk()->assertJsonPath('data.id', $id);

        $this->assertSame(1, EstimativaPeso::count());
        $this->assertCount(2, Storage::disk('public')->allFiles()); // foto e miniatura, só da primeira vez
        Queue::assertPushed(ProcessarEstimativaPeso::class, 1);
    }

    public function test_uuid_ja_usado_em_outro_animal_retorna_409(): void
    {
        Storage::fake('public');
        Queue::fake([ProcessarEstimativaPeso::class]);
        $uuid = (string) Str::uuid();
        $this->enviar(Animal::factory()->create(), ['uuid' => $uuid])->assertStatus(202);

        $this->enviar(Animal::factory()->create(), ['uuid' => $uuid])
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'CAPTURA_DE_OUTRO_ANIMAL');
    }

    public function test_caseiro_tambem_envia_foto(): void
    {
        Storage::fake('public');
        Queue::fake([ProcessarEstimativaPeso::class]);
        $this->entrarComo(User::factory()->caseiro()->create());

        $this->enviar(Animal::factory()->create())->assertStatus(202);
    }

    public function test_envio_sem_dados_obrigatorios_e_recusado(): void
    {
        $boi = Animal::factory()->create();

        $this->postJson("/api/animais/{$boi->id}/estimativas-peso", [])
            ->assertStatus(422)
            ->assertJsonPath('errors.*.source.pointer', ['/foto', '/uuid', '/capturada_em']);
    }

    public function test_captura_no_futuro_e_recusada_com_mensagem(): void
    {
        $this->enviar(Animal::factory()->create(), ['capturada_em' => now()->addDays(2)->toIso8601String()])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.detail', 'A data da captura está no futuro. Confira o relógio do celular.');
    }

    public function test_recurso_desativado_recusa_o_envio(): void
    {
        config(['pecuaria.estimativa_peso.ativa' => false]);

        $this->enviar(Animal::factory()->create())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'ESTIMATIVA_DESATIVADA');
        $this->assertSame(0, EstimativaPeso::count());
    }

    public function test_processamento_grava_peso_estimado_confianca_e_avisos(): void
    {
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake([self::URL_VISAO => Http::response([
            'peso_estimado_kg' => 431.27, 'confianca' => 0.55, 'versao_modelo' => 'lateral-linear-2026.12',
            'avisos' => ['ANGULO_OBLIQUO', 'CODIGO_NOVO'], 'latencia_ms' => 812,
        ])]);
        $boi = Animal::factory()->create();
        $estimativa = EstimativaPeso::factory()->for($boi)->create(['metadados_camera' => ['origem' => 'camera']]);
        Storage::disk('public')->put($estimativa->caminho, 'imagem');

        $this->processar($estimativa);

        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Captura-Id', $estimativa->uuid)
            && $r->hasHeader('Authorization', 'Bearer segredo')
            && str_contains($r->body(), '"categoria":"'.$boi->categoria->value.'"'));
        $this->getJson("/api/animais/{$boi->id}/estimativas-peso/{$estimativa->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'ESTIMADO')
            ->assertJsonPath('data.peso_estimado_kg', 431.27)
            ->assertJsonPath('data.confianca', 0.55)
            ->assertJsonPath('data.nivel_confianca', 'MEDIA')
            ->assertJsonPath('data.versao_modelo', 'lateral-linear-2026.12')
            ->assertJsonPath('data.ficticia', false)
            ->assertJsonPath('data.avisos', [
                ['codigo' => 'ANGULO_OBLIQUO', 'mensagem' => 'Animal fora do ângulo lateral (de frente ou de traseira)'],
                ['codigo' => 'CODIGO_NOVO', 'mensagem' => 'Limitação da foto: CODIGO_NOVO'],
            ]);
        $this->assertSame(812, $estimativa->refresh()->latencia_ms);
    }

    public function test_foto_recusada_pelo_servico_falha_na_hora_com_o_motivo(): void
    {
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake([self::URL_VISAO => Http::response(['codigo' => 'ANIMAL_NAO_ENCONTRADO', 'mensagem' => 'Nenhum bovino encontrado na foto.'], 422)]);
        $estimativa = EstimativaPeso::factory()->create();
        Storage::disk('public')->put($estimativa->caminho, 'imagem');

        $this->processar($estimativa); // sem exceção: o job não tenta de novo

        $estimativa->refresh();
        $this->assertSame('FALHOU', $estimativa->status->value);
        $this->assertSame('Nenhum bovino encontrado na foto.', $estimativa->motivo_falha);
        $this->assertNull($estimativa->peso_estimado_kg);
    }

    public function test_resposta_invalida_do_servico_falha_sem_gravar_peso(): void
    {
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake([self::URL_VISAO => Http::response(['peso_estimado_kg' => 400, 'confianca' => 7, 'versao_modelo' => 'x'])]);
        $estimativa = EstimativaPeso::factory()->create();
        Storage::disk('public')->put($estimativa->caminho, 'imagem');

        $this->processar($estimativa);

        $estimativa->refresh();
        $this->assertSame('FALHOU', $estimativa->status->value);
        $this->assertNull($estimativa->peso_estimado_kg);
    }

    public function test_servico_fora_do_ar_tenta_de_novo_e_ao_esgotar_marca_falha(): void
    {
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake([self::URL_VISAO => Http::failedConnection()]);
        $estimativa = EstimativaPeso::factory()->create();
        Storage::disk('public')->put($estimativa->caminho, 'imagem');
        $job = new ProcessarEstimativaPeso($estimativa->id, $estimativa->fazenda_id);

        try {
            app()->call([$job, 'handle']);
            $this->fail('A falha de conexão deveria subir para a fila tentar de novo.');
        } catch (ConnectionException) {
            $this->assertSame('PROCESSANDO', $estimativa->refresh()->status->value);
        }

        $job->failed(new ConnectionException('sem rede'));

        $this->assertSame('FALHOU', $estimativa->refresh()->status->value);
        $this->assertSame('O serviço de estimativa não respondeu. Tente de novo mais tarde.', $estimativa->motivo_falha);
    }

    public function test_reprocessar_volta_para_a_fila_so_quem_falhou(): void
    {
        Queue::fake([ProcessarEstimativaPeso::class]);
        $boi = Animal::factory()->create();
        $falhou = EstimativaPeso::factory()->for($boi)->falhou()->create();
        $estimada = EstimativaPeso::factory()->for($boi)->estimada()->create();

        $this->postJson("/api/animais/{$boi->id}/estimativas-peso/{$falhou->id}/reprocessamento")
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'PENDENTE')
            ->assertJsonPath('data.motivo_falha', null);
        $this->postJson("/api/animais/{$boi->id}/estimativas-peso/{$estimada->id}/reprocessamento")
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'ESTIMATIVA_NAO_FALHOU');

        Queue::assertPushed(ProcessarEstimativaPeso::class, fn ($job) => $job->estimativaId === $falhou->id);
        Queue::assertPushed(ProcessarEstimativaPeso::class, 1);
    }

    public function test_estimativa_nao_entra_nas_pesagens_nem_no_crescimento(): void
    {
        $boi = Animal::factory()->create();
        Pesagem::create(['animal_id' => $boi->id, 'peso_kg' => 380, 'data_pesagem' => now()->subDays(30)->toDateString()]);
        EstimativaPeso::factory()->for($boi)->estimada(pesoKg: 999)->create();

        $this->getJson("/api/pesagens?animal_id={$boi->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.peso_kg', 380)
            ->assertJsonPath('data.0.origem', 'BALANCA')
            ->assertJsonPath('data.0.estimado', false);
        $this->getJson("/api/animais/{$boi->id}/crescimento")
            ->assertOk()
            ->assertJsonCount(1, 'data.pesagens')
            ->assertJsonMissing(['peso' => 999]);

        $estimativaNaLinhaDoTempo = collect($this->getJson("/api/animais/{$boi->id}/timeline")->json('data'))->firstWhere('tipo', 'ESTIMATIVA_PESO');
        $this->assertTrue($estimativaNaLinhaDoTempo['dados']['estimado']);
        $this->assertSame('Estimativa por foto: ~999 kg', $estimativaNaLinhaDoTempo['titulo']);
    }

    public function test_estimativa_do_modo_ficticio_aparece_marcada_como_ficticia(): void
    {
        $boi = Animal::factory()->create();
        $estimativa = EstimativaPeso::factory()->for($boi)->estimada(pesoKg: 455)->create(['versao_modelo' => 'TESTE-ficticio']);

        $this->getJson("/api/animais/{$boi->id}/estimativas-peso/{$estimativa->id}")
            ->assertOk()
            ->assertJsonPath('data.ficticia', true);
        $naLinhaDoTempo = collect($this->getJson("/api/animais/{$boi->id}/timeline")->json('data'))->firstWhere('tipo', 'ESTIMATIVA_PESO');
        $this->assertTrue($naLinhaDoTempo['dados']['ficticia']);
        $this->assertSame('Peso fictício (modo de teste): não representa o animal', $naLinhaDoTempo['descricao']);
    }

    public function test_estimativa_de_outro_animal_ou_de_outra_fazenda_retorna_404(): void
    {
        $boi = Animal::factory()->create();
        $doBoi = EstimativaPeso::factory()->for($boi)->create();
        $outroBoi = Animal::factory()->create();
        $vizinha = Fazenda::factory()->create(['nome' => 'Fazenda Vizinha']);
        $daVizinha = $this->naFazenda($vizinha, fn () => EstimativaPeso::factory()->create());

        $this->getJson("/api/animais/{$outroBoi->id}/estimativas-peso/{$doBoi->id}")->assertNotFound();
        $this->getJson("/api/animais/{$boi->id}/estimativas-peso/{$daVizinha->id}")->assertNotFound();
        $this->getJson("/api/animais/{$boi->id}/estimativas-peso")->assertJsonCount(1, 'data');
    }
}
