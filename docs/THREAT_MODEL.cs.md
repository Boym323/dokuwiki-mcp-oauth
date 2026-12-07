# Model hrozeb

**Čeština** | [English](THREAT_MODEL.en.md) · [Rozcestník](README.md)

Interní model pro revizi, nikoli nezávislý audit. Chráněná aktiva: obsah wiki a historie, ACL, nativní token, OAuth klíče a SQLite, soukromé soubory/staging, balíček aktualizace a integrita provozu. Hranice: klient ↔ HTTPS proxy ↔ mcpoauth ↔ původní MCP ↔ nativní ACL; admin relace a lokální filesystem; provider souborů a GitHub vydání.

| Hrozba | Existující obrana / požadované ověření |
|---|---|
| Krádež či opakování tokenu | PKCE S256, přesný callback, časově omezené tokeny, refresh rotace, HTTPS a privátní stav; zkoumat revokaci a obnovu |
| Překročení oprávnění, zmatená identita | neadmin účet, scope allowlist, nativní ACL a identita, potvrzení a preconditions; negativní testy |
| SSRF a nedůvěryhodný soubor | pevný upstream, kontrola host/IP a TLS, zákaz redirectů, formát a velikost, privátní staging; validace formátu není antivir |
| Souběh, závody a výpadek | guard, kontrola revize/hash, omezení staging, fail-closed, opakované čtení po nejasném zápisu |
| Únik klíčů nebo zálohy přes HTTP | ochrana všech aliasů a backendu před uložením dat, privátní režimy; runtime kontrola neprokazuje bezpečnost všech cest |
| Škodlivá aktualizace či závislost | pevný repozitář, kontrola ZIP/hash a manifestu, lockfile, audit a rollback; hash sám neprokazuje nezávislou autenticitu |
| Vyčerpání zdrojů a neúplný audit | limity, časové rozpočty a best-effort metriky; ověřit kapacitu FPM, disk, zátěž, retenci |
| Obnova starého stavu tokenů | odstavení zdroje, izolovaná obnova, posouzení revokace/rotace; neprovozovat dva klony téže identity |

Zbytková rizika a konkrétní důkazy viz [připravenost](RELEASE_READINESS.cs.md). Stabilní 1.0.0 byla zveřejněna, nezávislý audit přesného vydaného commitu a ZIPu a vyřešení vysokých/kritických nálezů nadále zůstávají podmínkou úplné bezpečnostní akceptace. Citlivé nálezy předávat pouze soukromě podle [SECURITY.md](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SECURITY.md).
