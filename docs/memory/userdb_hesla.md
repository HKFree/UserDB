---
name: Hesla ve formulářích
description: Vliv pravidel délky a ořezávání mezer v Nette na zadání hesla.
metadata:
  type: reference
---

# Hesla ve formulářích

**Why:** Pravidla `Form::Length` a `Form::MaxLength` přidávají poli `maxlength`.
Při vložení delšího hesla by tak server mohl dostat jen jeho začátek.
`addPassword()` navíc načítá `DataLine`, které ořezává mezery. I když server
přečte celé heslo, přibalené `netteForms.js` vyhodnotí samotné mezery jako
prázdné pole.

**How to apply:** Tam, kde záleží na přesném zadání hesla, načti `DataText`,
zkontroluj délku na serveru bez `maxlength` a ověř v prohlížeči, že se na server
dostane celý vstup. Atribut `novalidate` na formuláři vypne i validaci přibaleného
`netteForms.js`. Server musí ověřit všechna pole.

Ověřeno 29. 12. 2026 čtením `TextBase::addRule()`, `TextInput::loadHttpData()`
a `Nette.initForm()` a během `scripts/userdb_e2e.sh specs/heslo.spec.mjs`.
Před přidáním `novalidate` při 51 mezerách hlásil prohlížeč prázdné pole,
po úpravě server odmítl délku stejně jako u 51 písmen.
