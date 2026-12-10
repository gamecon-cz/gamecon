// Sdílení odznaku a souhrnu ze stránky /odznaky. Všechno se děje v prohlížeči: obrázek se nakreslí
// na canvas z toho, co už na stránce je (štít odznaku, texty v data- atributech tlačítka), a předá se
// systémovému sdílení (Web Share API). Kde sdílení není, nabídne se stažení obrázku a zkopírování textu.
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

  function zalom(kontext, text, sirka) {
    const radky = []
    let radek = ''
    text.split(/\s+/).forEach(function (slovo) {
      const delsi = radek ? radek + ' ' + slovo : slovo
      if (radek && kontext.measureText(delsi).width > sirka) {
        radky.push(radek)
        radek = slovo
      } else {
        radek = delsi
      }
    })
    if (radek) {
      radky.push(radek)
    }
    return radky
  }

  // Největší velikost písma, při které se text vejde na daný počet řádků a žádný řádek nepřeteče
  function vejdiSe(kontext, text, rez, velikosti, sirka, nejvicRadku) {
    let radky = []
    let velikost = velikosti[0]
    for (let i = 0; i < velikosti.length; i++) {
      velikost = velikosti[i]
      pismo(kontext, rez, velikost)
      radky = zalom(kontext, text, sirka)
      const nejsirsi = Math.max.apply(null, radky.map(function (radek) {
        return kontext.measureText(radek).width
      }))
      if (radky.length <= nejvicRadku && nejsirsi <= sirka) {
        break
      }
    }
    return {radky: radky, velikost: velikost}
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
    pismo(kontext, '800', nazev.velikost)
    nazev.radky.forEach(function (radek) {
      y += radkovani
      kontext.fillText(radek, stred, y - Math.round(nazev.velikost * 0.2))
    })

    y += 62
    const stupen = vejdiSe(kontext, tlacitko.dataset.stupen.toLocaleUpperCase('cs'), 'bold', [30, 26, 22], sirkaTextu - 60, 1)
    pismo(kontext, 'bold', stupen.velikost, 4)
    kontext.fillText(stupen.radky.join(' '), stred, y - 14)

    y += 66
    const hodnota = vejdiSe(kontext, tlacitko.dataset.hodnota, 'bold', [46, 40, 34, 30], sirkaTextu, 1)
    kontext.fillStyle = CERVENA
    pismo(kontext, 'bold', hodnota.velikost)
    kontext.fillText(hodnota.radky.join(' '), stred, y - 12)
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
    pismo(kontext, '800', nadpis.velikost)
    kontext.fillText(nadpis.radky.join(' '), karta.x + okraj, karta.y + 108)

    const mezera = 20
    const nahore = karta.y + 150
    const sirkaPole = (karta.sirka - 2 * okraj - mezera) / 2
    const radku = Math.ceil(cisla.length / 2)
    const vyskaPole = (karta.y + karta.vyska - okraj - nahore - (radku - 1) * mezera) / radku
    cisla.forEach(function (cislo, poradi) {
      const x = karta.x + okraj + (poradi % 2) * (sirkaPole + mezera)
      const y = nahore + Math.floor(poradi / 2) * (vyskaPole + mezera)
      kontext.fillStyle = BEZOVA
      kontext.fillRect(x, y, sirkaPole, vyskaPole)

      const hodnota = vejdiSe(kontext, String(cislo[0]), '800', [140, 120, 100, 80], sirkaPole - 56, 1)
      kontext.fillStyle = CERVENA
      pismo(kontext, '800', hodnota.velikost)
      kontext.fillText(String(cislo[0]), x + 28, y + vyskaPole / 2 + 36)

      const popisek = vejdiSe(kontext, String(cislo[1]).toLocaleUpperCase('cs'), 'bold', [28, 24, 20], sirkaPole - 70, 1)
      kontext.fillStyle = TMAVA
      pismo(kontext, 'bold', popisek.velikost, 3)
      kontext.fillText(popisek.radky.join(' '), x + 30, y + vyskaPole / 2 + 86)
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

  function zkopirujText(text) {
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
    const obrazek = new Blob([soubor], {type: 'image/png'})
    return navigator.clipboard.write([new ClipboardItem({'image/png': obrazek})])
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

  function ukazVolby(tlacitko) {
    const obal = tlacitko.parentNode
    let volby = obal.querySelector('.odznaky_sdileni_nahrada')
    if (volby) {
      // druhé kliknutí volby zase schová
      volby.hidden = !volby.hidden
      tlacitko.setAttribute('aria-expanded', volby.hidden ? 'false' : 'true')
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
          stav.textContent = 'Obrázek je ve schránce. Vlož ho do zprávy nebo příspěvku (Ctrl+V).'
        }, function () {
          stav.textContent = 'Zkopírovat obrázek se nepovedlo, zkus ho stáhnout.'
        })
      })
    }

    if (adresaSouboru) {
      const stazeni = pridejVolbu(volby, 'a', 'Stáhnout obrázek')
      stazeni.href = adresaSouboru
      stazeni.download = tlacitko.dataset.soubor + '.png'
    }

    const text = tlacitko.dataset.text + ' ' + tlacitko.dataset.url
    pridejVolbu(volby, 'button', 'Zkopírovat text').addEventListener('click', function () {
      zkopirujText(text).then(function () {
        stav.textContent = 'Text je zkopírovaný.'
      }, function () {
        // ať si ho člověk může označit sám
        stav.textContent = 'Zkopírovat se nepovedlo. Text: ' + text
      })
    })

    if (navigator.share) {
      pridejVolbu(volby, 'button', 'Sdílet jinam…').addEventListener('click', function () {
        sdilejSystemem(tlacitko, soubor).catch(function (chyba) {
          // zavřená nabídka sdílení není chyba
          if (!chyba || chyba.name !== 'AbortError') {
            stav.textContent = 'Sdílení se nepovedlo, zkus obrázek zkopírovat nebo stáhnout.'
          }
        })
      })
    }

    volby.appendChild(stav)
    obal.appendChild(volby)
    tlacitko.setAttribute('aria-expanded', 'true')
    const prvniVolba = volby.querySelector('.odznaky_sdileni_volba')
    if (prvniVolba) {
      prvniVolba.focus()
    }
  }

  tlacitka.forEach(function (tlacitko) {
    tlacitko.addEventListener('click', function () {
      if (podklady) {
        ukazVolby(tlacitko)
      } else {
        // kliknutí dřív, než se načetlo písmo a logo
        pripraveno.then(function () {
          ukazVolby(tlacitko)
        })
      }
    })
    tlacitko.hidden = false
  })
})()
