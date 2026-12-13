<?php

namespace Tests\Feature;

use App\Models\ContaFinanceira;
use App\Models\Fazenda;
use App\Models\TransferenciaConta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TransferenciasContasTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/financeiro/transferencias';

    private ContaFinanceira $banco;

    private ContaFinanceira $caixa;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-13 10:00:00');
        $this->banco = ContaFinanceira::create([
            'nome' => 'Banco do Brasil', 'tipo' => 'CONTA_CORRENTE', 'saldo_inicial' => 10000, 'data_saldo_inicial' => '2026-01-01',
        ]);
        $this->caixa = ContaFinanceira::create([
            'nome' => 'Caixa', 'tipo' => 'CAIXA', 'saldo_inicial' => 500, 'data_saldo_inicial' => '2026-01-01',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function dados(array $dados = []): array
    {
        return [
            'conta_origem_id' => $this->banco->id, 'conta_destino_id' => $this->caixa->id,
            'valor' => '2000.00', 'data_transferencia' => '2026-12-10', ...$dados,
        ];
    }

    private function transferir(array $dados = []): array
    {
        return $this->postJson(self::URL, $this->dados($dados))->assertCreated()->json('data');
    }

    public function test_caseiro_nao_acessa_transferencias(): void
    {
        $this->entrarComo(User::factory()->caseiro()->create());

        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, $this->dados())->assertForbidden();
    }

    public function test_transferencia_tira_da_origem_poe_no_destino_e_nao_muda_o_total(): void
    {
        $t = $this->transferir(['valor' => '1.500,50']);

        $this->assertSame('Banco do Brasil', $t['conta_origem']);
        $this->assertSame('Caixa', $t['conta_destino']);
        $this->assertSame(1500.5, $t['valor']);

        $saldos = ContaFinanceira::saldos();
        $this->assertSame(8499.5, $saldos[$this->banco->id]);
        $this->assertSame(2000.5, $saldos[$this->caixa->id]);

        $this->getJson('/api/financeiro/resumo?referencia=2026-12-13')
            ->assertJsonPath('data.saldo.total', 10500)
            ->assertJsonPath('data.mes_caixa.resultado', 0);
        $this->getJson('/api/financeiro/demonstrativo?inicio=2026-12-01&fim=2026-12-31')
            ->assertJsonPath('data.resultado', 0);
    }

    public function test_saldo_em_uma_data_ignora_transferencias_posteriores(): void
    {
        $this->transferir();

        $this->assertSame(10000.0, ContaFinanceira::saldos('2026-12-09')[$this->banco->id]);
        $this->assertSame(8000.0, ContaFinanceira::saldos('2026-12-10')[$this->banco->id]);
    }

    public function test_cancelar_devolve_o_valor_e_mantem_registro_com_motivo_e_historico(): void
    {
        $id = $this->transferir()['id'];

        $this->postJson(self::URL."/{$id}/cancelamento", ['motivo' => 'Conta errada'])
            ->assertOk()
            ->assertJsonPath('data.cancelado', true)
            ->assertJsonPath('data.motivo_cancelamento', 'Conta errada');

        $saldos = ContaFinanceira::saldos();
        $this->assertSame(10000.0, $saldos[$this->banco->id]);
        $this->assertSame(500.0, $saldos[$this->caixa->id]);
        $this->assertSame('CANCELAMENTO', TransferenciaConta::findOrFail($id)->historicoAlteracoes()->first()->acao);
        $this->getJson(self::URL)
            ->assertJsonPath('data.0.cancelado', true)
            ->assertJsonPath('meta.totais.total', 0);

        $this->postJson(self::URL."/{$id}/cancelamento", ['motivo' => 'De novo'])
            ->assertStatus(409)
            ->assertJsonPath('errors.0.detail', 'Esta transferência já está cancelada.');
        $this->postJson(self::URL."/{$id}/cancelamento")->assertUnprocessable();
    }

    public function test_valida_contas_valor_e_data(): void
    {
        $this->postJson(self::URL, [])->assertUnprocessable();
        $this->postJson(self::URL, $this->dados(['valor' => '0']))->assertUnprocessable();
        $this->postJson(self::URL, $this->dados(['data_transferencia' => '2026-12-14']))->assertUnprocessable();
        $this->postJson(self::URL, $this->dados(['conta_destino_id' => $this->banco->id]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.detail', 'A conta de destino deve ser diferente da conta de origem.');

        $this->caixa->update(['data_saldo_inicial' => '2026-12-11']);
        $this->postJson(self::URL, $this->dados())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'PAGAMENTO_ANTES_DO_SALDO_INICIAL')
            ->assertJsonPath('errors.0.source.pointer', '/data_transferencia');

        $this->caixa->update(['data_saldo_inicial' => '2026-01-01', 'ativa' => false]);
        $this->postJson(self::URL, $this->dados())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'CONTA_INATIVA')
            ->assertJsonPath('errors.0.source.pointer', '/conta_destino_id');

        $this->assertSame(0, TransferenciaConta::count());
    }

    public function test_nao_aceita_conta_de_outra_fazenda(): void
    {
        $outra = $this->naFazenda(Fazenda::factory()->create(), fn () => ContaFinanceira::create([
            'nome' => 'Banco da vizinha', 'tipo' => 'CONTA_CORRENTE', 'saldo_inicial' => 0, 'data_saldo_inicial' => '2026-01-01',
        ]));

        $this->postJson(self::URL, $this->dados(['conta_destino_id' => $outra->id]))->assertUnprocessable();
        $this->assertSame(0, TransferenciaConta::count());
    }

    public function test_listagem_filtra_por_conta_e_periodo_com_entradas_e_saidas_da_conta(): void
    {
        $poupanca = ContaFinanceira::create(['nome' => 'Poupança', 'tipo' => 'POUPANCA', 'saldo_inicial' => 0, 'data_saldo_inicial' => '2026-01-01']);
        $this->transferir(['valor' => '1000.00', 'data_transferencia' => '2026-11-20']);
        $this->transferir(['valor' => '3000.00', 'conta_destino_id' => $poupanca->id, 'data_transferencia' => '2026-12-05']);
        $this->transferir(['valor' => '400.00', 'conta_origem_id' => $this->caixa->id, 'conta_destino_id' => $this->banco->id, 'data_transferencia' => '2026-12-06']);
        $this->transferir(['valor' => '50.00', 'conta_origem_id' => $this->caixa->id, 'conta_destino_id' => $poupanca->id, 'data_transferencia' => '2026-12-07']);

        $this->getJson(self::URL.'?'.http_build_query(['conta_financeira_id' => $this->banco->id, 'inicio' => '2026-12-01']))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.valor', 400)
            ->assertJsonPath('meta.totais.entradas', 400)
            ->assertJsonPath('meta.totais.saidas', 3000)
            ->assertJsonPath('meta.totais.liquido', -2600);

        $this->getJson(self::URL)->assertJsonCount(4, 'data')->assertJsonPath('meta.totais.total', 4450);
    }

    public function test_fluxo_de_caixa_da_conta_mostra_transferencias_e_o_consolidado_nao(): void
    {
        $this->transferir(['valor' => '700.00', 'data_transferencia' => '2026-11-15']);
        $this->transferir(['valor' => '2000.00', 'data_transferencia' => '2026-12-03']);
        $this->transferir(['valor' => '300.00', 'conta_origem_id' => $this->caixa->id, 'conta_destino_id' => $this->banco->id, 'data_transferencia' => '2026-12-08']);

        $consulta = fn (array $p) => $this->getJson('/api/financeiro/fluxo-caixa?'.http_build_query(['inicio' => '2026-12-01', 'fim' => '2026-12-31', ...$p]))
            ->assertOk()->json('data');

        $banco = $consulta(['conta_financeira_id' => $this->banco->id]);
        $this->assertSame(9300, $banco['saldo_inicial']);
        $this->assertSame(7600, $banco['saldo_final']);
        $this->assertSame(300, $banco['totais']['transferencias_recebidas']);
        $this->assertSame(2000, $banco['totais']['transferencias_enviadas']);
        $this->assertSame(0, $banco['totais']['resultado']);
        $this->assertSame(7600.0, ContaFinanceira::saldos()[$this->banco->id]);

        $caixa = $consulta(['conta_financeira_id' => $this->caixa->id]);
        $this->assertSame(1200, $caixa['saldo_inicial']);
        $this->assertSame(2900, $caixa['saldo_final']);

        $todas = $consulta([]);
        $this->assertSame(10500, $todas['saldo_inicial']);
        $this->assertSame(10500, $todas['saldo_final']);
        $this->assertSame(0, $todas['totais']['transferencias_recebidas']);
        $this->assertSame(0, $todas['totais']['transferencias_enviadas']);
    }

    public function test_conta_nao_pode_ter_saldo_inicial_depois_de_uma_transferencia(): void
    {
        $this->transferir(['data_transferencia' => '2026-03-01']);

        $this->patchJson("/api/financeiro/contas/{$this->caixa->id}", ['data_saldo_inicial' => '2026-04-01'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.source.pointer', '/data_saldo_inicial');
    }

    public function test_saldo_atual_das_contas_inclui_transferencias(): void
    {
        $this->transferir();

        $contas = collect($this->getJson('/api/financeiro/contas')->assertOk()->json('data'))->keyBy('nome');
        $this->assertSame(8000, $contas['Banco do Brasil']['saldo_atual']);
        $this->assertSame(2500, $contas['Caixa']['saldo_atual']);
    }
}
