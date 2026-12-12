// Zvýrazní v navigaci sekcí (Gamecon\Web\NavigaceSekci) sekci, ve které čtenář právě je.
// Na užším okně ukazuje lišta nad textem, kolikátá sekce to je, její název a postup stránkou, a po klepnutí
// rozbalí celý obsah. Bez skriptu zůstane místo lišty vodorovný pruh odkazů.
(function () {
  const navigace = document.querySelector('.stranka_navigace')
  if (!navigace) {
    return
  }
  // odkaz a jeho sekce v páru, chybějící sekce nesmí posunout zvýraznění dalších
  // odkazy mají i cestu stránky (`prakticke-informace#areal`), web má <base href> na kořen
  const polozky = Array.from(navigace.querySelectorAll('a[href*="#"]'))
    .map((odkaz) => ({odkaz, sekce: document.getElementById(decodeURIComponent(odkaz.hash.slice(1)))}))
    .filter((polozka) => polozka.sekce)
  if (polozky.length === 0) {
    return
  }
  // Odkaz s cestou (bez skriptu záloha) by při adrese s dotazem (?fbclid=, ?utm_…) načetl stránku znovu
  // a dotaz zahodil. S celou aktuální adresou je to skok v rámci stránky.
  polozky.forEach(({odkaz}) => {
    odkaz.setAttribute('href', window.location.pathname + window.location.search + odkaz.hash)
  })

  const stranka = navigace.closest('.stranka-se-sekcemi')
  const seznam = navigace.querySelector('ol')
  const obsah = navigace.nextElementSibling
  const lista = vytvorListu()
  const menu = document.querySelector('.menu')
  let vyskaMenu = 0
  let aktivni = null
  let naplanovano = false
  // Odkaz zvolený kliknutím nebo kotvou v adrese platí, dokud čtenář sám neposune stránku. Na vysokém okně
  // se předposlední sekce nedostane k horní hranici (stránka dřív skončí) a podle polohy by vyšla poslední.
  let zvoleny = null

  // menu má podle šířky jeden nebo dva řádky a na telefonu není připíchnuté
  function zmerMenu() {
    vyskaMenu = menu && getComputedStyle(menu).position === 'sticky'
      ? Math.round(menu.getBoundingClientRect().height)
      : 0
    stranka?.style.setProperty('--stranka-menu-vyska', `${vyskaMenu}px`)
  }

  // lišta nad textem (užší okno), jinak sloupec vedle textu; hranice 1000 px je i v navigace-sekci.less
  const uzkeOkno = window.matchMedia('(max-width: 999px)')
  const jeLista = () => uzkeOkno.matches

  function vytvorListu() {
    seznam.id ||= 'stranka-navigace-seznam'
    const tlacitko = document.createElement('button')
    tlacitko.type = 'button'
    tlacitko.className = 'stranka_navigace-lista'
    tlacitko.setAttribute('aria-expanded', 'false')
    tlacitko.setAttribute('aria-controls', seznam.id)
    tlacitko.innerHTML = '<span class="stranka_navigace-poradi"></span>'
      + '<span class="stranka_navigace-nazev"></span>'
      + '<span class="stranka_navigace-sipka" aria-hidden="true"></span>'
    navigace.prepend(tlacitko)
    navigace.classList.add('stranka_navigace-s-listou')

    return {
      tlacitko,
      poradi: tlacitko.querySelector('.stranka_navigace-poradi'),
      nazev: tlacitko.querySelector('.stranka_navigace-nazev'),
    }
  }

  function rozbal(otevrit) {
    navigace.classList.toggle('stranka_navigace-otevrena', otevrit)
    lista.tlacitko.setAttribute('aria-expanded', String(otevrit))
    if (!otevrit) {
      // na širokém okně by výška ze skriptu zkrátila sloupec navigace
      seznam.style.removeProperty('max-height')
      return
    }
    pripichniListu()
    zmerVyskuSeznamu()
    if (aktivni) {
      seznam.scrollTop = Math.max(0, aktivni.offsetTop - (seznam.clientHeight - aktivni.offsetHeight) / 2)
    }
  }

  const volnoPodListou = () => window.innerHeight - navigace.getBoundingClientRect().bottom - 18

  // Nahoře stránky lišta ještě není připíchnutá a pod ní nemusí zbýt místo (telefon na šířku má pod menu
  // a nadpisem jen pár pixelů). Pak se stránka posune, aby se lišta připíchla a seznam měl okno pod ní.
  function pripichniListu() {
    const nahore = navigace.getBoundingClientRect().top
    if (nahore > vyskaMenu + 1 && volnoPodListou() < Math.min(seznam.scrollHeight, window.innerHeight / 2)) {
      // hned, ne plynule (scroll-behavior: smooth), ať se seznam změří u připíchnuté lišty; behavior: 'instant'
      // starší prohlížeče neznají a vyhodily by výjimku
      const html = document.documentElement
      html.style.scrollBehavior = 'auto'
      window.scrollTo(0, window.scrollY + nahore - vyskaMenu)
      html.style.removeProperty('scroll-behavior')
    }
  }

  // Seznam musí skončit nad spodním okrajem okna, jinak by poslední sekce byly pod okrajem a stránku by přes
  // seznam posunout nešlo. Měří se při otevření a při každém posunu stránky, dokud je otevřený.
  function zmerVyskuSeznamu() {
    seznam.style.maxHeight = `${Math.max(120, Math.round(volnoPodListou()))}px`
  }

  const jeRozbalena = () => navigace.classList.contains('stranka_navigace-otevrena')

  // Postup od začátku sekcí po konec stránky, 0 až 1, kreslí ho čára pod lištou.
  function zmerPostup() {
    const zacatek = obsah.getBoundingClientRect().top + window.scrollY - hranice()
    const konec = document.documentElement.scrollHeight - window.innerHeight
    const postup = konec > zacatek ? (window.scrollY - zacatek) / (konec - zacatek) : 1
    navigace.style.setProperty('--stranka-postup', String(Math.min(1, Math.max(0, postup))))
  }

  // Sekce je aktivní, když její začátek přejel horní třetinu okna. Hranice ale musí být pod tím, co zakrývá
  // připíchnuté menu a lišta, jinak by sekce, na kterou se klikne (kotva ji zastaví pod nimi, viz scroll-margin-top
  // v navigace-sekci.less), na nízkém okně (telefon na šířku) nikdy aktivní nebyla.
  function hranice() {
    const zakryto = vyskaMenu + (jeLista() ? navigace.offsetHeight : 0)

    return Math.max(zakryto + 32, Math.min(window.innerHeight / 3, 260))
  }

  function aktualizuj() {
    naplanovano = false
    zmerPostup()
    if (jeRozbalena()) {
      zmerVyskuSeznamu()
    }
    if (zvoleny) {
      zvyrazni(zvoleny)
      return
    }
    const vDolniCasti = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4
    let index = 0
    if (vDolniCasti) {
      index = polozky.length - 1
    } else {
      const mez = hranice()
      polozky.forEach((polozka, i) => {
        if (polozka.sekce.getBoundingClientRect().top <= mez) {
          index = i
        }
      })
    }
    zvyrazni(polozky[index].odkaz)
  }

  function zvyrazni(odkaz) {
    if (odkaz === aktivni) {
      return
    }
    if (aktivni) {
      aktivni.removeAttribute('aria-current')
    }
    odkaz.setAttribute('aria-current', 'true')
    aktivni = odkaz
    const poradi = polozky.findIndex((polozka) => polozka.odkaz === odkaz) + 1
    lista.poradi.textContent = `${poradi}/${polozky.length}`
    lista.nazev.textContent = odkaz.textContent
  }

  function naplanuj() {
    if (!naplanovano) {
      naplanovano = true
      window.requestAnimationFrame(aktualizuj)
    }
  }

  const odkazPodleKotvy = () => polozky.find(({odkaz}) => odkaz.hash === window.location.hash)?.odkaz ?? null

  function zvol(odkaz) {
    if (odkaz === zvoleny) {
      return
    }
    zvoleny = odkaz
    naplanuj()
  }

  navigace.addEventListener('click', (udalost) => {
    if (udalost.target.closest('.stranka_navigace-lista')) {
      rozbal(!jeRozbalena())
      return
    }
    const odkaz = udalost.target.closest('a')
    if (polozky.some((polozka) => polozka.odkaz === odkaz)) {
      zvol(odkaz)
      // fokus po skoku na kotvu přejde na sekci (prohlížeč), další Tab pokračuje v ní
      rozbal(false)
    }
  })
  // Rozbalený obsah zavře klepnutí jinam, odchod fokusu a Escape. Klepnutí vedle jen zavírá, nesmí zároveň otevřít
  // odkaz nebo rozbalovací blok pod prstem. Zavírá se už na pointerdown: iOS Safari na neklikatelné prvky (text,
  // pozadí sekce) click do dokumentu neposílá. Klik, který po takovém klepnutí přijde, se zahodí. Když z klepnutí
  // byl posun (pointercancel), žádný klik nepřijde; klik z klávesnice (detail 0) se nezahazuje nikdy.
  let zahoditKlik = false
  document.addEventListener('pointerdown', (udalost) => {
    zahoditKlik = jeRozbalena() && !navigace.contains(udalost.target)
    if (zahoditKlik) {
      rozbal(false)
    }
  }, {capture: true})
  document.addEventListener('pointercancel', () => {
    zahoditKlik = false
  }, {capture: true})
  document.addEventListener('click', (udalost) => {
    if (zahoditKlik && udalost.detail !== 0 && !navigace.contains(udalost.target)) {
      udalost.preventDefault()
      udalost.stopPropagation()
    }
    zahoditKlik = false
  }, {capture: true})
  navigace.addEventListener('focusout', (udalost) => {
    if (jeRozbalena() && udalost.relatedTarget && !navigace.contains(udalost.relatedTarget)) {
      rozbal(false)
    }
  })
  document.addEventListener('keydown', (udalost) => {
    if (udalost.key === 'Escape' && jeRozbalena()) {
      rozbal(false)
      lista.tlacitko.focus()
    }
  })
  // kotva odjinud (zpět a vpřed, odkaz v textu stránky), bez kotvy rozhoduje poloha
  window.addEventListener('hashchange', () => zvol(odkazPodleKotvy()))
  // Čtenář posouvá sám (mousedown i kvůli tažení posuvníku, před kliknutím na odkaz navigace). Stisk lišty
  // jen rozbaluje obsah a klávesy v navigaci (Enter, mezerník, Escape, Tab) ho jen ovládají, zvolená sekce musí
  // zůstat; tah prstem, kolečko nebo šipky začaté na liště ale posouvají.
  const jeStiskListy = (udalost) => udalost.type === 'keydown'
    ? ['Enter', ' ', 'Escape', 'Tab'].includes(udalost.key) && navigace.contains(udalost.target)
    : ['mousedown', 'touchstart'].includes(udalost.type) && Boolean(udalost.target.closest?.('.stranka_navigace-lista'))
  for (const udalost of ['wheel', 'touchstart', 'touchmove', 'keydown', 'mousedown']) {
    window.addEventListener(udalost, (udalost) => {
      if (!jeStiskListy(udalost)) {
        zvol(null)
      }
    }, {passive: true})
  }

  window.addEventListener('scroll', naplanuj, {passive: true})
  window.addEventListener('resize', () => {
    zmerMenu()
    naplanuj()
    if (jeRozbalena() && jeLista()) {
      zmerVyskuSeznamu()
    }
  })
  // na širokém okně je obsah sloupcem vedle textu, rozbalení nemá co zavírat
  uzkeOkno.addEventListener('change', () => rozbal(false))
  zmerMenu()
  zvoleny = odkazPodleKotvy()
  aktualizuj()
})()
