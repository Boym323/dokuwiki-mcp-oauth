# DokuWiki MCP OAuth

**Čeština** | [English](README.en.md)

**Stav: v0.2.7 – předběžná verze, zatím neschválená pro produkci.**

[Vydání](https://github.com/Boym323/dokuwiki-mcp-oauth/releases) · [Automatické testy](https://github.com/Boym323/dokuwiki-mcp-oauth/actions) · [Přehled změn](docs/CHANGELOG.md)

Rozšíření umožňuje připojit ChatGPT přímo k DokuWiki přes HTTPS a OAuth s PKCE, bez tunelu nebo dalšího serveru či kontejneru. Cílové prostředí je DokuWiki Mort a PHP 8.4. Původní plugin MCP a běžné přihlašování do wiki zůstávají zachovány.

![Logo MCP OAuth](logo.svg)

## Rychlé nastavení

1. Nainstalujte ZIP z vydání v0.2.7 obsahující závislosti Composeru, nikoli automatický archiv zdrojového kódu.
2. Otevřete Administrace → MCP OAuth.
3. Zadejte veřejnou HTTPS adresu wiki, přesnou URL zpětného volání z ChatGPT, existující neadministrátorský účet MCP a přenositelné úložiště @data/mcpoauth (nebo externí soukromý adresář).
4. Průvodce vytvoří OAuth klienta, RSA a šifrovací klíče a získá nebo vytvoří nativní token. Tajný klíč klienta bezpečně uložte při jeho jednorázovém zobrazení.
5. Připojte ChatGPT nejprve pouze pro čtení.

SSH není potřeba, pokud PHP může vytvořit soukromý adresář a zapsat konfigurační ukazatel. Pro @data/mcpoauth je nutný zákaz HTTP přístupu k celé datové složce před generováním klíčů. Existující konfigurace se nepřepisuje. Reverse proxy může vyžadovat nastavení.

## Dokumentace

Administrace pluginu se automaticky zobrazuje v češtině nebo angličtině podle jazyka wiki; ostatní jazyky používají angličtinu. [Podklady pro registraci v katalogu](docs/CATALOG.cs.md) jsou připravené, registrace zatím neproběhla.

| Návod | Obsah |
|---|---|
| [Průvodce bez SSH](docs/PRUVODCE.cs.md) | Doporučený postup pro v0.2.7 |
| [Instalace na Synology](docs/INSTALACE.cs.md) | Předpoklady, alternativní ruční konfigurace, reverse proxy, kontroly a odstavení |
| [Připojení ChatGPT](docs/CHATGPT.cs.md) | OAuth formulář, autorizace, test čtení a zápisu |
| [Přenositelné úložiště a migrace](docs/MIGRACE.cs.md) | Přesun na jiný hosting při zachování domény |
| [Aktualizace přímo z DokuWiki](docs/AKTUALIZACE.cs.md) | Ověřené aktualizace z GitHubu a obnova kódu |
| [Diagnostika a provoz](docs/DIAGNOSTIKA.cs.md) | Chybové stavy, údržba, hlášení problémů |

## Architektura a bezpečnost

- Samostatný plugin mcpoauth využívá původní MCP a knihovnu league/oauth2-server 9.5.0.
- Jeden registrovaný OAuth klient a jeden vybraný neadministrátorský účet. Přesná URL zpětného volání, žádné zástupné znaky ani veřejná dynamická registrace.
- Metadata RFC 8414 a RFC 9728, PKCE S256, jednorázové autorizační kódy, časově omezené tokeny a rotace obnovovacích tokenů s detekcí opakovaného použití.
- Souhlas prostřednictvím existující relace DokuWiki, ochrana CSRF a kontrola identity core_whoAmI. Původní token se nepředává OAuth klientovi; platí ACL DokuWiki.
- Klíče a stav tokenů v neveřejném externím nebo chráněném datovém adresáři, mimo repozitář. HTTPS, kontrola Host a Origin. Provozovatel musí nastavit limity požadavků a omezit citlivé logování na reverse proxy.
- Rozsahy wiki:read a wiki:write; výchozí režim pouze pro čtení. Zápis jen pro výslovně povolená ID stránek s kontrolou revize a hashe. Blokování prázdných zápisů, administračních nástrojů, přesunu a mazání. Audit zápisů bez obsahu a tajných údajů.
- Průvodce umožňuje výměnu tajného klíče, odvolání současných tokenů a lokální diagnostiku.

## Ověření a podmínky nasazení

Předchozí testy v [CI č. 42](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46652264534) prošly na izolované DokuWiki Mort a PHP 8.4, včetně původního OAuth/MCP toku a administračního průvodce. Nové sestavení navíc testuje přenositelné úložiště a přesun wiki. Sestavení vytváří instalační ZIP se závislostmi, lock souborem a SHA-256.

Skutečné připojení ChatGPT a nasazení na Synology zatím nejsou ověřeny. Před produkčním použitím proveďte nezávislou bezpečnostní kontrolu, test discovery, souhlasu, obnovy tokenu a MCP volání na izolované wiki; ověřte ACL, odmítnutí zakázaného zápisu a historii revizí. Úspěšné tools/list samo nestačí.

## Reference

- [Původní MCP plugin](https://github.com/cosmocode/dokuwiki-plugin-mcp)
- [OAuth knihovna](https://oauth2.thephpleague.com/)
- [Autentizace ChatGPT](https://developers.openai.com/plugins/build/auth)
- [Specifikace MCP autorizace](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization)
- [Referenční fork (není bezpečný pro nasazení bez úprav)](https://github.com/NFAcz/dokuwiki-plugin-mcp)

Režim zápisu do celé wiki: povolte omezený zápis a zadejte samotnou `*` do seznamu stránek. Nadále platí ACL účtu MCP a zákaz mazání. Změna odvolá současné OAuth tokeny.
