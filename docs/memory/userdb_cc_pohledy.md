---
name: UserDB pohledy čestného členství
description: Režim SQL SECURITY při nahrazování pohledů CC.
metadata:
  type: project
---

Pohledy `cc`, `cc_druzstvo` a `cc_nahled` mají používat `SQL SECURITY INVOKER`. Sjednocení podle `cc` upřesnil zadavatel při práci na #374 dne 27. 11. 2026.

**Why:** [Rozbor #336](https://github.com/HKFree/UserDB/issues/336) doložil z produkčního `SHOW CREATE VIEW`, že `cc` používal `INVOKER` a zbývající dva pohledy používaly `DEFINER`. MariaDB při `CREATE OR REPLACE VIEW` bez výslovného režimu použije `DEFINER`. Test `testViewsUseInvokerSecurity` před sjednocením potvrdil tento rozdíl v místní databázi.

**How to apply:** V migraci uveď `SQL SECURITY INVOKER` výslovně u všech tří pohledů. Čtenář potřebuje přístup k pohledu a potřebným sloupcům podkladových tabulek. Oprávnění externích čtenářů ověř podle nasazení.
