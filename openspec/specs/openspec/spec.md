# openspec Specification

## Purpose

Vývojáři UserDB mohou připravit a ověřit specifikaci změny ve stejném prostředí, ve kterém spouštějí testy.

## Requirements

### Requirement: OpenSpec v projektovém Floxu

Projektový Flox musí (MUST) poskytovat příkaz `openspec` s vypnutou telemetrií.

#### Scenario: Vývojář nemá globální instalaci OpenSpec

- **WHEN** vývojář v kořeni repozitáře spustí `flox activate -- openspec --version`
- **THEN** příkaz vypíše verzi OpenSpec z projektového prostředí a skončí s kódem 0
- **AND** ve Floxu má proměnná `OPENSPEC_TELEMETRY` hodnotu `0`

### Requirement: Společná pravidla pro návrh změny

Pokyny k návrhu musí (MUST) obsahovat kontext UserDB a pravidlo pro propojení s GitHub issue.

#### Scenario: Vývojář připravuje návrh k issue

- **WHEN** si vývojář ve Floxu vyžádá `openspec instructions proposal` pro novou změnu
- **THEN** pokyny odkazují na `AGENTS.md` projektu UserDB
- **AND** vyžadují v návrhu odkaz na příslušné GitHub issue
