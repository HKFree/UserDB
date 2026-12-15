# OpenSpec v UserDB

[OpenSpec](https://openspec.dev/) použij, když měníš už popsané chování nebo
potřebuješ předem ujasnit rozdíly mezi rolemi, stavy či chybovými větvemi.
U překlepu, čistého refaktoringu nebo drobné opravy mimo specifikace stačí
běžný [postup práce](../AGENTS.md#postup-práce).

## Od issue k návrhu

V kořeni repozitáře spusť `flox activate`. CLI i konfiguraci máš v projektu.
V `openspec/specs/` najdeš platné požadavky. Samostatný adresář `specs/`
v kořeni slouží evidenci bezpečnostních nálezů.

Změnu pojmenuj jako [větev](../AGENTS.md#název-větve-a-worktree) bez předpony.
Například větev `orca/123-upravit-prava-ap` dává změnu `123-upravit-prava-ap`.
Číslo issue pak spojuje návrh s větví, PR i archivem, kde archivace před název
přidá datum.

```sh
openspec list --specs
zmena=123-upravit-prava-ap
openspec new change "$zmena"
openspec instructions proposal --change "$zmena"
```

`instructions` vypíše pokyny a šablonu. V `openspec/changes/<změna>/` napiš
do `proposal.md` důvod, rozsah a odkaz na GitHub issue. Stejně si vyžádej
pokyny pro `specs`, `design` a `tasks`. V `specs/<oblast>/spec.md` popiš každý
požadavek s klíčovým slovem `MUST` nebo `SHALL` a přidej scénář s `WHEN`
a `THEN`. Do `design.md` napiš zvolený postup a do `tasks.md` úkoly včetně
testů. Před implementací spusť `openspec validate "$zmena" --strict`.

## Od scénářů k PR

Začni testem, který bez změny selže. Po implementaci projdi každý scénář
a porovnej očekávaný výsledek s testem nebo ruční kontrolou. Odškrtni splněné
úkoly a spusť [kontroly UserDB](../AGENTS.md#příkazy). Příkaz `validate`
kontroluje strukturu specifikace. Shodu s aplikací prokazují výsledky scénářů.
Například u [příznaků AP](https://github.com/HKFree/UserDB/issues/369) ověřuje
[`ApiPresenterTest`](../tests/ApiPresenterTest.php) v `testAreasReturnsApFlagsAsJsonBooleans`
hodnoty `true` i `false` a v `testPresenterRestriction` odmítnutí přístupu s HTTP 403.

```sh
openspec validate "$zmena" --strict
openspec archive "$zmena"
openspec validate --all --strict
openspec validate --archived --strict
```

Bez terminálu potvrď archivaci přidáním `--yes` k příkazu `archive`.
Zkontroluj změny v `openspec/specs/` a přesun návrhu do `openspec/changes/archive/`.
Obojí patří do stejného PR jako kód. V části **Co a proč** odkaž na specifikaci
a archivovaný návrh. Pokud PR dokončuje issue, přidej `Closes #N`. V části
**Ověření** přiřaď výsledky testů ke scénářům.

V záložce **Checks** otevři samostatnou kontrolu **OpenSpec**. V logu najdeš
zvlášť výsledek pro platné specifikace, dokončení úkolů v archivu a pravidla
návrhu. Stejné testy spustíš ve Floxu příkazem
`vendor/bin/tester -C -o tap tests/OpenSpecTest.php`. Jsou i v celé sadě testů.

Příkladem je [issue #381](https://github.com/HKFree/UserDB/issues/381),
[návrh](../openspec/changes/archive/2026-12-14-pridat-openspec/proposal.md),
[specifikace](../openspec/specs/openspec/spec.md) a [test](../tests/OpenSpecTest.php).
