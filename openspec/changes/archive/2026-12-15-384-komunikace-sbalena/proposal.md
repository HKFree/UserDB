# Sbalená sekce Komunikace na detailu účastníka

## Why

Podle [issue #384](https://github.com/HKFree/UserDB/issues/384) je sekce
Komunikace na detailu účastníka vždy rozbalená a nejnovější zpráva v ní je
otevřená. U účastníků s delší historií zabírá místo, i když ji správce zrovna
nepotřebuje. Změna navazuje na evidenci komunikace z
[#360](https://github.com/HKFree/UserDB/issues/360).

## What Changes

- Sekce Komunikace se po načtení detailu zobrazí sbalená. Vypadá a ovládá se
  stejně jako panel Historie změn.
- Hlavička sbalené sekce dál ukazuje počet záznamů. Účastník bez komunikace má
  v hlavičce jen nadpis, stejně jako dnes.
- Po rozbalení jsou všechny zprávy sbalené. Nejnovější se už sama neotevírá.
- Tlačítko Zapsat kontakt zůstane dostupné i u sbalené sekce a nebude uvnitř
  `<summary>`.
- Odkaz na sekci (stránkování Novější a Starší) nebo na záznam v ní (návrat po
  uložení kontaktu) sekci otevře.

## Capabilities

### New Capabilities

- `komunikace-ucastnika`: sekce Komunikace na detailu účastníka, její výchozí
  stav, počet záznamů v hlavičce, zápis kontaktu a otevření sekce podle odkazu.

### Modified Capabilities

Žádné.

## Impact

- Šablona `app/templates/Uzivatel/komunikace.latte`, skript `www/js/main.js`,
  styly `www/css/screen.css` a čísla verzí `?v` v šablonách, které je načítají.
- Testy `tests/HistorieKomunikacePresenterTest.php`,
  `tests/e2e/specs/kontakt.spec.mjs` a `tests/e2e/specs/email.spec.mjs`. Dnes
  počítají s otevřenou nejnovější zprávou a se zprávami přímo v sekci.
- Bez položky pro stránku Novinky, i když ji issue uvádí: zadavatel rozhodl, že
  sbalení sekce oznamovat nepotřebuje.
- Presenter, model, databáze, oprávnění a API zůstávají beze změny.
