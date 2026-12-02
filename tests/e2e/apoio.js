// Funções de apoio comuns aos testes.
import { test as base, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { mkdirSync, rmSync } from 'node:fs';
import path from 'node:path';

const PASTA_VIDEOS = path.join(import.meta.dirname, 'videos');

function nomeArquivo(info) {
    const arquivo = path.basename(info.file).replace(/\.spec\.js$/, '');
    const titulo = info.title.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60);
    return `${arquivo}--${titulo}`;
}

/**
 * Mesmo "test" do Playwright, com a legenda instalada e o vídeo de cada teste salvo em videos/,
 * com nome legível. Se o ffmpeg estiver instalado, o vídeo é convertido para MP4 (abre em qualquer player).
 */
export const test = base.extend({
    page: async ({ page }, use, info) => {
        await prepararLegenda(page, `Teste: ${info.title}`);
        await use(page);
        const video = page.video();
        if (!video) return;
        await page.close();
        mkdirSync(PASTA_VIDEOS, { recursive: true });
        const destino = path.join(PASTA_VIDEOS, nomeArquivo(info));
        await video.saveAs(`${destino}.webm`);
        try {
            execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-i', `${destino}.webm`,
                '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '28', '-movflags', '+faststart', `${destino}.mp4`], { stdio: 'ignore' });
            rmSync(`${destino}.webm`);
        } catch {
            // Sem ffmpeg: fica o .webm (abre no Chrome, Edge, Firefox e VLC).
        }
    },
});
export { expect };

export const SENHA = process.env.SENHA_EXEMPLO ?? 'Admin12345';

/**
 * Mostra uma legenda no rodapé da tela, que aparece no vídeo, e registra o passo no relatório.
 */
export async function passo(page, texto, acao, pausa = Number(process.env.PAUSA ?? 1200)) {
    return base.step(texto, async () => {
        page.__definirLegenda?.(texto);
        if (page.url() !== 'about:blank') {
            await page.evaluate((t) => window.__mostrarLegenda?.(t), texto);
        }
        await acao?.();
        await page.waitForTimeout(pausa);
    });
}

/** Último passo: mostra o resultado e deixa a tela parada por alguns segundos no fim do vídeo. */
export async function resultado(page, texto) {
    await passo(page, texto, null, 4000);
}

/** Instala a legenda em todas as páginas abertas pelo teste; o texto atual vem do próprio teste a cada página. */
export async function prepararLegenda(page, titulo) {
    let atual = '';
    page.__definirLegenda = (texto) => (atual = texto);
    await page.exposeFunction('__legendaAtual', () => atual);
    await page.addInitScript((tituloTeste) => {
        // O texto vai em ::after (CSS), e não no conteúdo da página, para não interferir nas buscas dos testes.
        window.__mostrarLegenda = (texto) => {
            let caixa = document.getElementById('legenda-e2e');
            if (!caixa) {
                const estilo = document.createElement('style');
                estilo.textContent = '#legenda-e2e{position:fixed;left:0;right:0;bottom:0;z-index:99999;padding:10px 16px;'
                    + 'background:rgba(15,23,42,.88);color:#fff;font:600 17px/1.45 system-ui,sans-serif;pointer-events:none;white-space:pre-wrap}'
                    + '#legenda-e2e::after{content:attr(data-titulo) "\\A" attr(data-texto)}';
                document.head.append(estilo);
                caixa = document.createElement('div');
                caixa.id = 'legenda-e2e';
                caixa.setAttribute('aria-hidden', 'true');
                caixa.dataset.titulo = tituloTeste;
                document.body.append(caixa);
            }
            caixa.dataset.texto = texto;
        };
        document.addEventListener('DOMContentLoaded', async () => {
            const texto = await window.__legendaAtual();
            if (texto) window.__mostrarLegenda(texto);
        });
    }, titulo);
}

export async function entrar(page, email) {
    await page.goto('/login');
    await page.getByLabel('E-mail').fill(email);
    await page.getByLabel('Senha').fill(SENHA);
    await page.getByRole('button', { name: 'Entrar' }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

/** Converte "R$ 1.234,56" em 1234.56. */
export function lerMoeda(texto) {
    return Number(String(texto).replace(/[^\d,]/g, '').replace(',', '.'));
}
