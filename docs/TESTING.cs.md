# Metodika testování

**Čeština** | [English](TESTING.en.md) · [Rozcestník](README.md)

## Povinné vrstvy

| Vrstva | Důkaz |
|---|---|
| Statická kontrola | PHP syntax, oba changelogy, dokumentace a odkazy, Composer lock/platform/audit |
| Jednotkové a knihovní testy | ToolPolicy, všech 32 kombinací scope, OAuth, monitoring, formáty, FileImport, guard, updater |
| Integrace | Mort c a připnutý MCP, lokální HTTPS, Chromium, PHP 8.4/8.5, záporné ACL, refresh, guard, migrace a rollback |
| Balení | ověřený ZIP se závislostmi, SHA-256, round-trip artefaktu |
| Akceptace | skutečný klient, samostatný hosting, produkční konfigurace, bezpečnostní revize |

Pro lokální vývoj v izolované kopii: `composer install --no-interaction --no-dev --prefer-dist`, `composer audit --no-dev`, `python3 tests/check_changelog.py`, `python3 tests/check_docs.py`, `php tests/tool_policy.php`, `php tests/api_contract.php`, `php tests/monitoring.php`, `php tests/monitoring_load.php 4`, `php tests/oauth_flow.php`. Úplný a rozhodující seznam je v CI workflow; E2E vyžaduje izolovaný Linux, certifikát a síťovou fixture a nesmí běžet s produkčními tajemstvími. CI nepouštět do živé wiki.

## Kritéria a evidence

Čtvrtá větev `nginx-fpm-opcache-apache` opakuje celou E2E sadu s aktivní OPcache (validace časových značek, revalidate_freq=0, file_update_protection=0). Cílená sonda skutečného Apache na loopbacku ukončuje TLS přímo, ověřuje odlišný UID webserveru, aktivní cache PHP skriptu, předání Authorization, OAuth identitu, ACL a ochranu soukromých cest. Využívá stejné FPM a syntetickou wiki, původní proxy zůstává pro testy závodů. Nejde o plnou Apache E2E; žádná deklarace nového hostingu před výsledkem CI.

- Kladné i záporné scénáře; žádné oslabení ACL nebo preconditions kvůli testu. Při chybě znovu ověřit stav dat a rollback.
- Pro souběh měřit p50/p95/p99/max, počty odmítnutí a integritu dat; srovnat monitoring zap/vyp a uvést prostředí. Záměrné ACL blokace nepočítat mezi neočekávané chyby.
- PR #51: izolovaný read-only HTTPS profil 1/4/8 klientů, nejvýše 1 % ztrát auditu, při vypnutí žádné nové auditní čtení; žádné neočekávané chyby ani změny hashů. Latence nemá schválené SLA. Skutečné přenosy a zápisy při souběhu testovat odděleně.
- Uvést commit, PHP/DokuWiki/upstream, run ID, datum, scénář, výsledek, omezení. PASS na jiné revizi nepřenášet na kandidáta; počty řádků PASS nejsou počty unikátních testů.

Podrobné výsledky a otevřené brány: [připravenost](RELEASE_READINESS.cs.md), [kompatibilita](COMPATIBILITY.cs.md). Pravidla přípravy změn: [AGENTS.md](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/AGENTS.md).

Při regresi historie smazané přílohy drží nezávislý sdílený zámek až při soukromém fallbacku, aby se testovala skutečná neúspěšná konverze na výhradní zámek, nikoli pouze odmítnutí vstupu do native requestu. Očekáván HTTP 503, Retry-After 5, záznam guard_busy, nezměněný changelog a média i úspěšné čtení po uvolnění; negativní ACL scénáře zůstávají povinné.

## Síťová akceptace updateru

Povinný CI test skutečného HTTPS downloaderu v PHP 8.4 CLI používá předem autentizovaně získaná a ověřená metadata vydané v0.8.2 (`MCP_UPDATER_METADATA_FILE`, pouze test), ale skutečný `Updater::get()` stahuje ZIP i checksum přes HTTPS bez předání CI tokenu; kontrola digestu, velikosti, archivu, nepovoleného hostu a limitu odpovědi zůstává povinná. Bez fixture příkaz `MCP_UPDATER_NETWORK_TEST=1 php tests/updater.php` ověřuje také anonymní API cestu a při odmítnutí selže. Lze jej spustit v izolovaném prostředí nebo ručně přes workflow_dispatch s `live_anonymous_metadata=true`. Výsledek anonymní síťové akceptace evidovat samostatně pro přesný kandidát; zelené běžné CI není důkazem této cesty. Nejde o úplnou síťovou instalaci. Žádné produkční tokeny ani změna runtime.
