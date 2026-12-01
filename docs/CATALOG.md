# Podklady pro registraci v katalogu DokuWiki / DokuWiki catalog submission draft

Registrace zatím neprovedena. / Not submitted yet.

## Před registrací / Before submission

- Ověřit zveřejněný instalační ZIP a jeho SHA-256. / Verify published installation ZIP and SHA-256.
- Ověřit skutečné připojení ChatGPT a nasazení na izolované wiki; dokončit nezávislou bezpečnostní kontrolu. / Validate real ChatGPT connectivity on an isolated wiki and complete independent security review.
- Ověřit dostupnost názvu pluginu mcpoauth v katalogu. / Check whether the plugin ID mcpoauth is available.
- Použít účet správce projektu na dokuwiki.org a vytvořit stránku plugin:mcpoauth podle aktuální šablony katalogu. / Use a maintainer account on dokuwiki.org and create plugin:mcpoauth using the current catalog template.
- Doplnit kontaktní e-mail pouze se souhlasem správce, nahrát veřejnou ikonu nebo anonymizovaný screenshot z testovací wiki. / Add a contact email only with maintainer consent; upload the public icon or a sanitized screenshot from a test wiki.

## Návrh metadat / Proposed metadata

```text
====== MCP OAuth Plugin ======

---- plugin ----
description: Connect DokuWiki to ChatGPT over MCP and OAuth with read access and explicitly restricted writes.
author     : Boym323
type       : admin
lastupdate : 2026-12-01
depends    : mcp
tags       : mcp, oauth, api, ai, authentication
downloadurl: https://github.com/Boym323/dokuwiki-mcp-oauth/releases/download/v0.2.2/mcpoauth-v0.2.2.zip
sourcerepo : https://github.com/Boym323/dokuwiki-mcp-oauth
bugtracker : https://github.com/Boym323/dokuwiki-mcp-oauth/issues
----

Preview release. Requires PHP 8.4 and the original MCP plugin. Tested against DokuWiki Mort in CI; actual ChatGPT connectivity and production hosting require separate validation.

Documentation: [[https://github.com/Boym323/dokuwiki-mcp-oauth|Čeština]] · [[https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/README.en.md|English]]
```

Odkaz ke stažení musí směřovat na skutečný release ZIP s Composer závislostmi, nikoli na automatický archiv zdrojového kódu. Pole lastupdate musí odpovídat datu v plugin.info.txt. DokuWiki porovnává datum, nikoli semantickou verzi; dvě vydání ve stejný den nerozliší automatickou aktualizací. Datum uměle neposouváme. Při vydání ve stejný den proveďte ruční aktualizaci ověřeným ZIP.

The download URL must point to the actual release ZIP including Composer dependencies, not an automatically generated source archive. lastupdate must match the date in plugin.info.txt. DokuWiki compares dates, not semantic versions; releases on the same day are not distinguished by its automatic update check. Do not invent a future release date; use manual installation of a verified ZIP for same-day updates.

Ikona / icon: [logo.svg](../logo.svg). Katalogový náhled zůstane výchozí, dokud nebude veřejný katalogový záznam doplněn. / The catalog thumbnail remains the default until a public catalog entry includes it.

Reference: https://www.dokuwiki.org/plugins
