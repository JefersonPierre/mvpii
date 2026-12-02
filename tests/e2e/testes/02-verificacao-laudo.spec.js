// Teste 2 – Verificação pública do laudo (UC28, RF55, RN57)
// O laudo emitido traz um código de verificação (impresso ao lado do QR Code). Na página pública, sem login,
// o código verdadeiro confirma que o laudo é autêntico; um código alterado ou inexistente é recusado.
import { test, expect, entrar, passo, resultado } from '../apoio.js';

// Mesmo alfabeto do código gerado pelo sistema (app/Services/EmissaoLaudos.php).
const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** Troca o último caractere do código por outro válido: parece um código real, mas foi adulterado. */
function alterarCodigo(codigo) {
    const limpo = codigo.replace(/-/g, '');
    const ultimo = limpo.at(-1);
    const outro = ALFABETO[(ALFABETO.indexOf(ultimo) + 1) % ALFABETO.length];
    return (limpo.slice(0, -1) + outro).match(/.{1,4}/g).join('-');
}

async function verificar(page, codigo) {
    await page.goto('/verificar-laudo');
    await page.getByLabel('Código de verificação').pressSequentially(codigo, { delay: 60 });
    await page.getByRole('button', { name: 'Verificar' }).click();
}

test.describe('Verificação pública do laudo', () => {
    test('código do laudo emitido confirma a autenticidade; código alterado ou inexistente é recusado', async ({ page }) => {
        let numero = '';
        let codigo = '';

        await passo(page, 'Entrar como Analista e abrir a consulta de laudos', async () => {
            await entrar(page, 'analista@laboratorio.local');
            await page.getByRole('link', { name: 'Laudos', exact: true }).first().click();
        });

        await passo(page, 'Abrir um laudo emitido e anotar o código de verificação', async () => {
            const linha = page.locator('table tbody tr', { hasText: 'Vigente' }).first();
            numero = (await linha.locator('td').first().innerText()).trim();
            await linha.getByRole('link').first().click();
            const campo = page.locator('dt', { hasText: 'Código de verificação' }).locator('xpath=following-sibling::dd[1]');
            await campo.scrollIntoViewIfNeeded();
            codigo = (await campo.innerText()).trim();
            expect(codigo).toMatch(/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{2}$/);
        });

        await passo(page, 'Sair do sistema: a verificação é pública, feita por quem recebeu o laudo', async () => {
            await page.getByRole('button', { name: 'Sair' }).click();
            await expect(page).toHaveURL(/\/login/);
        });

        await passo(page, `Verificar o código verdadeiro ${codigo}`, () => verificar(page, codigo));

        await passo(page, 'O sistema confirma: laudo autêntico e vigente, com o mesmo número', async () => {
            await expect(page.getByRole('status')).toContainText('Laudo autêntico e vigente.');
            await expect(page.locator('dd', { hasText: numero.split(' rev.')[0] })).toBeVisible();
            // Os resultados das análises não aparecem na página pública.
            await expect(page.getByText('Os resultados constam apenas no laudo entregue ao cliente.')).toBeVisible();
        });

        const alterado = alterarCodigo(codigo);
        await passo(page, `Verificar um código alterado (último caractere trocado): ${alterado}`, () => verificar(page, alterado));

        await passo(page, 'O sistema recusa o código alterado: "Laudo não encontrado"', async () => {
            await expect(page.getByRole('alert')).toContainText('Laudo não encontrado. Confira o código digitado.');
            await expect(page.getByText('Laudo autêntico')).toHaveCount(0);
        });

        await passo(page, 'Verificar um código inexistente: ZZZZ-9999-ZZ', () => verificar(page, 'ZZZZ-9999-ZZ'));

        await passo(page, 'O sistema recusa o código inexistente: "Laudo não encontrado"', async () => {
            await expect(page.getByRole('alert')).toContainText('Laudo não encontrado. Confira o código digitado.');
            await expect(page.getByText('Laudo autêntico')).toHaveCount(0);
        });

        await resultado(page, 'Resultado: só o código verdadeiro confirma o laudo ✔');
    });
});
