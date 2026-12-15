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
| src/ResourceRegistry.php | Pevný kontrakt resources/list a resources/read po autorizaci v dispatcheru; žádné nové oprávnění |
| src/PageWriteHandler.php | Formátování odpovědí mutací stránek, po kontrole scope a identity v dispatcheru; Upstream nadále vlastní nativní zápis, ACL a preconditions |
| action.php, remote.php, MediaGuard, MediaMutation | Nativní identity, guard, omezené privátní operace, ACL a preconditions |
| FileImport, StreamMedia, MediaFormats | Kontrola zdroje, velikosti, formátu, diskový staging a SHA-256 |
| admin.php, Storage, Updater | Průvodce, chráněná konfigurace, diagnostika a ověřené aktualizace |
| Monitoring | Best-effort audit metadat a nativních zámků |

## Kapacita PHP (nevydáno)

Přenositelné úložiště ověřuje HTTP ochranu a proxy následně provádí vnořené nativní HTTPS RPC. Rezervujte kapacitu pro nativní workery a běžný web; jako konzervativní výchozí bod omezte souběžné veřejné MCP/OAuth požadavky pod polovinu dostupných PHP workerů, případně použijte oddělené pooly. Není to univerzální SLA ani důkaz pro streamy; velikost a dobu přenosů, CPU, RSS/PSS a dostupnost disku měřte zvlášť. Izolovaný CI profil se čtyřmi FPM workery a dvěma veřejnými požadavky ověřuje čtení/zápis při umělém zpoždění nativního RPC, fail-closed při 503 a následné zotavení. Vypisuje počet měření, p95/max a dostupný RSS vzorek workerů; neověřuje produkční DSM ani vyčerpání celého poolu. HTTP ochranu nikdy nevypínejte kvůli kapacitě.

## Hranice revokace (#78)

OAuth autorizace MCP se ověřuje při přijetí požadavku. Revokace a rotace jsou serializovány s výměnou tokenu; po úspěšné revokaci se starý grant nepřijme pro nové požadavky ani refresh. Nejde o zrušení již přijatého požadavku nebo atomický rollback mutace: ta může ještě proběhnout. Nativní ACL a guard nadále rozhodují při nativní operaci, změna mediální politiky zneplatňuje odpovídající čekající intent. Při nejasném výsledku znovu načíst stav, ne opakovat mutaci. Pro přísnou hranici incidentu nejprve blokovat nové požadavky na edge, ukončit/drainovat workery a případně revokovat i nativní token; ověřit stav a až pak obnovit provoz. Nejde o garantované okamžité zastavení již prováděného I/O. Izolované souběžné testy dokumentují tento kontrakt.

## Trvalá rozhodnutí

- Výchozí režim pouze čtení; širší oprávnění jsou explicitní opt-in a nadále podléhají nativní ACL.
- Přenositelné úložiště @data/mcpoauth pouze po ověření ochrany všech datových cest; externí privátní adresář je alternativa.
- Stránky měnit s revizí a hashem; média se SHA-256 a preconditions dle operace. Po nejednoznačném výsledku znovu načíst stav, ne slepě opakovat.
- Diskový import je volitelný a omezený jednou staging lane; mediální guard koordinuje prověřené nativní cesty. Neznámé verze a syntaxe se nepovolují automaticky.
- Evidence OAuth se po úspěšné výměně tokenu průběžně uklízí po nejvýše 256 expirovaných záznamech ve stejné transakci. První úspěšná výměna vytvoří index expirace i ve starší databázi; neexpirované revokované záznamy zůstávají zachovány. Bez úspěšných výměn se úklid nespouští; soubor SQLite se automaticky nezmenšuje, uvolněné stránky lze znovu využít.
- Aktualizace nemá měnit ACL nebo OAuth stav bez explicitního důvodu. Kódový rollback není obnova dat.

Podrobnosti: [API](API.cs.md), [hrozby](THREAT_MODEL.cs.md), [média](MEDIA.cs.md), [migrace](MIGRACE.cs.md), [monitoring](MONITORING.cs.md). Významné změny architektury zdůvodnit v PR (kontext, alternativy, rozhodnutí, důsledky, důkaz).
