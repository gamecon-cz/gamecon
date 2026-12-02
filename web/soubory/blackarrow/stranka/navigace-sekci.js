// Zvýrazní v navigaci sekcí (Gamecon\Web\NavigaceSekci) sekci, ve které čtenář právě je.
// Na telefonu je navigace vodorovný pruh, aktivní odkaz se do něj posune, aby byl vidět.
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

  // vodorovný pruh nad textem (užší okno), jinak sloupec vedle textu
  const jePruh = () => getComputedStyle(seznam).display === 'flex'

  // Sekce je aktivní, když její začátek přejel horní třetinu okna. Hranice ale musí být pod tím, co zakrývá
  // připíchnuté menu a pruh, jinak by sekce, na kterou se klikne (kotva ji zastaví pod nimi, viz scroll-margin-top
  // v navigace-sekci.less), na nízkém okně (telefon na šířku) nikdy aktivní nebyla.
  function hranice() {
    const zakryto = vyskaMenu + (jePruh() ? navigace.offsetHeight : 0)

    return Math.max(zakryto + 32, Math.min(window.innerHeight / 3, 260))
  }

  function aktualizuj() {
    naplanovano = false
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
    posunOdkazDoPruhu(odkaz)
  }

  // Jen vodorovně uvnitř navigace (scrollIntoView by na telefonu posouval i stránku) a bez plynulé animace:
  // stránka se po kliknutí na kotvu sama posouvá plynule a druhá plynulá animace by ji mohla zastavit.
  function posunOdkazDoPruhu(odkaz) {
    if (!seznam || seznam.scrollWidth <= seznam.clientWidth) {
      return
    }
    seznam.scrollLeft = Math.max(0, odkaz.offsetLeft - (seznam.clientWidth - odkaz.offsetWidth) / 2)
  }

  function naplanuj() {
    if (!naplanovano) {
      naplanovano = true
      window.requestAnimationFrame(aktualizuj)
    }
  }

  const odkazPodleKotvy = () => polozky.find(({odkaz}) => odkaz.hash === window.location.hash)?.odkaz ?? null

  function zvol(odkaz) {
    zvoleny = odkaz
    naplanuj()
  }

  navigace.addEventListener('click', (udalost) => {
    const odkaz = udalost.target.closest('a')
    if (polozky.some((polozka) => polozka.odkaz === odkaz)) {
      zvol(odkaz)
    }
  })
  // kotva odjinud (zpět a vpřed, odkaz v textu stránky), bez kotvy rozhoduje poloha
  window.addEventListener('hashchange', () => zvol(odkazPodleKotvy()))
  // čtenář posouvá sám (mousedown i kvůli tažení posuvníku, před kliknutím na odkaz navigace)
  for (const udalost of ['wheel', 'touchstart', 'keydown', 'mousedown']) {
    window.addEventListener(udalost, () => zvol(null), {passive: true})
  }

  window.addEventListener('scroll', naplanuj, {passive: true})
  window.addEventListener('resize', () => {
    zmerMenu()
    naplanuj()
  })
  zmerMenu()
  zvoleny = odkazPodleKotvy()
  aktualizuj()
})()
