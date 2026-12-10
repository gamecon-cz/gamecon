// Sdílení odznaku a souhrnu ze stránky /odznaky. Všechno se děje v prohlížeči: obrázek se nakreslí
// na canvas z toho, co už na stránce je (štít odznaku, texty v data- atributech tlačítka).
// Kliknutí na „Sdílet“ pod tlačítkem rozbalí volby s náhledem obrázku: zkopírovat obrázek do schránky
// (hlavní cesta, dá se vložit do Discordu i do příspěvku na Facebooku), stáhnout ho, zkopírovat text
// a nakonec systémové sdílení (Web Share API), každá volba jen tam, kde ji prohlížeč umí.
// Druhé kliknutí nebo Escape volby schová.
// Na server se nic neposílá a žádná veřejná stránka uživatele nevzniká.
(function () {
  'use strict'

  const STRANA = 1080
  const CERVENA = '#E22630'
  const TMAVA = '#10111A'
  const BEZOVA = '#F6F1EA'
  const PISMO = 'Gilroy, "Helvetica Neue", Arial, sans-serif'
  const CEKANI_NA_PODKLADY_MS = 3000

  const tlacitka = document.querySelectorAll('.odznaky_sdilet')
  if (!tlacitka.length || !document.createElement('canvas').getContext) {
    return // tlačítka zůstanou skrytá
  }

  // Písmo a logo se chystají hned po načtení stránky, aby po kliknutí šlo všechno udělat naráz:
  // Safari povolí navigator.share() jen přímo v obsluze kliknutí, čekání na obrázek by ho zablokovalo.
  let podklady = null

  function nejdeleZa(slib, ms) {
    return Promise.race([
      slib.catch(function () {
        return null
      }),
      new Promise(function (hotovo) {
        setTimeout(hotovo, ms, null)
      }),
    ])
  }

  function nactiPisma() {
    if (!document.fonts || !document.fonts.load) {
      return Promise.resolve(null)
    }
    // jen řezy, které stránka sama má (fonty.xtpl); nic se nestahuje odjinud
    return Promise.all([
      document.fonts.load('800 80px Gilroy'),
      document.fonts.load('bold 30px Gilroy'),
      document.fonts.ready,
    ])
  }

  function nactiLogo() {
    return new Promise(function (hotovo) {
      const logo = new Image()
      logo.onload = function () {
        // SVG bez rozměrů některé prohlížeče nenakreslí, pak se název napíše písmem
        hotovo(logo.naturalWidth > 0 && logo.naturalHeight > 0 ? logo : null)
      }
      logo.onerror = function () {
        hotovo(null)
      }
      // stejný původ jako stránka, canvas tím nezačne být „tainted“; adresa se počítá od <base href>
      logo.src = new URL('soubory/blackarrow/menu/logo.svg', document.baseURI).href
    })
  }

  const pripraveno = Promise.all([
    nejdeleZa(nactiPisma(), CEKANI_NA_PODKLADY_MS),
    nejdeleZa(nactiLogo(), CEKANI_NA_PODKLADY_MS),
  ]).then(function (vysledky) {
    podklady = {logo: vysledky[1]}
  })

  // ---- kreslení ----

  function pismo(kontext, rez, velikost, prostrkani) {
    kontext.font = rez + ' ' + velikost + 'px ' + PISMO
    if ('letterSpacing' in kontext) {
      kontext.letterSpacing = (prostrkani || 0) + 'px'
    }
  }

  // Slovo širší než řádek se rozdělí po znacích, aby žádný řádek nepřetekl
  function rozdelSlovo(kontext, slovo, sirka) {
    const casti = []
    let cast = ''
    Array.from(slovo).forEach(function (znak) {
      if (cast && kontext.measureText(cast + znak).width > sirka) {
        casti.push(cast)
        cast = znak
      } else {
        cast += znak
      }
    })
    if (cast) {
      casti.push(cast)
    }
    return casti
  }

  function zalom(kontext, text, sirka) {
    const radky = []
    let radek = ''
    text.split(/\s+/).forEach(function (cele) {
      const slova = kontext.measureText(cele).width > sirka ? rozdelSlovo(kontext, cele, sirka) : [cele]
      slova.forEach(function (slovo) {
        const delsi = radek ? radek + ' ' + slovo : slovo
        if (radek && kontext.measureText(delsi).width > sirka) {
          radky.push(radek)
          radek = slovo
        } else {
          radek = delsi
        }
      })
    })
    if (radek) {
      radky.push(radek)
    }
    return radky
  }

  // Největší velikost písma, při které se text vejde na daný počet řádků a žádný řádek nepřeteče.
  // Měří se s prostrkáním, se kterým se bude psát. Když nestačí ani nejmenší velikost ze seznamu,
  // písmo se zmenšuje dál až na její polovinu a zbytek textu se pak uřízne výpustkou.
  function vejdiSe(kontext, text, rez, velikosti, sirka, nejvicRadku, prostrkani) {
    const nejmensi = velikosti[velikosti.length - 1]
    const zkousene = velikosti.slice()
    for (let mensi = Math.floor(nejmensi * 0.9); mensi >= nejmensi / 2; mensi = Math.floor(mensi * 0.9)) {
      zkousene.push(mensi)
    }
    let radky = []
    let velikost = zkousene[0]
    for (let i = 0; i < zkousene.length; i++) {
      velikost = zkousene[i]
      pismo(kontext, rez, velikost, prostrkani)
      radky = zalom(kontext, text, sirka)
      if (radky.length <= nejvicRadku) {
        break
      }
    }
    if (radky.length > nejvicRadku) {
      radky = radky.slice(0, nejvicRadku)
      const posledni = Array.from(radky[nejvicRadku - 1])
      while (posledni.length > 1 && kontext.measureText(posledni.join('') + '…').width > sirka) {
        posledni.pop()
      }
      radky[nejvicRadku - 1] = posledni.join('').replace(/\s+$/, '') + '…'
    }
    return {radky: radky, velikost: velikost, rez: rez, prostrkani: prostrkani || 0, sirka: sirka}
  }

  // Napíše řádek změřený ve vejdiSe(); maxWidth je pojistka, kdyby prohlížeč kreslil širší, než naměřil
  function napis(kontext, vysledek, radek, x, y) {
    pismo(kontext, vysledek.rez, vysledek.velikost, vysledek.prostrkani)
    kontext.fillText(radek, x, y, vysledek.sirka)
  }

  function adresaWebu(url) {
    return url.replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/+$/, '')
  }

  // Červený podklad s logem nahoře a adresou dole, uprostřed bílá karta jako na webu (tmavý rám, posunutý stín)
  function nakresliRam(kontext, logo, url, karta) {
    kontext.fillStyle = CERVENA
    kontext.fillRect(0, 0, STRANA, STRANA)

    kontext.textBaseline = 'alphabetic'
    if (logo) {
      const vyska = 72
      const sirka = vyska * logo.naturalWidth / logo.naturalHeight
      kontext.drawImage(logo, 70, 62, sirka, vyska)
    } else {
      kontext.fillStyle = '#fff'
      kontext.textAlign = 'left'
      pismo(kontext, '800', 72)
      kontext.fillText('GameCon', 70, 122)
    }

    kontext.fillStyle = '#fff'
    kontext.textAlign = 'left'
    pismo(kontext, 'bold', 40, 1)
    kontext.fillText(adresaWebu(url), 70, 1012)

    kontext.fillStyle = TMAVA
    kontext.fillRect(karta.x + 20, karta.y + 20, karta.sirka, karta.vyska)
    kontext.fillStyle = karta.barva
    kontext.fillRect(karta.x, karta.y, karta.sirka, karta.vyska)
    kontext.strokeStyle = TMAVA
    kontext.lineWidth = 6
    kontext.strokeRect(karta.x, karta.y, karta.sirka, karta.vyska)
    if (karta.dvojity) {
      // legacy odznak má na webu dvojitý rám
      kontext.lineWidth = 3
      kontext.strokeRect(karta.x + 14, karta.y + 14, karta.sirka - 28, karta.vyska - 28)
    }
  }

  // Překreslí štít z karty odznaku tak, jak ho stránka ukazuje: tytéž cesty a barvy, které jim dal styl
  function nakresliStit(kontext, svg, x, y, meritko) {
    kontext.save()
    kontext.translate(x, y)
    kontext.scale(meritko, meritko)
    svg.querySelectorAll('path, circle').forEach(function (tvar) {
      const styl = getComputedStyle(tvar)
      kontext.save()
      const posun = tvar.transform && tvar.transform.baseVal.consolidate()
      if (posun) {
        const m = posun.matrix
        kontext.transform(m.a, m.b, m.c, m.d, m.e, m.f)
      }
      let cesta
      if (tvar.tagName.toLowerCase() === 'circle') {
        cesta = new Path2D()
        cesta.arc(tvar.cx.baseVal.value, tvar.cy.baseVal.value, tvar.r.baseVal.value, 0, 2 * Math.PI)
      } else {
        cesta = new Path2D(tvar.getAttribute('d'))
      }
      if (styl.fill && styl.fill !== 'none') {
        kontext.fillStyle = styl.fill
        kontext.fill(cesta)
      }
      if (styl.stroke && styl.stroke !== 'none') {
        kontext.strokeStyle = styl.stroke
        kontext.lineWidth = parseFloat(styl.strokeWidth) || 1
        kontext.lineJoin = styl.strokeLinejoin || 'miter'
        kontext.lineCap = styl.strokeLinecap || 'butt'
        kontext.stroke(cesta)
      }
      kontext.restore()
    })
    kontext.restore()
  }

  function nakresliOdznak(kontext, tlacitko, logo) {
    const odznak = tlacitko.closest('.odznak')
    const legacy = odznak.classList.contains('odznak-legacy')
    const karta = {x: 70, y: 190, sirka: 920, vyska: 720, barva: legacy ? '#FBF7F0' : '#fff', dvojity: legacy}
    nakresliRam(kontext, logo, tlacitko.dataset.url, karta)

    const stred = karta.x + karta.sirka / 2
    const sirkaTextu = karta.sirka - 120
    const nazev = vejdiSe(kontext, tlacitko.dataset.nazev, '800', [84, 76, 68, 60, 52], sirkaTextu, 2)
    const radkovani = Math.round(nazev.velikost * 1.12)
    const meritko = 4
    const vyskaStitu = 80 * meritko
    // štít, název, stupeň a hodnota jako jeden blok uprostřed karty
    const vyskaBloku = vyskaStitu + 36 + nazev.radky.length * radkovani + 62 + 66
    let y = karta.y + Math.round((karta.vyska - vyskaBloku) / 2)

    nakresliStit(kontext, odznak.querySelector('.odznak_medaile'), stred - 32 * meritko, y, meritko)
    y += vyskaStitu + 36

    kontext.textAlign = 'center'
    kontext.textBaseline = 'alphabetic'
    kontext.fillStyle = TMAVA
    nazev.radky.forEach(function (radek) {
      y += radkovani
      napis(kontext, nazev, radek, stred, y - Math.round(nazev.velikost * 0.2))
    })

    y += 62
    const stupen = vejdiSe(kontext, tlacitko.dataset.stupen.toLocaleUpperCase('cs'), 'bold', [30, 26, 22], sirkaTextu - 60, 1, 4)
    napis(kontext, stupen, stupen.radky[0], stred, y - 14)

    y += 66
    const hodnota = vejdiSe(kontext, tlacitko.dataset.hodnota, 'bold', [46, 40, 34, 30], sirkaTextu, 1)
    kontext.fillStyle = CERVENA
    napis(kontext, hodnota, hodnota.radky[0], stred, y - 12)
  }

  function nakresliSouhrn(kontext, tlacitko, logo) {
    const karta = {x: 70, y: 190, sirka: 920, vyska: 720, barva: '#fff', dvojity: false}
    nakresliRam(kontext, logo, tlacitko.dataset.url, karta)

    const cisla = JSON.parse(tlacitko.dataset.cisla)
    const okraj = 44
    kontext.textAlign = 'left'
    kontext.textBaseline = 'alphabetic'
    kontext.fillStyle = TMAVA
    const nadpis = vejdiSe(kontext, tlacitko.dataset.nazev, '800', [68, 60, 52], karta.sirka - 2 * okraj, 1)
    napis(kontext, nadpis, nadpis.radky[0], karta.x + okraj, karta.y + 108)

    // Jedno až pět polí: do dvou čísel pod sebou přes celou šířku, od tří ve dvou sloupcích
    // a liché poslední pole přes oba.
    const mezera = 20
    const nahore = karta.y + 150
    const sirkaMrizky = karta.sirka - 2 * okraj
    const sloupcu = cisla.length > 2 ? 2 : 1
    const radku = Math.max(1, Math.ceil(cisla.length / sloupcu))
    const vyskaPole = (karta.y + karta.vyska - okraj - nahore - (radku - 1) * mezera) / radku
    const vyskaVerzalek = 0.72 // výška číslic a verzálek Gilroye v poměru k velikosti písma
    cisla.forEach(function (cislo, poradi) {
      const pres = sloupcu === 2 && poradi === cisla.length - 1 && poradi % 2 === 0
      const sirkaPole = sloupcu === 1 || pres ? sirkaMrizky : (sirkaMrizky - mezera) / 2
      const x = karta.x + okraj + (poradi % sloupcu) * (sirkaPole + mezera)
      const y = nahore + Math.floor(poradi / sloupcu) * (vyskaPole + mezera)
      kontext.fillStyle = BEZOVA
      kontext.fillRect(x, y, sirkaPole, vyskaPole)

      const popisek = vejdiSe(kontext, String(cislo[1]).toLocaleUpperCase('cs'), 'bold', [28, 24, 20], sirkaPole - 60, 1, 3)
      const vyskaPopisku = popisek.velikost * vyskaVerzalek
      // číslo a popisek pod ním jako jeden blok uprostřed pole; v nízkém poli (tři řady) je číslo menší
      const velikosti = [140, 120, 100, 80, 64].filter(function (velikost, i, vsechny) {
        return i === vsechny.length - 1
          || velikost * vyskaVerzalek + velikost * 0.2 + 12 + vyskaPopisku <= vyskaPole - 44
      })
      const hodnota = vejdiSe(kontext, String(cislo[0]), '800', velikosti, sirkaPole - 56, 1)
      const vyskaCisla = hodnota.velikost * vyskaVerzalek
      const vyskaBloku = vyskaCisla + hodnota.velikost * 0.2 + 12 + vyskaPopisku
      const nahoreBlok = y + (vyskaPole - vyskaBloku) / 2
      kontext.fillStyle = CERVENA
      napis(kontext, hodnota, hodnota.radky[0], x + 28, Math.round(nahoreBlok + vyskaCisla))
      kontext.fillStyle = TMAVA
      napis(kontext, popisek, popisek.radky[0], x + 30, Math.round(nahoreBlok + vyskaBloku))
    })
  }

  function nakresli(tlacitko, logo) {
    const platno = document.createElement('canvas')
    platno.width = STRANA
    platno.height = STRANA
    const kontext = platno.getContext('2d')
    if (tlacitko.dataset.sdileni === 'souhrn') {
      nakresliSouhrn(kontext, tlacitko, logo)
    } else {
      nakresliOdznak(kontext, tlacitko, logo)
    }
    return platno
  }

  // PNG se vyrábí bez čekání (toDataURL místo toBlob), aby byl hotový dřív, než člověk klikne na volbu
  function vyrobSoubor(tlacitko) {
    let adresa
    try {
      adresa = nakresli(tlacitko, podklady && podklady.logo).toDataURL('image/png')
    } catch (chyba) {
      // logo canvas „pošpinilo“ (některé prohlížeče to u SVG dělají): znovu a s názvem napsaným písmem
      adresa = nakresli(tlacitko, null).toDataURL('image/png')
    }
    const znaky = atob(adresa.split(',')[1])
    const bajty = new Uint8Array(znaky.length)
    for (let i = 0; i < znaky.length; i++) {
      bajty[i] = znaky.charCodeAt(i)
    }
    const nazev = tlacitko.dataset.soubor + '.png'
    try {
      return new File([bajty], nazev, {type: 'image/png'})
    } catch (chyba) {
      const blob = new Blob([bajty], {type: 'image/png'})
      blob.name = nazev
      return blob
    }
  }

  // ---- volby sdílení: obrázek do schránky (dá se vložit do Discordu i na Facebook), stažení, text, systémové sdílení ----

  function zkopirujText(text, volba) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text)
    }
    return new Promise(function (hotovo, selhalo) {
      const pole = document.createElement('textarea')
      pole.value = text
      pole.setAttribute('readonly', '')
      pole.style.position = 'fixed'
      pole.style.opacity = '0'
      document.body.appendChild(pole)
      pole.select()
      const povedloSe = document.execCommand('copy')
      pole.remove()
      // výběr textu vzal fokus, vrátí se na volbu, ze které se kopírovalo
      volba.focus()
      if (povedloSe) {
        hotovo()
      } else {
        selhalo(new Error('copy'))
      }
    })
  }

  function umiObrazekDoSchranky() {
    return Boolean(window.ClipboardItem && navigator.clipboard && navigator.clipboard.write)
  }

  function zkopirujObrazek(soubor) {
    // schránka bere jen Blob typu image/png, ne File se jménem
    try {
      const obrazek = new Blob([soubor], {type: 'image/png'})
      return Promise.resolve(navigator.clipboard.write([new ClipboardItem({'image/png': obrazek})]))
    } catch (chyba) {
      // ClipboardItem i write() umí vyhodit výjimku rovnou, i z ní má být hláška u voleb
      return Promise.reject(chyba)
    }
  }

  function sdilejSystemem(tlacitko, soubor) {
    const data = {
      title: tlacitko.dataset.nazev,
      text: tlacitko.dataset.text,
      url: tlacitko.dataset.url,
    }
    let sObrazkem = false
    try {
      sObrazkem = Boolean(soubor && navigator.canShare && navigator.canShare({files: [soubor]}))
    } catch (chyba) {
      // canShare soubory nezná
    }
    try {
      return Promise.resolve(navigator.share(sObrazkem
        ? {title: data.title, text: data.text, url: data.url, files: [soubor]}
        : data))
    } catch (chyba) {
      return Promise.reject(chyba)
    }
  }

  function pridejVolbu(volby, znacka, popisek) {
    const volba = document.createElement(znacka)
    if (znacka === 'button') {
      volba.type = 'button'
    }
    volba.className = 'odznaky_sdileni_volba'
    volba.textContent = popisek
    volby.appendChild(volba)
    return volba
  }

  // Hláška u voleb (role="status"). Stejná hláška podruhé by se nezměnila, takže by ji čtečka neohlásila
  // a člověk neviděl, že se něco stalo: stará se proto nejdřív smaže a nová napíše o chvilku později.
  function oznam(stav, zprava) {
    clearTimeout(stav.casovac)
    if (!stav.textContent) {
      stav.textContent = zprava
      return
    }
    stav.textContent = ''
    stav.casovac = setTimeout(function () {
      stav.textContent = zprava
    }, 150)
  }

  function fokusNaPrvniVolbu(volby) {
    const prvniVolba = volby.querySelector('.odznaky_sdileni_volba')
    if (prvniVolba) {
      prvniVolba.focus()
    }
  }

  function schovejVolby(tlacitko, volby) {
    volby.hidden = true
    tlacitko.setAttribute('aria-expanded', 'false')
  }

  let poradiVoleb = 0

  function ukazVolby(tlacitko) {
    const obal = tlacitko.parentNode
    let volby = obal.querySelector('.odznaky_sdileni_nahrada')
    if (volby) {
      // druhé kliknutí volby zase schová
      if (volby.hidden) {
        volby.hidden = false
        tlacitko.setAttribute('aria-expanded', 'true')
        fokusNaPrvniVolbu(volby)
      } else {
        schovejVolby(tlacitko, volby)
      }
      return
    }
    let soubor = null
    try {
      soubor = vyrobSoubor(tlacitko)
    } catch (chyba) {
      // bez obrázku se dá sdílet aspoň text
    }
    const adresaSouboru = soubor && window.URL && URL.createObjectURL ? URL.createObjectURL(soubor) : null

    volby = document.createElement('span')
    volby.className = 'odznaky_sdileni_nahrada'
    volby.id = 'odznaky-sdileni-volby-' + (++poradiVoleb)

    const stav = document.createElement('span')
    stav.className = 'odznaky_sdileni_stav'
    stav.setAttribute('role', 'status')

    if (adresaSouboru) {
      // náhled jde zkopírovat i pravým tlačítkem nebo přetáhnout
      const nahled = document.createElement('img')
      nahled.className = 'odznaky_sdileni_nahled'
      nahled.src = adresaSouboru
      nahled.alt = 'Obrázek ke sdílení: ' + tlacitko.dataset.nazev
      volby.appendChild(nahled)
    }

    if (soubor && umiObrazekDoSchranky()) {
      pridejVolbu(volby, 'button', 'Zkopírovat obrázek').addEventListener('click', function () {
        zkopirujObrazek(soubor).then(function () {
          oznam(stav, 'Obrázek je ve schránce. Vlož ho do zprávy nebo příspěvku (Ctrl+V).')
        }, function () {
          oznam(stav, 'Zkopírovat obrázek se nepovedlo, zkus ho stáhnout.')
        })
      })
    }

    if (adresaSouboru) {
      const stazeni = pridejVolbu(volby, 'a', 'Stáhnout obrázek')
      stazeni.href = adresaSouboru
      stazeni.download = tlacitko.dataset.soubor + '.png'
    }

    const text = tlacitko.dataset.text + ' ' + tlacitko.dataset.url
    const kopieTextu = pridejVolbu(volby, 'button', 'Zkopírovat text')
    kopieTextu.addEventListener('click', function () {
      zkopirujText(text, kopieTextu).then(function () {
        oznam(stav, 'Text je zkopírovaný.')
      }, function () {
        // ať si ho člověk může označit sám
        oznam(stav, 'Zkopírovat se nepovedlo. Text: ' + text)
      })
    })

    if (navigator.share) {
      pridejVolbu(volby, 'button', 'Sdílet jinam…').addEventListener('click', function () {
        sdilejSystemem(tlacitko, soubor).catch(function (chyba) {
          // zavřená nabídka sdílení není chyba
          if (!chyba || chyba.name !== 'AbortError') {
            oznam(stav, 'Sdílení se nepovedlo, zkus obrázek zkopírovat nebo stáhnout.')
          }
        })
      })
    }

    volby.appendChild(stav)
    obal.appendChild(volby)
    tlacitko.setAttribute('aria-controls', volby.id)
    tlacitko.setAttribute('aria-expanded', 'true')
    fokusNaPrvniVolbu(volby)
  }

  tlacitka.forEach(function (tlacitko) {
    let ceka = false
    tlacitko.addEventListener('click', function () {
      if (ceka) {
        // další kliknutí během čekání by volby po otevření hned zase zavřelo
        return
      }
      if (podklady) {
        ukazVolby(tlacitko)
        return
      }
      // kliknutí dřív, než se načetlo písmo a logo (nejdéle CEKANI_NA_PODKLADY_MS)
      ceka = true
      tlacitko.setAttribute('aria-busy', 'true')
      pripraveno.then(function () {
        ceka = false
        tlacitko.removeAttribute('aria-busy')
        ukazVolby(tlacitko)
      })
    })
    // Escape na tlačítku nebo ve volbách je zavře a vrátí fokus na tlačítko
    tlacitko.parentNode.addEventListener('keydown', function (udalost) {
      if (udalost.key !== 'Escape') {
        return
      }
      const volby = tlacitko.parentNode.querySelector('.odznaky_sdileni_nahrada')
      if (volby && !volby.hidden) {
        schovejVolby(tlacitko, volby)
        tlacitko.focus()
      }
    })
    tlacitko.setAttribute('aria-expanded', 'false')
    tlacitko.hidden = false
  })
})()
