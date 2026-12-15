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

## Návrh nezávislého ověření původu instalátoru (#77, neschváleno)

**Rozhodnutí k review:** doporučený doplněk k současnému procesu je oddělený podpis kanonického manifestu RSA-3072/SHA-256 offline klíčem vlastníka. Manifest obsahuje schema, repository, version, source_commit, source_tree, artifact_id, archive_sha256, archive_bytes a key_id (SHA-256 DER SPKI). Před podpisem vlastník nezávisle ověří schválenou identitu vydání a původní artefakt, nikdy nepodepisuje rebuild. Podepsaný manifest a oddělený podpis lze přenášet společně se ZIPem, nikoli však důvěryhodný otisk klíče: ten se ověřuje mimo GitHub/release kanál. Ověření očekávané verze, commitu, stromu a artefaktu musí vycházet z nezávisle schváleného záznamu. Alternativa GitHub/Sigstore attestace dobře váže build a CI identitu, ale samostatně neřeší kompromitaci důvěryhodného GitHub workflow; lze ji doplnit. Nepovažovat TLS, sidecar ani GitHub digest za nezávislý podpis.

Offline zkouška `tests/test_signed_provenance.py` používá pouze dočasné syntetické klíče a kontroluje změněný balíček, podpis/klíč, jinou verzi/commit/tree/artefakt, duplicitní pole a downgrade. Explicitní rollback vyžaduje samostatně schválenou přesnou identitu předchůdce a změnu verze minima, nikoli automatickou výjimku. Rotace: předem potvrdit nový SPKI pin nezávislým kanálem a záznamem správce, období dvojího ověření pouze po schválení; zneplatněný pin odstranit ze všech instalací a zablokovat aktualizace do obnovení důvěry. Ztráta klíče znamená zastavení podpisů a nový nezávislý bootstrap, nikdy automatickou důvěru klíči z assetu. Staré vydané assety se nemění. Doplňková read-only zkouška `tests/test_live_release_candidate.py` v artifact_roundtrip váže dočasný podpis na skutečný ověřený ZIP a numerické ID původního CI artefaktu, přesný checkout commit a Git tree; měněný ZIP či identita jsou odmítnuty. Dočasný klíč není distribuční důvěryhodný klíč. Do produkce zatím **neintegrováno**; před změnou distribuční politiky je nutné schválení vlastníka, ověřený recovery proces, implementace updateru (včetně platformové kompatibility a rollbacku) a nová bezpečnostní revize.

Zbytková rizika a konkrétní důkazy viz [připravenost](RELEASE_READINESS.cs.md). Stabilní 1.0.0 byla zveřejněna, nezávislý audit přesného vydaného commitu a ZIPu a vyřešení vysokých/kritických nálezů nadále zůstávají podmínkou úplné bezpečnostní akceptace. Citlivé nálezy předávat pouze soukromě podle [SECURITY.md](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SECURITY.md).
