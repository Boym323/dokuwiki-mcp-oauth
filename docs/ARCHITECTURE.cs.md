# Architektura

**Čeština** | [English](ARCHITECTURE.en.md) · [Rozcestník](README.md)

## Hranice a datové toky

```mermaid
flowchart LR
  C[ChatGPT / MCP client] -->|HTTPS OAuth PKCE| O[mcpoauth oauth.php]
  O --> S[(Privátní SQLite a klíče)]
  C -->|HTTPS bearer JSON-RPC| P[mcpoauth mcp.php]
  P -->|ověření tokenu a scope| S
  P -->|pevný HTTPS upstream| N[Nativní MCP]
  N -->|Identita a ACL| W[DokuWiki stránky a média]
  P -->|metadata bez obsahu| M[(Privátní monitoring)]
  A[Administrátor DokuWiki] --> D[admin.php]
  D --> S
  D --> M
```

Dva PHP požadavky mohou běžet současně pro jednu MCP operaci. Proxy nesmí přijmout libovolný upstream od klienta. Původní MCP a autentizace wiki zůstávají zachované; OAuth nevytváří administrátorskou identitu. Ověření scope není náhradou ACL. Soukromá konfigurace, klíče, SQLite, staging a telemetrie nejsou veřejnými HTTP zdroji.

| Komponenta | Úloha |
|---|---|
| oauth.php, src/OAuth.php | OAuth autorizace, krátkodobé tokeny a rotace refresh |
| mcp.php, src/ToolPolicy.php, src/Upstream.php | Ověření, seznam povolených nástrojů, validace, pevný upstream |
| action.php, remote.php, MediaGuard, MediaMutation | Nativní identity, guard, omezené privátní operace, ACL a preconditions |
| FileImport, StreamMedia, MediaFormats | Kontrola zdroje, velikosti, formátu, diskový staging a SHA-256 |
| admin.php, Storage, Updater | Průvodce, chráněná konfigurace, diagnostika a ověřené aktualizace |
| Monitoring | Best-effort audit metadat a nativních zámků |

## Kapacita PHP (nevydáno)

Přenositelné úložiště ověřuje HTTP ochranu a proxy následně provádí vnořené nativní HTTPS RPC. Rezervujte kapacitu pro nativní workery a běžný web; jako konzervativní výchozí bod omezte souběžné veřejné MCP/OAuth požadavky pod polovinu dostupných PHP workerů, případně použijte oddělené pooly. Není to univerzální SLA ani důkaz pro streamy; velikost a dobu přenosů, CPU, RSS/PSS a dostupnost disku měřte zvlášť. Izolovaný CI profil se čtyřmi FPM workery a dvěma veřejnými požadavky ověřuje čtení/zápis při umělém zpoždění nativního RPC, fail-closed při 503 a následné zotavení. Vypisuje počet měření, p95/max a dostupný RSS vzorek workerů; neověřuje produkční DSM ani vyčerpání celého poolu. HTTP ochranu nikdy nevypínejte kvůli kapacitě.

## Trvalá rozhodnutí

- Výchozí režim pouze čtení; širší oprávnění jsou explicitní opt-in a nadále podléhají nativní ACL.
- Přenositelné úložiště @data/mcpoauth pouze po ověření ochrany všech datových cest; externí privátní adresář je alternativa.
- Stránky měnit s revizí a hashem; média se SHA-256 a preconditions dle operace. Po nejednoznačném výsledku znovu načíst stav, ne slepě opakovat.
- Diskový import je volitelný a omezený jednou staging lane; mediální guard koordinuje prověřené nativní cesty. Neznámé verze a syntaxe se nepovolují automaticky.
- Aktualizace nemá měnit ACL nebo OAuth stav bez explicitního důvodu. Kódový rollback není obnova dat.

Podrobnosti: [API](API.cs.md), [hrozby](THREAT_MODEL.cs.md), [média](MEDIA.cs.md), [migrace](MIGRACE.cs.md), [monitoring](MONITORING.cs.md). Významné změny architektury zdůvodnit v PR (kontext, alternativy, rozhodnutí, důsledky, důkaz).
