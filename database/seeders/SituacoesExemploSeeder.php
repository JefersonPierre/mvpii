<?php

namespace Database\Seeders;

use App\Models\Amostra;
use App\Models\Cliente;
use App\Models\Coleta;
use App\Models\Laudo;
use App\Models\Orcamento;
use App\Models\Pacote;
use App\Models\Parametro;
use App\Models\PontoColeta;
use App\Models\Sincronizacao;
use App\Models\Usuario;
use App\Services\AgendamentoColetas;
use App\Services\CadastroOrcamentos;
use App\Services\EmissaoLaudos;
use App\Services\RecebimentoAmostras;
use App\Services\RegistroColetas;
use App\Services\ResultadosAmostras;
use App\Services\SincronizacaoColetas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Exemplos para a demonstração do Entregável 3: pelo menos um caso de cada situação de MOD10 (celular, sincronização,
 * conflitos, medições de campo), MOD11 (roteiro do dia), MOD12 (resultados, conformidade, revisão e liberação), MOD13
 * (laudo, envio, retificação, verificação) e MOD06 (consulta de laudos e não conformidades).
 *
 * Tudo passa pelos mesmos serviços das telas, com o relógio voltado para a data de cada passo, para que datas, histórico
 * e numeração fiquem coerentes. Os códigos de verificação dos laudos são fixos (CODIGOS), para a demonstração.
 * Roda depois do ColetasExemploSeeder e antes do ResultadosExemploSeeder. Se a escola de exemplo já existe, não faz nada.
 */
class SituacoesExemploSeeder extends Seeder
{
    /** Códigos de verificação dos laudos de exemplo (página pública /verificar). */
    public const CODIGOS = [
        'substituido' => 'ESCL-SBST-RV', // bebedouro, revisão 1, Substituído pela retificação
        'retificado' => 'ESCL-VGNT-R2', // bebedouro, revisão 2, Vigente e Conforme
        'nao_conforme' => 'ESCL-NCNF-K2', // cozinha, Vigente e Não conforme, enviado por e-mail
        'efluente' => 'MTLR-NCNF-E3', // efluente, Vigente e Não conforme, ainda não enviado
    ];

    private Usuario $admin;

    private Usuario $recepcao;

    private Usuario $coletor;

    private Usuario $analista;

    /** @var Collection<string, int> nome do parâmetro => id */
    private Collection $parametros;

    public function __construct(
        private readonly CadastroOrcamentos $orcamentos,
        private readonly AgendamentoColetas $agendamento,
        private readonly RegistroColetas $registro,
        private readonly SincronizacaoColetas $sincronizacao,
        private readonly RecebimentoAmostras $recebimento,
        private readonly ResultadosAmostras $resultados,
        private readonly EmissaoLaudos $laudos,
    ) {}

    public function run(): void
    {
        $agua = Pacote::where('nome', 'Potabilidade básica')->first();
        $efluente = Pacote::where('nome', 'Efluente – lançamento básico')->first();
        $usuarios = Usuario::whereIn('email', ['recepcao@laboratorio.local', 'coletor@laboratorio.local', 'analista@laboratorio.local'])
            ->get()->keyBy('email');
        if (! $agua || ! $efluente || $usuarios->count() < 3 || Cliente::where('documento', '46395182000148')->exists()) {
            return;
        }
        $this->admin = Usuario::query()->orderBy('id')->firstOrFail();
        $this->recepcao = $usuarios['recepcao@laboratorio.local'];
        $this->coletor = $usuarios['coletor@laboratorio.local'];
        $this->analista = $usuarios['analista@laboratorio.local'];
        $this->parametros = Parametro::pluck('id', 'nome');

        ResultadosExemploSeeder::configurarLaboratorio();
        Model::reguard();
        $hoje = today();
        try {
            $this->criarExemplos($hoje, $agua, $efluente);
        } finally {
            Carbon::setTestNow();
            Auth::logout();
        }
    }

    private function criarExemplos(Carbon $hoje, Pacote $agua, Pacote $efluente): void
    {
        $dia = fn (int $dias, string $hora) => $hoje->copy()->subDays($dias)->setTimeFromTimeString($hora);

        // ---- Clientes, pontos (com coordenadas para o mapa – MOD11) e orçamentos aprovados ----
        $this->em($dia(26, '09:00'), $this->recepcao);
        $escola = $this->cliente('EMEF Professora Maria Lúcia', 'Escola Maria Lúcia', '46395182000148', 'Rua Coronel Quirino', '1200', 'Cambuí',
            ['Joana Ribeiro', 'Diretora', '1932541200', 'diretoria@emefmarialucia.edu.br']);
        $bebedouro = $this->ponto($escola, $agua, 'Bebedouro do pátio', 'Rua Coronel Quirino', '1200', 'Cambuí', -22.89452, -47.05301, 'Bebedouro de inox ao lado da quadra');
        $cozinha = $this->ponto($escola, $agua, 'Cozinha – torneira da pia', 'Rua Coronel Quirino', '1200', 'Cambuí', -22.89470, -47.05330, 'Entrar pelo portão de serviço');
        $caixa = $this->ponto($escola, $agua, 'Caixa d’água – saída', 'Rua Coronel Quirino', '1200', 'Cambuí', -22.89440, -47.05345, 'Chave com o zelador');

        $metalurgica = $this->cliente('Metalúrgica Vale Verde Ltda.', 'Vale Verde', '58264017000136', 'Rua Hermínio Pozzuto', '450', 'Jardim Santa Mônica',
            ['Rodrigo Alves', 'Responsável ambiental', '1937891000', 'meioambiente@valeverde.ind.br']);
        $saidaEte = $this->ponto($metalurgica, $efluente, 'Saída da ETE – calha Parshall', 'Rua Hermínio Pozzuto', '450', 'Jardim Santa Mônica', -22.94210, -47.12880, 'Usar EPI: botina e óculos');
        $entradaEte = $this->ponto($metalurgica, $efluente, 'Entrada da ETE – efluente bruto', 'Rua Hermínio Pozzuto', '450', 'Jardim Santa Mônica', -22.94180, -47.12920, null);

        $clinica = $this->cliente('Clínica Bem Viver Ltda.', 'Clínica Bem Viver', '71930548000189', 'Avenida Heitor Penteado', '880', 'Taquaral',
            ['Patrícia Gomes', 'Gerente administrativa', '1932567788', 'administrativo@clinicabemviver.com.br']);
        $recepcaoClinica = $this->ponto($clinica, $agua, 'Torneira da recepção', 'Avenida Heitor Penteado', '880', 'Taquaral', -22.87900, -47.05700, 'Torneira do filtro, ao lado do balcão');

        $orcEscola = $this->orcamentoAprovado($escola, $agua, 12, 'Monitoramento mensal da potabilidade nos pontos da escola.');
        $orcMetalurgica = $this->orcamentoAprovado($metalurgica, $efluente, 6, 'Monitoramento do lançamento de efluentes (CONAMA 430/2011).');
        $orcClinica = $this->orcamentoAprovado($clinica, $agua, 4, 'Análise trimestral da água da recepção.');
        $this->em($dia(22, '10:00'), $this->recepcao);
        foreach ([$orcEscola, $orcMetalurgica, $orcClinica] as $orcamento) {
            $this->orcamentos->mudarSituacao($orcamento, Orcamento::APROVADO, ['data_resposta' => today()]);
        }

        // ---- MOD10 + MOD12 + MOD13: escola, coleta pelo celular sem internet, dois laudos Não conformes; um é retificado ----
        $this->em($dia(14, '15:00'), $this->recepcao);
        $c1 = $this->agendar($orcEscola, [$bebedouro, $cozinha], $hoje->copy()->subDays(12), 'MANHA', '08:00', 'Coletar antes do intervalo das crianças.');
        [$aBebedouro, $aCozinha] = $c1->amostras->sortBy('ponto_coleta_id')->values()->all();

        $this->em($dia(12, '10:40'), $this->coletor);
        $this->sincronizar($c1, 'CELULAR_SEM_CONEXAO', $dia(12, '08:20'), -22.89455, -47.05310, 'Ensolarado', [
            $aBebedouro->id => ['temperatura' => '5.0', 'medicoes' => ['pH' => '7.1', 'Cloro residual livre' => '0.9'], 'foto' => true],
            // RN52: cloro abaixo de 0,2 mg/L – a medição de campo aparece fora do limite.
            $aCozinha->id => ['temperatura' => '5.5', 'medicoes' => ['pH' => '7.4', 'Cloro residual livre' => '0.1'],
                'observacoes' => 'Torneira com pouco uso; deixada escorrer por 3 minutos.'],
        ]);

        $this->em($dia(12, '11:30'), $this->analista);
        $this->receber([$aBebedouro, $aCozinha], $dia(12, '11:30'), '5.0');

        $this->em($dia(11, '16:00'), $this->analista);
        $analise = $dia(11, '00:00')->toDateString();
        // Erro de digitação proposital: 8,0 uT no lugar de 0,8 uT – corrigido pela retificação abaixo.
        $this->lancar($aBebedouro, ['Turbidez' => '8.0', 'Cor aparente' => '5', 'Coliformes totais' => 'AUSENTE', 'Escherichia coli' => 'AUSENTE'], $analise, true);
        $this->lancar($aCozinha, ['Turbidez' => '6.2', 'Cor aparente' => '12', 'Coliformes totais' => 'PRESENTE', 'Escherichia coli' => 'AUSENTE'], $analise, true,
            ['Coliformes totais' => 'Recomenda-se limpeza e desinfecção da tubulação e nova coleta.']);

        $this->em($dia(10, '09:00'), $this->admin);
        $this->resultados->liberar($aBebedouro);
        $this->resultados->liberar($aCozinha);
        $emitidos = $this->laudos->usarCodigos([self::CODIGOS['substituido'], self::CODIGOS['nao_conforme']])->emitir(collect([$aBebedouro, $aCozinha]));
        $this->laudos->enviar(Laudo::whereKey($emitidos->pluck('id'))->get());

        // UC27: a escola questiona o resultado; o laudo é retificado com os resultados reabertos.
        $this->em($dia(5, '10:00'), $this->admin);
        $this->laudos->retificar($emitidos->first(), 'Erro de digitação na turbidez do bebedouro: o valor medido foi 0,8 uT, e não 8,0 uT.', reabrirResultados: true);
        $this->em($dia(5, '14:00'), $this->analista);
        $this->lancar($aBebedouro, ['Turbidez' => '0.8'], $analise, true, ['Turbidez' => 'Valor corrigido conforme registro do equipamento (retificação).']);
        $this->em($dia(4, '09:00'), $this->admin);
        $this->resultados->liberar($aBebedouro);
        $retificado = $this->laudos->usarCodigos([self::CODIGOS['retificado']])->emitir(collect([$aBebedouro]));
        $this->laudos->enviar(Laudo::whereKey($retificado->pluck('id'))->get());

        // ---- MOD10: registro pelo computador e cópia do celular que chega depois – conflito já resolvido (descartado) ----
        $this->em($dia(11, '16:00'), $this->recepcao);
        $c2 = $this->agendar($orcMetalurgica, [$saidaEte], $hoje->copy()->subDays(9), 'MANHA', '09:00', 'Apresentar-se na portaria 2. Uso de EPI obrigatório.');
        $aEfluente = $c2->amostras->first();
        $this->em($dia(9, '10:30'), $this->coletor);
        $medicoesEfluente = ['pH' => '7.8', 'Temperatura' => '32'];
        $this->registro->registrar($c2, [
            'data_hora_coleta' => $dia(9, '09:20')->format('Y-m-d H:i'), 'condicoes_tempo' => 'Nublado',
            'amostras' => [$aEfluente->id => ['situacao' => Amostra::COLETADA, 'temperatura' => '4.5', 'medicoes' => $this->idsMedicoes($medicoesEfluente)]],
        ]);
        $this->em($dia(9, '12:10'), $this->coletor);
        $duplicado = $this->sincronizar($c2, 'CELULAR_SEM_CONEXAO', $dia(9, '09:20'), -22.94212, -47.12884, 'Nublado', [
            $aEfluente->id => ['temperatura' => '4.5', 'medicoes' => $medicoesEfluente],
        ]);
        $this->em($dia(9, '14:00'), $this->recepcao);
        $this->sincronizacao->descartar(Sincronizacao::where('uuid', $duplicado)->firstOrFail(),
            'Registro duplicado: a coleta já tinha sido lançada pelo computador do laboratório.');

        // ---- MOD12 + MOD13 + MOD06: efluente com DBO acima do limite, laudo Não conforme ainda não enviado ----
        $this->em($dia(9, '15:00'), $this->analista);
        $this->receber([$aEfluente], $dia(9, '15:00'), '4.0');
        $this->em($dia(4, '11:00'), $this->analista);
        $this->lancar($aEfluente, ['Materiais sedimentáveis' => '0.6', 'DBO (5 dias, 20 °C)' => '180', 'Óleos minerais' => '12',
            'Óleos vegetais e gorduras animais' => '35'], $dia(4, '00:00')->toDateString(), true,
            ['DBO (5 dias, 20 °C)' => 'Acima do limite de lançamento: verificar a eficiência da ETE.']);
        $this->em($dia(3, '10:00'), $this->admin);
        $this->resultados->liberar($aEfluente);
        $this->laudos->usarCodigos([self::CODIGOS['efluente']])->emitir(collect([$aEfluente]));

        // ---- MOD10: coleta enviada pelo celular longe do ponto (conferir localização); MOD12: aguardando revisão ----
        $this->em($dia(5, '09:00'), $this->recepcao);
        $c3 = $this->agendar($orcClinica, [$recepcaoClinica], $hoje->copy()->subDays(3), 'MANHA', '08:30', null);
        $aClinica = $c3->amostras->first();
        $this->em($dia(3, '09:05'), $this->coletor);
        // Localização ~350 m do ponto: a coleta fica marcada para conferir a localização (RN44).
        $this->sincronizar($c3, 'CELULAR', $dia(3, '09:00'), -22.88210, -47.05650, 'Chuvoso', [
            $aClinica->id => ['temperatura' => '6.0', 'medicoes' => ['pH' => '7.0', 'Cloro residual livre' => '0.6']],
        ]);
        $this->em($dia(3, '11:00'), $this->analista);
        $this->receber([$aClinica], $dia(3, '11:00'), '6.5');
        $this->em($dia(2, '15:00'), $this->analista);
        $this->lancar($aClinica, ['Turbidez' => '0.5', 'Cor aparente' => '3', 'Coliformes totais' => 'AUSENTE', 'Escherichia coli' => 'AUSENTE'],
            $dia(2, '00:00')->toDateString(), true);

        // ---- MOD12: resultados devolvidos na revisão (voltam para Em análise, com o motivo) ----
        $this->em($dia(4, '16:00'), $this->recepcao);
        $c4 = $this->agendar($orcEscola, [$caixa], $hoje->copy()->subDays(2), 'MANHA', '07:30', null);
        $aCaixa = $c4->amostras->first();
        $this->em($dia(2, '08:10'), $this->coletor);
        $this->registro->registrar($c4, [
            'data_hora_coleta' => $dia(2, '07:45')->format('Y-m-d H:i'), 'condicoes_tempo' => 'Ensolarado',
            'amostras' => [$aCaixa->id => ['situacao' => Amostra::COLETADA, 'temperatura' => '5.0',
                'medicoes' => $this->idsMedicoes(['pH' => '7.3', 'Cloro residual livre' => '1.2'])]],
        ]);
        $this->em($dia(2, '10:00'), $this->analista);
        $this->receber([$aCaixa], $dia(2, '10:00'), '5.5');
        $this->em($dia(1, '14:00'), $this->analista);
        $this->lancar($aCaixa, ['Turbidez' => '1.1', 'Cor aparente' => '4', 'Coliformes totais' => 'PRESENTE', 'Escherichia coli' => 'PRESENTE'],
            $dia(1, '00:00')->toDateString(), true);
        $this->em($dia(1, '17:00'), $this->admin);
        $this->resultados->devolver($aCaixa, 'E. coli presente com cloro residual de 1,2 mg/L: repetir a análise microbiológica em contraprova antes de liberar.');

        // ---- MOD12: amostra recebida, aguardando o lançamento dos resultados ----
        $this->em($dia(3, '10:00'), $this->recepcao);
        $c5 = $this->agendar($orcMetalurgica, [$entradaEte], $hoje->copy()->subDay(), 'MANHA', '09:00', 'Apresentar-se na portaria 2. Uso de EPI obrigatório.');
        $aEntrada = $c5->amostras->first();
        $this->em($dia(1, '09:40'), $this->coletor);
        $this->registro->registrar($c5, [
            'data_hora_coleta' => $dia(1, '09:25')->format('Y-m-d H:i'), 'condicoes_tempo' => 'Ensolarado',
            'amostras' => [$aEntrada->id => ['situacao' => Amostra::COLETADA, 'temperatura' => '4.0',
                'medicoes' => $this->idsMedicoes(['pH' => '6.4', 'Temperatura' => '29'])]],
        ]);
        $this->em($dia(1, '13:00'), $this->analista);
        $this->receber([$aEntrada], $dia(1, '13:00'), '4.5');

        // ---- MOD10: conflito pendente – a Recepção cancelou a coleta enquanto o coletor estava sem internet ----
        $this->em($dia(4, '10:00'), $this->recepcao);
        $c6 = $this->agendar($orcClinica, [$recepcaoClinica], $hoje->copy()->subDay(), 'MANHA', '10:30', null);
        $this->em($dia(1, '07:30'), $this->recepcao);
        $this->agendamento->cancelar($c6, 'A clínica pediu para remarcar: limpeza da caixa d’água no mesmo dia.');
        $this->em($dia(1, '11:45'), $this->coletor);
        $this->sincronizar($c6, 'CELULAR_SEM_CONEXAO', $dia(1, '10:40'), -22.87905, -47.05702, 'Ensolarado', [
            $c6->amostras->first()->id => ['temperatura' => '6.0', 'medicoes' => ['pH' => '7.2', 'Cloro residual livre' => '0.8']],
        ]);

        // ---- MOD11 + MOD10: roteiro de hoje e de amanhã do coletor (também no celular, em /campo) ----
        $this->em($dia(2, '16:00'), $this->recepcao);
        $instrucoes = 'Apresentar-se na portaria 2. Uso de EPI obrigatório.';
        $this->agendar($orcClinica, [$recepcaoClinica], $hoje->copy(), 'MANHA', '10:00', 'Coleta de rotina; falar com a Patrícia na recepção.');
        $this->agendar($orcEscola, [$bebedouro], $hoje->copy(), 'MANHA', '11:00', 'Nova coleta de rotina do bebedouro.');
        $this->agendar($orcMetalurgica, [$saidaEte], $hoje->copy(), 'TARDE', '14:00', $instrucoes);
        $this->agendar($orcEscola, [$cozinha], $hoje->copy()->addDay(), 'MANHA', '08:00', 'Recoleta após a limpeza da tubulação (laudo Não conforme).');
    }

    /** Volta o relógio para o momento do passo e entra como o usuário que o executa. */
    private function em(Carbon $quando, Usuario $usuario): void
    {
        Carbon::setTestNow($quando);
        Auth::setUser($usuario);
    }

    /** @param  array{0: string, 1: string, 2: string, 3: string}  $contato  nome, cargo, telefone, e-mail */
    private function cliente(string $nome, string $fantasia, string $cnpj, string $logradouro, string $numero, string $bairro, array $contato): Cliente
    {
        $cliente = Cliente::create(['tipo_pessoa' => 'J', 'nome' => $nome, 'nome_fantasia' => $fantasia, 'documento' => $cnpj,
            'logradouro' => $logradouro, 'numero' => $numero, 'bairro' => $bairro, 'cidade' => 'Campinas', 'uf' => 'SP']);
        $cliente->contatos()->create(['nome' => $contato[0], 'cargo' => $contato[1], 'telefone' => $contato[2], 'email' => $contato[3], 'principal' => true]);

        return $cliente;
    }

    private function ponto(Cliente $cliente, Pacote $pacote, string $identificacao, string $logradouro, string $numero, string $bairro,
        float $lat, float $lng, ?string $referencia): PontoColeta
    {
        return $cliente->pontosColeta()->create(['identificacao' => $identificacao, 'tipo_amostra_id' => $pacote->tipo_amostra_id,
            'logradouro' => $logradouro, 'numero' => $numero, 'bairro' => $bairro, 'cidade' => 'Campinas', 'uf' => 'SP',
            'referencia' => $referencia, 'latitude' => $lat, 'longitude' => $lng]);
    }

    private function orcamentoAprovado(Cliente $cliente, Pacote $pacote, int $quantidade, string $observacoes): Orcamento
    {
        $orcamento = $this->orcamentos->salvarRascunho(new Orcamento, [
            'cliente_id' => $cliente->id, 'contato_id' => $cliente->contatoPrincipal->id, 'tipo_amostra_id' => $pacote->tipo_amostra_id,
            'itens' => [['referencia' => 'PACOTE:'.$pacote->id, 'quantidade' => $quantidade]],
            'taxa_coleta' => 80, 'desconto_percentual' => 5, 'validade_dias' => 30,
            'condicoes_pagamento' => 'Boleto em 30 dias', 'observacoes' => $observacoes,
        ]);
        $this->orcamentos->mudarSituacao($orcamento, Orcamento::ENVIADO, ['data_envio' => now(), 'valido_ate' => today()->addDays(30)]);

        return $orcamento;
    }

    /** @param  list<PontoColeta>  $pontos */
    private function agendar(Orcamento $orcamento, array $pontos, Carbon $data, string $periodo, ?string $horario, ?string $instrucoes): Coleta
    {
        $itens = $orcamento->itens()->pluck('id')->all();

        return $this->agendamento->agendar($orcamento, [
            'coletor_id' => $this->coletor->id, 'data' => $data->toDateString(), 'periodo' => $periodo, 'horario' => $horario,
            'instrucoes' => $instrucoes, 'amostras' => array_map(fn (PontoColeta $p) => ['ponto_coleta_id' => $p->id, 'itens' => $itens], $pontos),
        ])->load('amostras');
    }

    /**
     * Registro enviado pelo aplicativo do coletor (UC22), como o celular manda para a API. Devolve o identificador.
     *
     * @param  array<int, array{temperatura: string, medicoes: array<string, string>, observacoes?: string, foto?: bool}>  $amostras
     */
    private function sincronizar(Coleta $coleta, string $origem, Carbon $coletadaEm, float $lat, float $lng, string $tempo, array $amostras): string
    {
        $uuid = (string) Str::uuid();
        $this->sincronizacao->sincronizar($this->coletor, null, [
            'uuid' => $uuid, 'coleta_id' => $coleta->id, 'agendada_para' => $coleta->data->toDateString(), 'acao' => Coleta::REALIZADA,
            'origem' => $origem, 'data_hora_coleta' => $coletadaEm->toIso8601String(), 'condicoes_tempo' => $tempo,
            'latitude' => $lat, 'longitude' => $lng,
            'amostras' => collect($amostras)->map(fn (array $a, int $id) => [
                'id' => $id, 'situacao' => Amostra::COLETADA, 'temperatura' => $a['temperatura'],
                'observacoes' => $a['observacoes'] ?? null, 'medicoes' => $this->idsMedicoes($a['medicoes']),
                'fotos' => ! empty($a['foto']) && function_exists('imagecreatetruecolor') ? [$this->foto()] : [],
            ])->values()->all(),
        ]);

        return $uuid;
    }

    /**
     * @param  array<string, string>  $medicoes  nome do parâmetro => valor
     * @return array<int, string>
     */
    private function idsMedicoes(array $medicoes): array
    {
        return collect($medicoes)->mapWithKeys(fn ($valor, $nome) => [$this->parametros[$nome] => $valor])->all();
    }

    /** @param  list<Amostra>  $amostras */
    private function receber(array $amostras, Carbon $quando, string $temperatura): void
    {
        $this->recebimento->registrar(collect($amostras), [
            'recebida_em' => $quando->format('Y-m-d H:i'), 'temperatura_recebimento' => $temperatura, 'decisao' => 'ACEITAR',
            'frasco_integro' => true, 'identificacao_legivel' => true, 'volume_suficiente' => true, 'preservacao_adequada' => true,
        ]);
    }

    /**
     * @param  array<string, string>  $valores  nome do parâmetro => valor, ou PRESENTE/AUSENTE
     * @param  array<string, string>  $observacoes
     */
    private function lancar(Amostra $amostra, array $valores, string $dataAnalise, bool $enviarParaRevisao, array $observacoes = []): void
    {
        $linhas = [];
        foreach ($valores as $nome => $valor) {
            $presenca = in_array($valor, ['PRESENTE', 'AUSENTE'], true);
            $linhas[$this->parametros[$nome]] = [
                $presenca ? 'presenca' : 'valor' => $valor, 'data_analise' => $dataAnalise, 'observacoes' => $observacoes[$nome] ?? null,
            ];
        }
        $this->resultados->salvar($amostra, ['resultados' => $linhas], $enviarParaRevisao);
    }

    /** Foto de exemplo do ponto, enviada junto com o registro do celular (RN45). */
    private function foto(): string
    {
        $imagem = imagecreatetruecolor(320, 240);
        imagefill($imagem, 0, 0, imagecolorallocate($imagem, 214, 234, 248));
        imagefilledrectangle($imagem, 120, 70, 200, 200, imagecolorallocate($imagem, 160, 170, 180));
        imagefilledellipse($imagem, 160, 60, 70, 30, imagecolorallocate($imagem, 120, 130, 140));
        imagestring($imagem, 4, 70, 210, 'Foto de exemplo - bebedouro', imagecolorallocate($imagem, 30, 60, 90));
        ob_start();
        imagejpeg($imagem, null, 80);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }
}
