# Připravenost stabilního vydání v1.0.0

**Čeština** | [English](RELEASE_READINESS.en.md)

[Úvod](../README.md) · [Bezpečnost](../SECURITY.md) · [Katalog](CATALOG.cs.md)

## Výchozí stav (3. 12. 2026)

Produkční baseline v0.8.0, main 9bda5f81f02845e7ff9b8df8dd9e79f078f1da80, [CI 47148183774](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47148183774) success. Mort 2026-07-14c/PHP 8.4 v CI a základní akceptace na Synology DSM. První monitoring v administraci: 11 požadavků, 0 chyb, 3 úspěšné výhradní zámky; pouze malý vzorek, nikoli zátěžový test. Předchozí izolované testy obsahují 128 MiB STL s omezením PHP paměti 32 MiB, OAuth rotaci, migraci, rollback, Chromium a bezpečnostní regrese. Nezaměňovat tento test s reálným přenosem přes klienta ani s nezávislou revizí. Větev stabilizace ponechává VERSION 0.8.0; není instalačním vydáním.

## Aktualizovaný stav po v0.8.2 (3. 12. 2026)

Publikované v0.8.2: commit [df01a554](https://github.com/Boym323/dokuwiki-mcp-oauth/commit/df01a5547f3c13d71cc32ce445aae632698293fa), [publikační CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494) a [PHP matice](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430546) PASS. PSR-7 3.6.0 v lockfile, 17 produkčních balíčků. Izolované CI prokázalo skutečný upgrade z v0.8.1, odstranění pěti vendor souborů, odmítnutí přímého upgradu z v0.8.0, rollback a opakovaný upgrade (87 migračních operací). Živá základní akceptace v0.8.2 potvrdila verzi, existující OAuth, pět scopes, guard, 53 nativních a 17 streamovaných formátů a digest historické přílohy; skutečné instalované hashe a restart PHP nezávisle neověřeny.

### Etapa rozšířené akceptace (kandidát, výsledky CI zatím otevřeny)

- Připnutý upstream MCP commit c44faefa170c63435ccd19c3a25e84e2e2a24c53 z úspěšného CI v0.8.2. DokuWiki Mort c je vydaný archiv; CI eviduje jeho skutečný SHA-256 pro následné připnutí, neprohlašuje jej za nezávisle ověřený.
- Úplné E2E na PHP 8.4 i 8.5 (PHP CLI server, lokální HTTPS proxy a skutečný Chromium). Pouze větev PHP 8.4 sestaví release artefakt, oba běhy musí uspět před round-trip a případnou publikací. CI ověří zveřejněné ZIP a checksum v0.8.2 proti tagu a digestům GitHubu.
- Smíšený read-only profil: 1/4/8 paralelních MCP klientů, každý 24 čtení stránek (4 záměrné ACL blokace), současně 12 autentizovaných HTML čtení, vždy monitoring vypnutý a zapnutý. Celkem 624 MCP a 72 HTML požadavků na každou PHP verzi. Samostatné klientské relace, pouze syntetické stránky; počáteční pool 20 CLI workerů kvůli vnořeným upstream voláním. Žádné neočekávané chyby, žádný únik zakázaného obsahu, nezměněné hashe stránek a ACL; při zapnutém monitoringu nejvýše 1 % ztrát pro tento profil, při vypnutém 0 nových auditních čtení. p50/p95/p99/max v ms reportujeme pro obě skupiny, bez tvrzení o produkčním SLA. Záměrné ACL blokace nejsou neočekávané chyby.
- Tento profil neověřuje produkční zátěž, 128 MiB přes skutečný ChatGPT fileParams, souběžné zápisy, plný disk ani PHP-FPM na dalším hostingu. Starší CI již prokázalo téměř 128 MiB STL přes lokální TLS provider, nikoli klientský přenos. Před finálním vydáním zbývá přesný kandidát, nezávislý audit, další hosting, obnova na hostu a akceptace reálného klienta. Licence a katalog zůstávají k rozhodnutí vlastníka. VERSION zůstává 0.8.2.

### Výsledek předchozí etapy a další hosting

PR #51 je sloučen do main ([commit](https://github.com/Boym323/dokuwiki-mcp-oauth/commit/b77bee1c0a425bd22c7c7aa8c7adf9734a52fc76)); [main CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765568) PASS. PHP 8.4.28 a 8.5.13 plné E2E, 87 migračních operací na verzi, 1248 MCP a 144 HTML požadavků v PR matici, 624/624 auditních záznamů, nula neočekávaných chyb. Při 8 klientech p95 se zapnutým monitoringem 70,151 ms (8.4) a 392,432 ms (8.5), opakovaný push CI 60,249 a 71,749 ms; vysoké percentily kolísají i bez monitoringu, příčina neověřena. Hodnoty nejsou produkční SLA.

Další etapa přidává třetí plné E2E prostředí Ubuntu 24.04, Nginx a skutečné PHP-FPM 8.4. Spouští vlastní neprivilegované instance pouze na loopbacku, SAPI musí být fpm-fcgi a verze PHP CLI/FPM přesně shodné. Testuje původní scénáře OAuth, ACL, Chromium, mediální operace, migrace, rollback, restart a smíšený read-only profil. Po povolení ochrany musí samotný Nginx bez zásahu vnější testovací TLS proxy odmítnout přístup k soukromým cestám, normalizovaným variantám a HEAD. Záměrné dočasné vypnutí ochrany slouží pouze k negativnímu testu s umělými daty; konfigurace fixture **není produkční návod**. Nesmí se použít na skutečné wiki. Všechny tři E2E větve musejí uspět před round-trip; artefakt sestavuje pouze CLI 8.4. PHP-FPM má oddělené lokální session úložiště zachované při restartech; OPcache v testu vypnutá. Připnuty SHA-256 Mort c a publikovaného ZIP 0.8.2 z předchozího úspěšného CI. Výsledky této nové etapy zatím otevřeny.

Tato konfigurace neprokazuje další skutečný produkční hosting, Debian/LXC, Apache, odlišné účty webserveru a FPM ani všechny možné HTTP aliasy. Testovací procesy běží pod stejným neprivilegovaným účtem, TLS končí na lokální testovací proxy. Nezávislý audit zůstává otevřený.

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
