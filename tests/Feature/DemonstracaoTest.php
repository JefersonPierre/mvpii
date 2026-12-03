<?php

namespace Tests\Feature;

use App\Models\Amostra;
use App\Models\Coleta;
use App\Models\Laudo;
use App\Models\Orcamento;
use App\Models\Pacote;
use App\Models\Sincronizacao;
use App\Models\Usuario;
use App\Support\Perfis;
use Database\Seeders\SituacoesExemploSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Publicação de demonstração (LAB_DEMONSTRACAO): e-mails simulados, com o link na tela, e dados de exemplo.
class DemonstracaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_link_na_tela_so_na_demonstracao(): void
    {
        config(['mail.default' => 'log']);
        $usuario = Usuario::factory()->create();

        $this->post('/recuperar-senha', ['email' => $usuario->email])->assertSessionMissing('link_local');

        config(['laboratorio.demonstracao' => true]);

        $this->post('/recuperar-senha', ['email' => $usuario->email])->assertSessionHas('link_local');
    }

    public function test_preparar_carrega_dados_iniciais_uma_unica_vez(): void
    {
        config(['laboratorio.demonstracao' => true]);

        $this->artisan('sistema:preparar')->assertSuccessful();
        $this->assertDatabaseCount('usuarios', 4); // um por perfil
        $this->assertDatabaseHas('pacotes', ['ativo' => true]);
        $this->assertDatabaseCount('clientes', 4);
        $this->assertDatabaseHas('orcamentos', ['situacao' => Orcamento::RASCUNHO, 'valor_total' => 380]);
        $this->assertDatabaseHas('orcamentos', ['situacao' => Orcamento::APROVADO]);
        $this->assertDatabaseHas('coletas', ['situacao' => Coleta::REALIZADA]);
        $this->assertDatabaseHas('amostras', ['situacao' => Amostra::COLETADA]);
        // Um exemplo de cada situação do E3 (SituacoesExemploSeeder).
        $this->assertDatabaseHas('sincronizacoes', ['situacao' => Sincronizacao::CONFLITO]);
        $this->assertDatabaseHas('sincronizacoes', ['situacao' => Sincronizacao::DESCARTADA]);
        $this->assertDatabaseHas('coletas', ['conferir_localizacao' => true]);
        $this->assertDatabaseHas('fotos_amostra', []);
        foreach ([Amostra::RECEBIDA, Amostra::EM_ANALISE, Amostra::EM_REVISAO, Amostra::LAUDO_EMITIDO] as $situacao) {
            $this->assertDatabaseHas('amostras', ['situacao' => $situacao]);
        }
        foreach (SituacoesExemploSeeder::CODIGOS as $codigo) {
            $this->get('/verificar-laudo/'.$codigo)->assertOk()->assertDontSee('não encontrado');
        }
        $this->assertSame(Laudo::SUBSTITUIDO, Laudo::where('codigo_verificacao', 'ESCLSBSTRV')->value('situacao'));
        $this->assertSame(Laudo::VIGENTE, Laudo::where('codigo_verificacao', 'ESCLVGNTR2')->value('situacao'));
        $this->assertTrue(Laudo::where('conclusao', Amostra::NAO_CONFORME)->where('situacao', Laudo::VIGENTE)->exists());
        $this->assertTrue(Coleta::whereDate('data', today())->where('situacao', Coleta::AGENDADA)->count() >= 2);
        foreach (Perfis::NOMES as $perfil => $nome) {
            $this->assertTrue(Usuario::ativosComPerfil($perfil)->exists(), "Sem usuário de exemplo com o perfil {$nome}.");
        }

        // O que for inativado depois não volta a ser ativado no próximo início do servidor.
        Pacote::query()->update(['ativo' => false]);
        $this->artisan('sistema:preparar')->assertSuccessful();
        $this->assertDatabaseMissing('pacotes', ['ativo' => true]);
        $this->assertDatabaseCount('orcamentos', 5);
    }
}
