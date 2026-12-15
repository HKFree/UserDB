# Úkoly

## 1. Testy, které bez změny selžou

- [x] 1.1 V `tests/HistorieKomunikacePresenterTest.php` ověřit, že panel sekce nemá atribut `open`, žádná `.kn-zprava` nemá `open`, hlavička ukazuje „21 záznamů“ a u účastníka bez komunikace jen nadpis bez počtu. Ověřit, že nad současným kódem test selže (`flox activate -s -- vendor/bin/tester -C tests/HistorieKomunikacePresenterTest.php`).
- [x] 1.2 V `tests/e2e/specs/kontakt.spec.mjs` a `email.spec.mjs` popsat scénáře: sbalená sekce po načtení, rozbalení a sbalení myší, Enter a mezerníkem, zprávy sbalené po rozbalení, Zapsat kontakt u sbalené sekce myší i klávesnicí, chyba v zápisu znovu ukáže okno, stránkování a uložení kontaktu skončí rozbaleným panelem s cílem. Lokátory zpráv přepsat na `.kn-zprava`. Ověřit, že nad současným kódem selžou (`scripts/userdb_e2e.sh specs/kontakt.spec.mjs specs/email.spec.mjs`).

## 2. Šablona a styly

- [x] 2.1 Přestavět `app/templates/Uzivatel/komunikace.latte` podle design.md: obal `#komunikace` s přístupným názvem, tlačítko a dialog před panelem `<details class="... log-panel">`, `<summary>` s nadpisem a počtem, zprávy bez `open => $iterator->first`. Ověřit průchodem testu z 1.1 a `flox activate -- vendor/bin/latte-lint app`.
- [x] 2.2 Ve `www/css/screen.css` umístit tlačítko do hlavičky, rezervovat mu místo v `<summary>`, upravit výšku hlavičky na bodech zlomu, kde tlačítko povyroste (767 px a 690 px), a přenést zvýraznění cíle kotvy na panel. Barvy jen jako `var(--udb-…)`. Zvýšit `?v` u `screen.css` v `@layout.latte` i `SelfService/confirmEmail.latte`. Ověřit `ThemeTokensTest` a `AssetVersionsTest`.

## 3. Otevření podle odkazu

- [x] 3.1 V bloku zápisu kontaktu ve `www/js/main.js` otevírat panel při kotvě na sekci nebo záznam v ní, po načtení i při `hashchange`, a zavírat jen ostatní `.kn-zprava`. Zvýšit `?v` u `main.js`. Ověřit průchodem e2e testů z 1.2 včetně návratu po uložení kontaktu.

## 4. Ověření celku

- [x] 4.1 Pustit všechny čtyři kontroly z AGENTS.md a celé `scripts/userdb_e2e.sh`. Výstupy uložit do hlášení.
- [x] 4.2 Prohlédnout detail ve vestavěném prohlížeči Orcy na šířce 1280 px a 375 px s mobilním user agentem, ve světlém i tmavém vzhledu: 20021 (více stránek), 20017 (jeden záznam s dlouhým textem), 20028 (bez komunikace), ovládání klávesnicí a viditelné zaměření, konzole bez chyb, žádná chyba Tracy. Jako správce bez přístupu (20002) ověřit, že sekce chybí.
- [x] 4.3 Ke každému scénáři ze `specs/komunikace-ucastnika/spec.md` přiřadit v hlášení test nebo ruční kontrolu a pustit `openspec validate 384-komunikace-sbalena --strict`.
- [x] 4.4 Nechat změnu zkontrolovat druhým modelem podle AGENTS.md, platné nálezy opravit testem napřed a kontroly pustit znovu.

## Workflow follow-up

- Po schválení archivovat změnu (`openspec archive 384-komunikace-sbalena --yes`)
  a ověřit `openspec validate --all --strict` a `openspec validate --archived --strict`.
- Archiv a nová specifikace `openspec/specs/komunikace-ucastnika/` jdou do
  stejného PR jako kód. Popis PR s `Closes #384`, issue dostane štítek `má PR`.
