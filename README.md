# DokuWiki MCP OAuth

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


<img src="logo.svg" alt="Logo MCP OAuth" width="96" height="96">

**Čeština** | [English](README.en.md)

**Historická ověřená základna: [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0) (7. 12. 2026).** Nezávislý odborný audit a část provozní akceptace zůstávají otevřené.

[Vydání](https://github.com/Boym323/dokuwiki-mcp-oauth/releases) · [Automatické testy](https://github.com/Boym323/dokuwiki-mcp-oauth/actions) · [Přehled změn](docs/CHANGELOG.md)

Rozšíření umožňuje připojit ChatGPT přímo k DokuWiki přes HTTPS a OAuth s PKCE, bez tunelu nebo dalšího serveru či kontejneru. Cílové prostředí je DokuWiki Mort a PHP 8.4. Původní plugin MCP a běžné přihlašování do wiki zůstávají zachovány.

## Rychlé nastavení

1. Nainstalujte nejnovější ověřený stabilní release ZIP obsahující závislosti Composeru, nikoli automatický archiv zdrojového kódu.
2. Otevřete Administrace → MCP OAuth.
3. Zadejte veřejnou HTTPS adresu wiki, přesnou URL zpětného volání z ChatGPT, existující neadministrátorský účet MCP a přenositelné úložiště @data/mcpoauth (nebo externí soukromý adresář).
4. Průvodce vytvoří OAuth klienta, RSA a šifrovací klíče a získá nebo vytvoří nativní token. Tajný klíč klienta bezpečně uložte při jeho jednorázovém zobrazení.
5. Připojte ChatGPT nejprve pouze pro čtení.

SSH není potřeba, pokud PHP může vytvořit soukromý adresář a zapsat konfigurační ukazatel. Pro @data/mcpoauth je nutný zákaz HTTP přístupu k celé datové složce před generováním klíčů. Existující konfigurace se nepřepisuje. Reverse proxy může vyžadovat nastavení.

## Dokumentace

[Kompletní rozcestník](docs/README.md) · [Přispívání](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/CONTRIBUTING.md) · [Podpora](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SUPPORT.md) · [Bezpečnost](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SECURITY.md) · [Pravidla spolupráce](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/CODE_OF_CONDUCT.md)

Administrace pluginu se automaticky zobrazuje v češtině nebo angličtině podle jazyka wiki; ostatní jazyky používají angličtinu. [Podklady pro registraci v katalogu](docs/CATALOG.cs.md) jsou připravené, registrace zatím neproběhla.

| Návod | Obsah |
|---|---|
| [Průvodce bez SSH](docs/PRUVODCE.cs.md) | Aktuální průvodce instalací a administrací |
| [Instalace na Synology](docs/INSTALACE.cs.md) | Předpoklady, alternativní ruční konfigurace, reverse proxy, kontroly a odstavení |
| [Připojení ChatGPT](docs/CHATGPT.cs.md) | OAuth formulář, autorizace, test čtení a zápisu |
| [Přenositelné úložiště a migrace](docs/MIGRACE.cs.md) | Přesun na jiný hosting při zachování domény |
| [Aktualizace přímo z DokuWiki](docs/AKTUALIZACE.cs.md) | Ověřené aktualizace z GitHubu a obnova kódu |
| [Správa příloh](docs/MEDIA.cs.md) | 53 formátů, MIME, ACL, limity, import/export a DSM |
| [Diagnostika a provoz](docs/DIAGNOSTIKA.cs.md) | Chybové stavy, údržba, hlášení problémů |
| [Připravenost v1.0.0](docs/RELEASE_READINESS.cs.md) | Akceptační brány, matice a rizika |

## Funkce a bezpečnost

- HTTPS a OAuth PKCE S256, jeden registrovaný klient a neadministrátorský účet MCP; nativní ACL zůstává rozhodující.
- Čtení stránek, historie a vyhledávání; volitelný zápis s revizí a hashem, explicitní mazání stránky se samostatným grantem.
- Správa příloh, historie, inventář, digest, preflight, kopie a explicitní neatomický přesun bez přepisu; ACL, formát a preconditions platí vždy.
- 53 podporovaných nativních a 17 streamovaných formátů; diskový režim 32–512 MiB je opt-in konfigurační limit, nikoli garantovaná kapacita klienta. Bufferovaný import typicky 8 MiB (vybrané formáty až 12 MiB při dostatečné paměti), Base64 z modelu 64 KiB, picker 1–4 MiB podle workerů. Podrobnosti viz [média](docs/MEDIA.cs.md).
- Privátní klíče, SQLite a staging; chráněné datové cesty, metadata-only monitoring s retencí 30 dnů, ověřované aktualizace a rollback kódu.

[Architektura](docs/ARCHITECTURE.cs.md) · [43 nástrojů a scopes](docs/API.cs.md) · [Model hrozeb](docs/THREAT_MODEL.cs.md) · [Monitoring](docs/MONITORING.cs.md)

## Ověření a aktualizace

Vydaná **v1.0.0** odpovídá commitu `db09e634ea2d13685765e2193cce1e02f54941d0`. [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953037) a [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953072) prošly 7/7 úlohami, včetně ověření instalačního ZIPu a manifestu 528 souborů. PHP 8.4/8.5 a Nginx/FPM jsou ověřeny v izolovaném CI, Apache cílenou sondou. Základní živé kontroly verze 1.0.0 doloženy při nasazení správce; nejde o úplnou akceptaci dalších hostingů, klientských přenosů ani nezávislý audit. Viz [kompatibilita](docs/COMPATIBILITY.cs.md) a [stav akceptace](docs/RELEASE_READINESS.cs.md).

Při přechodu z v0.8.0 na v0.8.2 použijte povinný mezikrok v0.8.1. Ověřte ZIP a SHA-256, zálohujte, odstavte provoz, restartujte všechny PHP workery a proveďte vlastní akceptaci. [Postup aktualizace](docs/AKTUALIZACE.cs.md).

## Vývoj a historie

[Pravidla repozitáře](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/AGENTS.md) · [Testování](docs/TESTING.cs.md) · [Vydávání](docs/RELEASING.cs.md) · [Roadmapa](docs/ROADMAP.cs.md) · [Changelog](docs/CHANGELOG.md). Podrobnosti starších iterací jsou v changelogu, návodech a [historické revizi README](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/b77bee1c0a425bd22c7c7aa8c7adf9734a52fc76/README.md).

Původní [MCP plugin](https://github.com/cosmocode/dokuwiki-plugin-mcp), [OAuth knihovna](https://oauth2.thephpleague.com/), [specifikace MCP autorizace](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization). Kód tohoto projektu, k němuž má správce distribuční práva, je licencován pod [GNU GPL verze 2](docs/LICENSE.txt) (`GPL-2.0-only`). Distribuované knihovny si ponechávají vlastní licenční oznámení v `vendor/`; viz [inventář třetích stran](docs/THIRD_PARTY.json). Původní MCP a DokuWiki se instalují samostatně pod jejich vlastními licencemi. Toto ustanovení nepřevádí práva třetích stran. Vydání je veřejné; úplné potvrzení distribučních práv a registrace v katalogu zůstávají otevřené. Ověření původu a instalačního ZIP viz [brány vydání](docs/RELEASE_READINESS.cs.md).
