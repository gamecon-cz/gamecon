# Testy v prohlížeči

Playwright proti skutečnému webu a adminu: skutečná hesla, práva i ALTCHA, žádný testovací režim.

```bash
make test-e2e
```

- Testy mají v `docker-compose.yml` vlastní služby `web-e2e`, `sql.e2e` a `mailhog.e2e`, jejich kontejnery se
  po běhu odstraní. Vývojový stack běžet nemusí, testy používají jen vlastní databázi a poštu.
- Jejich síť nemá přístup ven; na porty publikované na hostiteli se ale přes bránu sítě dosáhnout dá.
- Tvoje `nastaveni/nastaveni-local.php` a `nastaveni-server.php` web testů nenačítá.
- `priprav-db.php` databázi před každým během postaví znovu a naplní vymyšlenými daty.
- Playwright žije jen v obrazu z `tests/e2e/Dockerfile`, repozitář kvůli němu nemá žádný `package.json`.
- Po pádu testu je v `tests/e2e/vysledky/` trace (`npx playwright show-trace <soubor>`).
- V CI běží jako samostatný job, který pro merge není povinný.

## Co pokryté není

Sestavování týmu v programu na webu, finanční přehledy a hromadné akce, editor mřížky obchodu, editor aktivit,
nahrávání potvrzení od rodičů, přihlašování na aktivity a přihláška na GC.
