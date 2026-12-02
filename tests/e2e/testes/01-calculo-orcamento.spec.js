// Teste 1 – Cálculo do orçamento (UC08, RN13, RN14)
// Monta um orçamento com itens do catálogo e quantidades, confere o total calculado na tela e o total
// gravado pelo servidor. Caso de erro: o sistema não deixa salvar um orçamento sem itens.
import { test, expect, entrar, lerMoeda, passo, resultado } from '../apoio.js';

// Preços do catálogo de exemplo (database/seeders/CatalogoExemploSeeder.php).
const PACOTE = { nome: 'Potabilidade básica', preco: 150, quantidade: 2 };
const PARAMETRO = { nome: 'Ferro total', preco: 40, quantidade: 3 };
const TAXA_COLETA = 80;
const DESCONTO = 10; // %, abaixo do máximo de 15% das configurações

// Total esperado, calculado aqui de forma independente do sistema.
const ITENS = PACOTE.preco * PACOTE.quantidade + PARAMETRO.preco * PARAMETRO.quantidade; // 300 + 120 = 420
const VALOR_DESCONTO = ((ITENS + TAXA_COLETA) * DESCONTO) / 100; // 50
const TOTAL = ITENS + TAXA_COLETA - VALOR_DESCONTO; // 450

async function iniciarOrcamento(page) {
    await page.getByRole('link', { name: 'Orçamentos', exact: true }).first().click();
    await page.getByRole('link', { name: 'Novo orçamento' }).click();
    await expect(page.getByRole('heading', { name: 'Novo orçamento' })).toBeVisible();
    await page.locator('#busca-cliente').pressSequentially('Primavera', { delay: 80 });
    await page.getByRole('button', { name: /Condomínio Residencial Primavera/ }).click();
    await page.getByLabel('Tipo de amostra').selectOption({ label: 'Água potável' });
}

test.describe('Cálculo do orçamento', () => {
    test('calcula o total com itens do catálogo, quantidades, taxa e desconto', async ({ page }) => {
        await passo(page, 'Entrar como Recepção', () => entrar(page, 'recepcao@laboratorio.local'));

        await passo(page, 'Novo orçamento para o cliente Condomínio Residencial Primavera (água potável)', () => iniciarOrcamento(page));

        await passo(page, `Adicionar o pacote "${PACOTE.nome}" (R$ ${PACOTE.preco}) com ${PACOTE.quantidade} amostras`, async () => {
            await page.getByRole('button', { name: 'Adicionar pacote' }).click();
            await page.getByLabel('Pacote', { exact: true }).selectOption({ label: PACOTE.nome });
            await page.getByLabel('Quantidade de amostras').nth(0).fill(String(PACOTE.quantidade));
        });

        await passo(page, `Adicionar o parâmetro avulso "${PARAMETRO.nome}" (R$ ${PARAMETRO.preco}) com ${PARAMETRO.quantidade} amostras`, async () => {
            await page.getByRole('button', { name: 'Adicionar parâmetro' }).click();
            await page.getByLabel('Parâmetro avulso').selectOption({ label: PARAMETRO.nome });
            await page.getByLabel('Quantidade de amostras').nth(1).fill(String(PARAMETRO.quantidade));
        });

        await passo(page, `Informar taxa de coleta de R$ ${TAXA_COLETA} e desconto de ${DESCONTO}%`, async () => {
            await page.locator('#taxa_coleta').fill(`${TAXA_COLETA},00`);
            await page.locator('#desconto_percentual').fill(String(DESCONTO));
        });

        await passo(page, `Conferir o resumo na tela: itens R$ ${ITENS}, desconto R$ ${VALOR_DESCONTO}, total R$ ${TOTAL}`, async () => {
            await expect.poll(async () => lerMoeda(await page.locator('[data-resumo="itens"]').textContent())).toBe(ITENS);
            expect(lerMoeda(await page.locator('[data-resumo="taxa"]').textContent())).toBe(TAXA_COLETA);
            expect(lerMoeda(await page.locator('[data-resumo="desconto"]').textContent())).toBe(VALOR_DESCONTO);
            expect(lerMoeda(await page.locator('[data-resumo="total"]').textContent())).toBe(TOTAL);
            await page.locator('[data-resumo="total"]').scrollIntoViewIfNeeded();
        });

        await passo(page, 'Salvar o rascunho', async () => {
            await page.getByRole('button', { name: 'Salvar rascunho' }).click();
            await expect(page).toHaveURL(/\/orcamentos\/\d+$/);
        });

        await passo(page, `Conferir o total gravado pelo sistema (recalculado no servidor): R$ ${TOTAL}`, async () => {
            const total = page.locator('dt', { hasText: /^Total$/ }).locator('xpath=following-sibling::dd[1]');
            await total.scrollIntoViewIfNeeded();
            expect(lerMoeda(await total.textContent())).toBe(TOTAL);
            // Cada item gravado com o subtotal (preço × quantidade).
            const itens = page.locator('table', { hasText: 'Preço unitário' }).locator('tbody tr');
            await expect(itens.filter({ hasText: PACOTE.nome })).toContainText('300,00');
            await expect(itens.filter({ hasText: PARAMETRO.nome })).toContainText('120,00');
        });

        await resultado(page, 'Resultado: total calculado corretamente ✔');
    });

    test('não permite salvar orçamento sem itens', async ({ page }) => {
        await passo(page, 'Entrar como Recepção', () => entrar(page, 'recepcao@laboratorio.local'));

        let antes = 0;
        await passo(page, 'Contar os orçamentos já cadastrados', async () => {
            await page.getByRole('link', { name: 'Orçamentos', exact: true }).first().click();
            antes = await page.locator('table tbody tr').count();
        });

        await passo(page, 'Novo orçamento com cliente e tipo de amostra, mas sem nenhum item', () => iniciarOrcamento(page));

        await passo(page, 'Tentar salvar o rascunho sem itens', async () => {
            await expect(page.getByText('Nenhum item. Adicione pacotes ou parâmetros avulsos.')).toBeVisible();
            await page.getByRole('button', { name: 'Salvar rascunho' }).click();
        });

        await passo(page, 'O sistema recusa: "Adicione ao menos um pacote ou parâmetro."', async () => {
            await expect(page).toHaveURL(/\/orcamentos\/create$/);
            await expect(page.getByText('Adicione ao menos um pacote ou parâmetro.')).toBeVisible();
            await expect(page.getByText('Confira os campos destacados.')).toBeVisible();
        });

        await passo(page, 'Conferir que nenhum orçamento novo foi gravado', async () => {
            await page.goto('/orcamentos');
            await expect(page.locator('table tbody tr')).toHaveCount(antes);
        });

        await resultado(page, 'Resultado: orçamento sem itens não foi salvo ✔');
    });
});
