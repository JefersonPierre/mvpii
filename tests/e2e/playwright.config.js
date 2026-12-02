// Testes de ponta a ponta (E2E) no navegador, com gravação de vídeo de cada teste.
// O sistema precisa estar rodando (php artisan serve) com o banco de exemplo (php artisan migrate:fresh --seed).
import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './testes',
    outputDir: './resultados',
    timeout: 120_000,
    fullyParallel: false,
    workers: 1,
    reporter: [['list'], ['html', { outputFolder: 'relatorio', open: 'never' }]],
    use: {
        baseURL: process.env.BASE_URL ?? 'http://127.0.0.1:8000',
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        viewport: { width: 1280, height: 720 },
        // Vídeo de todos os testes (passando ou falhando), em resolução boa para apresentar.
        video: { mode: 'on', size: { width: 1280, height: 720 } },
        screenshot: 'on',
        // Desacelera cada ação para que o vídeo possa ser acompanhado.
        launchOptions: { slowMo: Number(process.env.SLOWMO ?? 600), args: ['--lang=pt-BR'] },
    },
});
