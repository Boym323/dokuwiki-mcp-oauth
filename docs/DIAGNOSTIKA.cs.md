# Diagnostika a provoz

**Čeština** | [English](TROUBLESHOOTING.md)

[Úvod](../README.md) · [Průvodce](PRUVODCE.cs.md) · [Instalace](INSTALACE.cs.md) · [ChatGPT](CHATGPT.cs.md)

## Rychlá diagnostika

| Projev | Co ověřit |
|---|---|
| ZIP nelze nainstalovat | Zda používáte skutečný release asset s vendor/autoload.php, nikoliv GitHub Source code ZIP; správný kořen mcpoauth. |
| Průvodce chybí nebo selže | Relace správce v prohlížeči, aktivní původní MCP, PHP moduly, zapisovatelný conf a prázdné chráněné úložiště nepřístupné přes webové aliasy, oprávnění 0700, open_basedir. |
| Přenositelné úložiště selže | Ověřte úplný zákaz HTTP přístupu k data na proxy i backendu, TLS/DNS a dostupnost vlastní veřejné domény z PHP. Viz [migrace](MIGRACE.cs.md). |
| HTTP 404 | Cestu pluginu, pravidla Web Station, přesný well-known přepis, umístění wiki v podadresáři. |
| HTTP 500 server_error | PHP 8.4 FPM a moduly, skutečnou cestu conf/mcpoauth.path, oprávnění soukromého adresáře a klíčů, open_basedir, čitelnost vendor, PHP error log. |
| HTTP 401 bez tokenu | Očekávaný stav. Zkontrolujte WWW-Authenticate s resource_metadata. |
| HTTP 401 po autorizaci | Zda klient předává nový OAuth token, ne nativní DokuWiki token, platnost/obnovu tokenu, dostupnost RSA public.pem, změnu konfigurace. |
| HTTP 403 invalid_host | Reverse proxy musí předávat skutečný veřejný Host včetně portu, pokud je použitý. |
| HTTP 403 invalid_origin | MCP odmítá cizí Origin. Neobcházejte ochranu wildcardem; skutečné chování klienta zaznamenejte bez tajných údajů. |
| OAuth discovery selže | Obě well-known URL musí vracet JSON s přesně shodným issuer a resource. Zkontrolujte i přímé metadata endpointy. |
| OAuth invalid_request | Přesný callback, ID, state, response_type=code, PKCE S256, resource. |
| OAuth invalid_client | ID a původní client secret, ne hash; metoda client_secret_basic nebo client_secret_post. |
| OAuth invalid_scope | Začněte pouze wiki:read. wiki:write je povoleno jen při enable_writes=true a novém souhlasu. |
| OAuth invalid_grant | Vypršel nebo byl již použit autorizační kód/refresh token, nesouhlasí verifier nebo redirect URI. Zahajte nový autorizační tok. |
| HTTP 503 temporarily_unavailable | Probíhá výměna tokenu; klient může opakovat po Retry-After. Při opakovaných chybách prověřte souběh a SQLite. |
| Consent vrací 403 | Přihlaste se v autorizačním prohlížeči přes standardní DokuWiki login jako mcp_agent; admin, manager a tokenové relace jsou odmítnuty. |
| MCP volání 500 / timeout | TLS/DNS a dostupnost původního MCP ze Synology, nativní token, Remote API skupinu, identitu core_whoAmI, kapacitu PHP-FPM a proxy. |
| write_page_denied | Zápis není povolen nebo ID není přesně v write_pages. |
| write_acl_denied | ACL pro uživatele mcp_agent; vytvoření vyžaduje create, změna edit. |
| page_locked / another_write_in_progress | Probíhá editace. Nepřepisujte zámek bez ověření. |
| revision_conflict | Dokument byl změněn. Načtěte aktuální obsah a hash/revizi, připravte nový návrh. |
| write_not_confirmed / write_confirmation_failed | Stav je nejistý; před dalším pokusem načtěte skutečný obsah a historii. |

## Kontrola serveru bez přihlašovacích údajů

```sh
BASE=https://wiki.example.invalid
ISSUER="$BASE/lib/plugins/mcpoauth"

curl -fsS "$ISSUER/oauth.php?action=metadata"
curl -fsS "$ISSUER/oauth.php?action=resource-metadata"
curl -fsS "$BASE/.well-known/oauth-authorization-server/lib/plugins/mcpoauth"
curl -fsS "$BASE/.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php"
curl -sS -i -X POST -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' "$ISSUER/mcp.php"
```

Metadata se očekávají s HTTP 200, anonymní MCP s HTTP 401. Není nutné přidávat do příkazů žádný tajný údaj. Zkontrolujte, že požadavek nepřesměrovává na nezabezpečené HTTP. Pokud přímé metadata fungují a well-known nikoli, řešte reverse proxy.

## Bezpečnost a pravidelná údržba

- Sledujte aktualizace DokuWiki, původního MCP pluginu, PHP a Composer závislostí. Po změně zopakujte CI a integrační test na stagingu.
- Uchovávejte klíče, databázi tokenů i local.php mimo veřejné adresáře včetně webových aliasů. Zálohy těchto souborů jsou citlivé.
- Omezte logy, velikost požadavků a souběh na reverse proxy. Nevkládejte tokeny do logů, screenshotů, issues ani chatu. Z auditních záznamů sdílejte pouze nezbytné anonymizované chyby.
- Zatím jde o jednoho registrovaného klienta a účet wiki. Nezapínejte neomezené anonymní volání ani veřejnou dynamickou registraci.
- Při podezření na únik původního tokenu jej zneplatněte v DokuWiki. Při změně OAuth konfigurace nespoléhejte na trvalou revokaci pouhým přepnutím zpět; podle potřeby zastavte provoz, odvolejte tokeny a rotujte klíče.
- Při incidentu postupujte podle části Bezpečné odstavení v instalačním návodu.

## Co přiložit k hlášení chyby na GitHubu

Verzi pluginu, DokuWiki, PHP a DSM, typ web serveru/reverse proxy, anonymizovanou HTTP odpověď, očekávaný a skutečný výsledek, kroky reprodukce a zda problém nastává při discovery, autorizaci, token exchange nebo MCP volání. Nikdy nepřikládejte skutečný local.php, JWT, client secret, databázi tokenů, obsah neveřejné wiki ani privátní klíče.

Aktuální omezení: připojení ChatGPT a řízený zápis byly ověřeny na jednom nasazení Synology s v0.2.8. Pro každé nasazení ověřte provozní limity PHP-FPM, ACL a ochranu úložiště. Nezávislá bezpečnostní kontrola zatím neproběhla.

## Přílohy a MIME

| Projev | Kontrola |
|---|---|
| media_extension_denied | Přípona není povolena nativní MIME konfigurací; porovnejte katalog a media_formats_native_ready. |
| media_mime_denied | Nesoulad MIME, nuceného stažení nebo obsahu; nenahrazujte typ nebezpečným mapováním. |
| MIME automatický zápis zablokován | Zkontrolujte mode, UID/GID a důvod v administraci; DSM skupinová ACL vyžadují ruční náhled. |
| Chybí media scope | core_getAccessStatus, nový OAuth souhlas; discovery není grant. |
| ACL / guard / revize | Ověřte cílovou ACL a guard, znovu načtěte revizi a digest. |
| Velký soubor | Diskový import podle nastavení a formátu, až 512 MiB jako konfigurační strop; picker 1–4 MiB podle guardu a paměti. |

[Správa příloh](MEDIA.cs.md).

Na DSM může `stat` spuštěný jako root hlásit 0770 a `sudo -u http stat` 0777 u stejného souboru. Diagnostika uvádí pohled PHP, ne efektivní ACL. Od v0.5.6 je ruční náhled v obou případech čtecí a nezapisuje; pro skutečnou změnu postupujte dle [správy příloh](MEDIA.cs.md).

Diskový přenos: stream_busy znamená obsazenou lane nebo nedávný osiřelý staging; stream_disk_space nedostatečnou rezervu, stream_storage_unsafe nevyhovující privátní soubor. Při timeoutu nejdřív načtěte stav a digest. Neodstraňujte zámek ani aktivní staging. [Přenosy](MEDIA.cs.md).

3MF při diskovém režimu: media_mime_denied znamená nevyhovující ZIP, CRC, OPC/XML či limit dekomprese; media_validation_timeout překročení času validace. Viz [limity 3MF](MEDIA.cs.md). Samotná vyšší velikostní konfigurace bezpečnostní limity ZIP/XML nezvyšuje.

Od v0.6.3: media_guard_busy je nadále bezpečnostní HTTP 503 s Retry-After: 5. Běžná HTML GET/HEAD navigace zobrazí česko-anglické vysvětlení, API JSON zůstává stejné. core_getAccessStatus uvádí media_guard_shared_wait_ms=750 a media_guard_exclusive_wait_ms=1500; guard_ready znamená připravenou konfiguraci, nikoli momentálně volný zámek. Log mcpoauth: 3mf prevalidation elapsed_ms a media guard exclusive wait_ms/elapsed_ms umožní porovnat fáze; elapsed je do začátku shutdown callbacku, nikoli přesné měření úplného uvolnění. Neobsahují soubor, URL ani token. Při dlouhých výpadcích ověřte PHP workery a logy, zámek neodstraňujte. Při nejednoznačném zápisu ověřte cíl a hash.


Od v0.7.0: neúplný audit znamená dílčí výsledek, nikoli neexistenci souboru nebo referencí. U `core_moveMedia` s neúplným výsledkem načtěte zdroj i cíl, neprovádějte automatické opakování. Přenos nepřepisuje cíl a neaktualizuje odkazy. Preflight není rezervace cíle. U privátního exportu ověřte guard, memory_limit obou PHP workerů, podporu klienta a skutečný `picker_export_max_bytes` (horní hranice proxy).


Při `media_reference_check_incomplete` použijte `core_preflightMediaMove` (od v0.7.1) a v administrátorském PHP logu vyhledejte `mcpoauth: media reference scan blocked reason=`. Příčina se nevrací klientovi, aby neprozradila skryté stránky. Pokud je důvod `unreviewed_plugin`, identifikátor pluginu slouží pouze k následné bezpečnostní revizi. Nelze automaticky považovat nulové indexované reference za bezpečný přesun nebo mazání. Viz [správa příloh](MEDIA.cs.md).


Na DSM se při produkční diagnostice 3. 12. 2026 zprávy PHP `mcpoauth:` objevily v `/volume1/@appdata/WebStation/log/apache24_error_log`. Pro `reason=unreviewed_plugin plugin=wrap_divwrap` obsahuje v0.7.2 výjimku pouze pro skutečné ověřené zdrojové soubory WRAP 2026-06-02. Pokud blokace přetrvá, ověřte SHA-256 zdrojů a skutečný restart PHP workerů; další neznámou syntaxi nepovolujte automaticky.


Ve v0.7.3 `native_deleted_media_history_available` hlásí dostupnost nativní chráněné alternativy. `Media history unavailable.` může znamenat nepřístupné ID, chybějící/velký changelog, guard, omezení mediarevisions nebo neplatnou cestu. Nepoužívejte změnu ACL jako obcházení; historie dostupných revizí není zálohou ani seznamem všech smazaných souborů.

## Monitoring MCP (v0.8.0)

Administrace → MCP OAuth → Diagnostika: souhrn požadavků, chyb, bajtů a zámků za nejvýše sedm UTC dnů, retence 0–90 dnů. Metriky jsou best-effort a nezahrnují všechna HTTP spojení. Viz [Monitoring a diagnostika](MONITORING.cs.md).

## Provozní upřesnění kandidáta 1.0.0

Kandidát 1.0.0: kolize čtecích mediálních nástrojů vracejí HTTP 503, Retry-After: 5 a media_guard_busy; bezpečné čtení lze opakovat po uvolnění. Zápisy při nejednoznačném výsledku neopakujte bez ověření. CLI údržbu (např. bin/indexer.php) spouštějte pod skutečným účtem PHP-FPM, nikoli jiným UID; neplatný/obsazený guard končí na STDERR s kódem 1. Zámky nikdy neodstraňujte ani neměňte za provozu. Chyba media_filesystem_mismatch znamená, že staging state_dir a cílový adresář médií neleží na stejném souborovém systému nebo stav nelze ověřit. Přesuňte úložiště schválenou offline migrací; žádný neatomický fallback. U přenositelného úložiště zajistěte statickou blokaci data na webserveru, kapacitu pro vnořené požadavky a měřte souběh na cílovém hostu. Preferujte soukromý externí state_dir mimo všechny webrooty a aliasy, na stejném filesystemu; runtime HTTPS ochranu nevypínejte.
