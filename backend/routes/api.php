<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AnexoLancamentoController;
use App\Http\Controllers\Api\AnimalController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoriaFinanceiraController;
use App\Http\Controllers\Api\CategoriaSanitariaController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\ContaFinanceiraController;
use App\Http\Controllers\Api\ConviteController;
use App\Http\Controllers\Api\EngordaController;
use App\Http\Controllers\Api\EstimativaPesoController;
use App\Http\Controllers\Api\EventoReprodutivoController;
use App\Http\Controllers\Api\FinanceiroController;
use App\Http\Controllers\Api\FotoAnimalController;
use App\Http\Controllers\Api\ItemEstoqueController;
use App\Http\Controllers\Api\LancamentoController;
use App\Http\Controllers\Api\LoteController;
use App\Http\Controllers\Api\ManejoController;
use App\Http\Controllers\Api\MovimentoCapitalController;
use App\Http\Controllers\Api\MovimentoEstoqueController;
use App\Http\Controllers\Api\OpcoesController;
use App\Http\Controllers\Api\PainelController;
use App\Http\Controllers\Api\PesagemController;
use App\Http\Controllers\Api\PessoaController;
use App\Http\Controllers\Api\PiqueteController;
use App\Http\Controllers\Api\ProducaoLeiteController;
use App\Http\Controllers\Api\ProdutoSanitarioController;
use App\Http\Controllers\Api\SenhaController;
use App\Http\Controllers\Api\SistemaController;
use App\Http\Controllers\Api\TimelineAnimalController;
use App\Http\Controllers\Api\TransferenciaContaController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VacinaController;
use Illuminate\Support\Facades\Route;

/*
| Perfis: GESTOR (acesso geral) e CASEIRO (operacional, dados do dia a dia).
| Rotas sem middleware de perfil valem para os dois.
*/

// Públicas, com limite por IP (o login também limita as tentativas por usuário).
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:30,1')->name('login');
Route::get('sistema', SistemaController::class)->name('sistema');
Route::middleware('throttle:10,1')->group(function () {
    Route::get('convites/{token}', [ConviteController::class, 'mostrar'])->name('convites.mostrar');
    Route::post('convites/{token}/aceitar', [ConviteController::class, 'aceitar'])->name('convites.aceitar');
    Route::post('senha/esqueci', [SenhaController::class, 'solicitar'])->name('senha.esqueci');
    Route::post('senha/redefinir', [SenhaController::class, 'redefinir'])->name('senha.redefinir');
});

// Sessão: funcionam antes de escolher a fazenda (quem tem várias ainda não mandou X-Fazenda).
Route::middleware(['auth:sanctum', 'fazenda:opcional'])->group(function () {
    Route::get('eu', [AuthController::class, 'eu'])->name('eu');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    // ---- Administração da plataforma ----
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('clientes', [AdminController::class, 'clientes'])->name('clientes.index');
        Route::post('clientes', [AdminController::class, 'criarCliente'])->name('clientes.store');
        Route::patch('clientes/{cliente}', [AdminController::class, 'atualizarCliente'])->name('clientes.update');
        Route::get('clientes/{cliente}/exportacao', [AdminController::class, 'exportar'])->name('clientes.exportacao');
        Route::post('fazendas/{fazenda}/convites', [AdminController::class, 'convidar'])->name('fazendas.convites');
        Route::post('fazendas/{fazenda}/suporte', [AdminController::class, 'iniciarSuporte'])->name('fazendas.suporte');
        Route::delete('fazendas/{fazenda}/suporte', [AdminController::class, 'encerrarSuporte'])->name('fazendas.suporte.encerrar');
    });
});

Route::middleware(['auth:sanctum', 'fazenda'])->group(function () {

    Route::get('opcoes', OpcoesController::class);

    // ---- Operacional (gestor e caseiro) ----
    Route::get('animais', [AnimalController::class, 'index'])->name('animais.index');
    Route::get('animais/{animal}', [AnimalController::class, 'show'])->name('animais.show');
    Route::get('animais/{animal}/timeline', TimelineAnimalController::class)->name('animais.timeline');
    Route::get('animais/{animal}/crescimento', [EngordaController::class, 'animal'])->name('animais.crescimento');
    Route::get('animais/{animal}/fotos', [FotoAnimalController::class, 'index'])->name('animais.fotos.index');
    Route::post('animais/{animal}/fotos', [FotoAnimalController::class, 'store'])->name('animais.fotos.store');

    // Estimativa de peso por foto lateral (assíncrona; nunca vira pesagem de balança).
    Route::get('animais/{animal}/estimativas-peso', [EstimativaPesoController::class, 'index'])->name('animais.estimativas-peso.index');
    Route::post('animais/{animal}/estimativas-peso', [EstimativaPesoController::class, 'store'])->middleware('throttle:60,1')->name('animais.estimativas-peso.store');
    Route::get('animais/{animal}/estimativas-peso/{estimativa}', [EstimativaPesoController::class, 'show'])->name('animais.estimativas-peso.show');
    Route::post('animais/{animal}/estimativas-peso/{estimativa}/reprocessamento', [EstimativaPesoController::class, 'reprocessar'])->name('animais.estimativas-peso.reprocessamento');

    Route::get('manejo/ordenha', [ManejoController::class, 'ordenha'])->name('manejo.ordenha');
    // Destino das saídas de estoque: só id e nome dos lotes ativos (o resto do lote é do gestor).
    Route::get('manejo/lotes', [EngordaController::class, 'lotesAtivos'])->name('manejo.lotes');

    // RF01: gravação em lote (sincronização mobile)
    Route::apiResource('producoes-leite', ProducaoLeiteController::class)->only(['index', 'store']);
    Route::put('producoes-leite/turno', [ProducaoLeiteController::class, 'salvarTurno'])->name('producoes-leite.turno');
    Route::apiResource('pesagens', PesagemController::class)->only(['index', 'store']);
    Route::apiResource('eventos-reprodutivos', EventoReprodutivoController::class)->only(['index', 'store']);
    Route::apiResource('vacinas', VacinaController::class)->only(['index', 'store']);
    Route::get('sanidade/categorias', [CategoriaSanitariaController::class, 'index'])->name('sanidade.categorias.index');
    Route::get('sanidade/produtos', [ProdutoSanitarioController::class, 'index'])->name('sanidade.produtos.index');

    // Estoque: consulta, entradas e saídas para os dois perfis.
    Route::get('estoque/itens', [ItemEstoqueController::class, 'index'])->name('estoque.itens.index');
    Route::get('estoque/itens/{item}', [ItemEstoqueController::class, 'show'])->name('estoque.itens.show');
    Route::get('estoque/movimentos', [MovimentoEstoqueController::class, 'index'])->name('estoque.movimentos.index');
    Route::post('estoque/movimentos', [MovimentoEstoqueController::class, 'store'])->name('estoque.movimentos.store');

    Route::get('piquetes', [PiqueteController::class, 'index'])->name('piquetes.index');
    Route::get('piquetes/{piquete}', [PiqueteController::class, 'show'])->name('piquetes.show');
    Route::post('piquetes/{piquete}/entradas', [PiqueteController::class, 'entradas'])->name('piquetes.entradas');
    Route::post('piquetes/{piquete}/saidas', [PiqueteController::class, 'saidas'])->name('piquetes.saidas');

    // ---- Conta do produtor (dono do cliente) ----
    Route::middleware('dono')->prefix('cliente')->name('cliente.')->group(function () {
        Route::get('/', [ClienteController::class, 'mostrar'])->name('mostrar');
        Route::post('fazendas', [ClienteController::class, 'criarFazenda'])->name('fazendas.store');
        Route::patch('fazendas/{fazenda}', [ClienteController::class, 'atualizarFazenda'])->name('fazendas.update');
        Route::get('exportacao', [ClienteController::class, 'exportar'])->name('exportacao');
    });

    // ---- Gestão (somente gestor) ----
    Route::middleware('perfil:GESTOR')->group(function () {
        Route::get('painel/leite', [PainelController::class, 'leite'])->name('painel.leite');
        Route::get('painel/leite/comparativo', [PainelController::class, 'comparativoLeite'])->name('painel.leite.comparativo');
        Route::get('painel/engorda', [EngordaController::class, 'alertas'])->name('painel.engorda');
        Route::get('manejo/abate', [ManejoController::class, 'abate'])->name('manejo.abate');

        Route::post('animais', [AnimalController::class, 'store'])->name('animais.store');
        Route::match(['put', 'patch'], 'animais/{animal}', [AnimalController::class, 'update'])->name('animais.update');
        Route::delete('animais/{animal}', [AnimalController::class, 'destroy'])->name('animais.destroy');
        Route::apiResource('animais.fotos', FotoAnimalController::class)
            ->parameters(['animais' => 'animal', 'fotos' => 'foto'])
            ->only(['update', 'destroy'])
            ->scoped(['foto' => 'id']);

        Route::delete('vacinas/{vacina}', [VacinaController::class, 'destroy'])->name('vacinas.destroy');
        Route::post('sanidade/categorias', [CategoriaSanitariaController::class, 'store'])->name('sanidade.categorias.store');
        Route::patch('sanidade/categorias/{categoria}', [CategoriaSanitariaController::class, 'update'])->name('sanidade.categorias.update');
        Route::post('sanidade/produtos', [ProdutoSanitarioController::class, 'store'])->name('sanidade.produtos.store');
        Route::patch('sanidade/produtos/{produto}', [ProdutoSanitarioController::class, 'update'])->name('sanidade.produtos.update');

        Route::post('estoque/itens', [ItemEstoqueController::class, 'store'])->name('estoque.itens.store');
        Route::patch('estoque/itens/{item}', [ItemEstoqueController::class, 'update'])->name('estoque.itens.update');
        Route::post('estoque/movimentos/{movimento}/cancelamento', [MovimentoEstoqueController::class, 'cancelar'])->name('estoque.movimentos.cancelamento');

        Route::post('piquetes', [PiqueteController::class, 'store'])->name('piquetes.store');
        Route::match(['put', 'patch'], 'piquetes/{piquete}', [PiqueteController::class, 'update'])->name('piquetes.update');
        Route::delete('piquetes/{piquete}', [PiqueteController::class, 'destroy'])->name('piquetes.destroy');

        // O caseiro não altera os próprios dados nem a senha: o gestor faz isso em Usuários.
        Route::put('eu', [AuthController::class, 'atualizarPerfil'])->name('eu.atualizar');
        Route::put('eu/senha', [AuthController::class, 'alterarSenha'])->name('eu.senha');
        Route::get('usuarios/convites', [ConviteController::class, 'index'])->name('usuarios.convites.index');
        Route::post('usuarios/convites', [ConviteController::class, 'store'])->name('usuarios.convites.store');
        Route::post('usuarios/convites/{convite}/cancelamento', [ConviteController::class, 'cancelar'])->name('usuarios.convites.cancelamento');
        Route::post('usuarios/{usuario}/link-senha', [SenhaController::class, 'gerarLink'])->name('usuarios.link-senha');
        Route::apiResource('usuarios', UsuarioController::class)->only(['index', 'store', 'update'])
            ->parameters(['usuarios' => 'usuario']);

        // ---- Financeiro (somente gestor) ----
        Route::prefix('financeiro')->name('financeiro.')->group(function () {
            Route::get('resumo', [FinanceiroController::class, 'resumo'])->name('resumo');
            Route::get('fluxo-caixa', [FinanceiroController::class, 'fluxoCaixa'])->name('fluxo-caixa');
            Route::get('demonstrativo', [FinanceiroController::class, 'demonstrativo'])->name('demonstrativo');

            Route::apiResource('contas', ContaFinanceiraController::class)->only(['index', 'store', 'update'])
                ->parameters(['contas' => 'conta']);
            Route::apiResource('categorias', CategoriaFinanceiraController::class)->only(['index', 'store', 'update'])
                ->parameters(['categorias' => 'categoria']);

            Route::post('lancamentos/baixa-em-lote', [LancamentoController::class, 'baixarEmLote'])->name('lancamentos.baixa-em-lote');
            Route::apiResource('lancamentos', LancamentoController::class)->withTrashed(['show']);
            Route::post('lancamentos/{lancamento}/baixa', [LancamentoController::class, 'baixar'])->name('lancamentos.baixa');
            Route::post('lancamentos/{lancamento}/estorno', [LancamentoController::class, 'estornar'])->name('lancamentos.estorno');
            Route::post('lancamentos/{lancamento}/cancelamento', [LancamentoController::class, 'cancelar'])->name('lancamentos.cancelamento');
            Route::get('lancamentos/{lancamento}/historico', [LancamentoController::class, 'historico'])->name('lancamentos.historico')->withTrashed();
            Route::post('lancamentos/{lancamento}/anexos', [AnexoLancamentoController::class, 'store'])->name('lancamentos.anexos.store');
            Route::get('anexos/{anexo}', [AnexoLancamentoController::class, 'download'])->name('anexos.download');
            Route::delete('anexos/{anexo}', [AnexoLancamentoController::class, 'destroy'])->name('anexos.destroy');

            Route::apiResource('aportes-retiradas', MovimentoCapitalController::class)->only(['index', 'store'])
                ->parameters(['aportes-retiradas' => 'movimento']);
            Route::post('aportes-retiradas/{movimento}/cancelamento', [MovimentoCapitalController::class, 'cancelar'])->name('aportes-retiradas.cancelamento');

            Route::apiResource('transferencias', TransferenciaContaController::class)->only(['index', 'store'])
                ->parameters(['transferencias' => 'transferencia']);
            Route::post('transferencias/{transferencia}/cancelamento', [TransferenciaContaController::class, 'cancelar'])->name('transferencias.cancelamento');
        });

        Route::apiResource('pessoas', PessoaController::class)->only(['index', 'store', 'update']);
        Route::apiResource('lotes', LoteController::class)->except(['destroy']);
        Route::get('lotes/{lote}/engorda', [EngordaController::class, 'lote'])->name('lotes.engorda');
        Route::post('lotes/{lote}/animais', [EngordaController::class, 'entradas'])->name('lotes.animais.entradas');
        Route::post('lotes/{lote}/saidas', [EngordaController::class, 'saidas'])->name('lotes.animais.saidas');
        Route::post('lotes/{lote}/metas', [EngordaController::class, 'salvarMeta'])->name('lotes.metas.store');
        Route::post('lotes/{lote}/metas/{meta}/cancelamento', [EngordaController::class, 'cancelarMeta'])->name('lotes.metas.cancelamento');
    });
});
