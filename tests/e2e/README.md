# Testes automatizados de ponta a ponta (E2E) com vídeo

Testes que abrem o sistema no navegador (Chromium, pelo [Playwright](https://playwright.dev)) e fazem o que um usuário
faria: clicam, preenchem e conferem o que aparece na tela. Cada teste é **gravado em vídeo**, com uma legenda na parte
de baixo da tela que diz o passo em andamento.

## Os testes

| Arquivo | O que testa | Regras |
| --- | --- | --- |
| `testes/01-calculo-orcamento.spec.js` | **Cálculo do orçamento.** A Recepção monta um orçamento com o pacote *Potabilidade básica* (R$ 150 × 2 amostras) e o parâmetro avulso *Ferro total* (R$ 40 × 3), taxa de coleta de R$ 80 e desconto de 10%. O teste confere o resumo na tela e, depois de salvar, o total gravado pelo servidor: itens R$ 420, desconto R$ 50, **total R$ 450** (calculado no próprio teste, de forma independente do sistema). | UC08, RN13, RN14 |
| `testes/01-calculo-orcamento.spec.js` | **Caso de erro: orçamento sem itens.** Tenta salvar um orçamento só com cliente e tipo de amostra. O sistema recusa com "Adicione ao menos um pacote ou parâmetro." e nenhum orçamento novo aparece na lista. | UC08 (`OrcamentoRequest`: `itens` obrigatório) |
| `testes/02-verificacao-laudo.spec.js` | **Verificação pública do laudo.** O Analista abre um laudo emitido e anota o código de verificação (o mesmo impresso ao lado do QR Code). Depois de sair do sistema, a página pública `/verificar-laudo` confirma "Laudo autêntico e vigente" com o mesmo número. O mesmo código com o último caractere trocado, e um código inexistente, são recusados com "Laudo não encontrado". | UC28, RF55, RN57 |

## Relatório e vídeos

O relatório da última execução está versionado em [`relatorio/`](relatorio): uma página com os 3 testes, a lista de
passos de cada um (com o tempo de cada passo), a imagem da tela final e o vídeo embutido. É a forma mais prática de
apresentar. Para abrir, nesta pasta:

```bash
npm install
npx playwright show-report relatorio   # abre no navegador
```

(Também dá para abrir `relatorio/index.html` direto no navegador.)

Os vídeos também ficam soltos em [`videos/`](videos) (MP4, 1280×720):

Os vídeos da última execução ficam em [`videos/`](videos) (MP4, 1280×720):

- `01-calculo-orcamento--calcula-o-total-...mp4`
- `01-calculo-orcamento--nao-permite-salvar-orcamento-sem-itens.mp4`
- `02-verificacao-laudo--codigo-do-laudo-emitido-...mp4`

A cada execução o relatório e os vídeos são gravados de novo. Sem o `ffmpeg` instalado, ficam em `.webm` (abre no Chrome, Edge,
Firefox e VLC). No GitHub, o job **Testes E2E (vídeo)** do CI roda os mesmos testes a cada push e deixa os vídeos para
download em *Artifacts*, na página da execução (aba Actions).

## Como rodar

Pré-requisitos: o sistema funcionando conforme o [README principal](../../README.md) e **Node 22**.

```bash
# 1. Na raiz do projeto: banco com os dados de exemplo (usuários de cada perfil, catálogo, laudo emitido)
php artisan migrate:fresh --seed
npm run build
php artisan serve            # deixe rodando em http://127.0.0.1:8000

# 2. Em outro terminal, nesta pasta
cd tests/e2e
npm install
npx playwright install chromium   # só na primeira vez
npx playwright test
```

O resultado aparece no terminal; os vídeos vão para `videos/` e o relatório para `relatorio/`.

Opções:

- `BASE_URL=https://outro-endereco npx playwright test` – roda contra outro endereço (por exemplo, a publicação no Render);
- `SLOWMO=0 PAUSA=0 npx playwright test` – roda na velocidade normal (o padrão é mais lento, para o vídeo ser acompanhado);
- `npx playwright test --headed` – mostra o navegador na tela enquanto o teste roda.

Os testes usam os usuários de exemplo `recepcao@laboratorio.local` e `analista@laboratorio.local` com a senha do
`.env` (`Admin12345`; para outra, `SENHA_EXEMPLO=...`). O teste do orçamento grava um rascunho novo a cada execução;
para recomeçar o banco, `php artisan migrate:fresh --seed`.

## Estrutura

```
tests/e2e/
  playwright.config.js   Configuração: endereço, vídeo, resolução, velocidade
  apoio.js               Login, legenda do vídeo e gravação do vídeo em videos/
  testes/                Os testes
  relatorio/             Relatório HTML da última execução, com passos e vídeos (versionado)
  videos/                Vídeos da última execução (versionados)
```
