// Registrace a Nastavení: už během psaní napoví pod polem Přezdívka, jestli je přezdívka volná.
// Jen napovídá, odeslání formuláře nijak neblokuje ani nemění, rozhoduje kontrola po odeslání.
// Viz Gamecon\Uzivatel\Registrace::inputPrezdivky() a web/moduly/api/prezdivkaVolna.php.
// Web skript vkládá do hlavičky s defer (Modul::pridejJsSoubor()). Kdyby běžel dřív, než prohlížeč přečte celou
// stránku, své prvky by nenašel, proto počká na DOMContentLoaded. Po něm by na tu událost čekal marně, tak se spustí hned.
(function (spust) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', spust);
    } else {
        spust();
    }
})(function () {
    'use strict';

    var pole = document.querySelector('[data-kontrola-prezdivky]');
    if (!pole || pole.disabled || typeof window.AbortController !== 'function') {
        return;
    }
    var napoveda = document.getElementById(pole.getAttribute('data-napoveda'));
    if (!napoveda) {
        return;
    }

    var PRODLEVA_MS = 400;
    var adresa = pole.getAttribute('data-kontrola-prezdivky');
    // prázdná = přihlášený uživatel, tomu se přihlásit nenabízí
    var prihlaseniUrl = pole.getAttribute('data-prihlaseni-url');
    var polozka = pole.closest('.formular_polozka');
    var casovac = null;
    var probihajici = null;
    // Ptá se až poté, co uživatel v poli opravdu píše. Načtení stránky ani automatické vyplnění prohlížečem
    // (to klávesu v poli nestiskne) se neptá.
    var uzivatelPise = false;

    // Jen na rozhodnutí, jestli se ptát. Serveru se posílá hodnota z pole beze změny, upraví si ji sám stejně jako
    // při odeslání formuláře (PravidlaPrezdivky::normalizuj() odstraní i neviditelné znaky, které JS nezná).
    function normalizuj(hodnota) {
        return hodnota.trim().replace(/\s+/g, ' ');
    }

    var puvodni = normalizuj(pole.getAttribute('data-puvodni-prezdivka') || '');

    function vycisti() {
        napoveda.textContent = '';
        napoveda.className = 'formular_napovedaPrezdivky';
    }

    function zobraz(stav, obsah) {
        napoveda.textContent = '';
        napoveda.className = 'formular_napovedaPrezdivky formular_napovedaPrezdivky-' + stav;
        obsah.forEach(function (cast) {
            napoveda.append(cast);
        });
    }

    function odkazPrihlaseni() {
        var odkaz = document.createElement('a');
        odkaz.href = prihlaseniUrl;
        odkaz.textContent = 'Přihlas se';
        return odkaz;
    }

    function vykresli(data) {
        if (data.stav === 'volna') {
            zobraz('volna', ['✓ volná']);
        } else if (data.stav === 'zabrana') {
            zobraz('zabrana', prihlaseniUrl
                ? ['✗ zabraná. Je tvoje? ', odkazPrihlaseni()]
                : ['✗ zabraná, vyber si prosím jinou']);
        } else if (data.stav === 'neplatna' && typeof data.hlaska === 'string' && data.hlaska !== '') {
            zobraz('zabrana', ['✗ ' + data.hlaska]);
        } else {
            // omezeno a cokoli neznámého: radši nic, rozhodne kontrola po odeslání
            vycisti();
        }
    }

    function zrusProbihajici() {
        window.clearTimeout(casovac);
        casovac = null;
        if (probihajici) {
            probihajici.abort();
            probihajici = null;
        }
    }

    function zeptejSe(prezdivka) {
        var ovladac = new AbortController();
        probihajici = ovladac;
        // vykreslí jen odpověď na poslední dotaz, starší mohla přijít později
        function jePosledni() {
            return probihajici === ovladac;
        }

        fetch(adresa + '?prezdivka=' + encodeURIComponent(prezdivka), {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {Accept: 'application/json'},
            signal: ovladac.signal,
        })
            .then(function (odpoved) {
                if (!odpoved.ok) {
                    // 429 = moc dotazů z jedné adresy, ani to uživateli nehlásíme
                    throw new Error('HTTP ' + odpoved.status);
                }
                return odpoved.json();
            })
            .then(function (data) {
                if (jePosledni()) {
                    probihajici = null;
                    vykresli(data || {});
                }
            })
            .catch(function () {
                if (jePosledni()) {
                    probihajici = null;
                    vycisti();
                }
            });
    }

    function priZmene() {
        if (!uzivatelPise) {
            return;
        }
        zrusProbihajici();
        // Chyba ze serveru se týká hodnoty, která v poli už není, a vedle nápovědy by mátla.
        if (polozka) {
            polozka.classList.remove('formular_polozka-chyba');
            polozka.querySelectorAll('.formular_chyba').forEach(function (chyba) {
                chyba.remove();
            });
        }
        // Nápověda patří k hodnotě, která v poli už není: po dobu čekání a dotazu by „volná“ / „zabraná“ lhala.
        vycisti();
        var hodnota = pole.value;
        var prezdivka = normalizuj(hodnota);
        if (prezdivka === '' || prezdivka === puvodni) {
            return;
        }
        casovac = window.setTimeout(function () {
            casovac = null;
            zeptejSe(hodnota);
        }, PRODLEVA_MS);
    }

    function zacalPsat() {
        uzivatelPise = true;
    }

    pole.addEventListener('keydown', zacalPsat);
    pole.addEventListener('paste', zacalPsat);
    pole.addEventListener('drop', zacalPsat);
    pole.addEventListener('cut', zacalPsat);
    pole.addEventListener('input', priZmene);
});
