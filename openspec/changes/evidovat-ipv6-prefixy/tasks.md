# Tasks

U každého úkolu nejdřív test, který bez změny selže.

## 1. Základ

- [x] 1.1 Hodnotový objekt prefixu: rozbor, zkrácený tvar, adresa sítě s nabídkou opravy, obsahuje, nadřazený a podřízené rozsahy. Test bez databáze pokryje scénáře požadavku „Zápis a tvar prefixu“ včetně neplatných zápisů.
- [x] 1.2 Migrace tabulky `IPv6Prefix`, model, parametr `ipv6PovoleneRozsahy` ve třech konfiguracích, registrace služeb. Databázový test: unikátní index, právě jeden vlastník, `ContainerTest` a `MigrationsDatabaseTest` projdou.
- [x] 1.3 Služba s pravidly: délka úrovně, povolené rozsahy, nadřazený záznam, duplicita v databázi i ve formuláři, obsazenost, nejbližší volný blok. Databázový test pro každé pravidlo.

## 2. Oblast

- [x] 2.1 Oddíl s prefixy na stránce oblasti a formulář prefixů oblasti. Presenter test: scénáře požadavku „Prefixy oblasti“ (uložení, cizí správce 403, kolize, prázdný stav) a „Prefix oblasti se subnety“.

## 3. AP

- [x] 3.1 Řádky subnetů ve formuláři AP a tabulka na detailu AP. Presenter test: scénáře požadavku „Subnety AP“, „Subnet s přidělenými prefixy“, „Prázdný subnet“ a „Přesun AP se subnety“.
- [x] 3.2 Tlačítko návrhu volného `/48` ve formuláři AP. Presenter test: návrh, dva návrhy po sobě, není z čeho navrhnout.

## 4. Člen

- [x] 4.1 Řádky prefixů ve formuláři člena a tabulka na detailu člena. Presenter test: scénáře požadavku „Prefixy člena“ včetně čtyř zápisů z příkladu v issue.
- [x] 4.2 Tlačítko návrhu volného `/56`. Presenter test: scénáře požadavku „Návrh volného bloku“.
- [x] 4.3 Presenter test scénáře „Člen cizí oblasti s prefixem v mém subnetu“: oprávnění se nerozšíří.

## 5. Přehled, hledání, historie

- [x] 5.1 Přehled bloků pro prefix oblasti a subnet AP. Presenter test: scénáře požadavku „Přehled bloků“.
- [x] 5.2 Hledání podle IPv6. Presenter test: scénáře požadavku „Hledání podle IPv6“ a že hledání IPv4 a textu dopadne jako dřív.
- [x] 5.3 Zápis do historie a české názvy v `LogTable`. Test: scénáře požadavku „Historie změn IPv6“ a zápis změny prefixu oblasti.
- [x] 5.4 Souběh: uložení duplicity mimo validaci skončí chybou formuláře, ne chybou 500. Test, který kolizi vyvolá vložením řádku mezi validací a uložením nebo přímým voláním ukládací cesty.

## 6. Data, vzhled, dokumentace

- [x] 6.1 Demo data v nové migraci `db/dummy-data` a katalog `docs/userdb_demo_data.md`: oblast bez prefixu, oblast s prefixem, AP bez subnetu, AP se dvěma subnety, prázdný subnet, subnet s několika prefixy, plný subnet, člen bez prefixu, člen se dvěma prefixy, člen jiné oblasti s prefixem v cizím subnetu. `DemoDataPresenterTest` projde.
- [x] 6.2 Styly jen přes proměnné `--udb-…` ve světlém i tmavém vzhledu, zvýšit čísla verzí souborů. `ThemeTokensTest` a `AssetVersionsTest` projdou.
- [x] 6.3 Test v prohlížeči (`tests/e2e/`): správce navrhne členovi volný `/56`, uloží a blok je v přehledu subnetu obsazený.
- [x] 6.4 Položka pro Novinky v `app/novinky/` a oprava nápovědy u hledání, aby zmiňovala IPv6.

## 7. Kontroly

- [x] 7.1 Čtyři kontroly projektu, `openspec validate evidovat-ipv6-prefixy --strict` a `scripts/userdb_e2e.sh`.
- [x] 7.2 Prohlídka stránky oblasti, detailu a formuláře AP, detailu a formuláře člena a přehledu bloků při 1280 a 375 px ve světlém i tmavém vzhledu, bez vodorovného posunu stránky a bez chyb v konzoli.

## 8. Doplněné scénáře po review

- [x] 8.1 Ověřit scénář „Poznámka jen pro toho, kdo smí člena upravit“ na detailu a doplnit kontrolu poznámky v přehledu pro „Člen, kterého nesmím upravit“.
- [x] 8.2 Pokrýt scénář „Nový člen s prefixem“ včetně vrácení změn při chybě a odeslání e-mailů až po uložení.
- [x] 8.3 Odmítnout „Nový člen s prefixem bez práva k AP“ také při práci s řádky formuláře.
- [x] 8.4 Ověřit oprávnění k cílové oblasti pro „Přesun AP do cizí oblasti se subnetem“.
- [x] 8.5 Dohledat člena pro „Adresa s délkou a hostitelskou částí“ a zachovat textové hledání ostatních výrazů.
- [x] 8.6 Pokrýt „Hledání samotného subnetu AP“ a hlášky na hranicích délek prefixů AP a oblasti.

## 9. Dělení prefixů oblastí po proklikání

- [x] 9.1 Povolit oblasti délky /40 a /44 a zachovat /48 pro AP a /56 pro člena.
- [x] 9.2 Odvodit počet podřízených bloků pro přehled, obsazenost a návrh.
- [x] 9.3 Odmítnout překryvy mezi oblastmi i ve výsledných řádcích formuláře.
- [x] 9.4 Zamknout ukládání oblastí před transakcí, ověřit dvěma spojeními čekání a uvolnění zámku.
- [x] 9.5 Zachovat ochranu obsazeného prefixu včetně zákazu rozdělení.
- [x] 9.6 Ověřit oba možné rodiče subnetu a příslušnost k oblasti AP.
- [x] 9.7 Doplnit hledání /44 a rozlišit přesnou shodu od adresy uvnitř prefixu.
- [x] 9.8 Upravit popisek, nápovědu, záhlaví a hlášky oblastí.
- [x] 9.9 Zobrazit adresní plán, souhrn, pruhy a nejbližší volný /40 bez dotazů po řádcích.
- [x] 9.10 Zobrazit rozdělení na 16 dílků, celý a volný blok, neplatný odmítnout s 404.
- [x] 9.11 Propojit Nástroje, oblast, plán, rozdělení a přehled bloků.
- [x] 9.12 Ověřit světlý a tmavý vzhled při 1280 a 375 px, klávesnici a verze stylů.
- [x] 9.13 Přidat novou demo migraci, ověřit ji včetně původních stavů a doplnit katalog.
- [x] 9.14 Aktualizovat návrh řešení a Novinky.
- [x] 9.15 Projít v Playwrightu plán, rozdělení a 16 řádků přehledu, zkontrolovat šířku obou stránek.
