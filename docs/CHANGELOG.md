# Přehled změn – DokuWiki MCP OAuth

**Čeština** | [English](CHANGELOG.en.md)

[Úvod](../README.md) · [Vydání na GitHubu](https://github.com/Boym323/dokuwiki-mcp-oauth/releases)

Významné změny jsou řazené od nejnovějších. Čísla verzí odpovídají semantickému verzování. Data níže označují sloučení příslušného kódu do hlavní větve; sama o sobě nepotvrzují dostupnost instalačního ZIP. Vydání do v0.2.8 byla předběžná; v0.3.0 je první stabilní verze. Úspěšné CI nenahrazuje ověření skutečného ChatGPT klienta, hostingu a nezávislou bezpečnostní kontrolu.

## Nevydáno

## v1.0.2 – 2026-12-15

- CI: všechny čtyři workflow připínají `shivammathur/setup-php` na ověřený upstream commit v2.41.0 (`c91f2a269170e088f7ac26baf75b2ed61772ce8a`). Akce podporuje PHP 8.6 a nově ve výchozím stavu aktualizuje PHP na poslední dostupný patch verze; explicitně zadané řady v matici zůstávají 8.4 a 8.5.

- Závislost `guzzlehttp/psr7` aktualizována z 3.6.0 na 3.7.0. Oprava redakce userinfo URL v chybových hlášeních a zásobnících volání a opravy streamů; změna je evidována v PR #98.

- PR #96–#99 jsou sloučené; main `5c06e52f` prošel PHP kompatibilitním a validačním workflow (26. 12. 2026). Publikační workflow doběhlo bez vydání, protože chybí přesný autorizační marker. v1.0.2 nebyla publikována ani nasazena. Otevřené zůstávají G1 nezávislý audit, účinná ochrana GitHubu, živá akceptace a distribuční rozhodnutí.

- #77: Zkouška podpisového návrhu na skutečném originálním CI artefaktu a jeho přesné identitě, s dočasným klíčem a negativními testy; žádný produkční podpis, publikace ani změna důvěry.

- #79: Druhý malý krok refaktoringu: oddělení odpovědí mutací stránek od dispatcheru, beze změny ACL, scope, preconditions, textu nebo replay. Kontraktní zkoušky a relativní mikrobenchmark bez I/O.

- #75: Rozšíření zkoušky dokumentovaného Nginx rate profilu na skutečné DokuWiki/PHP-FPM (consent, refresh, příloha, 401/429, zotavení); bez změny produkčního nastavení.

- #73: Po úspěšné výměně OAuth tokenu se ve stejné transakci odstraní nejvýše 256 expirovaných záznamů; index expirace se vytvoří i ve starší SQLite databázi. Neexpirované revokované tokeny zůstávají pro detekci replay. Doplněny regresní testy migrace, dávky a rollbacku; samostatná i společná CI #92 PASS.

- #76: Oddělené best-effort metriky odmítnutého Host/Origin, MCP tokenu, výměny OAuth tokenu a relace/formuláře souhlasu. Pevné kategorie bez citlivých údajů; samostatný denní limit a společná retence, zobrazení v administraci. Doplněny regresní testy; samostatná i společná CI #92 PASS.

- #72: Potvrzení zápisu stránky nově vyžaduje shodu očekávaného normalizovaného textu a nativního MD5 i kontrolu revize po read-back. Nejistá mutace se automaticky neopakuje; přidány pozitivní i negativní integrační testy. Samostatná i společná CI #92 PASS.

- #75: Volitelný profil Nginx s oddělenými a souhrnnými limity OAuth/MCP, odpovědí 429 a Retry-After; izolovaný test používá dokumentovanou konfiguraci. Produkční kapacita a skutečný proxy profil vyžadují ověření.

- #74: Rozšířen izolovaný čtyřworkerový FPM test o řízené zpomalení nativního RPC, výpadek 503, zotavení, latenci a dostupný vzorek RSS. Dokumentována kapacitní omezení; produkční akceptace otevřena.

- #77: Návrh nezávislého podpisu manifestu a offline zkouška s dočasnými klíči, ověřením identity, integrity a explicitního rollbacku. Bez změny produkčního updateru nebo distribuční politiky; schválení a integrace otevřeny.

- #78: Výslovná hranice revokace při přijetí požadavku, upozornění správce a izolované souběžné testy revokace, refresh, ACL a změny mediální politiky. Bez změny oprávnění a bez tvrzení o atomickém zrušení již přijatých operací.

- #79: První inkrementální oddělení registru MCP resources od dispatcheru, zachování autorizace, URI, CSP a přesných odpovědí; doplněny kontraktní testy. Bez změny veřejného API.
- #79: Odděleny odpovědi pro inventář a hledání médií. Zachovány nativní ACL filtr, namespace/depth, řazení, stránkování a propagace `media_guard_busy`; doplněny kontraktní testy.

- #80: Monotónní časový rozpočet kontroly referencí a izolovaný benchmark 100/500/5001 přidaných skrytých stránek včetně odmítnutí nadměrného obsahu a obnovy. Stávající limity a úplná kontrola zůstávají zachovány; indexová optimalizace zatím neschválena.

- #71: Automatická kompatibilitní výjimka vyžaduje efektivní ochranu main (PR, zákaz force push/mazání) a přísné aktuální kontroly všech devíti CI jobů; opraven seznam doporučených názvů a přidány negativní testy. Skutečné GitHub nastavení se tím nemění.

## v1.0.1 – 2026-12-09

- Druhá praktická zkouška PR #68 dosáhla stažení důkazního PR artefaktu; GitHub odmítl octet-stream na Actions ZIP endpointu (HTTP 415). Odděleny typy Accept pro Actions ZIP a release assety, přidán limit stažení a přímá read-only zkouška stejného publikačního verifikátoru v povinné artifact_roundtrip CI včetně shody zdrojových bajtů a obou transportů. Bez oslabení autorizace či kontrol integrity; nová zkouška zatím čeká.

- Oprava první praktické publikační zkoušky PR #67: autorizace v2 obsahuje přesná ID obou úspěšných PR CI; přímé ověření identity, dokončení před merge a SHA-256 manifestu otestovaného PR stromu. Nesouhlasící asociace nebo strom se odmítne; neměnné vlastnosti draft assetů se porovnávají bez proměnlivých čítačů stažení. Nový praktický test čeká.

- Obnoveno automatické vydávání běžné verze po výslovném schválení vlastníkem: přesný autorizační marker squash merge, vazba na PR, verzi a head, shoda stromů, úspěšná PR a main CI, původní artefakt, SHA-256, ověřený draft a publikace jeho přesného ID. Běžný merge bez markeru nic nevydá. Bez automatické instalace a přepisu assetů. Praktická zkouška dosud nedoložena.

- Vlastníkem schválená automatická publikace pouze úzké kompatibilitní opravy: přesná publikovaná základna, prázdné Nevydáno, automatický patch, synchronizace metadat a CZ/EN changelogů, přesný původ squash commitu, povinná CI na PR i main (dispatch při chybějících bězích), migrace z bezprostředního publikovaného předchůdce a původní artefakt s ověřením zdrojového stromu, SHA-256 a draft roundtrip. Publikuje se jen přesné ID ověřeného draftu; bez přepisu, rebuildu či produkční instalace. Ostatní vydání ručně. Automatická publikace a nové CI zatím neověřeny.

- Automatické schválení kompatibility podle výslovného rozhodnutí vlastníka: pouze přesná změna označení VERSION v originálním upstream zdroji i instalátoru, připnutá základna, další opravné písmeno stejné řady, přesný generovaný PR, úspěšné povinné CI a vynucená strict pravidla větve. Oddělené čtecí porovnání, žádné obcházení review/ochrany, žádné automatické vydání ani instalace. Funkční změny vyžadují správce. Přidány záporné regresní testy; praktický automatický merge a nová CI zatím neověřeny.

- Připnut SHA-256 originálního Mort d z oficiálního GitHub API (discover CI 48387751235, asset 849850335, 4168460 B): `7fcbffd115f53155525f243e591b492198df47c7244fc67a47cbe767e4a608b1`. Denní běh při nezměněném připnutém vydání ověřuje identitu bez opakované plné matice; ruční/PR test ji zachovává. Skutečné integrační výsledky nového headu čekají.

- Originální upstream instalační archiv: identita tagu/commitu, GitHub SHA-256 a velikost, bezpečná extrakce, skutečná verze živé fixture. Profil poslední schválené verze na PHP 8.4/8.5 nahrazuje rekonstrukci Mort d; původní Mort c a historické migrační testy zachovány. Denní kontrola originálního nejnovějšího vydání testuje obě PHP verze v čtecích úlohách, dočasný allowlist pouze pro testovací checkout; oddělená důvěryhodná úloha z main po PASS může vytvořit draft PR s přesným commitem a digestem, bez merge či publikace. Neověřený digest, chyba nebo změna metadat blokují návrh. GitHub API digest není nezávislý podpis. Záporné testy archivů a registru doplněny; nová CI a praktická zkouška draft PR zatím nedoloženy.

- Doplněna přímá migrace a opakovaný rollback mezi původní publikovanou v1.0.0 a kandidátem na ověřeném Mort c; přidána kontrola syntaxe a odmítnutí neplatných vstupů publikačního skriptu. Výsledky CI čekají.

- Obecné ruční workflow `prepare-stable-draft.yml` kontroluje dvě úspěšná CI na přesném aktuálním main, originální artefakt, SHA-256, manifest a release notes; odvozuje tag z VERSION, neprovádí rebuild ani publikaci. Při existujícím tagu/release, nejasné API odpovědi nebo neúspěšných testech odmítne draft. Denní čtecí kontrola upstream vydání ověřuje identitu a fail-closed chování; nové verze pouze hlásí k revizi, automaticky je nepovoluje. Výsledky CI, review, skutečný draft a publikace zatím nedoloženy.

- Obecná sestava a manifest odvozují verzi z VERSION; historické instalační balíčky a metadata-only fixture zůstávají připnuté. Centrální registr přesných verzí obsahuje ověřené upstream commity. Přidán samostatný CI profil Mort d rekonstruovaný z ověřeného c archivu a přesného upstream diffu, nikoli originální d archiv. Výsledky CI zatím nedoloženy.

- Oprava regrese médií po aktualizaci DokuWiki na Mort d (cílové vydání 1.0.1): přesný allowlist doplněn o `Release 2026-07-14d "Mort"`. [Porovnání upstreamu c→d](https://github.com/dokuwiki/dokuwiki/compare/release-2026-07-14c...release-2026-07-14d) mění pouze VERSION a zpracování data v doku.php. Zachována kontrola neznámých verzí, debug logování, ACL a guard. Doplněny kladné i záporné kontraktové regrese; CI, integrační ověření Mort d, nezávislá kontrola a publikace zatím nedoloženy.

- CI/CD (PR #64): obnovena ruční příprava draftu z neměnného původního artefaktu; PR a main CI 7/7 PASS. Automatická publikace ani schedule nepovoleny; starší workflow úspěšně připravilo draft, správce jej zveřejnil 7. 12. 2026. Samostatný dokumentační PR synchronizuje veřejné návody se skutečným vydáním bez změny tagu, ZIPu a runtime.

## v1.0.0 – 2026-12-04

- **Publikace 7. 12. 2026:** [stabilní Latest v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), commit `db09e634ea2d13685765e2193cce1e02f54941d0`, ZIP SHA-256 `156434385df23c10d7374a26ec19ce96636dec41c207860c1517e58a939c77fa`, finální PHP/E2E CI 7/7 PASS. Níže jsou historické vývojové záznamy, nikoli aktuální stav čekajících CI. Úplná akceptace a distribuční práva nadále otevřené; viz [akceptace](RELEASE_READINESS.cs.md).

- Retest L-01: soukromý fallback historie smazané přílohy zachová potvrzené `media_guard_busy` při neúspěšné konverzi sdíleného zámku na výhradní; ostatní chyby zůstávají obecné. Doplněna cílená integrační regrese HTTP 503, Retry-After, monitoringu, nezměněných dat a čtení po uvolnění zámku. CI nové revize čeká; bez změny oprávnění nebo zápisových retry.

- Opravy po statické oponentuře (PR #61): čtecí nástroje jednotně signalizují potvrzené `media_guard_busy` pomocí HTTP 503 a Retry-After, včetně pozdní kolize a monitoringu. CLI guard končí s chybou na STDERR a exit 1; kontrola shodného filesystemu probíhá před preflightem a archivací bez oslabení atomického zápisu.

- Rozšířeny regrese o skutečné HTTPS stažení publikované v0.8.2 a omezený čtyřworkerový portable FPM profil čtení/zápisu. Finální PR #61 prošel 14/14 push/PR joby; první main běh po sloučení selhal v živé HTTPS sondě (`update_api_denied`), ostatní tři E2E větve a PHP matice prošly. Nejde o úplný síťový install, souběh velkých streamů ani DSM akceptaci. RAR síťová matice, nezávislý audit a skutečný klient zůstávají otevřené. Finální kandidát vyžaduje nové ověření; bez vydání/nasazení.

- CI: odděleno ověření skutečného HTTPS stažení ZIP a sidecaru produkčním downloaderem od dostupnosti anonymního GitHub API. Povinný test používá autentizovaně získaná a již ověřená metadata CI, kontroluje přesný tag, digest a velikost; bez této fixture zůstává samostatný plný anonymní test, při odmítnutí selže. První main běh i opakování po PR #61 skončily `update_api_denied`; nový CI výsledek čeká. Anonymní síťová akceptace přesného kandidáta není uzavřena a nenahrazuje ji zelený CI. Runtime a bezpečnostní kontroly nezměněny.

- Numerický kandidát 1.0.0 pouze pro izolovanou akceptaci: sestavit přesný CI ZIP před E2E, zkontrolovat SHA-256 a manifest zdrojového commitu/stromu, dvakrát ověřit nativní aktualizaci a přesný rollback z publikovaných v0.8.2 i RC1 se skutečným balíčkem a zachovat původní metadata-only fixture. Všechna stávající CI a licenční ověření zachována; publikační job RC odstraněn, stabilní publikace a schedule vypnuty. Nové CI a nezávislý audit čekají. Nejde o vydání ani produkční nasazení.

- Připnuty všechny externí GitHub Actions v obou workflow na přesné 40znakové SHA z úspěšných běhů PR #59 na předchozím head `fc5e77a`; checkout v7, setup-php v2, upload-artifact v7 a download-artifact v8. Zachovány vstupy, oprávnění, testy a podmínky publikace. Nejde o nové verze nástrojů ani kompletní audit jejich dodavatelského řetězce. Finální head PR #59 `511afcf` prošel všemi 14 povinnými push/PR joby; PR je sloučen.

- Po schválení vlastníkem připravena licence GPL-2.0-only pro vlastní kód, identický úplný GPLv2 text v repozitáři a v `docs/` instalačního balíčku, Composer metadata a inventář 17 originálních vendor notices ověřených na připnutých upstream revizích. CI kontroluje shodu inventáře s lockfile a nezměněné notices v sestaveném ZIP. Zachován allowlist starého updateru a licence třetích stran. Kontrola původu kódu/grafiky a distribučních práv zůstává podmínkou vydání; na předchozím head `fc5e77a` prošly oba PHP i E2E workflow, včetně licence ve výsledném ZIP a artifact roundtrip (CI 47409552532/47409552509/47409564149/47409564151).

- Sjednocen aktuální stav kompatibility a bran v1.0.0 po PR #58; připraven rozsah nezávislého auditu a licenční inventář. Bez změny runtime, licence, VERSION, publikačního mechanismu nebo tvrzení o dokončeném nezávislém auditu.

- PCAPNG validace přijímá na systémech, kde libmagic vrací `application/octet-stream`, také explicitně nakonfigurovaný nativní MIME typ; obsah zůstává omezen kontrolou PCAPNG hlavičky. Regresní test pokrývá inline i stream cestu.

- Zátěžová akceptace na Debian 13 / PHP 8.4 odhalila při osmi souběžných zapisovačích 3,55 % vynechaných auditních záznamů s původním 5ms rozpočtem. Zvýšen omezený neblokující retry na 20 ms. Následný hostitelský HTTPS E2E profil při 1/4/8 klientech přijal všechna očekávaná auditní čtení (24/96/192), bez neočekávaných chyb; přímé zátěžové opakování přijalo 250/250, 1000/1000 a 1999/2000. p95 record() při opakování kolísal až na 7,814 ms, proto 5ms není garantováno. PR #57 a následné main CI PASS.


- CI: ověření skutečně publikovaného RC1 (tag, velikost, oba připnuté SHA-256, stažení ZIP a checksum), nativní aktualizace a opakovaný rollback z publikovaných 0.8.2 i RC1 na čistě testovací numerické 1.0.0 se změnou pouze metadat verze. Žádné stabilní vydání, produkční nasazení ani změna runtime kódu; PR #56 a následné main CI PASS.

- Izolace zálohovacích metadat testovací transakce RC od historických numerických migrací; archivace zálohy po zastavení PHP, kontrola zachování OAuth stavu a ponechání všech původních bezpečnostních a migračních testů. CI 47317982501 selhalo na `update_backup` při 0.3.0 → 0.3.1; oprava ověřena finálním CI a publikací RC1.

## v1.0.0-rc.1 – 2026-12-04

- Předběžný kandidát v1.0.0-rc.1 pouze pro izolovanou akceptaci; nikoli stabilní vydání. Podpora přesného formátu RC, výslovný výběr RC v novém updateru, odmítnutí RC v automatické nabídce, kontrola přechodu a obnovy. Publikace pouze po zvlášť schváleném ručním spuštění CI jako prerelease; plánovaná stabilní publikace vypnuta. Původní v0.8.2 zůstává stabilní baseline. Nezávislý audit, reálné klientské přenosy, zátěž a obnova hostu a licence otevřeny.

- Stabilizace v1.0.0: čtvrtá povinná E2E větev zachovává plnou sadu Nginx/FPM se zapnutou OPcache a přidává přímou Apache TLS sondu s odlišným UID, kontrolou OAuth, ACL a soukromých cest. Výsledek čeká na CI; nejde o úplnou Apache E2E ani produkční hosting.

- Stabilizace v1.0.0: třetí plný E2E běh na skutečném Nginx + PHP-FPM 8.4, kontrola SAPI, restartů a přímého zákazu přístupu k soukromým souborům v izolovaném backendu. Připnuté SHA-256 ověřených archivů Mort c a v0.8.2; žádná změna produkce.

- CI kontroluje povinné komunitní soubory, lokální odkazy a obrázky, odkazy instalovaného balíčku, shodu obou API tabulek s kontraktem a oba changelogy také pro změny testů, workflow a nativních vstupních bodů.

- Sjednocena veřejná dokumentace po v0.8.2 a PR #51; doplněna pravidla vývoje, architektura, kontrakt MCP, kompatibilita, metodika testů, vydávání, hrozby a roadmapa. Bez změny serverového rozhraní.

- Stabilizace v1.0.0: kompletní E2E matice PHP 8.4/8.5, připnutý upstream MCP a smíšená HTTPS zátěž 1/4/8 MCP klientů s HTML čtením, porovnáním monitoringu zap/vyp a kontrolou ACL, integrity dat a ztrát auditních záznamů. Ověření publikované v0.8.2 v CI, bez nového vydání.

## v0.8.2 – 2026-12-03

- Ověřená migrace ze skutečného vydání v0.8.1, odstranění pěti zastaralých souborů vendor, přesné obnovení původního stromu při rollbacku a opakovaný upgrade. Přímý upgrade z v0.8.0 na v0.8.2 zůstává nepodporovaný; použijte mezikrok v0.8.1.

- Aktualizace PSR-7 na 3.6.0 a ověřený lockfile. Povinný upgrade přes publikovanou v0.8.1; skutečná změna vendor, odmítnutí přímého přechodu ze starého updateru a přesný rollback v CI.

## v0.8.1 – 2026-12-03

- Aktualizace CI nástrojů checkout v7, upload-artifact v7 a download-artifact v8; ověření přenosu instalačního ZIP a SHA-256 bez publikace v PR.
- Migrační regresní test ze skutečného vydání v0.8.0 na kandidáta v0.8.1, rollback a opakovaný upgrade. PSR-7 3.x není součástí tohoto vydání.

- Verzování ověřeného Composer lockfile se zachováním kompatibilní sady PSR-7 2.13.6 a kontrolou neměnnosti při CI instalaci.

- Příprava bezpečného přechodu závislostí: aktualizátor po nativní instalaci odstraní pouze nadbytečné soubory vendor s přesným hashem v ověřené záloze; striktní kontrola celého balíčku a rollback zachovány. PSR-7 2.x zůstává pro kompatibilní mezikrok.

- Omezený retry auditního zápisu při souběhu (plánovaný rozpočet 5 ms, neblokující flock), regresní test trvale drženého zámku a měření p50/p95/p99/max pro 1, 4 a 8 zapisovačů. Bez změny ACL, OAuth a mediálního guardu.

- Doplněny komunitní dokumenty, šablony hlášení a PR, CODEOWNERS, týdenní Dependabot konfigurace a veřejný dokumentační rozcestník; nastavení repozitáře evidováno jako návrh, licence zůstává k rozhodnutí.

- Zmrazení výchozího kontraktu názvů nástrojů a grantů ve všech 32 kombinacích; podmínky vydání v1.0.0, registr rizik a postup bezpečného hlášení.

- Příprava v1.0.0: oddělení nedokončeného auditního řádku po přerušení workeru, víceprocesový test monitoringu, samostatná matice PHP 8.4/8.5 (jednotkové a knihovní testy) a skutečná offline záloha/obnova izolované wiki v integračním testu.

## v0.8.0 – 2026-12-03

- Měření přijatých mediálních bajtů a ověřených exportů, čekání/držení výhradního nativního zámku a konflikty z upstreamu; změna retence v administraci bez revokace OAuth.

- První iterace monitoringu autentizovaných MCP operací: omezený metadatový audit, JSON bajty, latence, chybové odpovědi a přehled v diagnostice. Retence v privátní konfiguraci; bez obsahu a tajných údajů.
- [Monitoring a diagnostika](MONITORING.cs.md).

## v0.7.3 – 2026-12-03

- Oprava výpisu archivovaných revizí přílohy po smazání nebo přesunu: nativní chráněná alternativa pro chybějící aktuální ID, kontrola identity, READ ACL, guardu, cest a limitů; bez zápisu changelogu a bez osobních údajů. Stávající historie aktuálních souborů nezměněna.
- Regresní testy skutečného přesunu, offsetů, odebrání ACL a upgradu/rollbacku z publikované v0.7.2.

## v0.7.2 – 2026-12-03

- Referenční kontrola kompatibilní s ověřenými strukturálními instrukcemi WRAP 2026-06-02 (připnutý upstream commit a SHA-256 skutečných PHP souborů). Obsah a neznámé pluginy uvnitř obalů se dále kontrolují; upravené verze WRAP zůstávají blokované.

## v0.7.1 – 2026-12-03

- Nedestruktivní `core_preflightMediaMove` a kategorizace blokací referenčního skenu v serverovém logu; žádné informace o skrytých stránkách nebo obsahu v MCP odpovědi. Ochrana neznámé syntaxe, ACL a historie zachovány; kontrola času i po zpracování stránky.

## v0.7.0 – 2026-12-03

- Privátní picker export až 4 MiB při dostupném nativním zámku a dostatečné paměti obou PHP procesů; nativní limit skutečných bajtů a SHA-256, původní režim 1 MiB zachován.
- Předběžná nativní kontrola cíle, volitelný striktní preflight dávky, bezpečná kopie a explicitní neatomický přesun/přejmenování stejné přípony s ověřením zdrojové revize a SHA-256, bez přepisu, s referenční kontrolou a historií při mazání. Limit 32 MiB dle formátu, bez 3MF.
- Čtecí inventář příloh podle namespace a přípon; omezený SHA-256 audit explicitně vybraných příloh a počty viditelných indexovaných referencí s nativní ACL. Limit nativního digestu pro audit, dílčí výsledky a zastavení při busy; bez automatického mazání. Připojení až 10 odkazů najednou.

## v0.6.4 – 2026-12-03

- Volitelný režim mazání celé wiki: samotná `*` v seznamu `delete_pages` pouze se zápisem celé wiki (`write_pages=['*']`). Výchozí zákaz, samostatný OAuth scope a revokace při změně, přesné ID jednotlivého cíle, nativní ACL, preconditions, viditelné indexované zpětné odkazy a historie beze změny. Nový diagnostický příznak `page_delete_acl_all`; žádné hromadné mazání ani automatické povolení při aktualizaci.

## v0.6.3 – 2026-12-03

- Zkrácení výhradního mediálního zámku: při streamovaném uploadu/náhradě 3MF se náročná ZIP/XML validace provádí v privátní fázi proxy; nativní jednorázový intent nese důkaz vázaný na velikost/SHA-256 a MIME, po převzetí stage se znovu ověří hash, současná MIME politika, identita, ACL, revize a bezpečný zápis. Restore a ostatní operace zachovávají dosavadní validaci. Sdílený zámek čeká nejvýše přibližně 750 ms, výhradní konverze 1500 ms; bezpečná obnova sdíleného zámku při neúspěšné konverzi. Opakování pouze získání zámku, nikoli nejednoznačného zápisu. Srozumitelné HTTP 503 pro HTML GET/HEAD, JSON API zachováno, Retry-After 5. Diagnostika limitů a doby zamčení/validace v logu bez obsahu nebo URL.

## v0.6.2 – 2026-12-03

- samostatné výslovné mazání stránek přes `core_deletePage`, výchozí zákaz, přesná ID povolená správcem, samostatný OAuth scope `wiki:delete`, nativní ACL, preconditions, viditelné indexované zpětné odkazy a ověření historické revize; běžný prázdný zápis zůstává zakázán. Nejde o bezpečné vymazání tajemství.

## v0.6.1 – 2026-12-03

- Diskový import a obnova 3MF při aktivovaném limitu: validace privátního původního ZIP bez extrakce, předběžná kontrola centrálního adresáře (max 4096 položek, 8 MiB), pouze STORE/DEFLATE bez šifrování, max 512 MiB dekomprimovaný model, 768 MiB celkem, 32 MiB ostatní položka, 256 KiB povinná metadata, poměr max 200:1 (výjimka do 1 MiB), skutečná velikost a CRC po blocích. XMLReader::fromStream v PHP 8.4, bez DTD/entit/externích vztahů, omezený čas, hloubka, počet uzlů; povinný model 3D/3dmodel.model a OPC typ/vztah. Originální bytes a slicer metadata se nemění. Nejde o úplnou validaci 3MF specifikace ani antivir. Výchozí režim a ostatní typy beze změny.

## v0.6.0 – 2026-12-03

- Volitelný diskový přenos vybraných binárních příloh s privátním nonce stagingem, průběžným SHA-256, omezením souběhu, kontrolou velikosti a volného místa, nativním ACL a revizemi. Výchozí režim beze změny. Konfigurovatelný limit 32–512 MiB a časový limit 25–180 s pro jednotlivé fáze. Velké texty, Office, obrázky a ASCII STL nad dosavadní limity nejsou v této iteraci podporovány. Export a inline limity beze změny. Skutečné klientské a DSM limity vyžadují měření.

## v0.5.6 – 2026-12-03

- Opraven ruční MIME náhled na DSM, kde PHP může hlásit 0777, zatímco root hlásí 0770. Zápisová bezpečnostní pravidla se nemění; ruční náhled ověřuje běžný soubor, jeden odkaz, limit, konzistenci a kontrolní součty obou zdrojů, nevytváří zápisové oprávnění. Přesná interpretace ACL a automatické zachování DSM ACL nejsou ověřeny. Sbalené kategorie, výchozí filtr nepřipravených, hlavní akce nahoře, kratší navigace a stabilní šířky MIME tabulek.

## v0.5.5 – 2026-12-02

- Responzivní administrace s přehledovými kartami, navigací sekcí, kategoriemi a filtrem MIME. Konkrétní diagnostika souboru, režimu, UID/GID a důvodu blokace. Ruční náhled pro DSM a jiné ACL prostředí bez změny oprávnění; automatická výměna zachovávající rozšířená DSM ACL zatím neověřena, ochrana automatického zápisu nezměněna. Limity nezměněny.
- Sjednocení instalačních a provozních návodů CZ/EN, oddělení historického záznamu příloh, nový anglický návod MIME a automatická kontrola dokumentace.

## v0.5.4 – 2026-12-02

- Správa nativního MIME: tabulka katalogu, výběr nepřipravených typů nebo všech chybějících, náhled konkrétních změn, explicitní potvrzení, soukromá záloha, atomický zápis pouze do standardního mime.local.conf a nezávislé znovunačtení. Zachování nesouvisejících mapování, kontrola zastaralého náhledu, odmítnutí nestandardní cascade a nebezpečných souborů. Bez automatického povolování při aktualizaci a bez změny tokenů. Globální dopad na nativní DokuWiki je v UI uveden.

- Revize administrace: neutrální označení instalované verze, přehled konfigurace a odhadů limitů, navigace a oddělené formuláře zápisů, importu a citlivých tokenových akcí; opravené texty ACL, mediálního zámku a restartu PHP. Po výměně kódu se nezobrazuje formulář staré třídy. Ochrany admin session, CSRF a explicitního potvrzení zůstávají. Produkční ověření zatím neprovedeno.

## v0.5.3 – 2026-12-02

- Katalog technických příloh rozšířen o konfigurace, exporty, logy, kancelářské dokumenty bez maker, 3D modely, archivy, databáze SQLite, záznamy síťového provozu a známé hlavičky RouterOS backup. Nová diagnostika MIME v administraci a core_getAccessStatus; místní MIME konfigurace zůstává nezávislou podmínkou. Nové typy pouze ke stažení, bez spouštění/extrakce; strukturované typy a binární podpisy kontrolovány, nejde o antivirovou kontrolu ani ověření obnovitelnosti záloh. Podpora složených přípon tar.gz/tar.bz2/tar.xz. Zatím vývoj, bez produkčního ověření.

## v0.5.2 – 2026-12-02

- Volitelný režim zápisu příloh podle nativní ACL bez seznamu ID (`media_write_acl_all=true`), výchozí vypnutý. Explicitní aktivace správcem odvolá tokeny a změní epochu; přesná ID zůstávají volitelným režimem. Zachována kontrola formátu, ACL, guardu, revizí, integrity a referencí. Před rollbackem do 0.5.1 režim vypněte a nastavte přesná ID nebo vypněte import. Produkční ověření zatím neprovedeno.

## v0.5.1 – 2026-12-02

### Komfort práce s přílohami – první iterace
- core_uploadMediaFiles: 1–3 soubory z ChatGPT, dvojice podle pořadí seznamů files/media_ids, jednotlivě nejvýše 8 MiB, předběžná kontrola všech přesných cílových ID a originů. Každý přenos používá stávající nativní intent, ACL a guard; nikdy nepřepisuje. Neatomická dávka, zastavení po prvním nepotvrzeném výsledku, potvrzené soubory ponechány, další nepokuseny. Před opakováním znovu načíst stav.
- core_appendMediaLinks: 1–3 odkazy na existující čitelné přílohy do existující stránky, wiki:read + wiki:write + wiki:media:read, nativní ACL a očekávaná revize/MD5, pouze generované odkazy bez libovolného wiki textu. Nemění ACL příloh; názvy mohou být viditelné čtenářům stránky. Ověření souborů a zápis stránky nejsou atomické. První iterace prošla 595 hlášeními PASS (CI 46952359065); kompletní kandidát a živé ChatGPT fileParams pole vyžadují další ověření. Vydání je podmíněno plným CI včetně migrace z publikované v0.5.0 a rollbacku. Doplněno: soukromý export přes picker do ChatGPT (1 MiB, media-read ACL, SHA-256 v komponentě, výslovný souhlas a požadavek na uložení do knihovny; klientská podpora musí být ověřena), seskupený přehled uložených přesných cílů v administraci bez rozšíření oprávnění. Přenos PDF, ZIP a vybraných obrázků až 12 MiB, pouze s konečným PHP memory_limit a nejméně 192 MiB volné rezervy v příslušném procesu; jinak 8 MiB, ostatní formáty 8 MiB. Nejde o streamování ani záruku paměti celého hostu. Při rollbacku do v0.5.0 mohou soubory nad 8 MiB vyžadovat nativní správu médií. Přesná velikost dekódované Base64 se kontroluje i v nativním intentu před dekódováním; doplněny hraniční testy.

## v0.5.0 – 2026-12-02

### Odolnost CI/CD
- Záložní plánovaná kontrola přesného stabilního tagu na main (dvakrát za hodinu) reaguje na pozorované chybějící automatické push běhy. Pouze potvrzená nepřítomnost vydání spustí plné CI; již vydaný balíček se nepřepisuje, neplatná odpověď či chyba API zastaví obnovu. Publikace kontroluje také aktuální commit main. Nevyžaduje další tajný klíč. Skutečný plánovaný běh dosud neověřen.

### Bezpečnost aktualizátoru
- Po nativní instalaci se kontroluje úplná shoda stromu souborů s manifestem ověřeného ZIP, s jedinou výjimkou kořenového `manager.dat` vytvářeného Správcem rozšíření. Neočekávaný nebo zastaralý soubor způsobí zamítnutí a rollback; není automaticky mazán z předchozí instalace. Přidány unit testy a integrační scénář úspěšného nativního kopírování s neočekávaným souborem. Ověření CI dosud neprovedeno.
- Přechod z publikované v0.4.8 (připnutý SHA-256), rollback a zachování OAuth dat jsou součástí integračního scénáře. Stabilní vydání smí publikovat pouze úspěšný CI hlavní větve po push nebo výslovném ručním spuštění s volbou publikace; výchozí ruční spuštění pouze testuje. Produkční testy uploadu, replace, restore, konfliktu revize a odmítnutí nepovoleného ID byly provedeny na v0.4.8, nikoli na v0.5.0. Restart PHP po instalaci zůstává povinný.

## v0.4.8 – 2026-12-02

### Kompatibilita discovery se staršími OAuth tokeny
- v0.4.7 vyžadovala wiki:media:read i pro seznam a načtení statické HTML šablony pickeru, přestože ji deklarovala již při discovery. To může zablokovat obnovení aplikace před získáním nového scope. v0.4.8 umožňuje ověřenému tokenu wiki:read načíst pouze tuto pevnou statickou šablonu a seznam; neobsahuje wiki data, tajemství ani individuální konfiguraci. Čtení a zápis příloh, spuštění pickeru a jeho RPC nadále vyžadují původní příslušné scopes. Libovolné URI zůstává odmítnuté; při vypnutém binárním režimu je seznam prázdný.
- Test celého initialize/tools/list/resources/list/resources/read s base-only tokenem a skutečným starým tokenem po migraci, samostatné odmítnutí čtení a zápisu dat bez scope. Příčina konkrétní chyby klienta při refresh zatím není potvrzena jeho logy.

### Přímé ověření a instalace konkrétního vydání
- Automatická kontrola kromě seznamu vydání prověří nejvýše jeden následující patch tag od vyšší z nainstalované a nalezené verze. Řeší pozorovaný nesoulad seznamu a detailu GitHub API; neprohledává neomezené rozsahy tagů. Přímá kontrola konkrétní vyšší verze v administraci seznam úplně obchází.
- Instalace znovu ověřuje přesný tag a potvrzená metadata (verze, název, velikost, digest a příznak preview), nikoli nejvyšší verzi ze seznamu. Zachována výslovná autorizace správce, CSRF, zámky, limity, TLS, kontrola ZIP a SHA-256, transakční záloha a rollback. Žádné libovolné URL ani downgrade přes instalaci.
- Zobrazuje zdroj kontroly (seznam/tag) a rozlišuje chybějící tag, neplatná metadata, odmítnutí API/limit a nedostupnost serveru. 404 je považována za nepřítomnost jen u detailu tagu.
- Testy simulují zastaralý seznam a funkční detail tagu, ověřují přesný výběr, chybové stavy, změnu potvrzených metadat a přechod z publikovaných v0.4.6 a v0.4.7 s rollbackem. Zachovává OAuth opravy v0.4.7. Předběžná verze; starší instalovaný updater tuto novou funkcionalitu nemá, může být nutný jednorázový ověřený přechod.

## v0.4.7 – 2026-12-02

### OAuth discovery a nezávislé čtení příloh
- Nový rozsah wiki:media:read; wiki:read zůstává povinný pro všechny nástroje, čtení příloh již samo nezahrnuje. Staré tokeny zůstávají platné pro dříve výslovně udělené rozsahy, pro čtení příloh musí správce uživatele nově autorizovat; bez automatického rozšíření tokenu.
- Discovery po základní autentizaci nabízí nástroje podle konfigurace správce, nikoli podle již udělených rozsahů. Každý nástroj deklaruje vlastní securitySchemes i zrcadlo v _meta; chybějící rozsah vrací MCP mcp/www_authenticate s požadavkem na zachování dosavadních oprávnění a doplnění potřebného. Volání bez potřebného oprávnění je odmítnuto před předáním upstreamu nebo stažením souboru. ACL, mediální guard, přesná ID a síťová omezení beze změny.
- Nový core_getAccessStatus vrací skutečně udělené a povolené scopes, verzi a příznaky připravenosti guardu, nativních metod a importu, bez tajemství, cest a konkrétních ID.
- Testy všech 16 kombinací rozsahů, OAuth step-up, explicitního souhlasu, nulových vedlejších účinků při odmítnutí, upgradu z vydané v0.4.6 a rollbacku. Předběžná verze; podpora skutečného ChatGPT klienta musí být ověřena.

## v0.4.6 – 2026-12-02

### Oprávnění mediálního zámku na hostingu s ACL
- Při vytvoření nového souboru výslovně nastaví 0600 a ověří identitu inode před a po chmod. Nezávisí pouze na umask. Stávající zámek nikdy nepřepisuje ani neopravuje za běhu.
- Diagnostika v administraci rozlišuje existenci, režim, typ, počet odkazů, prázdnost, zapisovatelnost a ověřitelnost vlastníka; bez plné cesty nebo obsahu. Bezpečné pokračování po chybě pouze pro prázdný běžný marker s jediným odkazem a ověřeným PHP vlastníkem, pokud zámek ještě neexistuje a mediální zápisy jsou vypnuté. Ostatní neplatné stavy zůstávají blokované.
- Test reprodukuje umask s dědičnými ACL na Linuxu; přidány regresní testy opravitelného markeru a odmítnutí symlinků/hardlinků, migrace z publikované v0.4.5. Předběžná verze. Skutečná příčina na DSM zatím neověřena.

## v0.4.5 – 2026-12-02

### Příprava mediálního zámku z administrace
- Dvoufázová příprava: správce s CSRF a výslovným souhlasem vytvoří nový stabilní soubor 0600 a příznak čekající aktivace bez SSH. Mediální zápisy a digest jsou blokovány do výslovného potvrzení úplného ukončení a restartu PHP workerů a získání výhradního zámku. Plugin nedokáže sám prokázat restart, nepřepisuje soubory ani nemění oprávnění existujících cest. Při chybě zůstává stav blokovaný; přípravu lze opakovat.
- Konkrétní české a anglické chyby mediální politiky, blokace aktualizace/rollbacku během přípravy. Stávající platný ručně připravený zámek zachován; kontrola 0600, běžného souboru, jednoho hardlinku a vlastníka, je-li POSIX dostupné. Samotná příprava nemění OAuth konfiguraci ani nepovoluje zápis. Aktivace vyžaduje správce a restart, ne automatické hádání stavu PHP.
- Integrační testy administrace, CSRF, opakování, blokace před aktivací, skutečného restartu, souběhu a následného zápisu; upgrade z publikované v0.4.4 a rollback. Předběžná verze.

## v0.4.4 – 2026-12-02

### Volitelný veřejný HTTPS import
- Administrátor může výslovně vybrat import ze všech veřejných HTTPS hostitelů místo přesného seznamu. Výchozí režim i dosavadní konfigurace zůstávají přesné; prázdný seznam v přesném režimu vypíná import.
- Oprávnění wiki:media:write, přesná ID, ACL, guard, revize, MIME, SHA-256 a limity zachovány. Kontrola všech IPv4 DNS odpovědí, připnutí IP, TLS, zákaz proxy a přesměrování zachovány, doplněny výslovné zákazy zvláštních IPv4 rozsahů. Veřejný režim zvyšuje riziko autorizovaného zneužití, vyžaduje samostatnou egress ochranu; změna odvolává tokeny a mění vazbu OAuth/intentů.
- Testy administrace, nové autorizace, TLS importu bez seznamu, privátní adresy, přesměrování a limitu; migrace z publikované v0.4.3 v přesném režimu a rollback. Předběžné vydání.

## v0.4.3 – 2026-12-02

### Oprava skutečného předávání příloh
- Produkční diagnostika v0.4.2 potvrdila korektní objekt s očekávanými poli, ale odmítnutí formátu file_id. Identifikátor je pouze neprůhledné doprovodné metadata; nepoužívá se k autorizaci, sestavení URL ani cílové cesty. Vyžaduje se řetězec do 8192 bajtů (včetně prázdného), bez závislosti na neveřejném formátu poskytovatele.
- Sdílená validace a diagnostika v2, testy nestandardního a dlouhého ID, zachování kontroly typu a velikosti, OAuth, ACL, guardu, HTTPS allowlistu, DNS/TLS, MIME a SHA-256. Test skutečného publikovaného v0.4.2 a rollbacku. Předběžné vydání; reálný import zatím nepotvrzen.

## v0.4.2 – 2026-12-02

### Diagnostika předávání souborů
- Samostatný čtecí nástroj core_inspectMediaFile zjišťuje pouze typ argumentu, přítomnost známých polí, typy hodnot a příznaky striktní validace. Podporuje diagnostiku objektu, pole i JSON řetězce. Nevrací hodnoty, URL, ID, názvy souborů ani neznámé klíče, nic nestahuje ani nezapisuje.
- Kontroly importu a OAuth zůstávají beze změny. Nové integrační testy včetně migrace skutečného publikovaného v0.4.1 a rollbacku. Předběžné vydání; konkrétní příčina odmítnutí reálného fileParams zatím nepotvrzena.

## v0.4.1 – 2026-12-02

### Předběžná oprava přenosu příloh
- Diagnostika nerozpoznaného fileParams: samotné ID souboru je pouze stav bez stažení, nikoliv URL ani oprávnění k zápisu. Přímý import stále vyžaduje plný objekt.
- Alternativní komponenta pro výběr souboru z knihovny ChatGPT nebo disku využívá autorizované window.openai API a privátní nástroje bez automatického převodu fileParams. Uživatel výslovně potvrdí cílové ID a operaci; zachovány allowlist, OAuth, guard, MIME a SHA-256. Přenos a komponenta v reálném klientu zatím neověřeny.
- Omezený statický MCP resource; bez libovolných cest, bez externího kódu či síťového přístupu komponenty. Testy diagnostiky, ACL a importu přes aliasy; vydat pouze jako pre-release po zeleném CI.

## v0.4.0 – 2026-12-01

### Předběžné vydání (pro řízené provozní ověření)
- Po aktualizaci i rollbacku je povinný restart všech PHP workerů a kontrola MCP discovery; CI zaznamenalo občasný předchozí seznam nástrojů i po potvrzení souborů na disku. Updater doplněn o best-effort invalidaci OPcache po instalaci, nenahrazuje restart.
- Diagnostický core_probeMediaFile zjistí pouze syntakticky validní HTTPS hostname přílohy a stav allowlistu, bez DNS, stahování nebo zápisu; umožní bezpečně připravit import na skutečném klientovi. Při aktivním debug logu je skryt a blokován.
- Správa příloh: výpis, vyhledávání, metadata, historie a reference, čtení Base64 do 64 KiB, SHA-256 a nativní odkaz ke stažení. Nahrání, náhrada, obnova a mazání přes samostatný OAuth scope a přesné ID; ve výchozím stavu vypnuto. Společný zámek nativních požadavků, nativní ACL, preconditions, archiv a konzervativní kontrola referencí.
- Import příloh přes openai/fileParams do 8 MiB, explicitně povolené HTTPS hostitele, kontrola a připnutí veřejné IPv4 bez přesměrování. Kontrola přípony/MIME a obsahu, privátní jednorázový intent, SHA-256, bez sdílení tokenů nebo dočasné URL. Přímý odkaz vyžaduje samostatné oprávnění prohlížeče v DokuWiki.
- Integrační testy ACL, souběhu, CRUD, větších souborů a aktualizace z v0.3.0 přes v0.3.1. Skutečný ChatGPT klient, Synology, limity paměti/logy a bezpečnostní kontrola jsou podmínky stabilního vydání. Pre-release lze publikovat pouze z main po úspěšném CI; nejprve musí být nainstalována v0.3.1. Po instalaci povinně restartovat PHP, ponechat mediální zápisy vypnuté do ověření prostředí. Záloha a rollback v administraci.

## v0.3.1 – 2026-12-01

### Migrační meziverze (kandidát)
- Updater přijímá přesně dva budoucí kořenové soubory action.php a remote.php. Samotný balíček je neobsahuje, takže jej přijme původní updater v0.3.0. Ostatní omezení ZIP a bezpečnostní kontroly zůstávají.
- Tato meziverze nepřidává mediální nástroje ani nemění OAuth data. Před publikací v0.4.0 musí být dostupná a nainstalovaná v0.3.1; později starý updater vybírá nejvyšší verzi a může meziverzi přeskočit. Bez ověření instalace a rollbacku nevydávat.

## v0.3.0 – 2026-12-01

### Stabilní vydání
- První stabilní vydání po úspěšném produkčním ověření v0.2.8 na Synology a ChatGPT dne 1. 12. 2026. Funkční kód, závislosti a formát úložiště zůstávají beze změny. Aktualizovány verze, dokumentace a publikační workflow (bez příznaku prerelease).
- Produkční test: účet MCP bez administrátorských oprávnění, vytvoření, čtení, doplnění a úprava testovací stránky, načtení všech tří revizí, odmítnutí zastaralé revize, nesprávného hashe a prázdného zápisu. Existující dokumentace beze změny.
- Základ v0.2.8: [CI č. 274](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46684316294), 160 hlášení PASS včetně Chromium, PKCE, obnovy tokenu, ACL, migrace a rollbacku. Publikace v0.3.0 je podmíněna opakováním celého CI.

### Aktualizace a omezení
- Aktualizujte přes administraci MCP OAuth; nevyžaduje nové klíče, změnu klienta ani nové nastavení oprávnění. ZIP a SHA-256 jsou publikovány společně. Každé nasazení ověřte samostatně; nezávislý bezpečnostní audit zatím neproběhl. Obnova tokenu, zakázané ACL a migrace byly samostatně testovány v CI, nikoli na produkčním hostingu.

## v0.2.8 – 2026-12-01

### Opraveno
- Autorizační stránka povolí v CSP `form-action` vlastní doménu a výhradně původ (HTTPS origin) registrované callback adresy. Prohlížeč tak může dokončit přesměrování po potvrzení souhlasu. Přesná callback URL, jednorázový souhlas, PKCE a ACL se nadále kontrolují; CSP ostatních odpovědí se nemění.

### Ověření a omezení
- HTTP integrační test kontroluje CSP; CI nově zahrnuje skutečný Chromium s lokálním klientem na odlišném originu, potvrzením souhlasu a výměnou kódu za token. Nejde o produkční ChatGPT ani Safari. Skutečné chování hostingu vyžaduje ověření.
- Po aktualizaci zahajte novou autorizaci. Klíče a konfigurace zůstávají zachovány.

## v0.2.7 – 2026-12-01

### Opraveno
- Autorizační souhlasy jsou samostatné, jednorázové a vázané na přihlášenou relaci a konkrétní požadavek včetně aktuální konfigurace. Nejvýše osm otevřených souhlasů, platnost deset minut. Změna pořadí parametrů nemění jejich význam.
- Formulář explicitně odesílá na ověřenou vlastní autorizační URL; uložení relace se kontroluje před zobrazením souhlasu i před vydáním kódu.

### Přidáno
- Česká a anglická obrazovka souhlasu a konkrétní diagnostické kódy pro chyby relace, CSRF, platnosti a změněných parametrů. Log obsahuje pouze pevný důvod odmítnutí, nikoli tajné údaje.

### Ověření a omezení
- Integrační pokrytí více otevřených formulářů, změny pořadí parametrů, změněného požadavku, opakovaného použití souhlasu a českého zobrazení. PKCE, kontrola Origin a ACL zůstávají zachovány. Skutečná příčina dosavadního access_denied na Synology nebyla potvrzena; vyžaduje ověření novým autorizačním pokusem.
- Aktualizace nemění uložené klíče, klienta ani OAuth databázi. Po aktualizaci zahajte novou autorizaci; staré otevřené formuláře nelze použít.

## v0.2.6 – 2026-12-01

### Opraveno
- Autorizační navigace OAuth GET již není blokována kontrolou Origin určenou pro MCP. Potvrzení souhlasu s neprůhledným Origin `null` je možné pouze s platnou relací a jednorázovým CSRF tokenem svázaným s požadavkem. Cizí explicitní Origin u POST je nadále odmítnut.
- Kontrola Host, PKCE, callback, resource a rozsahů zůstává zachována. Kontrola Origin pro MCP a tokenový endpoint se nemění; nepřidává se CORS.

### Ověření a omezení
- Integrační test simuluje navigaci z ChatGPT, neprůhledný Origin, odmítnutí cizího POST a neplatného CSRF. Skutečné připojení ChatGPT je třeba ověřit na hostingu.

## v0.2.5 – 2026-12-01

### Přidáno
- Samostatná hodnota `*` v seznamu povolených stránek umožní výslovně povolit zápis do celé wiki podle ACL účtu MCP. Prázdný seznam ani kombinace hvězdičky a ID stránek nejsou při povoleném zápisu přijaty.
- Zachovány kontroly identity, ACL, revize, hashe, zámků a zákaz mazání i administrativních nástrojů. Změna konfigurace odvolává dosavadní OAuth tokeny.

### Ověření a omezení
- Integrační test ověřuje vytvoření stránky mimo původní seznam a odmítnutí zápisu do jmenného prostoru zakázaného ACL. Skutečné připojení ChatGPT vyžaduje samostatné ověření.

## v0.2.4 – 2026-12-01

### Opraveno
- Průvodce sám nastaví oprávnění 0700 prázdného úložiště, i pokud již existuje s širšími právy. Po změně oprávnění znovu ověří přístup PHP. Nemění vlastníka ani oprávnění nadřazených nebo neprázdných adresářů; HTTP ochrana je nadále povinná.
- Rozlišení chyb vytvoření, čtení a změny oprávnění adresáře v české i anglické administraci.

### Ověření a omezení
- Regresní test předem vytvořeného prázdného adresáře 0755 a zachování neprázdného adresáře. Skutečné chování DSM ACL vyžaduje ověření na hostingu.
- Pokud ještě není OAuth nastaven, aktualizujte ověřeným ZIP přes Správce rozšíření.

### Přidáno
- Dvojjazyčný changelog s historií všech dosavadních verzí.
- Pravidla údržby a kontrola changelogu v CI; podklady pro poznámky k novým vydáním.

## v0.2.3 – 2026-12-01

### Přidáno
- Kontrola a instalace aktualizací z administrace MCP OAuth, s porovnáváním semantických verzí, zobrazením změn a výslovným potvrzením správce.
- Kontrola SHA-256, velikosti a struktury ZIP; pevný zdroj GitHub Releases.
- Záloha kódu v chráněném úložišti, obnova při chybě kopírování a ruční návrat k předchozí verzi.
- Zámek požadavků a příznak nedokončené aktualizace; český a anglický návod k obnově.

### Ověření a omezení
- CI č. 147: nativní instalátor DokuWiki Mort, simulované selhání, aktualizace na testovací 0.2.4 a návrat; konfigurace, klíče, SQLite a existující OAuth přístup zůstaly zachovány.
- První instalace aktualizátoru je ruční. Další aktualizace vyžadují PHP Zip a funkční chráněné úložiště. SHA-256 ze stejného vydání není nezávislý podpis. Při pádu PHP může být nutná ruční obnova kódu; data OAuth se nevracejí.
- [PR #5](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/5) · [CI č. 147](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46664744007)

## v0.2.2 – 2026-12-01

### Přidáno
- České a anglické administrační rozhraní včetně známých validačních chyb; anglická varianta pro ostatní jazyky.
- Vlastní SVG logo a podklady pro registraci v katalogu DokuWiki.

### Změněno
- Název, autor a popis pluginu; dokumentace aktualizovaná pro nové rozhraní.

### Ověření a omezení
- CI č. 114: česká administrace, překlady chyb, anglická náhradní varianta a původní OAuth a migrační testy.
- Veřejná registrace v katalogu nebyla provedena. Při kontrole historie nebyl tag v0.2.2 dostupný; záznam vychází ze sloučeného PR, nikoli z ověřeného release balíčku.
- [PR #4](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/4) · [CI č. 114](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46660223986)

## v0.2.1 – 2026-12-01

### Přidáno
- Přenositelné úložiště `@data/mcpoauth` s relativním konfiguračním ukazatelem.
- Netajné kontrolní požadavky před vytvořením klíčů a průběžná kontrola ochrany úložiště.
- Dvojjazyčný postup migrace při zachování veřejné URL; kompatibilita s externím úložištěm z v0.2.0.

### Ověření a omezení
- CI č. 86: přesun testovací wiki na jinou absolutní cestu, zachování OAuth tokenu, jeho obnova a revizně kontrolovaný zápis.
- Při úložišti uvnitř datové složky je nutné zakázat veškerý HTTP přístup na proxy i backendu. Kontroly pluginu nenahrazují ochranu všech aliasů webovým serverem.
- [PR #3](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/3) · [CI č. 86](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46658316227)

## v0.2.0 – 2026-12-01

### Přidáno
- Průvodce v administraci DokuWiki s automatickým generováním RSA klíčů, OAuth klienta, tajného a šifrovacího klíče a získáním nativního tokenu.
- Jednorázové zobrazení tajného klíče, jeho výměna, odvolání současných tokenů a lokální diagnostika.
- Nastavení omezeného zápisu a seznamu povolených stránek přes administraci.

### Ověření a omezení
- CI č. 42: přístup správce, CSRF, soukromé úložiště, zachování existující konfigurace a revokace.
- Ruční generování klíčů již není nutné při funkčních oprávněních PHP. Původní postup používá externí soukromý adresář.
- [PR #2](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/2) · [CI č. 42](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46652264534)

## v0.1.0 – 2026-12-01

### Přidáno
- První samostatný doplněk pro přímé HTTPS/OAuth připojení k původnímu MCP pluginu bez tunelu.
- OAuth autorizační kód s PKCE S256, metadata autorizačního serveru a chráněného zdroje, souhlas účtem DokuWiki a SQLite stav tokenů.
- Čtení ve výchozím režimu, volitelný zápis do povolených stránek s kontrolou ACL, revize a hashe; blokování mazání a administrativních operací.
- Ruční konfigurace, instalační návod, testy a sestavení ZIP s Composer závislostmi.

### Ověření a omezení
- CI č. 25: OAuth, bezpečnostní regrese a integrace DokuWiki Mort.
- Předběžná verze, ruční tvorba klíčů a konfigurace. Reálné připojení ChatGPT nebylo ověřeno.
- [PR #1](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/1) · [CI č. 25](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/46649110742)
