# Proposal

## Why

Po ukončení původního portálu potřebují přihlášení uživatelé místo, kde mohou změnit vlastní heslo. Viz [#392](https://github.com/HKFree/UserDB/issues/392).

## What Changes

- Z nabídky účtu se otevře formulář pro změnu vlastního hesla.
- Po ověření současného hesla se uloží nové údaje, zruší mobilní tokeny a zaznamená změna.
- Uživatel dostane potvrzení na webu a na hlavní e-mail.

## Capabilities

### New Capabilities

- `vlastni-heslo` pokrývá přístup, validaci a důsledky změny.

### Modified Capabilities

Žádné.

## Impact

Změna se týká webu, modelů účtu, tokenů a historie a odesílání pošty. Zachovává schéma, mobilní API, aktivaci i externí synchronizaci.
