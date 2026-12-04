# Podklady pro registraci v katalogu DokuWiki

**Nevydaný numerický kandidát v1.0.0 je pouze pro izolovanou akceptaci.** Návod a odkazy níže nadále popisují publikovanou stabilní v0.8.2; v1.0.0-rc.1 je starší prerelease. Nevydávejte ani neinstalujte vývojový ZIP na produkci. Postup testovací instalace viz [aktualizace](AKTUALIZACE.cs.md).

**Čeština** | [English](CATALOG.md)

[Úvod](../README.md)

Registrace zatím neproběhla.

## Před registrací

- Ověřit zveřejněný instalační ZIP a jeho SHA-256.
- Ověřit skutečné připojení ChatGPT na izolované wiki a dokončit nezávislou bezpečnostní kontrolu.
- Ověřit dostupnost ID mcpoauth v katalogu.
- Použít účet správce projektu na dokuwiki.org a vytvořit stránku plugin:mcpoauth podle aktuální šablony katalogu.
- Doplnit kontaktní e-mail pouze se souhlasem správce, nahrát veřejnou ikonu nebo anonymizovaný screenshot z testovací wiki.

## Návrh metadat

Následující návrh veřejné katalogové stránky je anglický pro mezinárodní katalog:

```text
====== MCP OAuth Plugin ======

---- plugin ----
description: Connect DokuWiki to ChatGPT over MCP and OAuth with read access and explicitly restricted writes.
author     : Boym323
type       : admin
lastupdate : 2026-12-03
depends    : mcp
tags       : mcp, oauth, api, ai, authentication
downloadurl: https://github.com/Boym323/dokuwiki-mcp-oauth/releases/download/v0.8.2/mcpoauth-v0.8.2.zip
sourcerepo : https://github.com/Boym323/dokuwiki-mcp-oauth
bugtracker : https://github.com/Boym323/dokuwiki-mcp-oauth/issues
----

Current v0.8.2 documentation; verify the published stable release before installation. Requires PHP 8.4 and the original MCP plugin. Each hosting environment requires separate validation.

Documentation: [[https://github.com/Boym323/dokuwiki-mcp-oauth|Čeština]] · [[https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/README.en.md|English]]
```

Odkaz ke stažení musí směřovat na skutečný release ZIP s Composer závislostmi, nikoli na automatický archiv zdrojového kódu. Pole lastupdate musí odpovídat datu v plugin.info.txt. DokuWiki porovnává datum, nikoli semantickou verzi; dvě vydání ve stejný den nerozliší automatickou aktualizací. Datum uměle neposouváme. Při vydání ve stejný den použijte sémantický aktualizátor MCP OAuth nebo ruční aktualizaci ověřeným ZIP.

Ikona: [logo.svg](../logo.svg). Katalogový náhled zůstane výchozí, dokud nebude veřejný katalogový záznam doplněn.

Reference: https://www.dokuwiki.org/plugins
