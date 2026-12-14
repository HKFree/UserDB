---
name: Textová verze e-mailů
description: Odkazy v automaticky vytvořeném textu zprávy Nette Mail.
metadata:
  type: reference
---

# Odkazy v textové verzi e-mailu

V `nette/mail` připnutém v projektu vytváří `Message::setHtmlBody()` také textovou verzi,
pokud je původní tělo prázdné. `buildText()` připojí k popisku odkazu jeho cíl v úhlových
závorkách. I za tlačítkem s popiskem „ANO“ tak bude v `getBody()` celá URL. Je-li URL
zároveň popiskem, vyskytne se v textu dvakrát. Při kontrole kopií a historie ověřuj
i textovou verzi. Ověřeno 14. 12. 2026 čtením `vendor/nette/mail/src/Mail/Message.php`.
