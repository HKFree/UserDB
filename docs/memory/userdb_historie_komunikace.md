---
name: Zprávy účastníkům a interní zprávy
description: Která role adresáta rozhoduje o zápisu do historie účastníka.
metadata:
  type: feedback
---

# Zprávy účastníkům a interní zprávy

Dne 14. 12. 2026 zadavatel u #360 potvrdil, že historie patří zprávám
určeným příjemci jako účastníkovi.

**Why:** Jeden člověk může být účastníkem i správcem. Od #354 dostává rozhodnutí
o čestném členství jen navrhovatel. Oprávnění k jeho osobním údajům nezakládá
oprávnění k údajům o člověku, kterého navrhl.

**How to apply:** Při přidávání dalšího způsobu odesílání rozlišuj účel
zprávy. Interní SMS pro správce a rozhodnutí o cizí žádosti zůstávají mimo historii.
Účastníkovi, který navrhl vlastní čestné členství, patří jeden záznam.
Ověřeno 14. 12. 2026 testy `MessageFormPresenterTest` a
`SpravaCcNotificationPresenterTest` nad lokální databází.

## Názvosloví

**Why:** Účastník, člen a uživatel označují různé role téže osoby.
**How to apply:** Pro detail osoby a zprávu jednotlivci používej „účastník“.
Při popisu členství a hromadných zpráv pro aktivní členy AP zůstává „člen“.
„Uživatel“ je účet v systému, například při přihlašování a správě oprávnění.
Ověřeno 14. 12. 2026 podle [rozhodnutí o pojmech](https://github.com/HKFree/UserDB/issues/343)
a [sjednocení textů](https://github.com/HKFree/UserDB/pull/346).
