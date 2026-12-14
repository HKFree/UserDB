# OpenSpec ve vývojovém prostředí UserDB

## Why

Podle [zadání #381](https://github.com/HKFree/UserDB/issues/381) chceme
před implementací zachytit očekávané chování a při review ho porovnat s výsledkem.
Vývojáři k tomu potřebují stejný nástroj a společná pravidla v každém worktree.

## What Changes

- Zpřístupníme příkaz `openspec` ve Floxu bez globální instalace a s vypnutou telemetrií.
- Do pokynů pro návrh změny doplníme kontext UserDB a vazbu na GitHub issue.
- Na scénářích této změny ukážeme ověření a archivaci.

## Capabilities

### New Capabilities

- `openspec` pokrývá spuštění CLI a načtení projektových pravidel.

## Impact

Změna se týká vývojového prostředí, testů a dokumentace. Chování aplikace i API zůstává stejné.
