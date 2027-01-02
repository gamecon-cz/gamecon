FROM mcr.microsoft.com/playwright:v1.58.2-noble

# závislosti žijí jen v obrazu, repozitář žádný package.json pro testy nemá
WORKDIR /e2e
RUN npm install --no-audit --no-fund @playwright/test@1.58.2
