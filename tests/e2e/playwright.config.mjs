import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: '.',
  // testy sdílejí jednu databázi
  workers: 1,
  forbidOnly: !!process.env.CI,
  outputDir: './vysledky',
  reporter: [['list']],
  use: {
    baseURL: 'http://localhost',
    locale: 'cs-CZ',
    timezoneId: 'Europe/Prague',
    trace: 'retain-on-failure',
  },
});
