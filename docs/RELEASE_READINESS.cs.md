# Připravenost stabilního vydání v1.0.0

**Čeština** | [English](RELEASE_READINESS.en.md)

[Úvod](../README.md) · [Bezpečnost](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SECURITY.md) · [Katalog](CATALOG.cs.md)

## Historická baseline v0.8.0 (3. 12. 2026)

Produkční baseline v0.8.0, main 9bda5f81f02845e7ff9b8df8dd9e79f078f1da80, [CI 47148183774](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47148183774) success. Mort 2026-07-14c/PHP 8.4 v CI a základní akceptace na Synology DSM. První monitoring v administraci: 11 požadavků, 0 chyb, 3 úspěšné výhradní zámky; pouze malý vzorek, nikoli zátěžový test. Předchozí izolované testy obsahují 128 MiB STL s omezením PHP paměti 32 MiB, OAuth rotaci, migraci, rollback, Chromium a bezpečnostní regrese. Nezaměňovat tento test s reálným přenosem přes klienta ani s nezávislou revizí. Tehdejší stabilizační větev ponechávala VERSION 0.8.0.

## Aktualizovaný stav po v0.8.2 (3. 12. 2026)

Publikované v0.8.2: commit [df01a554](https://github.com/Boym323/dokuwiki-mcp-oauth/commit/df01a5547f3c13d71cc32ce445aae632698293fa), [publikační CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494) a [PHP matice](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430546) PASS. PSR-7 3.6.0 v lockfile, 17 produkčních balíčků. Izolované CI prokázalo skutečný upgrade z v0.8.1, odstranění pěti vendor souborů, odmítnutí přímého upgradu z v0.8.0, rollback a opakovaný upgrade (87 migračních operací). Živá základní akceptace v0.8.2 potvrdila verzi, existující OAuth, pět scopes, guard, 53 nativních a 17 streamovaných formátů a digest historické přílohy; skutečné instalované hashe a restart PHP nezávisle neověřeny.

### Rozšířená akceptace PR #51 – PASS

- Připnutý upstream MCP commit c44faefa170c63435ccd19c3a25e84e2e2a24c53 z úspěšného CI v0.8.2. DokuWiki Mort c je vydaný archiv; CI eviduje jeho skutečný SHA-256 pro následné připnutí, neprohlašuje jej za nezávisle ověřený.
- Úplné E2E na PHP 8.4 i 8.5 (PHP CLI server, lokální HTTPS proxy a skutečný Chromium). Pouze větev PHP 8.4 sestaví release artefakt, oba běhy musí uspět před round-trip a případnou publikací. CI ověří zveřejněné ZIP a checksum v0.8.2 proti tagu a digestům GitHubu.
- Smíšený read-only profil: 1/4/8 paralelních MCP klientů, každý 24 čtení stránek (4 záměrné ACL blokace), současně 12 autentizovaných HTML čtení, vždy monitoring vypnutý a zapnutý. Celkem 624 MCP a 72 HTML požadavků na každou PHP verzi. Samostatné klientské relace, pouze syntetické stránky; počáteční pool 20 CLI workerů kvůli vnořeným upstream voláním. Žádné neočekávané chyby, žádný únik zakázaného obsahu, nezměněné hashe stránek a ACL; při zapnutém monitoringu nejvýše 1 % ztrát pro tento profil, při vypnutém 0 nových auditních čtení. p50/p95/p99/max v ms reportujeme pro obě skupiny, bez tvrzení o produkčním SLA. Záměrné ACL blokace nejsou neočekávané chyby.
- Tento profil neověřuje produkční zátěž, 128 MiB přes skutečný ChatGPT fileParams, souběžné zápisy, plný disk ani PHP-FPM na dalším hostingu. Starší CI již prokázalo téměř 128 MiB STL přes lokální TLS provider, nikoli klientský přenos. Před finálním vydáním zbývá přesný kandidát, nezávislý audit, další hosting, obnova na hostu a akceptace reálného klienta. Licence a katalog zůstávají k rozhodnutí vlastníka. VERSION zůstává 0.8.2.

Výsledek: [PR E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47194027563) a [main E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765568) PASS, [main PHP matice](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765791) PASS. PR matice 1248 MCP a 144 HTML požadavků, 208 záměrných ACL blokací, žádné neočekávané chyby, nezměněné hashe stránek/ACL, monitoring zapnutý 624/624 záznamů, vypnutý 0 nových auditních čtení. U 8 klientů PHP 8.5 zap. p95 392,432 ms a p99 1417,676 ms v PR, push p95 71,749 ms; příčina výkyvů není doložena. Cíle integrity a ztrátovosti splněny, latence nemá schválený SLA. Ověřen zveřejněný ZIP v0.8.2 SHA-256 `39d0a2a1158251f12ecacec57be2738c79a98d2e680643eb1ab7077225c55d54`. PR #51 sloučen do main `b77bee1c0a425bd22c7c7aa8c7adf9734a52fc76`; nejde o nové vydání.

### Skutečný PHP-FPM v izolovaném CI – PR #52

[Před integračním sloučením s PR #53](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47200693082) na head 979457f3376c2f373498e1984f034cf657e64368 prošly všechny tři E2E větve, PHP knihovní matice a artifact roundtrip. FPM job 144591178145 potvrdil skutečné fpm-fcgi 8.4.28, správné předání Authorization, přesné povolení veřejného admin-ui.js při blokování interních cest, Chromium administraci, přímé GET/HEAD odmítnutí soukromých cest a normalizovaných variant, 87 migračních operací, obnovu včetně SQLite quick_check, restart a lokální TLS 128 MiB STL. Zátěž: 624 MCP / 72 HTML, 312/312 auditních čtení při zapnutí, při vypnutí 0; žádné neočekávané chyby. Při 8 klientech MCP p95 214,196 ms vyp. / 227,420 ms zap., maximum zap. 1206,401 ms. Nejde o SLA. Připnuté SHA-256 Mort c a vydané 0.8.2, všechny tři E2E větve povinné před round-trip, jediný artefakt z CLI 8.4.

Test běží na Ubuntu 24.04 s lokální TLS proxy, skutečným Nginx/FPM na loopbacku pod stejným neprivilegovaným účtem. FPM session úložiště zachováno při restartech, OPcache vypnuta. Záměrné dočasné odkrytí syntetických dat je negativní test, nikoli konfigurace pro nasazení. Výsledky nejsou důkazem provozu na samostatném Debian/LXC hostu, Apache, oddělených UID, nativního TLS ani všech aliasů. Po integraci s aktuálním main a dokumentačním PR #53 je nutné nové úplné CI. VERSION 0.8.2, žádné nové vydání.

Další navržená CI větev přidává plnou Nginx/FPM regresi s aktivní OPcache a cílenou přímou Apache TLS sondu s rozdílným UID. Čeká na CI. Skutečný alternativní hosting zůstává doporučený pro rozšíření deklarované kompatibility; konkrétní LXC není povinný. Brány nezávislého auditu a skutečné produkční/klientské akceptace tím nejsou uzavřeny.

### Příprava RC (4. 12. 2026)

PR #54 schválen a sloučen do main c249a0d1b0a4964fc13f04d1d8aeca80afaabf21; finální PR CI 4/4 PASS, čtvrtá Nginx/FPM větev s OPcache a cílená Apache TLS/UID sonda. Main CI na této revizi při přípravě RC ještě nedokončeno. Kandidát v1.0.0-rc.1 je určen pro izolovanou akceptaci, nezavírá žádnou neověřenou bránu. Zachovány původní publikované migrace přes v0.8.1 k v0.8.2; nové testy ověřují odmítnutí RC starým updaterem, offline přesnou náhradu a návrat k v0.8.2, opakovaný RC, OAuth stav, ACL a granty. Aktualizovaný updater omezuje formát RC, automatická nabídka RC je vypnuta, výslovný výběr vyžaduje prerelease. Připraven ruční publikační job oddělený od stabilní verze; žádné publikování při merge. Výsledky RC CI zatím otevřeny.


### Publikovaný RC1 a zkouška přechodu na stabilní formát

Vydání [v1.0.0-rc.1](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0-rc.1) je prerelease na commitu `97103bfd87e4d2a6eed67e64939bf055b871318b`. [Main CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47323494559) a [publikační CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47324415508) PASS. Nová regrese stahuje skutečný RC1 a checksum, kontroluje tag, metadata a oba připnuté hashe, zkouší nativní aktualizaci ze skutečně vydaných 0.8.2 i RC1 na izolovaný testovací ZIP s numerickým VERSION 1.0.0 a opakovaný návrat k přesnému výchozímu balíčku včetně identity, ACL a OAuth stavu. Tento testovací ZIP mění pouze dvě metadata, není finální balíček a nikdy se nepublikuje. Výsledky nové regrese čekají na CI. Nezávislý audit, skutečný klient a hostitelská obnova zůstávají samostatné brány.

## Brány pro vydání

Každá brána potřebuje konkrétní důkaz (commit/CI, sanitizovaný protokol, testovací prostředí, datum, výsledek). Nepoužívat produkční tajemství. PASS na jiné revizi nepřenášet automaticky na kandidáta. Před zveřejněním vlastník schválí uzavření nebo explicitní omezení všech relevantních bran; nezávislý audit a bezpečnostní blokery nelze nahradit pouhým souhlasem.

| Brána | Stav této etapy | Akceptační kritérium |
|---|---|---|
| G1 nezávislý bezpečnostní audit | Otevřeno | Nezávislý auditor, přesný kandidát, zpráva, opravy kritických/vysokých nálezů a opakovaný test; schválené zbytkové riziko |
| G2 zátěž a odolnost | Izolovaný smíšený HTTPS profil PASS; zátěž skutečného hostu a výkyvy otevřeny | Integrita přijatých auditních záznamů při souběhu, žádné poškození wiki či ACL; reálný 128 MiB přenos, souběh HTML a MCP, přerušení, cleanup, timeout; naměřené p50/p95/p99, RAM, disk, chyby a konflikty |
| G3 kompatibilita | Mort c, PHP 8.4/8.5 plné CLI E2E PASS v #51 | PASS na přesných verzích v publikované matici, oddělit unit a end-to-end. Média nepovolovat na neprověřeném DokuWiki |
| G4 další hosting | Otevřeno | Izolovaná instalace a E2E pod skutečným PHP-FPM na dalším hostingu (návrh Debian/LXC + Nginx, následně Apache); TLS, všechny aliasy, ACL, guard, import/export a restart |
| G5 záloha/obnova/migrace | Offline záloha/obnova PASS v CI; skutečný host otevřen | Hash a oprávnění conf/data, integrita SQLite, čtení, refresh a revizní zápis po obnově; odmítnutí starého tokenu po rotaci; skutečný hosting samostatně |
| G6 stabilita MCP | Kontrakt 32 kombinací PASS; skutečný klient otevřen | Všech 32 kombinací grantů, discovery/schema, private tools, kódy chyb, nezměněný resource URI; skutečný ChatGPT fileParams a export, negativní ACL, kompatibilita upgrade/rollback |
| G7 veřejný katalog | Návrh metadat existuje; otevřeno | Vlastník schválí licenci a ověří práva závislostí/distribuce, bezpečný kontakt, volné ID, aktuální katalogovou šablonu, anonymizovaný screenshot, SHA-256 veřejného ZIP, datum plugin.info.txt; registrace až po schválení |

## Matice kompatibility (rozsah, ne tvrzení o nové podpoře)

| Prostředí | Úroveň |
|---|---|
| Ubuntu CI, PHP 8.4, Mort 2026-07-14c + připnutý upstream | E2E PASS po PR #51; nový kandidát vyžaduje CI |
| Ubuntu CI, PHP 8.5 | Unit/knihovní a plné CLI E2E PASS po PR #51 |
| Synology DSM / PHP 8.4 / Web Station | Živá základní akceptace vydané v0.8.2; výkon, skutečný klientský přenos, retence a obnova otevřené |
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
