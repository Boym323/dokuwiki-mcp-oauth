# Připravenost stabilního vydání v1.0.0

**Čeština** | [English](RELEASE_READINESS.en.md)

[Úvod](../README.md) · [Bezpečnost](../SECURITY.md) · [Katalog](CATALOG.cs.md)

## Výchozí stav (3. 12. 2026)

Produkční baseline v0.8.0, main 9bda5f81f02845e7ff9b8df8dd9e79f078f1da80, [CI 47148183774](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47148183774) success. Mort 2026-07-14c/PHP 8.4 v CI a základní akceptace na Synology DSM. První monitoring v administraci: 11 požadavků, 0 chyb, 3 úspěšné výhradní zámky; pouze malý vzorek, nikoli zátěžový test. Předchozí izolované testy obsahují 128 MiB STL s omezením PHP paměti 32 MiB, OAuth rotaci, migraci, rollback, Chromium a bezpečnostní regrese. Nezaměňovat tento test s reálným přenosem přes klienta ani s nezávislou revizí. Větev stabilizace ponechává VERSION 0.8.0; není instalačním vydáním.

## Brány pro vydání

Každá brána potřebuje konkrétní důkaz (commit/CI, sanitizovaný protokol, testovací prostředí, datum, výsledek). Nepoužívat produkční tajemství. PASS na jiné revizi nepřenášet automaticky na kandidáta. Před zveřejněním vlastník schválí uzavření nebo explicitní omezení všech relevantních bran; nezávislý audit a bezpečnostní blokery nelze nahradit pouhým souhlasem.

| Brána | Stav této etapy | Akceptační kritérium |
|---|---|---|
| G1 nezávislý bezpečnostní audit | Otevřeno | Nezávislý auditor, přesný kandidát, zpráva, opravy kritických/vysokých nálezů a opakovaný test; schválené zbytkové riziko |
| G2 zátěž a odolnost | Rozšířené testy připraveny, CI neověřeno při vytvoření | Integrita přijatých auditních záznamů při souběhu, žádné poškození wiki či ACL; reálný 128 MiB přenos, souběh HTML a MCP, přerušení, cleanup, timeout; naměřené p50/p95/p99, RAM, disk, chyby a konflikty |
| G3 kompatibilita | Mort c + PHP 8.4 historická baseline; PHP 8.5 jednotková matice přidána | PASS na přesných verzích v publikované matici, oddělit unit a end-to-end. Média nepovolovat na neprověřeném DokuWiki |
| G4 další hosting | Otevřeno | Izolovaná instalace a E2E pod skutečným PHP-FPM na dalším hostingu (návrh Debian/LXC + Nginx, následně Apache); TLS, všechny aliasy, ACL, guard, import/export a restart |
| G5 záloha/obnova/migrace | Nový offline backup/restore test připraven | Hash a oprávnění conf/data, integrita SQLite, čtení, refresh a revizní zápis po obnově; odmítnutí starého tokenu po rotaci; skutečný hosting samostatně |
| G6 stabilita MCP | Přidán kontrakt názvů a scopes | Všech 32 kombinací grantů, discovery/schema, private tools, kódy chyb, nezměněný resource URI; skutečný ChatGPT fileParams a export, negativní ACL, kompatibilita upgrade/rollback |
| G7 veřejný katalog | Návrh metadat existuje; otevřeno | Vlastník schválí licenci a ověří práva závislostí/distribuce, bezpečný kontakt, volné ID, aktuální katalogovou šablonu, anonymizovaný screenshot, SHA-256 veřejného ZIP, datum plugin.info.txt; registrace až po schválení |

## Matice kompatibility (rozsah, ne tvrzení o nové podpoře)

| Prostředí | Úroveň |
|---|---|
| Ubuntu CI, PHP 8.4, Mort 2026-07-14c + připnutý upstream | Historicky E2E PASS v0.8.0; nový kandidát vyžaduje CI |
| Ubuntu CI, PHP 8.5 | Plánovaný unit/knihovní test v nové matici; E2E zatím neověřeno |
| Synology DSM / PHP 8.4 / Web Station | Živá základní akceptace v0.8.0; výkon, skutečný klientský přenos, retence a obnova otevřené |
| Debian/LXC, Nginx + PHP-FPM | Návrh druhého hostingu, neověřeno |
| Apache + PHP-FPM | Návrh dalšího testu, neověřeno |
| Jiná vydání DokuWiki | Neověřena; současný exact-version guard médií zachovat |

## Rizika a první interní kontrola

Tento přehled je kontrola vybraných zdrojových cest, nikoli nezávislý audit ani kompletní penetrační test.

| ID | Riziko / pozorování | Opatření |
|---|---|---|
| R1 | Zpřístupnění soukromého state_dir alternativním HTTP aliasem | Ověřit proxy i backend s netajnými kontrolními soubory před kopírováním dat; fail-closed runtime guard nestačí na všechny aliasy |
| R2 | Starší záloha může obnovit odvolané tokeny | Izolovaná offline obnova, neprovozovat klon současně; vyhodnotit revokaci/rotaci při obnově zastaralého stavu |
| R3 | Zámky, přerušení nebo plný disk mohou způsobit neúplné operace/logy | Best-effort audit, re-read před opakováním; nový test souběhu, oddělení nedokončeného řádku, staging a cleanup testy |
| R4 | Limit pickeru závisí na obou workerech a klientovi | Na DSM doložen rozpor 1 MiB v admin vs 4 MiB proxy; změřit jednotlivé PHP procesy a reálný export 1–4 MiB |
| R5 | Zneužití oprávnění nebo importu | Zachovat scope/ACL, preconditions, explicitní potvrzení, no redirect, veřejný IPv4 a kontrolu formátu; nezávisle testovat SSRF, OAuth, XSS, update a souběhy |
| R6 | Nejasná licence veřejného repozitáře | Běžné soubory LICENSE/COPYING nebyly při kontrole nalezeny; ověřit práva autorů a závislostí, licenci musí schválit vlastník |
| R7 | Důvěra v GitHub release a CI | Kontrola SHA-256 a manifestu, minimalizace oprávnění, ověření původu artefaktu; nezávislá revize release řetězce |
| R8 | Audit není úplný bezpečnostní log | Měří jen autentizované požadavky a vybrané nativní zámky, při souběhu může vynechat záznam; neměřit chybovost celého provozu z těchto dat |

## Postup akceptace

Zátěž provádět výhradně v izolované kopii s umělými daty. Začít s 1, 4 a 8 souběžnými klienty; zátěžový profil a přijatelné mezní hodnoty latence a ztrát monitoringu dohodnout před měřením. Měřit i vypnutý monitoring jako srovnávací základ. Zkoušet nízkou paměť, výpadek provideru, nedostatek disku, lock timeout, poškozený/hashově neshodný soubor a ACL odmítnutí. Pro obnovenou wiki zkontrolovat stejné veřejné URL, native identity, ochranu všech datových aliasů, SQLite a oprávnění; žádné skutečné tokeny v protokolu.

Před označením 1.0.0 za stabilní vyřešit otevřené brány, upravit VERSION, dvojjazyčný changelog, veřejné instalační návody a release workflow jako samostatnou změnu. Do té doby nevydávat stabilní 1.0.0.
