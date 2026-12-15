# Sbalená sekce Komunikace: návrh řešení

## Context

Sekce vzniká v `app/templates/Uzivatel/komunikace.latte` jako
`<section id="komunikace" class="panel ...">` s hlavičkou (nadpis, počet,
tlačítko Zapsat kontakt), dialogem `#kontakt-okno` z `kontaktForm.latte`
a zprávami `<details class="kn-zprava">`. Nejnovější zprávu otevírá
`open => $iterator->first`. Blok v `www/js/main.js` u odkazu
`#komunikace details:target` zavře všechny `details[open]` v rodiči dialogu
a otevře cíl. Panel Historie změn v `Uzivatel/show.latte` je
`<details class="panel panel-default detail-panel log-panel">` a vzhled mu
dávají pravidla `.log-panel` ve `www/css/screen.css`.

Na adresy `#komunikace` a `#kontakt-N` míří stránkování a přesměrování po
uložení kontaktu (`UzivatelPresenter::kontaktFormSucceded`). Testy hledají
sekci přes `#komunikace`.

Varianty umístění tlačítka byly 15. 12. 2026 předvedeny zadavateli v dočasném
náhledu. Vizuálně se neliší, rozhoduje pořadí pro klávesnici a čtečky.

## Goals / Non-Goals

**Goals:**

- Splnit požadavky ve `specs/komunikace-ucastnika/spec.md` co nejmenší
  změnou šablony, skriptu a stylů.
- Převzít vzhled a ovládání Historie změn místo nového vzhledu.

**Non-Goals:**

- Pamatovat si, že správce sekci rozbalil (cookie, `localStorage`).
- Měnit Historii změn, presenter, stránkování nebo oprávnění.
- Otevírat sekci bez JavaScriptu při odkazu na ni. Aplikace JavaScript
  potřebuje i pro okno zápisu kontaktu.

## Decisions

### Obal se sekcí, tlačítko a dialog před panelem `<details>`

```text
section#komunikace.kn-obal [aria-labelledby → nadpis v summary]
├── button#zapsat-kontakt      (vizuálně vpravo v hlavičce)
├── dialog#kontakt-okno
└── details.panel.panel-default.detail-panel.log-panel
    ├── summary.panel-heading  „Komunikace“ + počet
    ├── zprávy details.kn-zprava (bez open), nebo „Zatím žádná komunikace.“
    └── nav.kn-stranky
```

- Hlavička je `<summary>` se stejnými třídami jako Historie změn, šipku
  a stavy tedy dávají existující pravidla `.log-panel`.
- Tlačítko je mimo `<details>`, takže zůstane vidět i u sbaleného panelu.
  Absolutní pozicí ho posadíme do pravé části hlavičky. `<summary>` mu
  odsazením vpravo nechá místo. Na úzké obrazovce tlačítko povyroste podle
  existujících pravidel `screen.css` (do 767 px na 32 px, do 690 px na 40 px)
  a hlavička se mu musí výškou přizpůsobit na stejných bodech zlomu (zjištěno
  v náhledu na šířce 375 px, ověřeno měřením při implementaci).
- Pořadí pro klávesnici je Zapsat kontakt, hlavička, zprávy. Obal má
  přístupný název Komunikace, takže čtečka tlačítko ohlásí uvnitř oblasti
  Komunikace.
- `id="komunikace"` zůstává na obalu. Odkazy, presenter a lokátory testů se
  nemění. Zvýraznění `.detail-panel:target` se přenese na panel uvnitř cíle.

Zvažované alternativy:

- **Tlačítko za panelem.** U sbalené sekce má přirozené pořadí, u rozbalené se
  na tlačítko klávesnicí dostane až po deseti zprávách a stránkování.
- **Vlastní přepínač** (nadpis `h4` s tlačítkem `aria-expanded` a skrytým
  obsahem). Pořadí i rozvržení vychází přirozeně, ale potřebuje vlastní skript
  a styly napodobující Historii změn. Bez JavaScriptu zůstane obsah skrytý.
- **Tlačítko v `<summary>`.** Zakazuje zadání: interaktivní prvek uvnitř
  `<summary>` je problém pro klávesnici i čtečky.

### Dialog mimo sbalovaný obsah

Obsah zavřeného `<details>` se nevykresluje. Modální dialog uvnitř by se při
chybě ve formuláři (server stránku vrátí s otevřeným dialogem) nemusel
zobrazit. Dialog proto zůstane přímým potomkem obalu.

### Otevření podle odkazu v `main.js`

Jedna obsluha po načtení stránky a při `hashchange`:

- míří-li kotva na obal `#komunikace` nebo na prvek v něm, otevře panel,
- míří-li na záznam `.kn-zprava`, zavře ostatní záznamy, otevře cíl
  a posune na něj stránku.

Zavírání se omezí na `.kn-zprava`. Dnešní `details[open]` v rodiči dialogu by
po změně zavřelo i celý panel. V náhledu se to projevilo tak, že po uložení
kontaktu zůstal panel sbalený. Obsluha se nesmí spoléhat na pořadí s jinými
obsluhami připravenosti: jQuery 3 je spouští asynchronně až po události
`load`.

Chrome otevírá předky cíle kotvy sám, jiné prohlížeče ne. Obsluha proto
panel otevírá vždy a opakované otevření nevadí.

## Risks / Trade-offs

- [Tlačítko absolutně přes hlavičku překryje text při velmi úzké obrazovce
  nebo velkém písmu] → Rezerva vpravo v `<summary>`, prohlídka na šířce
  375 px a 1280 px ve světlém i tmavém vzhledu.
- [Pořadí Tab neodpovídá vizuálnímu pořadí v hlavičce] → Přijatý kompromis
  proti alternativám výše. Obal s názvem dá tlačítku souvislost pro čtečku.
- [Jiná obsluha nebo budoucí kód zavře panel po přesměrování] → Test
  v `tests/e2e/` ověří po uložení kontaktu rozbalený panel s uloženým
  záznamem.
- [Náhledy stránek v PR ukážou detail účastníka se sbalenou sekcí] →
  Očekávaná změna, uvede se v popisu PR.

## Migration Plan

Bez migrace dat. Nasazení s ostatním kódem, po změně stylů a skriptu se zvýší
čísla verzí `?v`. Návrat znamená revert commitu.
